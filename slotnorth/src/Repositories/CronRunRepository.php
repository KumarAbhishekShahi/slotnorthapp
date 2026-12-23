<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class CronRunRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function start(string $job, string $now): int
    {
        return $this->db->insert('cron_runs', ['job' => $job, 'started_at' => $now]);
    }

    public function finish(int $id, bool $ok, int $items, ?string $message, string $now): void
    {
        $this->db->run(
            'UPDATE cron_runs SET status = :status, items = :items, message = :message, finished_at = :now WHERE id = :id',
            ['status' => $ok ? 'ok' : 'failed', 'items' => $items, 'message' => $message, 'now' => $now, 'id' => $id],
        );
    }
}
