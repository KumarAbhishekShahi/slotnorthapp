<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Headers;
use Stripe\Exception\ApiErrorException;

/** Page C15. Card details are typed on Stripe's pages only. */
final class PlanController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'plan');
        $plan = $this->app->subscriptions()->find($actor->clinicId);
        $quotes = [];
        foreach ($this->app->plans()['plans'] as $name => $details) {
            $quotes[$name] = $this->app->billing()->quote($actor->clinic, $name) + ['practitioners' => $details['practitioners'], 'texts' => $details['sms_segments']];
        }
        $trial = $plan['trial_ends_at'] ?? null;
        $left = $trial === null ? 0 : (int) max(0, ceil((strtotime($trial . ' UTC') - $this->app->clock()->timestamp()) / 86400));
        $response = $this->page($request, 'app/plan', [
            'plan' => $plan === null ? null : array_diff_key($plan, ['stripe_customer_id' => 1, 'stripe_subscription_id' => 1]),
            'paying' => $this->isPaying($plan),
            'left' => $left,
            'quotes' => $quotes,
            'used' => $this->app->reminders()->used($actor->clinicId),
            'limits' => array_intersect_key($this->app->billing()->limits($actor->clinicId), ['practitioners' => 1, 'sms_segments' => 1]),
            'active' => count($this->app->practitioners()->all($actor->clinicId)),
            'proof' => $this->app->billing()->proof($actor->clinicId),
            'grace' => ($plan['past_due_at'] ?? null) === null ? null : $this->app->billing()->graceEnds($plan['past_due_at']),
            'waiting' => $request->queryText('paid') === '1' && !$this->isPaying($plan),
            'demo' => $this->app->payments()->isSimulated(),
        ]);
        $response->headers['Content-Security-Policy'] = Headers::withForms('https://checkout.stripe.com https://billing.stripe.com');

        return $response;
    }

    /** Starts paying, or changes between the two plans. */
    public function checkout(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'plan');
        if ($this->app->payments()->isSimulated()) {
            return $this->done('/app/plan', 'plan.demo_off', kind: 'info');
        }
        $in = new Input($request);
        $wanted = $in->choice('plan', array_keys($this->app->plans()['plans']));
        if (!$in->ok()) {
            return $this->done('/app/plan', 'visit.not_allowed', kind: 'error');
        }
        $limit = $this->app->plans()['plans'][$wanted]['practitioners'];
        $active = count($this->app->practitioners()->all($actor->clinicId));
        if ($active > $limit) {
            return $this->done('/app/plan', 'plan.too_many', ['active' => $active, 'limit' => $limit], 'error');
        }
        $price = $this->app->plans()['plans'][$wanted]['stripe_price_id'];
        if ($price === null) {
            return $this->done('/app/plan', 'plan.no_price', kind: 'error');
        }
        $plan = $this->app->subscriptions()->find($actor->clinicId);
        try {
            if ($this->isPaying($plan)) {
                if ($plan['plan'] !== $wanted) {
                    $this->app->payments()->changePlan($plan['stripe_subscription_id'], $price, $wanted);
                }

                return $this->done('/app/plan', 'plan.changing');
            }

            return Response::redirect($this->app->payments()->checkout($this->order($request, $actor, $plan, $wanted, $price), $this->url('/app/plan?paid=1'), $this->url('/app/plan')));
        } catch (ApiErrorException $error) {
            $this->app->logger()->error($error, \SlotNorth\Core\Ids::reference(), 'checkout');

            return $this->done('/app/plan', 'plan.failed', kind: 'error');
        }
    }

    public function portal(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'plan');
        $plan = $this->app->subscriptions()->find($actor->clinicId);
        if ($this->app->payments()->isSimulated() || ($plan['stripe_customer_id'] ?? null) === null) {
            return $this->done('/app/plan', 'plan.demo_off', kind: 'info');
        }
        try {
            return Response::redirect($this->app->payments()->portal($plan['stripe_customer_id'], $this->url('/app/plan'), $request->attributes['locale']));
        } catch (ApiErrorException $error) {
            $this->app->logger()->error($error, \SlotNorth\Core\Ids::reference(), 'billing portal');

            return $this->done('/app/plan', 'plan.portal_failed', kind: 'error');
        }
    }

    /** @return array<string, mixed> */
    private function order(Request $request, Actor $actor, ?array $plan, string $wanted, string $price): array
    {
        $quote = $this->app->billing()->quote($actor->clinic, $wanted);

        return [
            'plan' => $wanted, 'price_id' => $price, 'clinic_id' => $actor->clinicId, 'email' => $this->app->users()->find($actor->userId)['email'], 'customer_id' => $plan['stripe_customer_id'] ?? null,
            'tax_label' => $quote['label'], 'tax_rate' => $quote['rate'], 'province' => $actor->clinic['province'], 'locale' => $request->attributes['locale'],
        ];
    }

    private function isPaying(?array $plan): bool
    {
        return $plan !== null && in_array($plan['status'], ['active', 'past_due'], true) && $plan['stripe_subscription_id'] !== null;
    }

    private function url(string $path): string
    {
        return $this->app->config->string('app.url') . $path;
    }
}
