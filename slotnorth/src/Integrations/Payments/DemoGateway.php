<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Payments;

/** Payment is off in demo mode. Every address leads back to the plan page. */
final class DemoGateway implements PaymentGateway
{
    public function __construct(private readonly string $url)
    {
    }

    public function checkout(array $order, string $successUrl, string $cancelUrl): string
    {
        return $this->url . '/app/plan';
    }

    public function portal(string $customerId, string $returnUrl, string $locale): string
    {
        return $this->url . '/app/plan';
    }

    public function changePlan(string $subscriptionId, string $priceId, string $plan): void
    {
    }

    public function subscription(string $subscriptionId): ?array
    {
        return null;
    }

    public function event(string $payload, string $signature): ?array
    {
        return null;
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
