<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Translation;

final class TranslationResult
{
    public const FOUND = 'found';
    public const UNKNOWN = 'unknown';
    public const FAILED = 'failed';

    /** @param int $waitSeconds how long the page waits before it shows the text */
    public function __construct(public readonly string $outcome, public readonly string $text = '', public readonly int $waitSeconds = 0)
    {
    }
}
