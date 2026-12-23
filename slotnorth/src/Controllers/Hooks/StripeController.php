<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Hooks;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use Throwable;

final class StripeController extends Controller
{
    public function event(Request $request, array $params): Response
    {
        $event = $this->app->payments()->event($request->raw, $request->header('stripe-signature'));
        if ($event === null) {
            return new Response(400);
        }
        try {
            $this->app->billing()->handle($event);
        } catch (Throwable $error) {
            $this->app->logger()->error($error, Ids::reference(), 'stripe event');
            $this->app->db()->run("UPDATE stripe_events SET status = 'failed' WHERE event_id = :id AND status <> 'done'", ['id' => $event['id']]);

            return new Response(500); // Stripe tries again later.
        }

        return new Response(200, 'ok');
    }
}
