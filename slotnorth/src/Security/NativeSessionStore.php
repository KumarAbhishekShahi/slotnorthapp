<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use RuntimeException;

/** PHP's own file sessions, kept in private storage under a __Host- cookie. */
final class NativeSessionStore implements SessionStore
{
    public const COOKIE = '__Host-slotnorth';

    public function __construct(private readonly string $directory)
    {
    }

    public function open(): array
    {
        $started = session_start([
            'save_handler' => 'files',
            'save_path' => $this->directory,
            'name' => self::COOKIE,
            'use_strict_mode' => '1',
            'use_cookies' => '1',
            'use_only_cookies' => '1',
            'cookie_lifetime' => '0',
            'cookie_path' => '/',
            'cookie_domain' => '',
            'cookie_secure' => '1',
            'cookie_httponly' => '1',
            'cookie_samesite' => 'Lax',
            'cache_limiter' => '',
            'gc_maxlifetime' => (string) Session::ABSOLUTE_SECONDS,
            'gc_probability' => '1',
            'gc_divisor' => '100',
        ]);
        if (!$started) {
            throw new RuntimeException('Session could not start.');
        }

        return $_SESSION;
    }

    public function close(array $data): void
    {
        $_SESSION = $data;
        session_write_close();
    }

    public function regenerate(): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Session ID could not change.');
        }
    }
}
