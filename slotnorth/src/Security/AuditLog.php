<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use InvalidArgumentException;
use RuntimeException;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Db;
use SlotNorth\Core\Request;

/**
 * Append-only log. Each row holds the hash of the row before it.
 *
 * Inside a transaction the lock is kept until the transaction ends. Releasing it sooner would let
 * another request chain from a row that it cannot see yet, and the chain would split.
 */
final class AuditLog
{
    public const LOCK = 'audit';
    public const FIRST = '0000000000000000000000000000000000000000000000000000000000000000';

    private const ACTORS = ['staff', 'patient', 'system', 'platform_admin'];
    private const BATCH = 1000;

    private bool $locked = false;

    /** @param string $headFile remembers the last checked row outside the database */
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        private readonly string $headFile,
    ) {
    }

    /**
     * @param list<string> $fields names of the fields that changed, never their values
     */
    public function write(
        string $actor,
        string $action,
        ?int $clinicId = null,
        ?int $userId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $fields = [],
        string $ip = '',
    ): void {
        if (!in_array($actor, self::ACTORS, true) || preg_match('/^[a-z_.]{1,60}$/D', $action) !== 1) {
            throw new InvalidArgumentException('Unknown audit actor or action.');
        }
        foreach ($fields as $field) {
            if (!is_string($field) || preg_match('/^[a-z0-9_.:]{1,60}$/D', $field) !== 1) {
                throw new InvalidArgumentException('Audit detail takes field names only.');
            }
        }
        $row = [
            'clinic_id' => $clinicId,
            'user_id' => $userId,
            'actor' => $actor,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'detail' => $fields === [] ? null : implode(',', $fields),
            'ip_truncated' => Request::truncateIp($ip) ?: null,
            'created_at' => $this->clock->sql(),
        ];
        if (strlen((string) $row['detail']) > 400) {
            throw new InvalidArgumentException('Audit detail is too long.');
        }
        $this->lock();
        try {
            // FOR UPDATE reads the newest committed row even inside an older snapshot.
            $previous = $this->db->value('SELECT row_hash FROM audit_log ORDER BY id DESC LIMIT 1 FOR UPDATE') ?? self::FIRST;
            $this->db->insert('audit_log', $row + ['prev_hash' => $previous, 'row_hash' => self::hash($previous, $row)]);
        } finally {
            if (!$this->db->inTransaction()) {
                $this->unlock();
            }
        }
    }

    /**
     * Checks every row, then remembers the newest one so that rows removed from the end are noticed next time.
     *
     * @return array{ok: bool, rows: int, broken_id: int|null, reason: string|null}
     */
    public function verify(): array
    {
        $head = $this->readHead();
        $headFound = $head === null;
        $previous = self::FIRST;
        $lastId = 0;
        $rows = 0;
        do {
            $batch = $this->db->all('SELECT * FROM audit_log WHERE id > :id ORDER BY id LIMIT ' . self::BATCH, ['id' => $lastId]);
            foreach ($batch as $row) {
                if (!hash_equals($previous, $row['prev_hash'])) {
                    return $this->broken($rows, $row['id'], 'link');
                }
                if (!hash_equals(self::hash($previous, $row), $row['row_hash'])) {
                    return $this->broken($rows, $row['id'], 'content');
                }
                if ($head !== null && $row['id'] === $head['id']) {
                    if (!hash_equals($head['row_hash'], $row['row_hash'])) {
                        return $this->broken($rows, $row['id'], 'rewritten');
                    }
                    $headFound = true;
                }
                $previous = $row['row_hash'];
                $lastId = $row['id'];
                $rows++;
            }
        } while (count($batch) === self::BATCH);
        if (!$headFound) {
            return $this->broken($rows, $head['id'], 'end_removed');
        }
        if ($rows > 0) {
            $this->writeHead($lastId, $previous);
        }

        return ['ok' => true, 'rows' => $rows, 'broken_id' => null, 'reason' => null];
    }

    /** @param array<string, mixed> $row */
    private static function hash(string $previous, array $row): string
    {
        $values = [
            $previous,
            $row['clinic_id'] === null ? null : (int) $row['clinic_id'],
            $row['user_id'] === null ? null : (int) $row['user_id'],
            $row['actor'],
            $row['action'],
            $row['subject_type'],
            $row['subject_id'] === null ? null : (int) $row['subject_id'],
            $row['detail'],
            $row['ip_truncated'],
            $row['created_at'],
        ];

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** @return array{ok: bool, rows: int, broken_id: int, reason: string} */
    private function broken(int $rows, int $id, string $reason): array
    {
        return ['ok' => false, 'rows' => $rows, 'broken_id' => $id, 'reason' => $reason];
    }

    private function lock(): void
    {
        if ($this->locked) {
            return;
        }
        if (!$this->db->lock(self::LOCK, 5)) {
            throw new RuntimeException('Audit lock not available.');
        }
        $this->locked = true;
        if ($this->db->inTransaction()) {
            $this->db->afterTransaction($this->unlock(...));
        }
    }

    private function unlock(): void
    {
        if ($this->locked) {
            $this->locked = false;
            $this->db->unlock(self::LOCK);
        }
    }

    /** @return array{id: int, row_hash: string}|null */
    private function readHead(): ?array
    {
        if (!is_file($this->headFile)) {
            return null;
        }
        $head = json_decode((string) file_get_contents($this->headFile), true);
        if (!is_array($head) || !is_int($head['id'] ?? null) || !is_string($head['row_hash'] ?? null)) {
            throw new RuntimeException('The saved audit position cannot be read.');
        }

        return $head;
    }

    private function writeHead(int $id, string $hash): void
    {
        $temporary = $this->headFile . '.new';
        if (file_put_contents($temporary, json_encode(['id' => $id, 'row_hash' => $hash])) === false || !rename($temporary, $this->headFile)) {
            throw new RuntimeException('The audit position could not be saved.');
        }
        chmod($this->headFile, 0600);
    }
}
