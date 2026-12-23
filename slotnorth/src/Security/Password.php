<?php

declare(strict_types=1);

namespace SlotNorth\Security;

final class Password
{
    public static function hash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function verify(#[\SensitiveParameter] string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, self::algorithm());
    }

    /** For an account whose owner has not chosen a password yet. Nobody knows the password. */
    public static function unusable(): string
    {
        return self::hash(bin2hex(random_bytes(32)));
    }

    private static function algorithm(): string
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    }
}
