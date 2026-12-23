<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/** Daily. Deletes only what is past its date. */
final class Cleanup implements Job
{
    private const LOG_DAYS = 30;

    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'cleanup';
    }

    public function run(): JobResult
    {
        $now = $this->app->clock()->now();
        $before = static fn (string $age) => $now->modify($age)->format(Clock::SQL);
        $db = $this->app->db();
        $count = $this->app->exporter()->deleteExpired();
        $count += $db->run("UPDATE exports SET status = 'failed' WHERE status = 'running' AND created_at < :old", ['old' => $before('-1 day')])->rowCount();
        $count += $db->run('DELETE FROM auth_tokens WHERE expires_at < :old', ['old' => $before('-30 days')])->rowCount();
        $count += $db->run('DELETE FROM rate_limits WHERE window_ends_at < :old', ['old' => $before('-1 hour')])->rowCount();
        if (!$this->app->config->isDemo()) {
            $count += $db->run("UPDATE notifications SET params_enc = NULL WHERE params_enc IS NOT NULL AND (status IN ('sent', 'delivered', 'skipped') OR (status = 'failed' AND created_at < :old))", ['old' => $before('-7 days')])->rowCount();
        }
        $count += $db->run('DELETE FROM cron_runs WHERE started_at < :old', ['old' => $before('-90 days')])->rowCount();
        foreach (glob($this->app->storage('logs/app-*.log')) ?: [] as $file) {
            if (substr(basename($file), 4, 10) < $now->modify('-' . self::LOG_DAYS . ' days')->format('Y-m-d')) {
                unlink($file);
                $count++;
            }
        }

        return new JobResult(true, $count + $this->app->privacy()->deleteClosed());
    }
}
