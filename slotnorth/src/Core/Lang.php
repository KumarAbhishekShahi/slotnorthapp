<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Lang
{
    public const EN = 'en-CA';
    public const FR = 'fr-CA';
    public const ALL = [self::EN, self::FR];
    public const COOKIE = '__Host-locale';

    /** @var array<string, array<string, string>> */
    private array $strings = [];

    public function __construct(private readonly string $directory)
    {
    }

    /** @param array<string, string|int> $params */
    public function get(string $locale, string $key, array $params = []): string
    {
        $text = $this->all($locale)[$key] ?? $this->all(self::EN)[$key] ?? $key;
        $replace = [];
        foreach ($params as $name => $value) {
            $replace['{' . $name . '}'] = (string) $value;
        }

        // "by 2:30 p.m." at the end of a sentence needs one period, not two.
        return (string) preg_replace('/([ap]\.m\.)\./', '$1', strtr($text, $replace));
    }

    /** @return array<string, string> */
    public function all(string $locale): array
    {
        $locale = in_array($locale, self::ALL, true) ? $locale : self::EN;

        return $this->strings[$locale] ??= require $this->directory . '/' . $locale . '.php';
    }

    /** Best match for an Accept-Language header, or null when neither language is asked for. */
    public static function fromBrowser(string $header): ?string
    {
        $best = null;
        $bestQuality = 0.0;
        foreach (explode(',', substr($header, 0, 500)) as $item) {
            $parts = explode(';', strtolower(trim($item)));
            $locale = match (substr(trim($parts[0]), 0, 2)) {
                'en' => self::EN,
                'fr' => self::FR,
                default => null,
            };
            $quality = 1.0;
            if (isset($parts[1]) && preg_match('/^\s*q=([01](?:\.\d+)?)\s*$/', $parts[1], $found) === 1) {
                $quality = (float) $found[1];
            }
            if ($locale !== null && $quality > $bestQuality) {
                $best = $locale;
                $bestQuality = $quality;
            }
        }

        return $best;
    }
}
