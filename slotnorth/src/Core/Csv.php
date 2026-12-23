<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** CSV that opens in Excel with accents intact, and in which no cell can act as a formula. */
final class Csv
{
    public const BOM = "\u{feff}";

    /** @param list<string|int|float|null> $row */
    public static function line(array $row): string
    {
        return implode(',', array_map(static function (string|int|float|null $value): string {
            $text = (string) $value;
            if (is_string($value) && $text !== '' && strpbrk($text[0], "=+-@\t\r") !== false) {
                $text = "'" . $text;
            }

            return preg_match('/[",\r\n]/', $text) === 1 ? '"' . str_replace('"', '""', $text) . '"' : $text;
        }, $row)) . "\r\n";
    }

    /** @param list<list<string|int|float|null>> $rows */
    public static function response(array $rows, string $name): Response
    {
        $response = new Response(200, self::BOM . implode('', array_map(self::line(...), $rows)));
        $response->headers['Content-Type'] = 'text/csv; charset=utf-8';
        $response->headers['Content-Disposition'] = 'attachment; filename="' . $name . '"';

        return $response;
    }
}
