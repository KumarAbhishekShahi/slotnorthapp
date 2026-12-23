<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use PDOException;
use Throwable;

/**
 * One JSON line per event in storage/logs, one file per UTC day.
 *
 * Exception messages are left out because database errors can quote patient values.
 * Addresses are left out because they can contain signed links; the route pattern is logged instead.
 */
final class Logger
{
    public function __construct(private readonly string $directory, private readonly Clock $clock)
    {
    }

    public function error(Throwable $error, string $reference, string $where): void
    {
        $trace = [];
        foreach (array_slice($error->getTrace(), 0, 12) as $frame) {
            if (isset($frame['file'], $frame['line'])) {
                $trace[] = basename($frame['file']) . ':' . $frame['line'];
            }
        }
        $entry = [
            'type' => $error::class,
            'file' => basename($error->getFile()) . ':' . $error->getLine(),
            'where' => $where,
            'trace' => $trace,
        ];
        if ($error instanceof ConfigException) {
            $entry['message'] = $error->getMessage();
        }
        if ($error instanceof PDOException) {
            $entry['sqlstate'] = (string) $error->getCode();
        }
        $this->write('error', $reference, $entry);
    }

    /** $event is a fixed code from the source, such as "audit.broken". $facts must never hold patient data. */
    public function event(string $level, string $event, string $reference, array $facts = []): void
    {
        $this->write($level, $reference, ['event' => $event] + $facts);
    }

    /** @param array<string, mixed> $entry */
    private function write(string $level, string $reference, array $entry): void
    {
        $now = $this->clock->now();
        $line = json_encode(
            ['time' => $now->format('Y-m-d\TH:i:s\Z'), 'level' => $level, 'ref' => $reference] + $entry,
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        $file = $this->directory . '/app-' . $now->format('Y-m-d') . '.log';
        if (@file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            error_log('SlotNorth could not write to storage/logs. Reference ' . $reference);
        }
    }
}
