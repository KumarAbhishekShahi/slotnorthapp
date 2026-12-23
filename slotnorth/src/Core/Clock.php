<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use DateTimeImmutable;
use DateTimeZone;

/** The only source of "now". Tests replace it with a fixed clock. Always UTC. */
class Clock
{
    public const SQL = 'Y-m-d H:i:s';

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    final public function sql(): string
    {
        return $this->now()->format(self::SQL);
    }

    final public function timestamp(): int
    {
        return $this->now()->getTimestamp();
    }
}
