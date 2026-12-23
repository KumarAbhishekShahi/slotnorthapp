<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Migrator;

/**
 * One encrypted file a day with every table and logo.
 *
 * The file is a stream of sealed blocks (sodium secretstream), so a changed, cut or reordered file is refused.
 * Its key is made from app.key. Without app.key a backup is useless, so keep that key somewhere else.
 */
final class Backup
{
    public const KEEP_DAYS = 35;
    private const MAGIC = "SLOTNORTH-BACKUP-1\n";
    private const BLOCK = 1_000_000;
    private const ROWS = 200;

    /** @var resource */
    private $file;
    private string $state = '';
    private string $buffer = '';

    public function __construct(private readonly App $app)
    {
    }

    /** @return string the file's path */
    public function create(): string
    {
        $path = $this->app->storage('backups/slotnorth-' . $this->app->clock()->now()->format('Y-m-d') . '.backup');
        $partial = $path . '.partial';
        $this->file = $this->open($partial, 'wb');
        [$this->state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key());
        $this->put(self::MAGIC . $header);
        $db = $this->app->db();
        // One moment in time for every table, without stopping bookings.
        $db->pdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->pdo()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            $this->line(['kind' => 'start', 'version' => $db->value('SELECT MAX(version) FROM schema_migrations')]);
            foreach ($this->tables() as $table) {
                $this->table($table);
            }
        } finally {
            $db->pdo()->exec('COMMIT');
        }
        foreach (glob($this->app->storage('logos/*')) ?: [] as $logo) {
            $this->line(['kind' => 'logo', 'name' => basename($logo), 'data' => base64_encode((string) file_get_contents($logo))]);
        }
        $this->line(['kind' => 'end']);
        $this->seal(true);
        if (!fflush($this->file) || !fclose($this->file) || !chmod($partial, 0600) || !rename($partial, $path)) {
            throw new BackupException('The backup could not be saved.');
        }

        return $path;
    }

    /** @return int old files deleted */
    public function deleteOld(): int
    {
        $oldest = $this->app->clock()->now()->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d');
        $deleted = 0;
        foreach (glob($this->app->storage('backups/slotnorth-*.backup')) ?: [] as $file) {
            if (substr(basename($file), 10, 10) < $oldest) {
                unlink($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Loads a backup into an empty database. The whole file is checked before anything is written.
     *
     * @return array<string, int> rows restored by table
     */
    public function restore(string $path): array
    {
        $version = null;
        $ended = false;
        foreach ($this->read($path) as $line) {
            $version ??= $line['version'] ?? null;
            $ended = $line['kind'] === 'end';
        }
        if (!$ended || $version === null) {
            throw new BackupException('The backup is not complete.');
        }
        $db = $this->app->db();
        if ($db->all('SHOW TABLES') === []) {
            (new Migrator($db, $this->app->clock(), $this->app->root . '/database'))->run();
        }
        foreach (['clinics', 'users', 'audit_log'] as $table) {
            if ((int) $db->value("SELECT COUNT(*) FROM {$table}") > 0) {
                throw new BackupException('This database is not empty. Restore into a new, empty database.');
            }
        }
        if ($db->value('SELECT MAX(version) FROM schema_migrations') !== $version) {
            throw new BackupException('The backup was made by another version of the app. Install the release with database version ' . $version . ', restore, then update.');
        }
        $known = $this->tables();
        $counts = [];
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $db->transaction(function () use ($db, $path, $known, &$counts): void {
                foreach ($known as $table) {
                    $db->run("DELETE FROM `{$table}`");
                }
                foreach ($this->read($path) as $line) {
                    if ($line['kind'] === 'logo') {
                        file_put_contents($this->app->storage('logos/' . basename($line['name'])), base64_decode($line['data'], true));
                    }
                    if ($line['kind'] !== 'rows' || !in_array($line['table'], $known, true)) {
                        continue;
                    }
                    $columns = array_column($db->all("SHOW COLUMNS FROM `{$line['table']}`"), 'Field');
                    if (array_diff($line['columns'], $columns) !== []) {
                        throw new BackupException('Unknown column in ' . $line['table']);
                    }
                    $names = implode(', ', array_map(static fn (string $name) => "`{$name}`", $line['columns']));
                    $one = '(' . implode(', ', array_fill(0, count($line['columns']), '?')) . ')';
                    $values = [];
                    foreach ($line['rows'] as $row) {
                        foreach ($row as $value) {
                            $values[] = is_array($value) ? base64_decode($value[0], true) : $value;
                        }
                    }
                    $db->pdo()->prepare("INSERT INTO `{$line['table']}` ({$names}) VALUES " . implode(', ', array_fill(0, count($line['rows']), $one)))->execute($values);
                    $counts[$line['table']] = ($counts[$line['table']] ?? 0) + count($line['rows']);
                }
            });
        } finally {
            $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        // The saved end of the audit log belongs to the old server.
        @unlink($this->app->storage('cache/audit_head.json'));

        return $counts;
    }

    /** @return list<string> */
    private function tables(): array
    {
        return array_map(static fn (array $row) => (string) reset($row), $this->app->db()->all('SHOW TABLES'));
    }

    private function table(string $table): void
    {
        $db = $this->app->db();
        $columns = $db->all("SHOW COLUMNS FROM `{$table}`");
        $names = array_column($columns, 'Field');
        $binary = array_map(static fn (array $column) => preg_match('/blob|binary/i', $column['Type']) === 1, $columns);
        $keys = array_column(array_filter($columns, static fn (array $column) => $column['Key'] === 'PRI'), 'Field');
        $order = '`' . implode('`, `', $keys) . '`';
        // Walk along the key, so that a long table is never held in memory or counted again from the start.
        $after = null;
        do {
            $where = $after === null ? '' : ' WHERE (' . $order . ') > (' . implode(', ', array_fill(0, count($keys), '?')) . ')';
            $statement = $db->pdo()->prepare("SELECT * FROM `{$table}`{$where} ORDER BY {$order} LIMIT " . self::ROWS);
            $statement->execute($after ?? []);
            $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
            if ($rows === []) {
                break;
            }
            $packed = [];
            foreach ($rows as $row) {
                $values = [];
                foreach (array_values($row) as $index => $value) {
                    $values[] = $binary[$index] && $value !== null ? [base64_encode((string) $value)] : $value;
                }
                $packed[] = $values;
            }
            $this->line(['kind' => 'rows', 'table' => $table, 'columns' => $names, 'rows' => $packed]);
            $after = array_map(static fn (string $key) => $rows[array_key_last($rows)][$key], $keys);
        } while (count($rows) === self::ROWS);
    }

    /** @param array<string, mixed> $data */
    private function line(array $data): void
    {
        $this->buffer .= json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        while (strlen($this->buffer) >= self::BLOCK) {
            $this->seal(false);
        }
    }

    private function seal(bool $last): void
    {
        $block = $last ? $this->buffer : substr($this->buffer, 0, self::BLOCK);
        $this->buffer = $last ? '' : substr($this->buffer, self::BLOCK);
        $tag = $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        $sealed = sodium_crypto_secretstream_xchacha20poly1305_push($this->state, gzcompress($block, 6), '', $tag);
        $this->put(pack('N', strlen($sealed)) . $sealed);
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function read(string $path): \Generator
    {
        $file = $this->open($path, 'rb');
        try {
            if (fread($file, strlen(self::MAGIC)) !== self::MAGIC) {
                throw new BackupException('This is not a SlotNorth backup.');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($file, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $this->key());
            $rest = '';
            $last = false;
            while (!$last) {
                $size = unpack('N', str_pad((string) fread($file, 4), 4, "\0"))[1];
                $sealed = $size > 0 && $size <= 2 * self::BLOCK ? (string) stream_get_contents($file, $size) : '';
                $opened = strlen($sealed) === $size && $size > SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $sealed) : false;
                if ($opened === false) {
                    throw new BackupException('The backup is damaged, or app.key is not the one that made it.');
                }
                $last = $opened[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
                $lines = explode("\n", $rest . gzuncompress($opened[0]));
                $rest = array_pop($lines);
                foreach ($lines as $line) {
                    yield json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                }
            }
        } finally {
            fclose($file);
        }
    }

    private function key(): string
    {
        return hash_hmac('sha256', 'slotnorth backup', $this->app->config->key('app.key'), true);
    }

    private function put(string $bytes): void
    {
        if (fwrite($this->file, $bytes) !== strlen($bytes)) {
            throw new BackupException('The backup could not be written. The disk may be full.');
        }
    }

    /** @return resource */
    private function open(string $path, string $mode)
    {
        $file = @fopen($path, $mode);
        if ($file === false) {
            throw new BackupException('Cannot open the backup file.');
        }

        return $file;
    }
}
