<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use Stringable;

/** HTML that our own templates produced, or Markdown that has been cleaned. The only text printed as is. */
final class Markup implements Stringable
{
    public function __construct(private readonly string $html)
    {
    }

    public function __toString(): string
    {
        return $this->html;
    }
}
