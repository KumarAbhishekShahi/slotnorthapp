<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class AppointmentRepository
{
    private const FULL = 'SELECT a.*, p.display_name AS practitioner_name, s.name_en AS service_en, s.name_fr AS service_fr, s.duration_min, s.buffer_min,
            t.first_name, t.last_name, t.preferred_name, t.email AS patient_email, t.phone AS patient_phone
       FROM appointments a
       JOIN practitioners p ON p.id = a.practitioner_id AND p.clinic_id = a.clinic_id
       JOIN services s ON s.id = a.service_id AND s.clinic_id = a.clinic_id
       JOIN patients t ON t.id = a.patient_id AND t.clinic_id = a.clinic_id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @param int|null $practitionerId limits a practitioner to their own work @return array<string, mixed>|null */
    public function find(int $clinicId, int $id, ?int $practitionerId = null): ?array
    {
        return $this->db->row(
            self::FULL . ' WHERE a.clinic_id = :clinic AND a.id = :id' . ($practitionerId === null ? '' : ' AND a.practitioner_id = :practitioner'),
            ['clinic' => $clinicId, 'id' => $id] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }

    /** For signed links, which carry a public ID. The clinic comes from the row. @return array<string, mixed>|null */
    public function findByPublicId(string $publicId): ?array
    {
        return $this->db->row(self::FULL . ' WHERE a.public_id = :id', ['id' => $publicId]);
    }

    /** @return list<array<string, mixed>> not cancelled, touching the period */
    public function between(int $clinicId, string $from, string $to, ?int $practitionerId = null, bool $cancelledToo = false): array
    {
        return $this->db->all(
            self::FULL . ' WHERE a.clinic_id = :clinic AND a.starts_at < :to AND a.blocks_until > :from'
            . ($cancelledToo ? '' : " AND a.status <> 'cancelled'") . ($practitionerId === null ? '' : ' AND a.practitioner_id = :practitioner') . ' ORDER BY a.starts_at, a.id',
            ['clinic' => $clinicId, 'from' => $from, 'to' => $to] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }

    /** Only the times, for the open-times search. @return list<array<string, mixed>> */
    public function busy(int $clinicId, string $from, string $to): array
    {
        return $this->db->all(
            "SELECT id, practitioner_id, starts_at, blocks_until FROM appointments WHERE clinic_id = :clinic AND status <> 'cancelled' AND starts_at < :to AND blocks_until > :from",
            ['clinic' => $clinicId, 'from' => $from, 'to' => $to],
        );
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(int $clinicId, int $patientId, ?int $practitionerId = null): array
    {
        return $this->db->all(
            self::FULL . ' WHERE a.clinic_id = :clinic AND a.patient_id = :patient' . ($practitionerId === null ? '' : ' AND a.practitioner_id = :practitioner') . ' ORDER BY a.starts_at DESC',
            ['clinic' => $clinicId, 'patient' => $patientId] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('appointments', ['clinic_id' => $clinicId] + $values);
    }

    /** @param array<string, mixed> $values */
    public function update(int $clinicId, int $id, array $values): void
    {
        $this->db->update('appointments', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function addEvent(int $appointmentId, string $event, string $actor, ?int $userId, ?string $from, ?string $to, string $now): void
    {
        $this->db->insert('appointment_events', ['appointment_id' => $appointmentId, 'event' => $event, 'actor' => $actor, 'user_id' => $userId, 'from_value' => $from, 'to_value' => $to, 'created_at' => $now]);
    }

    /** @return list<array<string, mixed>> */
    public function events(int $clinicId, int $appointmentId): array
    {
        return $this->db->all(
            'SELECT e.*, u.full_name FROM appointment_events e JOIN appointments a ON a.id = e.appointment_id LEFT JOIN users u ON u.id = e.user_id
              WHERE a.clinic_id = :clinic AND e.appointment_id = :id ORDER BY e.id DESC',
            ['clinic' => $clinicId, 'id' => $appointmentId],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByIdempotencyKey(int $clinicId, string $key): ?array
    {
        return $this->db->row('SELECT * FROM appointments WHERE clinic_id = :clinic AND idempotency_key = :key', ['clinic' => $clinicId, 'key' => $key]);
    }

    public function futureOnlineByEmail(int $clinicId, string $email, string $now): int
    {
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM appointments a JOIN patients t ON t.id = a.patient_id AND t.clinic_id = a.clinic_id
              WHERE a.clinic_id = :clinic AND t.email = :email AND a.source = 'online' AND a.status <> 'cancelled' AND a.starts_at > :now",
            ['clinic' => $clinicId, 'email' => $email, 'now' => $now],
        );
    }

    public function anyExists(int $clinicId): bool
    {
        return $this->db->value('SELECT id FROM appointments WHERE clinic_id = :clinic LIMIT 1', ['clinic' => $clinicId]) !== null;
    }
}
