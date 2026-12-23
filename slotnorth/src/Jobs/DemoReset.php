<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

final class DemoReset implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'demo:reset';
    }

    public function run(): JobResult
    {
        $this->app->demo()->reset();

        return new JobResult(true, 1);
    }
}
