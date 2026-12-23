<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/** Plans and what they allow. A plan changes only from a verified Stripe webhook, never from a page. */
final class Billing
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return array{practitioners: int, sms_segments: int} what the clinic's plan includes */
    public function limits(int $clinicId): array
    {
        $plans = $this->app->plans();
        $plan = $this->app->subscriptions()->find($clinicId)['plan'] ?? 'trial';

        return $plans['plans'][$plan] ?? $plans['trial'];
    }

    /** @return array{price: int, tax: int, total: int, label: string, rate: float} in cents */
    public function quote(array $clinic, string $plan): array
    {
        $price = $this->app->plans()['plans'][$plan]['price_cents'];
        $tax = $this->app->country()['provinces'][$clinic['province']];
        $amount = (int) round($price * $tax['rate'] / 100);

        return ['price' => $price, 'tax' => $amount, 'total' => $price + $amount, 'label' => $tax['tax'], 'rate' => $tax['rate']];
    }

    /** The day read-only starts for an unpaid plan. */
    public function graceEnds(string $pastDueAt): string
    {
        return (new DateTimeImmutable($pastDueAt))->modify('+' . $this->app->plans()['grace_days'] . ' days')->format(Clock::SQL);
    }

    /**
     * Handles one event once, however often Stripe sends it.
     *
     * @param array<string, mixed> $event already verified
     */
    public function handle(array $event): void
    {
        $now = $this->app->clock()->sql();
        $db = $this->app->db();
        $db->run("INSERT INTO stripe_events (event_id, type, received_at) VALUES (:id, :type, :now) ON DUPLICATE KEY UPDATE event_id = event_id", ['id' => $event['id'], 'type' => substr($event['type'], 0, 80), 'now' => $now]);
        // Asked before the transaction, so that no lock is held while waiting for Stripe.
        $object = $event['data']['object'] ?? [];
        $subscriptionId = str_starts_with($event['type'], 'customer.subscription.') ? ($object['id'] ?? null) : $this->subscriptionOf($object);
        $subscription = is_string($subscriptionId) ? ($this->app->payments()->subscription($subscriptionId) ?? (str_starts_with($event['type'], 'customer.subscription.') ? $object : null)) : null;
        $db->transaction(function () use ($db, $event, $object, $subscription, $now): void {
            $row = $db->row('SELECT status FROM stripe_events WHERE event_id = :id FOR UPDATE', ['id' => $event['id']]);
            if ($row['status'] === 'done') {
                return;
            }
            if ($subscription !== null) {
                $this->apply($subscription, $event['type'], $now);
            }
            $db->run("UPDATE stripe_events SET status = 'done', processed_at = :now WHERE event_id = :id", ['now' => $now, 'id' => $event['id']]);
        });
    }

    /** @param array<string, mixed> $subscription as Stripe describes it */
    private function apply(array $subscription, string $eventType, string $now): void
    {
        $clinicId = (int) ($subscription['metadata']['clinic_id'] ?? 0);
        $current = $this->app->subscriptions()->find($clinicId) ?? $this->app->subscriptions()->findByCustomer((string) ($subscription['customer'] ?? ''));
        if ($current === null) {
            return;
        }
        $clinicId = $current['clinic_id'];
        // A late message about an old subscription must not end a newer one.
        if ($current['stripe_subscription_id'] !== null && $current['stripe_subscription_id'] !== $subscription['id'] && $current['status'] !== 'cancelled' && $subscription['status'] === 'canceled') {
            return;
        }
        $item = $subscription['items']['data'][0] ?? [];
        $plan = $this->planOf($item['price']['id'] ?? '', $subscription['metadata']['plan'] ?? '');
        $status = match ($subscription['status']) {
            'active', 'trialing' => 'active',
            'past_due', 'unpaid' => 'past_due',
            'canceled', 'incomplete_expired' => 'cancelled',
            default => null,
        };
        if ($plan === null || $status === null) {
            return;
        }
        $end = $item['current_period_end'] ?? $subscription['current_period_end'] ?? null;
        $end = is_int($end) ? gmdate(Clock::SQL, $end) : $current['current_period_end'];
        $stops = ($subscription['cancel_at_period_end'] ?? false) || ($subscription['cancel_at'] ?? null) !== null ? 1 : 0;
        $values = [
            'plan' => $plan, 'status' => $status, 'current_period_end' => $end, 'cancel_at_period_end' => $stops,
            'stripe_customer_id' => $subscription['customer'], 'stripe_subscription_id' => $subscription['id'],
            'past_due_at' => $status === 'past_due' ? ($current['past_due_at'] ?? $now) : null,
        ];
        $changed = array_keys(array_filter($values, static fn ($value, $name) => $value !== $current[$name], ARRAY_FILTER_USE_BOTH));
        if ($changed === []) {
            return;
        }
        $this->app->subscriptions()->update($clinicId, $values, $now);
        $this->app->audit()->write('system', 'plan.changed', $clinicId, null, 'clinic', $clinicId, $changed);
        if ($status === 'active') {
            $this->open($clinicId);
        }
        if ($status === 'past_due' && $current['status'] !== 'past_due') {
            $this->tellOwners($clinicId, 'payment_failed', 'payment_failed:' . $values['past_due_at'], ['date_utc' => $this->graceEnds($values['past_due_at']), 'link' => '/app/plan']);
        }
        if (($stops === 1 && $current['cancel_at_period_end'] === 0) || ($status === 'cancelled' && $current['status'] !== 'cancelled' && $current['cancel_at_period_end'] === 0)) {
            $until = $status === 'cancelled' ? $now : ($end ?? $now);
            $this->tellOwners($clinicId, 'plan_cancelled', 'plan_cancelled:' . $subscription['id'] . ':' . $until, ['date_utc' => $until]);
        }
        if ($status === 'cancelled') {
            $this->pause($clinicId);
        }
    }

    /**
     * The daily check: trial emails, end of trial, end of grace, end of a cancelled plan.
     *
     * @return int clinics changed or told
     */
    public function dailyCheck(): int
    {
        $now = $this->app->clock()->now();
        $sql = $now->format(Clock::SQL);
        $count = 0;
        foreach ($this->app->subscriptions()->allOpen() as $row) {
            if ($row['is_demo'] === 1) {
                continue;
            }
            $id = $row['clinic_id'];
            if ($row['status'] === 'trialing' && $row['trial_ends_at'] !== null) {
                $left = (Availability::unix($row['trial_ends_at']) - $now->getTimestamp()) / 86400;
                foreach ([1, 7] as $days) {
                    if ($left > 0 && $left <= $days) {
                        $proof = $this->proof($id);
                        $count += $this->tellOwners($id, 'trial_ending', "trial_ending:{$days}:{$row['trial_ends_at']}", ['date_utc' => $row['trial_ends_at'], 'refilled' => $proof['refilled'], 'forms' => $proof['forms'], 'link' => '/app/plan']);
                        break;
                    }
                }
                $count += $left <= 0 ? $this->pause($id) : 0;
            } elseif ($row['status'] === 'past_due' && $row['past_due_at'] !== null && $this->graceEnds($row['past_due_at']) <= $sql) {
                $count += $this->pause($id);
            } elseif ($row['status'] === 'cancelled' && ($row['current_period_end'] === null || $row['current_period_end'] <= $sql)) {
                $count += $this->pause($id);
            }
        }

        return $count;
    }

    /** What the product did for a clinic, shown when the trial ends. @return array{refilled: int, forms: int} */
    public function proof(int $clinicId): array
    {
        return [
            'refilled' => (int) $this->app->db()->value("SELECT COUNT(*) FROM waitlist_offers WHERE clinic_id = :clinic AND status = 'accepted'", ['clinic' => $clinicId]),
            'forms' => (int) $this->app->db()->value("SELECT COUNT(*) FROM form_assignments WHERE clinic_id = :clinic AND status IN ('submitted', 'reviewed')", ['clinic' => $clinicId]),
        ];
    }

    private function pause(int $clinicId): int
    {
        return $this->app->db()->run("UPDATE clinics SET status = 'read_only', updated_at = :now WHERE id = :clinic AND status IN ('live', 'setup')", ['now' => $this->app->clock()->sql(), 'clinic' => $clinicId])->rowCount();
    }

    /** Back to where the clinic was: open for booking if it had been published. */
    private function open(int $clinicId): void
    {
        $published = $this->app->db()->value("SELECT id FROM audit_log WHERE clinic_id = :clinic AND action = 'clinic.published' LIMIT 1", ['clinic' => $clinicId]) !== null;
        $this->app->db()->run("UPDATE clinics SET status = :status, updated_at = :now WHERE id = :clinic AND status = 'read_only'", ['status' => $published ? 'live' : 'setup', 'now' => $this->app->clock()->sql(), 'clinic' => $clinicId]);
    }

    private function tellOwners(int $clinicId, string $template, string $key, array $params): int
    {
        $told = 0;
        foreach ($this->app->memberships()->usersWithRoles($clinicId, ['owner']) as $owner) {
            $told += $this->app->notifier()->toUser($owner['user_id'], $template, $owner['locale'], "{$key}:{$clinicId}:{$owner['user_id']}", $params, $clinicId) ? 1 : 0;
        }

        return $told > 0 ? 1 : 0;
    }

    private function planOf(string $priceId, string $named): ?string
    {
        foreach ($this->app->plans()['plans'] as $plan => $details) {
            if ($details['stripe_price_id'] !== null && $details['stripe_price_id'] === $priceId) {
                return $plan;
            }
        }

        return isset($this->app->plans()['plans'][$named]) ? $named : null;
    }

    /** Stripe has moved this field between versions of its API. @param array<string, mixed> $object */
    private function subscriptionOf(array $object): ?string
    {
        $id = $object['subscription'] ?? $object['parent']['subscription_details']['subscription'] ?? null;

        return is_string($id) ? $id : null;
    }
}
