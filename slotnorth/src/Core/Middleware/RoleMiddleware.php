<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\App;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;

/** A page the role may not use looks exactly like a page that does not exist. */
final class RoleMiddleware implements Middleware
{
    private const OFF_IN_DEMO = ['/app/team', '/app/team/{id}', '/app/settings', '/app/setup', '/app/close-account', '/app/profile'];

    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request, ?Route $route, callable $next): Response
    {
        if ($route !== null && $route->roles !== [] && !in_array($request->attributes['role'] ?? null, $route->roles, true)) {
            throw HttpException::notFound();
        }

        // Visitors share one demo clinic. Nobody may lock the others out, or put a picture or name on its public page.
        if ($route !== null && $route->method === 'POST' && $this->app->config->isDemo() && ($request->attributes['actor']->clinic['is_demo'] ?? 0) === 1 && in_array($route->pattern, self::OFF_IN_DEMO, true)) {
            $this->app->session()->setNotice('demo.blocked', 'info');

            return Response::redirect($route->pattern === '/app/close-account' ? '/app/privacy' : (str_starts_with($route->pattern, '/app/team') ? '/app/team' : $route->pattern));
        }

        return $next($request);
    }
}
