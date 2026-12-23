<?php

declare(strict_types=1);

namespace SlotNorth\Integrations;

use RuntimeException;

/** $reason is a short fixed code for the message record. It never quotes an address or a supplier's reply. */
final class SendException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly bool $mayRetry = true)
    {
        parent::__construct($reason);
    }
}
