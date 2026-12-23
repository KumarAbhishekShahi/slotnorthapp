<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** People waiting, and the offers made to them. */
final class WaitlistRepository
{
    private const ENTRY = 'SELECT w.*, t.first_name, t.last_name, t.email, t.phone, t.locale, t.sms_opt_in, s.name_en AS service_en, s.name_fr AS service_fr, p.display_name AS practitioner_name
       FROM waitlist_entries w
       JOIN patients t ON t.id = w.patient_id AND t.clinic_id = w.clinic_id
       JOIN services s ON s.id = w.service_id AND s.clinic_id = w.clinic_id
       LEFT JOIN practitioners p ON p.id = w.practitioner_id AND p.clinic_id = w.clinic_id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @param array<string, mixed> $values */
    public function createEntry(int $clinicId, array $values): int
    {
        return $this->db->insert('waitlist_entries', ['clinic_id' => $clinicId] + $values);
    }

    /** @return array<string, mixed>|null */
    public function entry(int $clinicId, int $id): ?array
    {
        return $this->db->row(self::ENTRY . ' WHERE w.clinic_id = :clinic AND w.id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** For signed links. @return array<string, mixed>|null */
    public function entryByPublicId(string $publicId): ?array
    {
        return $this->db->row(self::ENTRY . ' WHERE w.public_id = :id', ['id' => $publicId]);
    }

    /** @return list<array<string, mixed>> oldest first */
    public function active(int $clinicId, ?int $serviceId = null): array
    {
        return $this->db->all(
            self::ENTRY . " WHERE w.clinic_id = :clinic AND w.status = 'active'" . ($serviceId === null ? '' : ' AND w.service_id = :service') . ' ORDER BY w.created_at, w.id',
            ['clinic' => $clinicId] + ($serviceId === null ? [] : ['service' => $serviceId]),
        );
    }

    /** @param array<string, mixed> $values */
    public function updateEntry(int $clinicId, int $id, array $values, string $now): void
    {
        $this->db->update('waitlist_entries', $values + ['updated_at' => $now], 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function expireEntries(string $today, string $now): void
    {
        $this->db->run("UPDATE waitlist_entries SET status = 'expired', updated_at = :now WHERE status = 'active' AND date_to < :today", ['now' => $now, 'today' => $today]);
    }

    /** @param array<string, mixed> $values */
    public function createOffer(int $clinicId, array $values): int
    {
        return $this->db->insert('waitlist_offers', ['clinic_id' => $clinicId] + $values);
    }

    /** @return array<string, mixed>|null */
    public function offer(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM waitlist_offers WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** For signed links. @return array<string, mixed>|null */
    public function offerByPublicId(string $publicId): ?array
    {
        return $this->db->row('SELECT * FROM waitlist_offers WHERE public_id = :id', ['id' => $publicId]);
    }

    /** @param array<string, mixed> $values */
    public function updateOffer(int $clinicId, int $id, array $values): void
    {
        $this->db->update('waitlist_offers', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** Times held by an offer. @return list<array<string, mixed>> */
    public function openOffers(int $clinicId, string $from, string $to, string $now): array
    {
        return $this->db->all(
            "SELECT * FROM waitlist_offers WHERE clinic_id = :clinic AND status = 'open' AND expires_at > :now AND starts_at < :to AND blocks_until > :from ORDER BY starts_at",
            ['clinic' => $clinicId, 'now' => $now, 'from' => $from, 'to' => $to],
        );
    }

    /** @return list<array<string, mixed>> newest first, with names for the waitlist page */
    public function recentOffers(int $clinicId, int $limit = 50): array
    {
        return $this->db->all(
            "SELECT o.*, t.first_name, t.last_name, p.display_name AS practitioner_name FROM waitlist_offers o
               JOIN waitlist_entries w ON w.id = o.entry_id AND w.clinic_id = o.clinic_id
               JOIN patients t ON t.id = w.patient_id AND t.clinic_id = w.clinic_id
               JOIN practitioners p ON p.id = o.practitioner_id AND p.clinic_id = o.clinic_id
              WHERE o.clinic_id = :clinic ORDER BY o.id DESC LIMIT {$limit}",
            ['clinic' => $clinicId],
        );
    }

    /** @return list<array<string, mixed>> every offer made for one cancelled appointment */
    public function offersFor(int $clinicId, int $appointmentId): array
    {
        return $this->db->all('SELECT * FROM waitlist_offers WHERE clinic_id = :clinic AND freed_appointment_id = :appointment ORDER BY round', ['clinic' => $clinicId, 'appointment' => $appointmentId]);
    }

    /** @return list<int> people who hold an open offer now */
    public function entriesWithOpenOffer(int $clinicId, string $now): array
    {
        return array_column($this->db->all("SELECT entry_id FROM waitlist_offers WHERE clinic_id = :clinic AND status = 'open' AND expires_at > :now", ['clinic' => $clinicId, 'now' => $now]), 'entry_id');
    }
}
