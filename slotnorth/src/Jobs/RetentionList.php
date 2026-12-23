<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

/** Monthly count of records past retention. Page C16 lists them, and only an owner can approve deletion. */
final class RetentionList implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'retention:list';
    }

    public function run(): JobResult
    {
        $total = 0;
        foreach ($this->app->db()->all("SELECT id, timezone FROM clinics WHERE status <> 'closed'") as $clinic) {
            $total += count($this->app->privacyRequests()->pastRetention($clinic['id'], $this->app->availability()->today($clinic)));
        }

        return new JobResult(true, $total);
    }
}
