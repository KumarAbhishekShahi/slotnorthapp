<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** The "Simulate" buttons. Demo mode only, and only in the demo clinic. */
final class SimulateController extends Controller
{
    public function run(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'billing');
        if ($actor->clinic['is_demo'] !== 1) {
            return $this->done('/app');
        }
        $this->limit($request, 'simulate', 40, 3600);
        $kind = $request->input('kind');
        if ($kind === 'call') {
            return $this->done('/app/calls/' . $this->app->simulator()->call($actor->clinic), 'sim.call_done');
        }
        if ($kind === 'message') {
            return $this->done('/app/inbox/' . $this->app->simulator()->message($actor->clinic), 'sim.message_done');
        }
        $made = $this->app->simulator()->day($actor->clinic);
        $back = $request->input('from') === 'insights' && $actor->role !== 'reception' ? '/app/insights' : '/app/billing';

        return $made === null ? $this->done($back, 'sim.full', kind: 'info') : $this->done($back, 'sim.day_done', $made);
    }
}
