<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

interface Job
{
    public function name(): string;

    public function run(): JobResult;
}
