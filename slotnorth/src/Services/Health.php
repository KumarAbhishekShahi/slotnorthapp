<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use Throwable;

/** Is the service well? Used by /health, by page X4 and by cli.php jobs:status. */
final class Health
{
    /** Longest quiet time for each job, in minutes, with some room for a slow server. */
    public const JOBS = [
        'messages:send' => 15, 'waitlist:tick' => 15, 'reminders:queue' => 45, 'exports:build' => 15, 'billing:check' => 1500, 'cleanup' => 1500, 'audit:verify' => 1500, 'retention:list' => 45000, 'backup:run' => 1500,
    ];

    public function __construct(private readonly App $app)
    {
    }

    public function isHealthy(): bool
    {
        try {
            $last = $this->app->db()->value("SELECT MAX(started_at) FROM cron_runs WHERE job = 'messages:send'");

            return is_string($last) && $this->app->clock()->timestamp() - Availability::unix($last) <= self::JOBS['messages:send'] * 60;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return list<array<string, mixed>> */
    public function jobs(): array
    {
        $names = self::JOBS + ($this->app->config->isDemo() ? ['demo:reset' => 1500] : []);
        $list = [];
        foreach ($names as $job => $minutes) {
            $row = $this->app->db()->row('SELECT started_at, status, items, message FROM cron_runs WHERE job = :job ORDER BY id DESC LIMIT 1', ['job' => $job]);
            $late = $row === null || $this->app->clock()->timestamp() - Availability::unix($row['started_at']) > $minutes * 60;
            $list[] = ['job' => $job, 'started_at' => $row['started_at'] ?? null, 'state' => $row === null ? 'never' : ($row['status'] === 'failed' ? 'failed' : ($late ? 'late' : 'ok')), 'items' => $row['items'] ?? 0, 'message' => $row['message'] ?? null];
        }

        return $list;
    }

    /** @return array<string, int> messages of the last 7 days by state */
    public function messages(): array
    {
        $rows = $this->app->db()->all('SELECT status, COUNT(*) AS total FROM notifications WHERE created_at > :since GROUP BY status', ['since' => $this->app->clock()->now()->modify('-7 days')->format('Y-m-d H:i:s')]);

        return array_map('intval', array_column($rows, 'total', 'status'));
    }

    /** Northwestern Ontario stopped changing its clocks in November 2026. Older data would show its times an hour out. */
    public static function timeZoneDataIsCurrent(): bool
    {
        return (new DateTimeImmutable('2027-01-15 12:00', new DateTimeZone('America/Winnipeg')))->getOffset() === -18000;
    }

    /** @return array<string, int> megabytes */
    public function storage(): array
    {
        $size = static function (string $folder): int {
            $bytes = 0;
            foreach (glob($folder . '/*') ?: [] as $file) {
                $bytes += is_file($file) ? (int) filesize($file) : 0;
            }

            return intdiv($bytes, 1_000_000);
        };
        $free = @disk_free_space($this->app->storage('.'));

        return ['free' => $free === false ? -1 : (int) ($free / 1_000_000), 'backups' => $size($this->app->storage('backups')), 'exports' => $size($this->app->storage('exports')), 'logs' => $size($this->app->storage('logs'))];
    }
}
