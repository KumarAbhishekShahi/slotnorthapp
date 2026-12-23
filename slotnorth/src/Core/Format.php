<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;

/** Dates, money and phone numbers as section 3 shows them. */
final class Format
{
    /** @var array<string, IntlDateFormatter> */
    private array $formatters = [];

    /** @param array<string, array<string, string>> $formats from config/countries */
    public function __construct(private readonly array $formats, private readonly string $currency)
    {
    }

    /** @param string $style date, time, date_time, short_date or day */
    public function when(DateTimeImmutable|string $utc, string $style, string $locale, string $zone): string
    {
        $time = is_string($utc) ? new DateTimeImmutable($utc, new DateTimeZone('UTC')) : $utc;
        // The formatter has its own copy of the world's clock rules, which can be older than PHP's.
        // Giving it a fixed offset means that open times and the times people read always agree.
        $offset = $time->setTimezone(new DateTimeZone($zone))->format('P');
        $formatter = $this->formatters["$locale|$offset|$style"] ??= new IntlDateFormatter(
            $locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            'GMT' . $offset,
            null,
            $this->formats[$locale][$style],
        );

        return self::plainSpaces((string) $formatter->format($time));
    }

    /** A calendar date without a time zone, such as a date of birth. */
    public function date(string $date, string $locale, string $style = 'plain_date'): string
    {
        return $this->when(new DateTimeImmutable($date . ' 12:00', new DateTimeZone('UTC')), $style, $locale, 'UTC');
    }

    public function money(int $cents, string $locale): string
    {
        return self::plainSpaces((string) (new NumberFormatter($locale, NumberFormatter::CURRENCY))->formatCurrency($cents / 100, $this->currency));
    }

    public function percent(?float $ratio, string $locale): string
    {
        if ($ratio === null) {
            return '–';
        }
        $formatter = new NumberFormatter($locale, NumberFormatter::PERCENT);
        $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 1);

        return self::plainSpaces((string) $formatter->format($ratio));
    }

    public static function phone(?string $stored): string
    {
        return $stored !== null && preg_match('/^\+1(\d{3})(\d{3})(\d{4})$/', $stored, $found) === 1
            ? "{$found[1]}-{$found[2]}-{$found[3]}"
            : (string) $stored;
    }

    /** Narrow no-break spaces are missing from some fonts and SMS alphabets. */
    private static function plainSpaces(string $text): string
    {
        return str_replace(["\u{202f}", "\u{a0}"], ' ', $text);
    }
}
