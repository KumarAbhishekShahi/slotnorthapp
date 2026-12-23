<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use Stringable;

/** Text on its way to a template. Printing it always escapes it. */
final class Safe implements Stringable
{
    public function __construct(private readonly string $text)
    {
    }

    public function __toString(): string
    {
        return htmlspecialchars($this->text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** For comparisons in templates. */
    public function is(string $other): bool
    {
        return $this->text === $other;
    }

    /** For handing to another helper that escapes again. Never print this. */
    public function unescaped(): string
    {
        return $this->text;
    }
}
