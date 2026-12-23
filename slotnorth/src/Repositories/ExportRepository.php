<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class ExportRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function request(int $clinicId, ?int $patientId, int $userId, string $now): int
    {
        return $this->db->insert('exports', ['clinic_id' => $clinicId, 'patient_id' => $patientId, 'requested_by' => $userId, 'created_at' => $now]);
    }

    public function fullSince(int $clinicId, string $since): bool
    {
        return $this->db->value("SELECT id FROM exports WHERE clinic_id = :clinic AND patient_id IS NULL AND status <> 'failed' AND created_at > :since LIMIT 1", ['clinic' => $clinicId, 'since' => $since]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public function recent(int $clinicId, bool $patientsOnly): array
    {
        return $this->db->all('SELECT * FROM exports WHERE clinic_id = :clinic' . ($patientsOnly ? ' AND patient_id IS NOT NULL' : '') . ' ORDER BY id DESC LIMIT 20', ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM exports WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** The oldest waiting export, claimed for this run. @return array<string, mixed>|null */
    public function claim(): ?array
    {
        return $this->db->transaction(function (): ?array {
            $row = $this->db->row("SELECT * FROM exports WHERE status = 'queued' ORDER BY id LIMIT 1 FOR UPDATE");
            if ($row !== null) {
                $this->db->run("UPDATE exports SET status = 'running' WHERE id = :id", ['id' => $row['id']]);
            }

            return $row;
        });
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values): void
    {
        $this->db->update('exports', $values, 'id = :id', ['id' => $id]);
    }

    /** @return list<array<string, mixed>> ready files past their date, for the cleanup job */
    public function expired(string $now): array
    {
        return $this->db->all("SELECT * FROM exports WHERE status = 'ready' AND expires_at <= :now", ['now' => $now]);
    }

    /** @return list<array<string, mixed>> */
    public function withFiles(int $clinicId): array
    {
        return $this->db->all('SELECT * FROM exports WHERE clinic_id = :clinic AND file_path IS NOT NULL', ['clinic' => $clinicId]);
    }
}
