<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Sms;

/** Counts billable parts. One character outside the GSM alphabet, such as ê or ç, cuts a part from 160 to 70. */
final class Segments
{
    private const GSM = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const DOUBLE = '^{}\\[~]|€';

    public static function count(string $text): int
    {
        $length = 0;
        foreach (mb_str_split($text) as $character) {
            if (mb_strpos(self::GSM, $character) !== false) {
                $length++;
            } elseif (mb_strpos(self::DOUBLE, $character) !== false) {
                $length += 2;
            } else {
                $units = intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);

                return $units <= 70 ? 1 : (int) ceil($units / 67);
            }
        }

        return $length <= 160 ? 1 : (int) ceil($length / 153);
    }
}
