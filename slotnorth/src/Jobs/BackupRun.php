<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

final class BackupRun implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'backup:run';
    }

    public function run(): JobResult
    {
        $file = $this->app->backup()->create();
        $this->app->backup()->deleteOld();

        return new JobResult(true, 1, 'Saved ' . basename($file) . ', ' . max(1, intdiv((int) filesize($file), 1000)) . ' KB');
    }
}
