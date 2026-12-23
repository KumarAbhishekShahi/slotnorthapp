<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Ids
{
    private const ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

    /** 26 characters, 130 random bits. Used for every public_id column. */
    public static function publicId(): string
    {
        return self::random(26);
    }

    /** Short reference shown on error pages and written to the log. */
    public static function reference(): string
    {
        return strtoupper(self::random(8));
    }

    /** One-time token for a link. Only its hash is stored. */
    public static function token(): string
    {
        return self::base64Url(random_bytes(32));
    }

    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function random(int $length): string
    {
        $id = '';
        foreach (str_split(random_bytes($length)) as $byte) {
            $id .= self::ALPHABET[ord($byte) & 31];
        }

        return $id;
    }
}
