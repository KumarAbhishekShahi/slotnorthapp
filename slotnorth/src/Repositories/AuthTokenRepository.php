<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class AuthTokenRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function create(string $purpose, string $tokenHash, ?int $userId, string $email, string $expiresAt, string $now, ?int $clinicId = null, ?string $role = null): int
    {
        return $this->db->insert('auth_tokens', [
            'purpose' => $purpose,
            'token_hash' => $tokenHash,
            'user_id' => $userId,
            'clinic_id' => $clinicId,
            'email' => $email,
            'role' => $role,
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ]);
    }

    /** @return array<string, mixed>|null a token that can still be used */
    public function findUsable(string $purpose, string $tokenHash, string $now): ?array
    {
        return $this->db->row(
            'SELECT * FROM auth_tokens WHERE token_hash = :hash AND purpose = :purpose AND used_at IS NULL AND expires_at > :now',
            ['hash' => $tokenHash, 'purpose' => $purpose, 'now' => $now],
        );
    }

    /** True for exactly one caller, so a link works once even when pressed twice together. */
    public function use(int $id, string $now): bool
    {
        return $this->db->run('UPDATE auth_tokens SET used_at = :now WHERE id = :id AND used_at IS NULL', ['now' => $now, 'id' => $id])->rowCount() === 1;
    }

    /** A new link replaces every earlier one. */
    public function cancelUnused(string $purpose, int $userId, string $now): void
    {
        $this->db->run(
            'UPDATE auth_tokens SET used_at = :now WHERE purpose = :purpose AND user_id = :user AND used_at IS NULL',
            ['now' => $now, 'purpose' => $purpose, 'user' => $userId],
        );
    }

    public function cancelInvites(int $clinicId, string $email, string $now): void
    {
        $this->db->run(
            "UPDATE auth_tokens SET used_at = :now WHERE purpose = 'invite' AND clinic_id = :clinic AND email = :email AND used_at IS NULL",
            ['now' => $now, 'clinic' => $clinicId, 'email' => $email],
        );
    }

    /** @return list<array<string, mixed>> */
    public function openInvites(int $clinicId, string $now): array
    {
        return $this->db->all(
            "SELECT id, email, role, expires_at FROM auth_tokens WHERE purpose = 'invite' AND clinic_id = :clinic AND used_at IS NULL AND expires_at > :now ORDER BY id",
            ['clinic' => $clinicId, 'now' => $now],
        );
    }
}
