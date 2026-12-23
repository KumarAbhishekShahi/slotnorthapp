<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Translation;

use SlotNorth\Core\Db;

/** Reads the samples in demo_translations. It never guesses and never leaves the server. */
final class DemoTranslator implements Translator
{
    private const SLOW_SECONDS = 6;

    public function __construct(private readonly Db $db)
    {
    }

    public function translate(string $text, string $from, string $to): TranslationResult
    {
        $row = $to !== 'en-CA' ? null : $this->db->row(
            'SELECT english_text, outcome FROM demo_translations WHERE source_text = BINARY :text' . ($from === '' ? '' : ' AND source_locale = :from') . ' LIMIT 1',
            ['text' => trim($text)] + ($from === '' ? [] : ['from' => $from]),
        );

        return match ($row['outcome'] ?? null) {
            'success' => new TranslationResult(TranslationResult::FOUND, $row['english_text']),
            'delay' => new TranslationResult(TranslationResult::FOUND, $row['english_text'], self::SLOW_SECONDS),
            'failure' => new TranslationResult(TranslationResult::FAILED),
            default => new TranslationResult(TranslationResult::UNKNOWN),
        };
    }
}
