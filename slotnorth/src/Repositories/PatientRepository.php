<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class PatientRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @param int|null $practitionerId limits a practitioner to patients they have seen or will see @return array<string, mixed>|null */
    public function find(int $clinicId, int $id, ?int $practitionerId = null): ?array
    {
        return $this->db->row(
            'SELECT t.* FROM patients t WHERE t.clinic_id = :clinic AND t.id = :id AND t.deleted_at IS NULL' . self::own($practitionerId),
            ['clinic' => $clinicId, 'id' => $id] + self::ownParam($practitionerId),
        );
    }

    /** All three must match. Capitals and accents in the name do not matter. @return array<string, mixed>|null */
    public function match(int $clinicId, string $email, string $lastName, string $dobHash): ?array
    {
        return $this->db->row(
            'SELECT * FROM patients WHERE clinic_id = :clinic AND dob_hash = :dob AND email = :email AND last_name = :name AND deleted_at IS NULL ORDER BY id LIMIT 1',
            ['clinic' => $clinicId, 'dob' => $dobHash, 'email' => $email, 'name' => $lastName],
        );
    }

    /** Someone who may be the same person: same email, or same last name and date of birth. */
    public function similar(int $clinicId, string $email, string $lastName, string $dobHash): ?int
    {
        $id = $this->db->value(
            'SELECT id FROM patients WHERE clinic_id = :clinic AND deleted_at IS NULL AND ((email = :email AND :email2 <> \'\') OR (dob_hash = :dob AND last_name = :name)) ORDER BY id LIMIT 1',
            ['clinic' => $clinicId, 'email' => $email, 'email2' => $email, 'dob' => $dobHash, 'name' => $lastName],
        );

        return $id === null ? null : (int) $id;
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('patients', ['clinic_id' => $clinicId] + $values);
    }

    /** @param array<string, mixed> $values */
    public function update(int $clinicId, int $id, array $values, string $now): void
    {
        $this->db->update('patients', $values + ['updated_at' => $now], 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /**
     * Every word must be part of a name, the email or the phone number.
     *
     * @return list<array<string, mixed>>
     */
    public function search(int $clinicId, string $text, int $page, ?int $practitionerId = null, int $perPage = 25): array
    {
        $where = '';
        $params = ['clinic' => $clinicId] + self::ownParam($practitionerId);
        foreach (array_slice(preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $i => $word) {
            $like = '%' . addcslashes($word, '\\%_') . '%';
            $where .= " AND (t.last_name LIKE :l{$i} OR t.first_name LIKE :f{$i} OR t.preferred_name LIKE :n{$i} OR t.email LIKE :e{$i}";
            $params += ["l{$i}" => $like, "f{$i}" => $like, "n{$i}" => $like, "e{$i}" => $like];
            $digits = (string) preg_replace('/\D/', '', $word);
            if (strlen($digits) >= 2) {
                $where .= " OR t.phone LIKE :p{$i}";
                $params["p{$i}"] = '%' . $digits . '%';
            }
            $where .= ')';
        }
        $skip = max(0, $page - 1) * $perPage;
        $take = $perPage + 1;

        return $this->db->all(
            'SELECT t.id, t.first_name, t.last_name, t.preferred_name, t.date_of_birth_enc, t.last_visit_at, t.possible_duplicate_of, t.phone, t.email FROM patients t
              WHERE t.clinic_id = :clinic AND t.deleted_at IS NULL' . self::own($practitionerId) . $where . " ORDER BY t.last_name, t.first_name, t.id LIMIT {$take} OFFSET {$skip}",
            $params,
        );
    }

    /** @return list<array<string, mixed>> */
    public function possibleDuplicates(int $clinicId): array
    {
        return $this->db->all(
            'SELECT t.id, t.first_name, t.last_name, o.id AS other_id, o.first_name AS other_first, o.last_name AS other_last FROM patients t
               JOIN patients o ON o.id = t.possible_duplicate_of AND o.clinic_id = t.clinic_id AND o.deleted_at IS NULL
              WHERE t.clinic_id = :clinic AND t.deleted_at IS NULL ORDER BY t.id DESC LIMIT 50',
            ['clinic' => $clinicId],
        );
    }

    /** Moves everything that belongs to one record onto another, then removes the empty record. */
    public function moveAll(int $clinicId, int $fromId, int $toId): void
    {
        foreach (['appointments', 'form_assignments', 'waitlist_entries', 'consents', 'notifications', 'privacy_requests', 'exports', 'clinical_notes', 'outcome_scores', 'invoices', 'patient_messages', 'agent_calls'] as $table) {
            $this->db->run("UPDATE {$table} SET patient_id = :to WHERE clinic_id = :clinic AND patient_id = :from", ['to' => $toId, 'clinic' => $clinicId, 'from' => $fromId]);
        }
        // An exercise that both records have stays once.
        $this->db->run('UPDATE IGNORE exercises SET patient_id = :to WHERE clinic_id = :clinic AND patient_id = :from', ['to' => $toId, 'clinic' => $clinicId, 'from' => $fromId]);
        $this->db->run('UPDATE patients SET possible_duplicate_of = NULL WHERE clinic_id = :clinic AND (possible_duplicate_of = :from OR id = :to)', ['clinic' => $clinicId, 'from' => $fromId, 'to' => $toId]);
        $this->db->run('DELETE FROM patients WHERE clinic_id = :clinic AND id = :from', ['clinic' => $clinicId, 'from' => $fromId]);
    }

    /** A texted STOP covers every record with that number, in every clinic. @return list<array<string, mixed>> */
    public function withPhone(string $phone): array
    {
        return $this->db->all('SELECT id, clinic_id, locale, sms_opt_in FROM patients WHERE phone = :phone AND deleted_at IS NULL', ['phone' => $phone]);
    }

    private static function own(?int $practitionerId): string
    {
        return $practitionerId === null ? '' : ' AND EXISTS (SELECT 1 FROM appointments a WHERE a.clinic_id = t.clinic_id AND a.patient_id = t.id AND a.practitioner_id = :practitioner)';
    }

    /** @return array<string, int> */
    private static function ownParam(?int $practitionerId): array
    {
        return $practitionerId === null ? [] : ['practitioner' => $practitionerId];
    }
}
