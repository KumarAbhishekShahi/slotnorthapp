<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use InvalidArgumentException;
use SlotNorth\Jobs\AuditVerify;
use SlotNorth\Jobs\BackupRun;
use SlotNorth\Jobs\BillingCheck;
use SlotNorth\Jobs\Cleanup;
use SlotNorth\Jobs\DemoReset;
use SlotNorth\Jobs\ExportsBuild;
use SlotNorth\Jobs\Job;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\QueueReminders;
use SlotNorth\Jobs\RetentionList;
use SlotNorth\Jobs\SendMessages;
use SlotNorth\Jobs\WaitlistTick;
use SlotNorth\Services\BackupException;
use SlotNorth\Services\Health;
use SlotNorth\Services\PlatformAdmins;
use Throwable;

/** Commands behind cron/cli.php. Exit code 0 means success. Text here is for the operator, in English. */
final class Console
{
    private const HELP = <<<'TEXT'
        Usage: php cron/cli.php COMMAND

          key:make              Print one new key. Run three times for config.php.
          migrate               Create the tables, or bring them up to date.
          admin:create EMAIL    Create a platform admin and queue a one-time link.
          lang:check            Compare the English and French files.
          audit:verify          Check that the audit log has not been changed.
          jobs:status           Show when each job last ran. Exit code 1 when messages are not being sent.
          backup:run            Save an encrypted backup in storage/backups.
          backup:restore FILE   Load a backup into an empty database.
          demo:seed             Create the demo clinic. Demo mode only.
          demo:purge --confirm=PURGE
                                Delete every demo clinic and user.

        Run by cron (see RELEASE.md for the times):
          waitlist:tick  messages:send  reminders:queue  exports:build  billing:check
          cleanup  audit:verify  retention:list  backup:run  demo:reset
        TEXT;

    public function __construct(private readonly string $root)
    {
    }

    /** @param list<string> $arguments without the script name */
    public function run(array $arguments): int
    {
        $command = $arguments[0] ?? '';
        try {
            return match ($command) {
                'key:make' => $this->say(base64_encode(random_bytes(32))),
                'lang:check' => $this->langCheck(),
                'migrate' => $this->migrate(),
                'admin:create' => $this->adminCreate($arguments[1] ?? ''),
                'audit:verify' => $this->job(static fn (App $app): Job => new AuditVerify($app)),
                'waitlist:tick' => $this->job(static fn (App $app): Job => new WaitlistTick($app)),
                'exports:build' => $this->job(static fn (App $app): Job => new ExportsBuild($app)),
                'billing:check' => $this->job(static fn (App $app): Job => new BillingCheck($app)),
                'jobs:status' => $this->jobsStatus(),
                'backup:run' => $this->job(static fn (App $app): Job => new BackupRun($app)),
                'backup:restore' => $this->restore($arguments[1] ?? ''),
                'demo:seed' => $this->say($this->app()->demo()->seed() ? 'Demo clinic created. Open /demo.' : 'The demo clinic is already there.'),
                'demo:purge' => $this->demoPurge($arguments[1] ?? ''),
                'demo:reset' => $this->job(static fn (App $app): Job => new DemoReset($app)),
                'cleanup' => $this->job(static fn (App $app): Job => new Cleanup($app)),
                'retention:list' => $this->job(static fn (App $app): Job => new RetentionList($app)),
                'messages:send' => $this->job(static fn (App $app): Job => new SendMessages($app)),
                'reminders:queue' => $this->job(static fn (App $app): Job => new QueueReminders($app)),
                '' => $this->say(self::HELP),
                default => $this->fail("Unknown command: {$command}\n\n" . self::HELP),
            };
        } catch (ConfigException | InvalidArgumentException | BackupException $error) {
            return $this->fail($error->getMessage());
        } catch (Throwable $error) {
            $reference = Ids::reference();
            (new Logger($this->root . '/storage/logs', new Clock()))->error($error, $reference, 'cli ' . $command);

            return $this->fail('Failed (' . $error::class . "). Reference: {$reference}. See storage/logs.");
        }
    }

    private function langCheck(): int
    {
        $lang = new Lang($this->root . '/lang');
        $english = $lang->all(Lang::EN);
        $problems = [
            ...LangCheck::compare($english, $lang->all(Lang::FR)),
            ...LangCheck::unknownKeys($english, [$this->root . '/templates', $this->root . '/src']),
        ];

        return $problems === []
            ? $this->say('Language files match: ' . count($english) . ' keys.')
            : $this->fail(implode("\n", $problems));
    }

    private function migrate(): int
    {
        $app = $this->app(false);
        $applied = (new Migrator($app->db(), $app->clock(), $this->root . '/database'))->run();

        return $this->say($applied === [] ? 'Database is up to date.' : 'Applied: ' . implode(', ', $applied));
    }

    private function restore(string $file): int
    {
        if ($file === '' || !is_file($file)) {
            return $this->fail('Usage: php cron/cli.php backup:restore FILE. The database must be empty, and app.key must be the one that made the backup.');
        }
        foreach ($this->app(false)->backup()->restore($file) as $table => $rows) {
            $this->say(sprintf('%-24s %d', $table, $rows));
        }

        return $this->say('Restored. Now run: php cron/cli.php audit:verify');
    }

    private function demoPurge(string $confirm): int
    {
        if ($confirm !== '--confirm=PURGE') {
            return $this->fail('This deletes every demo clinic and user. To go ahead: php cron/cli.php demo:purge --confirm=PURGE');
        }
        foreach ($this->app(false)->demo()->purge() as $what => $count) {
            $this->say(sprintf('%-20s %d', $what, $count));
        }

        return 0;
    }

    private function jobsStatus(): int
    {
        $app = $this->app();
        foreach ($app->health()->jobs() as $job) {
            $this->say(sprintf('%-16s %-7s %-20s %s', $job['job'], $job['state'], $job['started_at'] ?? '-', $job['message'] ?? ''));
        }
        if (!Health::timeZoneDataIsCurrent()) {
            $this->say('Time zone data is out of date: times in northwestern Ontario would be an hour out. Ask the host to update PHP\'s time zones.');
        }

        return $app->health()->isHealthy() ? 0 : 1;
    }

    private function adminCreate(string $email): int
    {
        if ($email === '') {
            return $this->fail('Usage: php cron/cli.php admin:create you@yourdomain');
        }
        $new = (new PlatformAdmins($this->app()))->create($email);

        return $this->say(
            ($new ? 'Admin created.' : 'Admin already exists.')
            . ' A link that works for ' . PlatformAdmins::LINK_MINUTES . ' minutes is in the message queue.',
        );
    }

    /** @param callable(App): Job $make */
    private function job(callable $make): int
    {
        $app = $this->app();
        $job = $make($app);
        $result = (new JobRunner($app))->run($job);
        if ($result === null) {
            return $this->say($job->name() . ' is already running.');
        }

        return $result->ok ? $this->say($result->message ?? $job->name() . ': ' . $result->items) : $this->fail((string) $result->message);
    }

    private function app(bool $refuseDemoRows = true): App
    {
        $app = new App(Config::load(Web::configFile($this->root)), $this->root);
        if ($refuseDemoRows) {
            $app->demo()->refuseOutsideDemo();
        }

        return $app;
    }

    private function say(string $text): int
    {
        fwrite(STDOUT, $text . "\n");

        return 0;
    }

    private function fail(string $text): int
    {
        fwrite(STDERR, $text . "\n");

        return 1;
    }
}
