<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;

final class BillingCheck implements Job
{
    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'billing:check';
    }

    public function run(): JobResult
    {
        return new JobResult(true, $this->app->billing()->dailyCheck());
    }
}
