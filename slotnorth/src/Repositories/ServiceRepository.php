<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class ServiceRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(int $clinicId, bool $activeOnly = false): array
    {
        return $this->db->all('SELECT * FROM services WHERE clinic_id = :clinic' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY active DESC, sort_order, id', ['clinic' => $clinicId]);
    }

    /** Services a visitor can book: active, online, and offered by someone who takes online bookings. @return list<array<string, mixed>> */
    public function online(int $clinicId): array
    {
        return $this->db->all(
            'SELECT s.* FROM services s WHERE s.clinic_id = :clinic AND s.active = 1 AND s.bookable_online = 1
                AND EXISTS (SELECT 1 FROM practitioner_services ps JOIN practitioners p ON p.id = ps.practitioner_id AND p.clinic_id = ps.clinic_id
                             WHERE ps.service_id = s.id AND ps.clinic_id = s.clinic_id AND p.active = 1 AND p.accepts_online = 1)
              ORDER BY s.sort_order, s.id',
            ['clinic' => $clinicId],
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM services WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('services', ['clinic_id' => $clinicId] + $values);
    }

    /** @param array<string, mixed> $values */
    public function update(int $clinicId, int $id, array $values): void
    {
        $this->db->update('services', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** @return list<int> */
    public function practitionerIds(int $clinicId, int $serviceId): array
    {
        return array_column($this->db->all('SELECT practitioner_id FROM practitioner_services WHERE clinic_id = :clinic AND service_id = :service', ['clinic' => $clinicId, 'service' => $serviceId]), 'practitioner_id');
    }

    /** @param list<int> $practitionerIds */
    public function setPractitioners(int $clinicId, int $serviceId, array $practitionerIds): void
    {
        $this->db->run('DELETE FROM practitioner_services WHERE clinic_id = :clinic AND service_id = :service', ['clinic' => $clinicId, 'service' => $serviceId]);
        foreach ($practitionerIds as $id) {
            $this->db->insert('practitioner_services', ['clinic_id' => $clinicId, 'practitioner_id' => $id, 'service_id' => $serviceId]);
        }
    }

    /** @return array<int, string> template => when it applies */
    public function forms(int $clinicId, int $serviceId): array
    {
        $rows = $this->db->all('SELECT sf.template_id, sf.applies_to FROM service_forms sf JOIN services s ON s.id = sf.service_id WHERE s.clinic_id = :clinic AND s.id = :service', ['clinic' => $clinicId, 'service' => $serviceId]);

        return array_column($rows, 'applies_to', 'template_id');
    }

    /** The caller has checked that the service and templates belong to the clinic. @param array<int, string> $forms */
    public function setForms(int $serviceId, array $forms): void
    {
        $this->db->run('DELETE FROM service_forms WHERE service_id = :service', ['service' => $serviceId]);
        foreach ($forms as $templateId => $appliesTo) {
            $this->db->insert('service_forms', ['service_id' => $serviceId, 'template_id' => $templateId, 'applies_to' => $appliesTo]);
        }
    }
}
