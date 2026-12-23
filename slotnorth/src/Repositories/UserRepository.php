<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Accounts belong to people, not clinics, so these queries have no clinic filter. */
final class UserRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->row('SELECT * FROM users WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->row('SELECT * FROM users WHERE email = :email', ['email' => $email]);
    }

    /** @return list<array{id: int, locale: string}> */
    public function activePlatformAdmins(): array
    {
        return $this->db->all("SELECT id, locale FROM users WHERE is_platform_admin = 1 AND status = 'active' ORDER BY id");
    }

    public function create(string $email, string $passwordHash, string $name, string $locale, string $now, bool $verified = false, bool $marketing = false): int
    {
        return $this->db->insert('users', [
            'email' => $email,
            'password_hash' => $passwordHash,
            'full_name' => $name,
            'locale' => $locale,
            'email_verified_at' => $verified ? $now : null,
            'marketing_opt_in_at' => $marketing ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function createPlatformAdmin(string $email, string $passwordHash, string $locale, string $now): int
    {
        return $this->db->insert('users', [
            'email' => $email,
            'password_hash' => $passwordHash,
            'full_name' => mb_substr($email, 0, 120),
            'locale' => $locale,
            'is_platform_admin' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function markVerified(int $id, string $now): void
    {
        $this->db->run('UPDATE users SET email_verified_at = COALESCE(email_verified_at, :now), updated_at = :now2 WHERE id = :id', ['now' => $now, 'now2' => $now, 'id' => $id]);
    }

    /** Raising session_version signs the person out everywhere. */
    public function setPassword(int $id, string $hash, string $now, bool $endSessions = true): void
    {
        $this->db->run(
            'UPDATE users SET password_hash = :hash, session_version = session_version + :raise, updated_at = :now WHERE id = :id',
            ['hash' => $hash, 'raise' => $endSessions ? 1 : 0, 'now' => $now, 'id' => $id],
        );
    }

    public function endSessions(int $id): void
    {
        $this->db->run('UPDATE users SET session_version = session_version + 1 WHERE id = :id', ['id' => $id]);
    }

    /** @param list<string> $recoveryHashes */
    public function setTotp(int $id, string $secretEncrypted, array $recoveryHashes): void
    {
        $this->db->run('UPDATE users SET totp_secret_enc = :secret, recovery_codes_json = :codes WHERE id = :id', [
            'secret' => $secretEncrypted, 'codes' => json_encode($recoveryHashes), 'id' => $id,
        ]);
    }

    /** @param list<string> $hashes */
    public function setRecoveryCodes(int $id, array $hashes): void
    {
        $this->db->run('UPDATE users SET recovery_codes_json = :codes WHERE id = :id', ['codes' => json_encode(array_values($hashes)), 'id' => $id]);
    }

    public function signedIn(int $id, string $now): void
    {
        $this->db->run('UPDATE users SET last_login_at = :now WHERE id = :id', ['now' => $now, 'id' => $id]);
    }

    public function updateProfile(int $id, string $name, string $locale, string $now): void
    {
        $this->db->run('UPDATE users SET full_name = :name, locale = :locale, updated_at = :now WHERE id = :id', ['name' => $name, 'locale' => $locale, 'now' => $now, 'id' => $id]);
    }
}
