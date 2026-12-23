<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;
use SlotNorth\Security\Csrf;
use SlotNorth\Security\CsrfException;
use SlotNorth\Security\Session;

final class CsrfMiddleware implements Middleware
{
    public function __construct(private readonly Csrf $csrf, private readonly Session $session)
    {
    }

    public function handle(Request $request, ?Route $route, callable $next): Response
    {
        if ($route !== null && $route->csrf && !in_array($request->method, ['GET', 'HEAD'], true)) {
            if (!$this->csrf->sameOrigin($request)) {
                throw new CsrfException(expired: false);
            }
            if (!$this->csrf->validToken($request, $this->session)) {
                throw new CsrfException(expired: true);
            }
        }

        return $next($request);
    }
}
