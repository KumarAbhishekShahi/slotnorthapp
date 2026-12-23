<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;

/**
 * Practice billing for visits, simulated: no bank, card network or insurer is ever contacted,
 * and no card number is asked for. Test cards are buttons.
 */
final class Money
{
    public const CARDS = ['approved_card', 'declined_card'];
    public const INSURERS = ['northern', 'lakeside', 'cedar'];

    public function __construct(private readonly App $app)
    {
    }

    /** One invoice for each visit. @return int its number */
    public function invoiceFor(array $clinic, array $appointment, ?string $issued = null): int
    {
        return $this->app->db()->transaction(function () use ($clinic, $appointment, $issued): int {
            $known = $this->app->invoices()->ofVisit($clinic['id'], $appointment['id']);
            if ($known !== null) {
                return $known;
            }
            $service = $this->app->services()->find($clinic['id'], $appointment['service_id']);
            $price = (int) $service['price_cents'];
            $rate = $this->app->country()['provinces'][$clinic['province']]['rate'];
            $tax = $service['tax_note'] === 'plus_tax' ? (int) round($price * $rate / 100) : 0;

            return $this->app->invoices()->create($clinic['id'], [
                'patient_id' => $appointment['patient_id'], 'appointment_id' => $appointment['id'], 'subtotal_cents' => $price, 'tax_cents' => $tax, 'total_cents' => $price + $tax,
                'issued_at' => $issued ?? $this->app->clock()->sql(),
            ]);
        });
    }

    public function due(array $invoice): int
    {
        return $invoice['status'] === 'open' ? $invoice['total_cents'] - $invoice['covered_cents'] : 0;
    }

    /** @return bool approved */
    public function pay(int $clinicId, int $invoiceId, string $card): bool
    {
        return $this->app->db()->transaction(function () use ($clinicId, $invoiceId, $card): bool {
            $invoice = $this->app->invoices()->lock($clinicId, $invoiceId);
            if ($invoice === null || $invoice['status'] !== 'open') {
                return $invoice !== null && $invoice['status'] === 'paid'; // Pressed twice: charged once.
            }
            $now = $this->app->clock()->sql();
            $approved = $card === 'approved_card';
            $this->app->invoices()->addPayment($invoiceId, $this->due($invoice), $card, $approved ? 'approved' : 'declined', $now);
            if ($approved) {
                $this->app->invoices()->setStatus($clinicId, $invoiceId, 'paid', $now, $invoice['covered_cents']);
            }

            return $approved;
        });
    }

    public function refund(int $clinicId, int $invoiceId): bool
    {
        return $this->app->db()->transaction(function () use ($clinicId, $invoiceId): bool {
            $invoice = $this->app->invoices()->lock($clinicId, $invoiceId);
            if ($invoice === null || $invoice['status'] !== 'paid') {
                return false;
            }
            $this->app->invoices()->addPayment($invoiceId, $invoice['total_cents'] - $invoice['covered_cents'], 'approved_card', 'refunded', $this->app->clock()->sql());
            $this->app->invoices()->setStatus($clinicId, $invoiceId, 'refunded', $invoice['paid_at'], $invoice['covered_cents']);

            return true;
        });
    }

    /** Sent to a made-up insurer, which answers at once: most of it, part of it or nothing, in turn. */
    public function claim(int $clinicId, int $invoiceId, string $insurer): ?string
    {
        return $this->app->db()->transaction(function () use ($clinicId, $invoiceId, $insurer): ?string {
            $invoice = $this->app->invoices()->lock($clinicId, $invoiceId);
            if ($invoice === null || $invoice['status'] !== 'open' || $this->app->invoices()->find($clinicId, $invoiceId)['claim_status'] !== null) {
                return null;
            }
            $now = $this->app->clock()->sql();
            [$status, $share] = ['northern' => ['approved', 80], 'lakeside' => ['partly', 40], 'cedar' => ['refused', 0]][$insurer];
            $covered = intdiv($invoice['total_cents'] * $share, 100);
            $this->app->invoices()->sendClaim($invoiceId, $insurer, $now);
            $this->app->invoices()->decideClaim($invoiceId, $status, $covered, $now);
            if ($covered > 0) {
                $this->app->invoices()->addPayment($invoiceId, $covered, 'insurer', 'approved', $now);
                $this->app->invoices()->setStatus($clinicId, $invoiceId, 'open', null, $covered);
            }

            return $status;
        });
    }
}
