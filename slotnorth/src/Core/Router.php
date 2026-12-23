<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Router
{
    /** @param list<Route> $routes */
    public function __construct(public readonly array $routes)
    {
    }

    public function match(string $method, string $path): ?Route
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        foreach ($this->routes as $route) {
            if ($route->method !== $method) {
                continue;
            }
            $quoted = preg_quote($route->pattern, '~');
            $regex = preg_replace('~\\\\\{([a-z_]+)\\\\\}~', '(?<$1>[^/]+?)', $quoted);
            if (preg_match('~^' . $regex . '$~Du', $path, $found) === 1) {
                return $route->withParams(array_filter($found, 'is_string', ARRAY_FILTER_USE_KEY));
            }
        }

        return null;
    }

    /** True when a page exists. Menus use it, so they never link to a page that is not built yet. */
    public function has(string $path): bool
    {
        return $this->match('GET', $path) !== null;
    }
}
