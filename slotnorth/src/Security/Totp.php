<?php

declare(strict_types=1);

namespace SlotNorth\Security;

/** Time-based codes (RFC 6238): SHA-1, 6 digits, 30 seconds, as authenticator apps expect. */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const STEP = 30;

    /** 160 random bits as 32 characters. */
    public static function secret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }

        return $secret;
    }

    public static function code(string $secret, int $time): string
    {
        return self::at($secret, intdiv($time, self::STEP));
    }

    /** Accepts a clock that is up to 30 seconds out. Returns the matching step, or null. */
    public static function verify(string $secret, string $code, int $time): ?int
    {
        $now = intdiv($time, self::STEP);
        $match = null;
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if (hash_equals(self::at($secret, $step), $code)) {
                $match ??= $step;
            }
        }

        return $match;
    }

    public static function uri(string $secret, string $account, string $issuer): string
    {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }

    private static function at(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $character) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $character)), 5, '0', STR_PAD_LEFT);
        }
        $key = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $key .= chr((int) bindec($byte));
            }
        }
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
