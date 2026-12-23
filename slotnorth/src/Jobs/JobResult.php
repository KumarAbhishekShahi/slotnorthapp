<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

final class JobResult
{
    /** @param string|null $message shown on the system page, so it must never hold patient data */
    public function __construct(
        public readonly bool $ok,
        public readonly int $items = 0,
        public readonly ?string $message = null,
    ) {
    }
}
