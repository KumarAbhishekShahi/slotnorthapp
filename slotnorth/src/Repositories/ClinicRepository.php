<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class ClinicRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId): ?array
    {
        return $this->db->row('SELECT * FROM clinics WHERE id = :clinic', ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        return $this->db->row('SELECT * FROM clinics WHERE slug = :slug', ['slug' => $slug]);
    }

    public function slugTaken(string $slug, int $exceptClinicId = 0): bool
    {
        return $this->db->value('SELECT id FROM clinics WHERE slug = :slug AND id <> :clinic', ['slug' => $slug, 'clinic' => $exceptClinicId]) !== null;
    }

    /** @param array<string, mixed> $values */
    public function create(array $values): int
    {
        return $this->db->insert('clinics', $values);
    }

    /** @param array<string, mixed> $values column names come from code */
    public function update(int $clinicId, array $values, string $now): void
    {
        $this->db->update('clinics', $values + ['updated_at' => $now], 'id = :clinic', ['clinic' => $clinicId]);
    }
}
