<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class SubscriptionRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId): ?array
    {
        return $this->db->row('SELECT * FROM subscriptions WHERE clinic_id = :clinic', ['clinic' => $clinicId]);
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): void
    {
        $this->db->insert('subscriptions', ['clinic_id' => $clinicId] + $values);
    }

    /** @param array<string, mixed> $values */
    public function update(int $clinicId, array $values, string $now): void
    {
        $this->db->update('subscriptions', $values + ['updated_at' => $now], 'clinic_id = :clinic', ['clinic' => $clinicId]);
    }

    /** Used by Stripe webhooks, which know the customer but not the clinic. @return array<string, mixed>|null */
    public function findByCustomer(string $customerId): ?array
    {
        return $this->db->row('SELECT * FROM subscriptions WHERE stripe_customer_id = :customer', ['customer' => $customerId]);
    }

    /** For the daily job, which covers every clinic. @return list<array<string, mixed>> */
    public function allOpen(): array
    {
        return $this->db->all("SELECT s.*, c.status AS clinic_status, c.is_demo FROM subscriptions s JOIN clinics c ON c.id = s.clinic_id WHERE c.status <> 'closed' ORDER BY s.clinic_id");
    }
}
