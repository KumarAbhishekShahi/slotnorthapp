<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/** Privacy requests, deletion and closing an account. Nothing is deleted unless an owner approved it. */
final class Privacy
{
    public const DUE_DAYS = 30;
    public const WARN_DAYS = 7;
    public const CLOSE_DAYS = 90;

    public function __construct(private readonly App $app)
    {
    }

    public function log(int $clinicId, int $patientId, string $kind, string $details): int
    {
        $now = $this->app->clock()->now();

        return $this->app->privacyRequests()->create($clinicId, [
            'patient_id' => $patientId, 'kind' => $kind, 'detail_enc' => $details === '' ? null : $this->app->crypto()->encrypt($details),
            'due_at' => $now->modify('+' . self::DUE_DAYS . ' days')->format(Clock::SQL), 'created_at' => $now->format(Clock::SQL),
        ]);
    }

    /** @return int owners told about requests due within a week */
    public function remindOwners(): int
    {
        $added = 0;
        $limit = $this->app->clock()->now()->modify('+' . self::WARN_DAYS . ' days')->format(Clock::SQL);
        foreach ($this->app->privacyRequests()->dueBefore($limit) as $request) {
            foreach ($this->app->memberships()->usersWithRoles($request['clinic_id'], ['owner']) as $owner) {
                $added += $this->app->notifier()->toUser($owner['user_id'], 'privacy_request_due', $owner['locale'], "privacy_due:{$request['id']}:{$owner['user_id']}", ['date_utc' => $request['due_at'], 'link' => '/app/privacy'], $request['clinic_id']) ? 1 : 0;
            }
        }

        return $added;
    }

    /**
     * Removes one patient in the order given in section 8. Afterwards no table holds a patient value;
     * the audit log keeps the record's number.
     */
    public function deletePatient(int $clinicId, int $patientId): void
    {
        $db = $this->app->db();
        $files = array_filter($this->app->exports()->withFiles($clinicId), static fn (array $export) => $export['patient_id'] === null || $export['patient_id'] === $patientId);
        $db->transaction(function () use ($db, $clinicId, $patientId): void {
            $who = ['clinic' => $clinicId, 'patient' => $patientId];
            $db->run('DELETE FROM waitlist_offers WHERE clinic_id = :clinic AND entry_id IN (SELECT id FROM waitlist_entries WHERE clinic_id = :clinic2 AND patient_id = :patient)', $who + ['clinic2' => $clinicId]);
            $db->run('DELETE FROM waitlist_offers WHERE clinic_id = :clinic AND freed_appointment_id IN (SELECT id FROM appointments WHERE clinic_id = :clinic2 AND patient_id = :patient)', $who + ['clinic2' => $clinicId]);
            $db->run('DELETE FROM waitlist_entries WHERE clinic_id = :clinic AND patient_id = :patient', $who);
            $db->run('DELETE FROM form_responses WHERE assignment_id IN (SELECT id FROM form_assignments WHERE clinic_id = :clinic AND patient_id = :patient)', $who);
            foreach (['form_assignments', 'notifications', 'appointments', 'privacy_requests', 'consents', 'exports'] as $table) {
                $db->run("DELETE FROM {$table} WHERE clinic_id = :clinic AND patient_id = :patient", $who);
            }
            $db->run('UPDATE patients SET possible_duplicate_of = NULL WHERE clinic_id = :clinic AND possible_duplicate_of = :patient', $who);
            $db->run('DELETE FROM patients WHERE clinic_id = :clinic AND id = :patient', $who);
        });
        // Earlier downloads on this server still hold the patient, so they go too.
        foreach ($files as $export) {
            @unlink($this->app->storage('exports/' . basename($export['file_path'])));
            if ($export['patient_id'] === null) {
                $this->app->exports()->update($export['id'], ['status' => 'expired', 'file_path' => null]);
            }
        }
    }

    public function closeAccount(array $clinic): void
    {
        $now = $this->app->clock()->now();
        $closes = $now->modify('+' . self::CLOSE_DAYS . ' days')->format(Clock::SQL);
        $this->app->db()->transaction(function () use ($clinic, $now, $closes): void {
            $this->app->clinics()->update($clinic['id'], ['status' => 'closed', 'closes_at' => $closes], $now->format(Clock::SQL));
            foreach ($this->app->memberships()->usersWithRoles($clinic['id'], ['owner']) as $owner) {
                $this->app->notifier()->toUser($owner['user_id'], 'account_closing', $owner['locale'], "account_closing:{$clinic['id']}:{$owner['user_id']}:{$closes}", ['date_utc' => $closes, 'link' => '/app/privacy'], $clinic['id']);
            }
        });
    }

    /** @return int clinics whose 90 days are over, now deleted */
    public function deleteClosed(): int
    {
        $rows = $this->app->db()->all("SELECT id FROM clinics WHERE status = 'closed' AND closes_at IS NOT NULL AND closes_at <= :now", ['now' => $this->app->clock()->sql()]);
        foreach ($rows as $row) {
            $this->deleteClinic($row['id']);
            $this->app->audit()->write('system', 'clinic.deleted', null, null, 'clinic', $row['id']);
        }

        return count($rows);
    }

    public function deleteClinic(int $clinicId): void
    {
        $db = $this->app->db();
        $clinic = $this->app->clinics()->find($clinicId);
        foreach ($this->app->exports()->withFiles($clinicId) as $export) {
            $this->app->exporter()->deleteFile($export);
        }
        do {
            $ids = array_column($db->all('SELECT id FROM patients WHERE clinic_id = :clinic LIMIT 200', ['clinic' => $clinicId]), 'id');
            foreach ($ids as $id) {
                $this->deletePatient($clinicId, $id);
            }
        } while ($ids !== []);
        $db->transaction(function () use ($db, $clinicId): void {
            $people = array_column($db->all('SELECT user_id FROM memberships WHERE clinic_id = :clinic', ['clinic' => $clinicId]), 'user_id');
            $db->run('DELETE FROM clinics WHERE id = :clinic', ['clinic' => $clinicId]);
            foreach ($people as $userId) {
                $db->run('DELETE FROM users WHERE id = :user AND is_platform_admin = 0 AND NOT EXISTS (SELECT 1 FROM memberships m WHERE m.user_id = users.id)', ['user' => $userId]);
            }
        });
        if ($clinic['logo_path'] !== null) {
            @unlink($this->app->storage('logos/' . basename($clinic['logo_path'])));
        }
    }
}
