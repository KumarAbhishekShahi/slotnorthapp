<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\Response;
use SlotNorth\Core\Route;

/** Section 9 headers, added to every response, error pages included. */
final class Headers
{
    private const CSP = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; manifest-src 'self'; worker-src 'self'; connect-src 'self'; "
        . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'";

    /** The same policy, with other sites that a form on the page may lead to. */
    public static function withForms(string $sites): string
    {
        return str_replace("form-action 'self'", "form-action 'self' " . $sites, self::CSP);
    }

    public static function apply(Response $response, ?Route $route): void
    {
        $response->headers += [
            'Content-Security-Policy' => self::CSP,
            'Strict-Transport-Security' => 'max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), geolocation=(), microphone=(), payment=()',
            // Every page carries a form token, so no page may be kept in a shared cache.
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => $route === null || $route->linkPage ? 'no-referrer' : 'same-origin',
        ];
        if ($route === null || !$route->index || $response->status !== 200) {
            $response->headers['X-Robots-Tag'] = 'noindex, nofollow';
        }
    }
}
