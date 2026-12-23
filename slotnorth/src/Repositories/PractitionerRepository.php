<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class PractitionerRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(int $clinicId, bool $activeOnly = true): array
    {
        return $this->db->all('SELECT * FROM practitioners WHERE clinic_id = :clinic' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY active DESC, sort_order, id', ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM practitioners WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** Counts under a lock on the clinic row, so the plan limit holds when two are added together. */
    public function countActiveForUpdate(int $clinicId): int
    {
        $this->db->row('SELECT id FROM clinics WHERE id = :clinic FOR UPDATE', ['clinic' => $clinicId]);

        return (int) $this->db->value('SELECT COUNT(*) FROM practitioners WHERE clinic_id = :clinic AND active = 1', ['clinic' => $clinicId]);
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('practitioners', ['clinic_id' => $clinicId] + $values);
    }

    /** @param array<string, mixed> $values */
    public function update(int $clinicId, int $id, array $values): void
    {
        $this->db->update('practitioners', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> who offers a service online, or all who offer it */
    public function forService(int $clinicId, int $serviceId, bool $onlineOnly): array
    {
        return $this->db->all(
            'SELECT p.* FROM practitioners p JOIN practitioner_services ps ON ps.practitioner_id = p.id AND ps.clinic_id = p.clinic_id
              WHERE p.clinic_id = :clinic AND ps.service_id = :service AND p.active = 1' . ($onlineOnly ? ' AND p.accepts_online = 1' : '') . ' ORDER BY p.sort_order, p.id',
            ['clinic' => $clinicId, 'service' => $serviceId],
        );
    }
}
