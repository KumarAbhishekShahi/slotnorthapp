<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use RuntimeException;

/** Loads schema.sql into an empty database, then runs database/migrations/NNNN_name.sql in order. */
final class Migrator
{
    public function __construct(private readonly Db $db, private readonly Clock $clock, private readonly string $directory)
    {
    }

    /** @return list<string> versions applied now */
    public function run(): array
    {
        $lock = substr(hash('sha256', $this->db->databaseName() . '|migrate'), 0, 60);
        if (!$this->db->lock($lock, 0)) {
            throw new RuntimeException('Another migration is running.');
        }
        try {
            $applied = [];
            $tables = array_map(static fn (array $row) => (string) reset($row), $this->db->all('SHOW TABLES'));
            if (!in_array('schema_migrations', $tables, true)) {
                if ($tables !== []) {
                    throw new RuntimeException('The database has tables but no schema_migrations table. Start with an empty database.');
                }
                $this->execute($this->directory . '/schema.sql');
                $applied[] = '0001';
            }
            $done = array_column($this->db->all('SELECT version FROM schema_migrations'), 'version');
            $files = glob($this->directory . '/migrations/*.sql') ?: [];
            sort($files);
            foreach ($files as $file) {
                if (preg_match('/^(\d{4})_[a-z0-9_]+\.sql$/', basename($file), $found) !== 1) {
                    throw new RuntimeException('Bad migration name: ' . basename($file));
                }
                if (in_array($found[1], $done, true)) {
                    continue;
                }
                $this->execute($file);
                $this->db->insert('schema_migrations', ['version' => $found[1], 'applied_at' => $this->clock->sql()]);
                $applied[] = $found[1];
            }

            return $applied;
        } finally {
            $this->db->unlock($lock);
        }
    }

    private function execute(string $file): void
    {
        foreach (self::split((string) file_get_contents($file)) as $statement) {
            $this->db->pdo()->exec($statement);
        }
    }

    /** @return list<string> statements; semicolons inside quotes and comments do not end one */
    public static function split(string $sql): array
    {
        preg_match_all('/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.)*"|`[^`]*`|--[ \t][^\n]*|\/\*.*?\*\/|;|[^\'"`;\-\/]+|./s', $sql, $tokens);
        $statements = [];
        $current = '';
        foreach ($tokens[0] as $token) {
            if ($token === ';') {
                $statements[] = trim($current);
                $current = '';
            } elseif (!str_starts_with($token, '-- ') && !str_starts_with($token, "--\t") && !str_starts_with($token, '/*')) {
                $current .= $token;
            }
        }
        $statements[] = trim($current);

        return array_values(array_filter($statements, static fn (string $statement) => $statement !== ''));
    }
}
