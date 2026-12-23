<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

final class ExportsBuild implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'exports:build';
    }

    public function run(): JobResult
    {
        $done = $this->app->exporter()->buildNext();

        return new JobResult($done !== false, $done === true ? 1 : 0, $done === false ? 'An export failed. See the log.' : null);
    }
}
