<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Every choice is a new row with the version of the wording. Rows are never changed. */
final class ConsentRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function forPatient(int $clinicId, int $patientId, string $kind, bool $given, string $version, string $locale, string $ip, string $now): void
    {
        $this->db->insert('consents', [
            'clinic_id' => $clinicId, 'patient_id' => $patientId, 'kind' => $kind, 'action' => $given ? 'given' : 'withdrawn',
            'wording_version' => $version, 'locale' => $locale, 'ip_truncated' => $ip === '' ? null : $ip, 'created_at' => $now,
        ]);
    }

    public function forUser(?int $clinicId, int $userId, string $kind, bool $given, string $version, string $locale, string $ip, string $now): void
    {
        $this->db->insert('consents', [
            'clinic_id' => $clinicId, 'user_id' => $userId, 'kind' => $kind, 'action' => $given ? 'given' : 'withdrawn',
            'wording_version' => $version, 'locale' => $locale, 'ip_truncated' => $ip === '' ? null : $ip, 'created_at' => $now,
        ]);
    }

    /** @return list<array<string, mixed>> newest first */
    public function ofPatient(int $clinicId, int $patientId): array
    {
        return $this->db->all('SELECT * FROM consents WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY id DESC', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    public function latest(int $clinicId, int $patientId, string $kind): ?string
    {
        $action = $this->db->value(
            'SELECT action FROM consents WHERE clinic_id = :clinic AND patient_id = :patient AND kind = :kind ORDER BY id DESC LIMIT 1',
            ['clinic' => $clinicId, 'patient' => $patientId, 'kind' => $kind],
        );

        return is_string($action) ? $action : null;
    }
}
