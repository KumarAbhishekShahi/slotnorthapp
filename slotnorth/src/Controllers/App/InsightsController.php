<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Charts for owners and managers. Demo mode only. */
final class InsightsController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'insights');

        return $this->page($request, 'app/insights', $this->app->insights()->data($actor->clinic));
    }
}
