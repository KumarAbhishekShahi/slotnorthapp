<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Translation;

interface Translator
{
    /** @param string $from a language code, or '' when it is not known */
    public function translate(string $text, string $from, string $to): TranslationResult;
}
