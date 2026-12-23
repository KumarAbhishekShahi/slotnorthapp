<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\HttpException;

/** $expired is true when the page may simply be shown again with the typed values. */
final class CsrfException extends HttpException
{
    public function __construct(public readonly bool $expired)
    {
        parent::__construct(403, 'err.csrf');
    }
}
