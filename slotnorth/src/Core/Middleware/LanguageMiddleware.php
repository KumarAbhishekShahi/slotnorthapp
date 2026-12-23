<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\Lang;
use SlotNorth\Core\LocalePath;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;

/**
 * Order: address, saved choice, browser, clinic default.
 *
 * A public page has one address for each language, so its address always decides. Pages with a single
 * address use the saved choice and then the browser. ClinicMiddleware fills in the clinic default.
 */
final class LanguageMiddleware implements Middleware
{
    public function handle(Request $request, ?Route $route, callable $next): Response
    {
        [$french] = LocalePath::split($request->path);
        $saved = $request->cookie(Lang::COOKIE);
        $asked = $request->query['lang'] ?? null;
        $locale = match (true) {
            $french => Lang::FR,
            $route !== null && $route->localized => Lang::EN,
            // Links in emails name the language of the email, because their address is the same in both.
            in_array($asked, Lang::ALL, true) => $asked,
            in_array($saved, Lang::ALL, true) => $saved,
            default => Lang::fromBrowser($request->header('accept-language')),
        };
        $request->attributes['locale'] = $locale ?? Lang::EN;
        $request->attributes['locale_is_fallback'] = $locale === null;

        $response = $next($request);
        // Someone reading in French who opens a page with a single address keeps reading in French.
        if ($french && $saved === '' && $request->method === 'GET') {
            $response->cookie(Lang::COOKIE, Lang::FR, 0);
        }

        return $response;
    }
}
