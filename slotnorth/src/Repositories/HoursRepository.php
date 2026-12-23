<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Weekly hours, and exceptions to them. */
final class HoursRepository
{
    public const IMPORTED = 'Imported';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function rules(int $clinicId, ?int $practitionerId = null): array
    {
        return $this->db->all(
            'SELECT practitioner_id, weekday, start_local, end_local FROM availability_rules WHERE clinic_id = :clinic'
            . ($practitionerId === null ? '' : ' AND practitioner_id = :practitioner') . ' ORDER BY practitioner_id, weekday, start_local',
            ['clinic' => $clinicId] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }

    /** @param list<array{weekday: int, start: string, end: string}> $rules */
    public function replaceRules(int $clinicId, int $practitionerId, array $rules): void
    {
        $this->db->run('DELETE FROM availability_rules WHERE clinic_id = :clinic AND practitioner_id = :practitioner', ['clinic' => $clinicId, 'practitioner' => $practitionerId]);
        foreach ($rules as $rule) {
            $this->db->insert('availability_rules', ['clinic_id' => $clinicId, 'practitioner_id' => $practitionerId, 'weekday' => $rule['weekday'], 'start_local' => $rule['start'], 'end_local' => $rule['end']]);
        }
    }

    /** Exceptions that touch a period, including those for the whole clinic. @return list<array<string, mixed>> */
    public function exceptions(int $clinicId, string $from, string $to, ?int $practitionerId = null): array
    {
        return $this->db->all(
            'SELECT * FROM availability_exceptions WHERE clinic_id = :clinic AND starts_at < :to AND ends_at > :from'
            . ($practitionerId === null ? '' : ' AND (practitioner_id = :practitioner OR practitioner_id IS NULL)') . ' ORDER BY starts_at, id',
            ['clinic' => $clinicId, 'from' => $from, 'to' => $to] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }

    /** @return array<string, mixed>|null */
    public function exception(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM availability_exceptions WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function addException(int $clinicId, ?int $practitionerId, string $kind, string $from, string $to, ?string $label, string $now): int
    {
        return $this->db->insert('availability_exceptions', [
            'clinic_id' => $clinicId, 'practitioner_id' => $practitionerId, 'kind' => $kind, 'starts_at' => $from, 'ends_at' => $to, 'label' => $label, 'created_at' => $now,
        ]);
    }

    public function removeException(int $clinicId, int $id): void
    {
        $this->db->run('DELETE FROM availability_exceptions WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** Importing a calendar again replaces what the last import made. */
    public function removeImported(int $clinicId, int $practitionerId): void
    {
        $this->db->run('DELETE FROM availability_exceptions WHERE clinic_id = :clinic AND practitioner_id = :practitioner AND label = :label', ['clinic' => $clinicId, 'practitioner' => $practitionerId, 'label' => self::IMPORTED]);
    }
}
