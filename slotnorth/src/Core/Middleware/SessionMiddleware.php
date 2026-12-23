<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;
use SlotNorth\Security\Session;

final class SessionMiddleware implements Middleware
{
    public function __construct(private readonly Session $session)
    {
    }

    public function handle(Request $request, ?Route $route, callable $next): Response
    {
        // Webhooks come from servers, which have no session.
        if ($route === null || $route->csrf) {
            $this->session->start();
        }

        return $next($request);
    }
}
