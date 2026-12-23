<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use RuntimeException;

/** An expected refusal. $key is the language key of the message shown on page E1. */
class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $key)
    {
        parent::__construct($key);
    }

    /** Also used for "not yours", so an address never reveals that a record exists. */
    public static function notFound(): self
    {
        return new self(404, 'err.404');
    }
}
