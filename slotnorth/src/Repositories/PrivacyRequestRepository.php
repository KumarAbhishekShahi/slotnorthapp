<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class PrivacyRequestRepository
{
    private const FULL = 'SELECT r.*, t.first_name, t.last_name, t.retain_until FROM privacy_requests r JOIN patients t ON t.id = r.patient_id AND t.clinic_id = r.clinic_id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('privacy_requests', ['clinic_id' => $clinicId] + $values);
    }

    /** @return list<array<string, mixed>> open ones first */
    public function all(int $clinicId): array
    {
        return $this->db->all(self::FULL . " WHERE r.clinic_id = :clinic ORDER BY r.status = 'open' DESC, r.due_at LIMIT 100", ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id): ?array
    {
        return $this->db->row(self::FULL . ' WHERE r.clinic_id = :clinic AND r.id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function decide(int $clinicId, int $id, string $status, int $userId, string $note, string $now): void
    {
        $this->db->run(
            "UPDATE privacy_requests SET status = :status, decided_by = :user, decision_note = :note, completed_at = :now WHERE clinic_id = :clinic AND id = :id AND status = 'open'",
            ['status' => $status, 'user' => $userId, 'note' => $note, 'now' => $now, 'clinic' => $clinicId, 'id' => $id],
        );
    }

    /** For the reminder job, which covers every clinic. @return list<array<string, mixed>> */
    public function dueBefore(string $moment): array
    {
        return $this->db->all("SELECT id, clinic_id, due_at FROM privacy_requests WHERE status = 'open' AND due_at <= :moment", ['moment' => $moment]);
    }

    /** @return list<array<string, mixed>> patients whose retention date has passed */
    public function pastRetention(int $clinicId, string $today): array
    {
        return $this->db->all(
            "SELECT t.id, t.first_name, t.last_name, t.last_visit_at, t.retain_until FROM patients t WHERE t.clinic_id = :clinic AND t.retain_until < :today
                AND NOT EXISTS (SELECT 1 FROM appointments a WHERE a.clinic_id = t.clinic_id AND a.patient_id = t.id AND a.status = 'booked' AND a.starts_at >= :today2) ORDER BY t.retain_until LIMIT 200",
            ['clinic' => $clinicId, 'today' => $today, 'today2' => $today],
        );
    }
}
