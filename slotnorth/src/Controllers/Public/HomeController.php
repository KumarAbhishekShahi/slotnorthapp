<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Core\App;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

final class HomeController
{
    public function __construct(private readonly App $app)
    {
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        return $this->app->page($request, 'pages/home', [
            'title' => $this->app->lang()->get($request->attributes['locale'], 'seo.home.title'),
            'structured' => PagesController::structured(['@type' => 'Organization', 'name' => 'SlotNorth', 'url' => $this->app->config->string('app.url')]),
            'description' => $this->app->lang()->get($request->attributes['locale'], 'seo.home.description'),
        ]);
    }
}
