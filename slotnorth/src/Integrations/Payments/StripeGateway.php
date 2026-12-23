<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Payments;

use SlotNorth\Core\Config;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

final class StripeGateway implements PaymentGateway
{
    private readonly StripeClient $stripe;

    public function __construct(private readonly Config $config)
    {
        $this->stripe = new StripeClient(['api_key' => $config->string('stripe.secret_key')]);
    }

    public function checkout(array $order, string $successUrl, string $cancelUrl): string
    {
        $about = ['clinic_id' => (string) $order['clinic_id'], 'plan' => $order['plan']];
        $session = $this->stripe->checkout->sessions->create([
            'mode' => 'subscription',
            'line_items' => [['price' => $order['price_id'], 'quantity' => 1, 'tax_rates' => [$this->taxRate($order['tax_label'], $order['tax_rate'], $order['province'])]]],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'client_reference_id' => $about['clinic_id'],
            'metadata' => $about,
            'subscription_data' => ['metadata' => $about],
            'billing_address_collection' => 'required',
            'locale' => $order['locale'] === 'fr-CA' ? 'fr-CA' : 'en',
        ] + ($order['customer_id'] === null ? ['customer_email' => $order['email']] : ['customer' => $order['customer_id']]));

        return (string) $session->url;
    }

    public function portal(string $customerId, string $returnUrl, string $locale): string
    {
        return $this->stripe->billingPortal->sessions->create(['customer' => $customerId, 'return_url' => $returnUrl, 'locale' => $locale === 'fr-CA' ? 'fr-CA' : 'en'])->url;
    }

    public function changePlan(string $subscriptionId, string $priceId, string $plan): void
    {
        $subscription = $this->stripe->subscriptions->retrieve($subscriptionId);
        $this->stripe->subscriptions->update($subscriptionId, [
            'items' => [['id' => $subscription->items->data[0]->id, 'price' => $priceId]],
            'metadata' => ['plan' => $plan],
            'proration_behavior' => 'create_prorations',
        ]);
    }

    public function subscription(string $subscriptionId): ?array
    {
        try {
            return $this->stripe->subscriptions->retrieve($subscriptionId)->toArray();
        } catch (InvalidRequestException $error) {
            if ($error->getHttpStatus() === 404) {
                return null;
            }
            throw $error; // Any other fault: the webhook answers 500 and Stripe sends it again.
        }
    }

    public function event(string $payload, string $signature): ?array
    {
        try {
            return Webhook::constructEvent($payload, $signature, $this->config->string('stripe.webhook_secret'))->toArray();
        } catch (SignatureVerificationException | UnexpectedValueException) {
            return null;
        }
    }

    public function isSimulated(): bool
    {
        return false;
    }

    /** Stripe keeps tax rates as objects. The right one is found again, or made the first time. */
    private function taxRate(string $label, float $percent, string $province): string
    {
        foreach ($this->stripe->taxRates->all(['active' => true, 'limit' => 100])->autoPagingIterator() as $rate) {
            if ((float) $rate->percentage === $percent && $rate->display_name === $label && $rate->jurisdiction === $province && !$rate->inclusive) {
                return $rate->id;
            }
        }

        return $this->stripe->taxRates->create(['display_name' => $label, 'percentage' => $percent, 'inclusive' => false, 'country' => 'CA', 'jurisdiction' => $province])->id;
    }
}
