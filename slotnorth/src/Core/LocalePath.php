<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** French public pages use the same addresses under /fr. */
final class LocalePath
{
    /** @return array{0: bool, 1: string} whether the address is French, and the address without /fr */
    public static function split(string $path): array
    {
        if ($path === '/fr' || $path === '/fr/') {
            return [true, '/'];
        }

        return str_starts_with($path, '/fr/') ? [true, substr($path, 3)] : [false, $path];
    }

    public static function build(string $path, string $locale): string
    {
        if ($locale !== Lang::FR) {
            return $path;
        }

        return $path === '/' ? '/fr' : '/fr' . $path;
    }

    /** Accepts only an address on this site, so the language switch cannot send people elsewhere. */
    public static function safeReturn(string $target): string
    {
        $ok = strlen($target) <= 2000
            && preg_match('~^/(?![/\\\\])[^\x00-\x20\x7f\\\\]*$~D', $target) === 1
            && !str_contains($target, '//');

        return $ok ? $target : '/';
    }
}
