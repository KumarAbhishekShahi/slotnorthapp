<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\Clock;
use SlotNorth\Core\Db;

/** Counts in fixed windows. Bucket names are keyed hashes, so the table holds no address or email. */
final class RateLimiter
{
    public function __construct(
        private readonly Db $db,
        private readonly Clock $clock,
        #[\SensitiveParameter] private readonly string $key,
    ) {
    }

    /** Counts one attempt and says whether it is still within the limit. */
    public function hit(string $action, string $subject, int $limit, int $windowSeconds): bool
    {
        $bucket = $this->bucket($action, $subject);
        $now = $this->clock->now();
        $this->db->run(
            'INSERT INTO rate_limits (bucket, hits, window_ends_at) VALUES (:bucket, 1, :ends)
             ON DUPLICATE KEY UPDATE
               hits = IF(window_ends_at <= :now1, 1, hits + 1),
               window_ends_at = IF(window_ends_at <= :now2, :ends2, window_ends_at)',
            [
                'bucket' => $bucket,
                'ends' => $now->modify("+{$windowSeconds} seconds")->format(Clock::SQL),
                'ends2' => $now->modify("+{$windowSeconds} seconds")->format(Clock::SQL),
                'now1' => $now->format(Clock::SQL),
                'now2' => $now->format(Clock::SQL),
            ],
        );

        return $this->hits($bucket) <= $limit;
    }

    /** Looks without counting. */
    public function isBlocked(string $action, string $subject, int $limit): bool
    {
        return $this->hits($this->bucket($action, $subject)) >= $limit;
    }

    public function clear(string $action, string $subject): void
    {
        $this->db->run('DELETE FROM rate_limits WHERE bucket = :bucket', ['bucket' => $this->bucket($action, $subject)]);
    }

    private function hits(string $bucket): int
    {
        return (int) $this->db->value(
            'SELECT hits FROM rate_limits WHERE bucket = :bucket AND window_ends_at > :now',
            ['bucket' => $bucket, 'now' => $this->clock->sql()],
        );
    }

    private function bucket(string $action, string $subject): string
    {
        return hash_hmac('sha256', 'rate|' . $action . '|' . $subject, $this->key);
    }
}
