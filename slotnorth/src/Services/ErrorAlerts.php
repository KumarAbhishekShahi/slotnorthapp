<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;

/**
 * Reads new lines in the error log and queues one email for each kind of error in each hour.
 * Working from the log means that errors during a database fault are still reported afterwards.
 */
final class ErrorAlerts
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return int emails queued */
    public function queue(): int
    {
        $stateFile = $this->app->storage('cache/alerts.json');
        $state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : null;
        $today = 'app-' . $this->app->clock()->now()->format('Y-m-d') . '.log';
        [$name, $offset] = is_array($state) ? [(string) ($state['file'] ?? $today), (int) ($state['offset'] ?? 0)] : [$today, 0];
        $kinds = [];
        foreach (glob($this->app->storage('logs/app-*.log')) ?: [] as $path) {
            $file = basename($path);
            if ($file < $name) {
                continue;
            }
            $text = (string) file_get_contents($path, offset: $file === $name ? min($offset, (int) filesize($path)) : 0);
            $end = strrpos($text, "\n");
            $text = $end === false ? '' : substr($text, 0, $end + 1);
            foreach (explode("\n", $text) as $line) {
                $entry = json_decode($line, true);
                if (is_array($entry) && ($entry['level'] ?? '') === 'error') {
                    $kind = substr(hash('sha256', ($entry['type'] ?? '') . '|' . ($entry['file'] ?? '')), 0, 16) . ':' . substr($entry['time'], 0, 13);
                    $kinds[$kind] ??= ['ref' => (string) $entry['ref'], 'type' => (string) substr((string) strrchr('\\' . ($entry['type'] ?? ''), '\\'), 1), 'place' => (string) ($entry['file'] ?? '')];
                }
            }
            $offset = ($file === $name ? $offset : 0) + strlen($text);
            $name = $file;
        }
        $count = 0;
        foreach ($kinds as $kind => $params) {
            foreach ($this->app->users()->activePlatformAdmins() as $admin) {
                $count += $this->app->notifier()->toUser($admin['id'], 'error_alert', $admin['locale'], "error_alert:{$admin['id']}:{$kind}", $params + ['link' => '/ops/system']) ? 1 : 0;
            }
        }
        file_put_contents($stateFile, json_encode(['file' => $name, 'offset' => $offset]), LOCK_EX);

        return $count;
    }
}
