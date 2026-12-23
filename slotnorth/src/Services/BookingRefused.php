<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use RuntimeException;

/** The time cannot be booked. $reason: taken, not_open, too_many, past, late or ended. */
final class BookingRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
