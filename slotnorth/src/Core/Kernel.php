<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use SlotNorth\Security\CsrfException;
use SlotNorth\Security\Headers;
use Throwable;

/** Front controller flow: route, then language, session, CSRF, clinic, role, then the controller. */
final class Kernel
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $route = $this->match($request);
        try {
            try {
                $response = $this->run($request, $route);
            } catch (CsrfException $refused) {
                $response = $this->showFormAgain($request, $refused);
            } catch (HttpException $refused) {
                $response = $this->app->errorPage($request, $refused->status, $refused->key);
            }
            $this->app->session()->close();
        } catch (Throwable $error) {
            $reference = Ids::reference();
            $this->app->logger()->error($error, $reference, $route === null ? 'no route' : $route->method . ' ' . $route->pattern);
            $response = $this->app->serverErrorPage($request, $reference);
        }
        Headers::apply($response, $route);

        return $response;
    }

    private function match(Request $request): ?Route
    {
        [$french, $path] = LocalePath::split($request->path);
        $route = $this->app->router()->match($request->method, $path);

        return $route !== null && $french && !$route->localized ? null : $route;
    }

    private function run(Request $request, ?Route $route): Response
    {
        $next = function (Request $request) use ($route): Response {
            if ($route === null) {
                throw HttpException::notFound();
            }
            [$class, $method] = $route->handler;

            return (new $class($this->app))->$method($request, $route->params);
        };
        foreach (array_reverse($this->app->middleware()) as $middleware) {
            $next = static fn (Request $request): Response => $middleware->handle($request, $route, $next);
        }

        return $next($request);
    }

    /** "The page reloads with the values kept." The answer is still 403, because nothing was accepted. */
    private function showFormAgain(Request $request, CsrfException $refused): Response
    {
        if ($refused->expired) {
            $return = LocalePath::safeReturn($request->input('return'));
            foreach ([$request->target(), $request->input('return') === '' ? null : $return] as $target) {
                if ($target === null) {
                    continue;
                }
                $page = $request->asGet($target);
                $route = $this->match($page);
                if ($route === null) {
                    continue;
                }
                $this->app->session()->keepInput($page->path, $request->post);
                $this->app->session()->setNotice($refused->key);
                try {
                    $response = $this->run($page, $route);
                } catch (HttpException) {
                    continue;
                }
                if ($response->status === 200) {
                    $response->status = 403;

                    return $response;
                }
                if (in_array($response->status, [409, 410, 423], true)) {
                    $response->status = 403; // The page itself explains why the form can no longer be sent.

                    return $response;
                }
                if (($response->headers['Location'] ?? '') === '/login') {
                    return $response; // The person was signed out in the meantime.
                }
            }
        }

        return $this->app->errorPage($request, 403, $refused->key);
    }
}
