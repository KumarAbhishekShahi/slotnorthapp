<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Payments;

interface PaymentGateway
{
    /**
     * Opens a payment page.
     *
     * @param array{plan: string, price_id: string, clinic_id: int, email: string, customer_id: string|null, tax_label: string, tax_rate: float, province: string, locale: string} $order
     * @return string its address
     */
    public function checkout(array $order, string $successUrl, string $cancelUrl): string;

    /** Where the customer changes a card or cancels. @return string its address */
    public function portal(string $customerId, string $returnUrl, string $locale): string;

    public function changePlan(string $subscriptionId, string $priceId, string $plan): void;

    /** The subscription as it is now, because webhooks can arrive late or out of order. @return array<string, mixed>|null */
    public function subscription(string $subscriptionId): ?array;

    /**
     * Checks the signature before anything in the message is read.
     *
     * @return array<string, mixed>|null the event, or null when the signature is wrong
     */
    public function event(string $payload, string $signature): ?array;

    public function isSimulated(): bool;
}
