<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

final class WaitlistTick implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'waitlist:tick';
    }

    public function run(): JobResult
    {
        return new JobResult(true, $this->app->waitlist()->tick());
    }
}
