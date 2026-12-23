<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;

interface Middleware
{
    /**
     * @param Route|null $route null when the address does not exist
     * @param callable(Request): Response $next
     */
    public function handle(Request $request, ?Route $route, callable $next): Response;
}
