<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class MembershipRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function findActive(int $clinicId, int $userId): ?array
    {
        return $this->db->row(
            "SELECT m.id, m.role, u.session_version, u.full_name,
                    (SELECT MIN(p.id) FROM practitioners p WHERE p.clinic_id = m.clinic_id AND p.user_id = m.user_id) AS practitioner_id
               FROM memberships m
               JOIN users u ON u.id = m.user_id AND u.status = 'active'
              WHERE m.clinic_id = :clinic AND m.user_id = :user AND m.status = 'active'",
            ['clinic' => $clinicId, 'user' => $userId],
        );
    }

    /** @return list<array<string, mixed>> the clinics a person may work in, newest first */
    public function clinicsOf(int $userId): array
    {
        return $this->db->all(
            "SELECT m.clinic_id, m.role, c.name FROM memberships m JOIN clinics c ON c.id = m.clinic_id
              WHERE m.user_id = :user AND m.status = 'active' ORDER BY m.id DESC",
            ['user' => $userId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function people(int $clinicId): array
    {
        return $this->db->all(
            "SELECT m.id, m.role, m.user_id, u.full_name, u.email, u.last_login_at FROM memberships m JOIN users u ON u.id = m.user_id
              WHERE m.clinic_id = :clinic AND m.status = 'active' ORDER BY u.full_name",
            ['clinic' => $clinicId],
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id): ?array
    {
        return $this->db->row("SELECT * FROM memberships WHERE clinic_id = :clinic AND id = :id AND status = 'active'", ['clinic' => $clinicId, 'id' => $id]);
    }

    /** Locks the owners so that two requests cannot remove the last two together. */
    public function countOwnersForUpdate(int $clinicId): int
    {
        return count($this->db->all("SELECT id FROM memberships WHERE clinic_id = :clinic AND role = 'owner' AND status = 'active' FOR UPDATE", ['clinic' => $clinicId]));
    }

    public function add(int $clinicId, int $userId, string $role, string $now): void
    {
        $this->db->run(
            "INSERT INTO memberships (clinic_id, user_id, role, created_at) VALUES (:clinic, :user, :role, :now)
             ON DUPLICATE KEY UPDATE role = VALUES(role), status = 'active'",
            ['clinic' => $clinicId, 'user' => $userId, 'role' => $role, 'now' => $now],
        );
    }

    public function setRole(int $clinicId, int $id, string $role): void
    {
        $this->db->run('UPDATE memberships SET role = :role WHERE clinic_id = :clinic AND id = :id', ['role' => $role, 'clinic' => $clinicId, 'id' => $id]);
    }

    public function remove(int $clinicId, int $id): void
    {
        $this->db->run("UPDATE memberships SET status = 'removed' WHERE clinic_id = :clinic AND id = :id", ['clinic' => $clinicId, 'id' => $id]);
    }

    /** @return list<array{user_id: int, locale: string}> */
    public function usersWithRoles(int $clinicId, array $roles): array
    {
        $people = $this->db->all(
            "SELECT m.user_id, m.role, u.locale FROM memberships m JOIN users u ON u.id = m.user_id AND u.status = 'active' WHERE m.clinic_id = :clinic AND m.status = 'active'",
            ['clinic' => $clinicId],
        );

        return array_values(array_filter($people, static fn (array $row) => in_array($row['role'], $roles, true)));
    }
}
