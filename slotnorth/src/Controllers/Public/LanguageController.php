<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Core\App;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Lang;
use SlotNorth\Core\LocalePath;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

final class LanguageController
{
    private const REMEMBER_SECONDS = 31536000;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Remembers the choice and shows the same page in the other language, with typed values kept.
     *
     * @param array<string, string> $params
     */
    public function change(Request $request, array $params): Response
    {
        $locale = $request->input('locale');
        if (!in_array($locale, Lang::ALL, true)) {
            throw HttpException::notFound();
        }
        $parts = explode('?', LocalePath::safeReturn($request->input('return')), 2);
        [, $path] = LocalePath::split(rawurldecode($parts[0]));
        $route = $this->app->router()->match('GET', $path);
        if ($route !== null && $route->localized) {
            $path = LocalePath::build($path, $locale);
        }
        $this->app->session()->keepInput($path, $request->post);

        if (isset($parts[1])) {
            parse_str($parts[1], $query);
            unset($query['lang']);
            $parts[1] = http_build_query($query);
        }
        $encoded = implode('/', array_map('rawurlencode', explode('/', $path)));
        $response = Response::redirect(($parts[1] ?? '') !== '' ? $encoded . '?' . $parts[1] : $encoded);
        $response->cookie(Lang::COOKIE, $locale, $this->app->clock()->timestamp() + self::REMEMBER_SECONDS);

        return $response;
    }
}
