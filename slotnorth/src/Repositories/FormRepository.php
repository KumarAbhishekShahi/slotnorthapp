<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Templates, their versions and wording, and the forms sent to patients. */
final class FormRepository
{
    private const ASSIGNMENT = 'SELECT f.*, v.version, v.structure_json, v.template_id, ft.name AS template_name, t.first_name, t.last_name, t.email AS patient_email, t.dob_hash, r.last_step, r.signed_name
       FROM form_assignments f
       JOIN form_versions v ON v.id = f.form_version_id
       JOIN form_templates ft ON ft.id = v.template_id
       JOIN patients t ON t.id = f.patient_id AND t.clinic_id = f.clinic_id
       LEFT JOIN form_responses r ON r.assignment_id = f.id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function templates(int $clinicId, bool $publishedOnly = false): array
    {
        return $this->db->all(
            'SELECT t.*, (SELECT MAX(v.version) FROM form_versions v WHERE v.template_id = t.id AND v.published_at IS NOT NULL) AS published_version
               FROM form_templates t WHERE t.clinic_id = :clinic AND t.archived_at IS NULL'
            . ($publishedOnly ? ' HAVING published_version IS NOT NULL' : '') . ' ORDER BY t.name, t.id',
            ['clinic' => $clinicId],
        );
    }

    /** Platform starters, which any clinic may copy. @return list<array<string, mixed>> */
    public function starters(): array
    {
        return $this->db->all('SELECT * FROM form_templates WHERE clinic_id IS NULL AND archived_at IS NULL ORDER BY id');
    }

    /** @return array<string, mixed>|null */
    public function starter(int $id): ?array
    {
        return $this->db->row('SELECT * FROM form_templates WHERE clinic_id IS NULL AND id = :id', ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function template(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM form_templates WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function createTemplate(?int $clinicId, string $name, string $now): int
    {
        return $this->db->insert('form_templates', ['clinic_id' => $clinicId, 'name' => $name, 'created_at' => $now]);
    }

    /** @param array<string, mixed> $values */
    public function updateTemplate(int $clinicId, int $id, array $values): void
    {
        $this->db->update('form_templates', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function createVersion(int $templateId, int $version, string $structure, ?int $userId, string $now, ?string $publishedAt = null): int
    {
        return $this->db->insert('form_versions', [
            'template_id' => $templateId, 'version' => $version, 'structure_json' => $structure, 'created_by' => $userId, 'created_at' => $now, 'published_at' => $publishedAt,
        ]);
    }

    /** The caller has checked that the template belongs to the clinic. @return array<string, mixed>|null */
    public function newestVersion(int $templateId, ?bool $published = null): ?array
    {
        $which = match ($published) {
            true => ' AND published_at IS NOT NULL',
            false => ' AND published_at IS NULL',
            null => '',
        };

        return $this->db->row('SELECT * FROM form_versions WHERE template_id = :template' . $which . ' ORDER BY version DESC LIMIT 1', ['template' => $templateId]);
    }

    /** Only drafts can change. */
    public function saveStructure(int $versionId, string $structure): void
    {
        $this->db->run('UPDATE form_versions SET structure_json = :structure WHERE id = :id AND published_at IS NULL', ['structure' => $structure, 'id' => $versionId]);
    }

    public function publish(int $versionId, string $now): void
    {
        $this->db->run('UPDATE form_versions SET published_at = :now WHERE id = :id AND published_at IS NULL', ['now' => $now, 'id' => $versionId]);
    }

    /** @return array<string, array<string, mixed>> locale => wording row */
    public function translations(int $versionId): array
    {
        return array_column($this->db->all('SELECT * FROM form_translations WHERE form_version_id = :version ORDER BY id', ['version' => $versionId]), null, 'locale');
    }

    /** Changed wording loses its approval. */
    public function saveTranslation(int $versionId, string $locale, string $strings, ?string $approver = null, ?string $approvedAt = null): void
    {
        $this->db->run(
            'INSERT INTO form_translations (form_version_id, locale, strings_json, approved_by, approved_at) VALUES (:version, :locale, :strings, :by, :at)
             ON DUPLICATE KEY UPDATE approved_by = IF(strings_json = VALUES(strings_json), approved_by, VALUES(approved_by)),
               approved_at = IF(strings_json = VALUES(strings_json), approved_at, VALUES(approved_at)), strings_json = VALUES(strings_json)',
            ['version' => $versionId, 'locale' => $locale, 'strings' => $strings, 'by' => $approver, 'at' => $approvedAt],
        );
    }

    public function approve(int $versionId, string $locale, string $approver, string $now): void
    {
        $this->db->run('UPDATE form_translations SET approved_by = :by, approved_at = :now WHERE form_version_id = :version AND locale = :locale', ['by' => $approver, 'now' => $now, 'version' => $versionId, 'locale' => $locale]);
    }

    /** @param array<string, mixed> $values */
    public function createAssignment(int $clinicId, array $values): int
    {
        return $this->db->insert('form_assignments', ['clinic_id' => $clinicId] + $values);
    }

    /** @return array<string, mixed>|null */
    public function assignment(int $clinicId, int $id): ?array
    {
        return $this->db->row(self::ASSIGNMENT . ' WHERE f.clinic_id = :clinic AND f.id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** For signed links. @return array<string, mixed>|null */
    public function assignmentByPublicId(string $publicId): ?array
    {
        return $this->db->row(self::ASSIGNMENT . ' WHERE f.public_id = :id', ['id' => $publicId]);
    }

    /** @param array<string, mixed> $values */
    public function updateAssignment(int $clinicId, int $id, array $values): void
    {
        $this->db->update('form_assignments', $values, 'clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** Counts a wrong date of birth in one step, so tries sent together all count. */
    public function countAttempt(int $clinicId, int $id): void
    {
        $this->db->run('UPDATE form_assignments SET dob_attempts = LEAST(dob_attempts + 1, 200) WHERE clinic_id = :clinic AND id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(int $clinicId, int $patientId): array
    {
        return $this->db->all(self::ASSIGNMENT . ' WHERE f.clinic_id = :clinic AND f.patient_id = :patient ORDER BY f.id DESC', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    /** @return list<array<string, mixed>> */
    public function ofAppointment(int $clinicId, int $appointmentId): array
    {
        return $this->db->all(self::ASSIGNMENT . ' WHERE f.clinic_id = :clinic AND f.appointment_id = :appointment ORDER BY f.id', ['clinic' => $clinicId, 'appointment' => $appointmentId]);
    }

    /** @return list<array<string, mixed>> */
    public function toReview(int $clinicId): array
    {
        return $this->db->all(self::ASSIGNMENT . " WHERE f.clinic_id = :clinic AND f.status = 'submitted' ORDER BY f.submitted_at LIMIT 100", ['clinic' => $clinicId]);
    }

    public function hasSubmitted(int $clinicId, int $patientId, int $templateId): bool
    {
        return $this->db->value(
            "SELECT f.id FROM form_assignments f JOIN form_versions v ON v.id = f.form_version_id
              WHERE f.clinic_id = :clinic AND f.patient_id = :patient AND v.template_id = :template AND f.status IN ('submitted', 'reviewed') LIMIT 1",
            ['clinic' => $clinicId, 'patient' => $patientId, 'template' => $templateId],
        ) !== null;
    }

    /** @return array<string, mixed>|null */
    public function response(int $clinicId, int $assignmentId): ?array
    {
        return $this->db->row('SELECT r.* FROM form_responses r JOIN form_assignments f ON f.id = r.assignment_id WHERE f.clinic_id = :clinic AND f.id = :id', ['clinic' => $clinicId, 'id' => $assignmentId]);
    }

    /** A final response never changes. */
    public function saveResponse(int $assignmentId, string $encrypted, int $lastStep, string $now): void
    {
        $this->db->run(
            'INSERT INTO form_responses (assignment_id, answers_enc, last_step, created_at, updated_at) VALUES (:assignment, :answers, :step, :now, :now2)
             ON DUPLICATE KEY UPDATE answers_enc = IF(is_final = 1, answers_enc, VALUES(answers_enc)), last_step = IF(is_final = 1, last_step, VALUES(last_step)), updated_at = IF(is_final = 1, updated_at, VALUES(updated_at))',
            ['assignment' => $assignmentId, 'answers' => $encrypted, 'step' => $lastStep, 'now' => $now, 'now2' => $now],
        );
    }

    public function finishResponse(int $assignmentId, string $signedName, string $now): void
    {
        $this->db->run('UPDATE form_responses SET is_final = 1, signed_name = :name, updated_at = :now WHERE assignment_id = :assignment', ['name' => $signedName, 'now' => $now, 'assignment' => $assignmentId]);
    }
}
