<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use RuntimeException;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Csv;
use SlotNorth\Core\Ids;
use Throwable;
use ZipArchive;

/** Builds a ZIP with a CSV and a JSON file for each kind of record, and a document for each submitted form. */
final class Exporter
{
    private const BATCH = 200;
    public const KEEP_DAYS = 7;

    public function __construct(private readonly App $app)
    {
    }

    /** Builds one waiting export. Null when there is none. */
    public function buildNext(): ?bool
    {
        $export = $this->app->exports()->claim();
        if ($export === null) {
            return null;
        }
        $name = Ids::publicId() . '.zip';
        $work = $this->app->storage('exports/' . Ids::publicId());
        try {
            mkdir($work, 0700);
            $this->build($export, $work, $this->app->storage('exports/' . $name));
            $now = $this->app->clock()->now();
            $this->app->exports()->update($export['id'], [
                'status' => 'ready', 'file_path' => $name, 'size_bytes' => filesize($this->app->storage('exports/' . $name)),
                'expires_at' => $now->modify('+' . self::KEEP_DAYS . ' days')->format(Clock::SQL),
            ]);
            $user = $export['requested_by'] === null ? null : $this->app->users()->find($export['requested_by']);
            if ($user !== null) {
                $this->app->notifier()->toUser($user['id'], 'export_ready', $user['locale'], 'export_ready:' . $export['id'], ['link' => '/app/privacy#exports'], $export['clinic_id']);
            }

            return true;
        } catch (Throwable $error) {
            $this->app->logger()->error($error, Ids::reference(), 'export ' . $export['id']);
            $this->app->exports()->update($export['id'], ['status' => 'failed']);
            @unlink($this->app->storage('exports/' . $name));

            return false;
        } finally {
            foreach (glob($work . '/{,forms/}*', GLOB_BRACE) ?: [] as $file) {
                is_file($file) && unlink($file);
            }
            @rmdir($work . '/forms');
            @rmdir($work);
        }
    }

    private function build(array $export, string $work, string $target): void
    {
        $clinicId = $export['clinic_id'];
        $patientId = $export['patient_id'];
        $files = [];
        foreach ($this->tables($patientId !== null) as $name => [$sql, $change]) {
            $files[] = $this->table($work, $name, $sql, $change, $clinicId, $patientId);
        }
        $documents = $this->forms($work, $clinicId, $patientId);
        $readme = "SlotNorth export\r\nMade: {$this->app->clock()->sql()} UTC\r\n\r\nEvery table is here twice: .csv for spreadsheets and .json for software.\r\n"
            . "Times are in UTC. In the .csv files, a leading ' marks text that a spreadsheet might take for a formula.\r\nThe forms folder has a document for each submitted form.\r\n";
        file_put_contents($work . '/README.txt', $readme);

        $zip = new ZipArchive();
        if ($zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('The export file could not be made.');
        }
        $zip->addFile($work . '/README.txt', 'README.txt');
        foreach ($files as $name) {
            $zip->addFile("$work/$name.csv", "$name.csv");
            $zip->addFile("$work/$name.json", "$name.json");
        }
        foreach ($documents as $document) {
            $zip->addFile("$work/forms/$document", "forms/$document");
        }
        if (!$zip->close()) {
            throw new RuntimeException('The export file could not be saved.');
        }
        chmod($target, 0600);
    }

    /**
     * Each query names its columns, so nothing internal slips in, and takes :clinic, :after and, for one patient, :patient.
     *
     * @return array<string, array{0: string, 1: callable|null}>
     */
    private function tables(bool $onePatient): array
    {
        $own = $onePatient ? ' AND x.patient_id = :patient' : '';
        $crypto = $this->app->crypto();
        $patients = static function (array $row) use ($crypto): array {
            $row['date_of_birth'] = $crypto->decrypt($row['date_of_birth']);
            $row['staff_note'] = $row['staff_note'] === null ? null : $crypto->decrypt($row['staff_note']);

            return $row;
        };
        $requests = static function (array $row) use ($crypto): array {
            $row['details'] = $row['details'] === null ? null : $crypto->decrypt($row['details']);

            return $row;
        };
        $tables = [
            'patients' => ['SELECT x.id, x.first_name, x.last_name, x.preferred_name, x.date_of_birth_enc AS date_of_birth, x.email, x.phone, x.locale AS language, x.contact_name, x.contact_relationship, x.notes_enc AS staff_note, x.email_opt_out, x.sms_opt_in, x.last_visit_at, x.retain_until, x.created_at FROM patients x WHERE x.clinic_id = :clinic AND x.id > :after AND x.deleted_at IS NULL' . ($onePatient ? ' AND x.id = :patient' : ''), $patients],
            'appointments' => ['SELECT x.id, x.patient_id, p.display_name AS practitioner, s.name_en AS service, x.starts_at, x.ends_at, x.status, x.source, x.cancelled_by, x.cancel_reason, x.cancelled_at, x.late_cancel, x.created_at FROM appointments x JOIN practitioners p ON p.id = x.practitioner_id AND p.clinic_id = x.clinic_id JOIN services s ON s.id = x.service_id AND s.clinic_id = x.clinic_id WHERE x.clinic_id = :clinic AND x.id > :after' . $own, null],
            'appointment_events' => ['SELECT e.id, e.appointment_id, e.event, e.actor, u.full_name AS staff_name, e.from_value, e.to_value, e.created_at FROM appointment_events e JOIN appointments x ON x.id = e.appointment_id LEFT JOIN users u ON u.id = e.user_id WHERE x.clinic_id = :clinic AND e.id > :after' . $own, null],
            'waitlist' => ['SELECT x.id, x.patient_id, s.name_en AS service, x.date_from, x.date_to, x.weekdays, x.day_part, x.offers_sent, x.status, x.created_at FROM waitlist_entries x JOIN services s ON s.id = x.service_id AND s.clinic_id = x.clinic_id WHERE x.clinic_id = :clinic AND x.id > :after' . $own, null],
            'consents' => ['SELECT x.id, x.patient_id, x.kind, x.action, x.wording_version, x.locale AS language, x.created_at FROM consents x WHERE x.clinic_id = :clinic AND x.id > :after' . $own, null],
            'messages' => ['SELECT x.id, x.patient_id, x.appointment_id, x.channel, x.template, x.locale AS language, x.status, x.sent_at, x.created_at FROM notifications x WHERE x.clinic_id = :clinic AND x.id > :after AND x.patient_id IS NOT NULL' . $own, null],
            'forms' => ['SELECT x.id, x.patient_id, x.appointment_id, t.name AS form, v.version, x.status, x.locale AS language, x.submitted_at, x.reviewed_at, x.created_at FROM form_assignments x JOIN form_versions v ON v.id = x.form_version_id JOIN form_templates t ON t.id = v.template_id WHERE x.clinic_id = :clinic AND x.id > :after' . $own, null],
            'privacy_requests' => ['SELECT x.id, x.patient_id, x.kind, x.status, x.detail_enc AS details, x.due_at, x.decision_note, x.completed_at, x.created_at FROM privacy_requests x WHERE x.clinic_id = :clinic AND x.id > :after' . $own, $requests],
        ];
        if ($onePatient) {
            return $tables;
        }

        return $tables + [
            'clinic' => ['SELECT x.id, x.name, x.slug, x.address_line, x.city, x.province, x.postal_code, x.phone, x.email, x.timezone, x.cancellation_policy_en, x.cancellation_policy_fr, x.privacy_contact_name, x.privacy_contact_email, x.retention_years, x.created_at FROM clinics x WHERE x.id = :clinic AND x.id > :after', null],
            'practitioners' => ['SELECT x.id, x.display_name, x.title_en, x.title_fr, x.languages, x.accepts_online, x.active FROM practitioners x WHERE x.clinic_id = :clinic AND x.id > :after', null],
            'services' => ['SELECT x.id, x.name_en, x.name_fr, x.description_en, x.description_fr, x.duration_min, x.buffer_min, x.price_cents, x.tax_note, x.bookable_online, x.active FROM services x WHERE x.clinic_id = :clinic AND x.id > :after', null],
            'weekly_hours' => ['SELECT x.id, x.practitioner_id, x.weekday, x.start_local, x.end_local FROM availability_rules x WHERE x.clinic_id = :clinic AND x.id > :after', null],
            'closures_and_extra_hours' => ['SELECT x.id, x.practitioner_id, x.kind, x.starts_at, x.ends_at, x.label FROM availability_exceptions x WHERE x.clinic_id = :clinic AND x.id > :after', null],
            'team' => ['SELECT x.id, u.full_name, u.email, x.role, x.status FROM memberships x JOIN users u ON u.id = x.user_id WHERE x.clinic_id = :clinic AND x.id > :after', null],
            'audit_log' => ['SELECT x.id, u.full_name AS person, x.actor, x.action, x.subject_type, x.subject_id, x.detail, x.ip_truncated, x.created_at FROM audit_log x LEFT JOIN users u ON u.id = x.user_id WHERE x.clinic_id = :clinic AND x.id > :after', null],
        ];
    }

    /** Reads and writes 200 rows at a time, so memory use does not grow with the clinic. */
    private function table(string $work, string $name, string $sql, ?callable $change, int $clinicId, ?int $patientId): string
    {
        $csv = fopen("$work/$name.csv", 'wb');
        $json = fopen("$work/$name.json", 'wb');
        fwrite($csv, Csv::BOM);
        fwrite($json, '[');
        $after = 0;
        $first = true;
        $order = str_starts_with($sql, 'SELECT e.') ? 'e.id' : 'x.id';
        do {
            $rows = $this->app->db()->all($sql . " ORDER BY {$order} LIMIT " . self::BATCH, ['clinic' => $clinicId, 'after' => $after] + ($patientId === null ? [] : ['patient' => $patientId]));
            foreach ($rows as $row) {
                $after = $row['id'];
                $row = $change === null ? $row : $change($row);
                if ($first) {
                    fwrite($csv, Csv::line(array_keys($row)));
                }
                fwrite($csv, Csv::line(array_values($row)));
                fwrite($json, ($first ? "\n" : ",\n") . json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                $first = false;
            }
        } while (count($rows) === self::BATCH);
        fwrite($json, "\n]\n");
        fclose($csv);
        fclose($json);

        return $name;
    }

    /** @return list<string> file names */
    private function forms(string $work, int $clinicId, ?int $patientId): array
    {
        mkdir($work . '/forms', 0700);
        $names = [];
        $after = 0;
        do {
            $ids = array_column($this->app->db()->all(
                "SELECT id FROM form_assignments WHERE clinic_id = :clinic AND id > :after AND status IN ('submitted', 'reviewed')" . ($patientId === null ? '' : ' AND patient_id = :patient') . ' ORDER BY id LIMIT ' . self::BATCH,
                ['clinic' => $clinicId, 'after' => $after] + ($patientId === null ? [] : ['patient' => $patientId]),
            ), 'id');
            foreach ($ids as $id) {
                $after = $id;
                $form = $this->app->forms()->assignment($clinicId, $id);
                $document = $this->app->formDocument()->make($form, $this->app->clinics()->find($clinicId)['default_locale']);
                $base = "form-{$id}-patient-{$form['patient_id']}";
                file_put_contents("$work/forms/$base.{$document['type']}", $document['body']);
                $answers = ['form' => $form['template_name'], 'version' => $form['version'], 'language' => $form['locale'], 'answers' => $this->app->formService()->answers($form), 'signed_name' => $form['signed_name'], 'submitted_at' => $form['submitted_at']];
                file_put_contents("$work/forms/$base.json", json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                array_push($names, "$base.{$document['type']}", "$base.json");
            }
        } while (count($ids) === self::BATCH);

        return $names;
    }

    /** @return int files deleted */
    public function deleteExpired(): int
    {
        $rows = $this->app->exports()->expired($this->app->clock()->sql());
        foreach ($rows as $row) {
            $this->deleteFile($row);
        }

        return count($rows);
    }

    public function deleteFile(array $export): void
    {
        if ($export['file_path'] !== null) {
            @unlink($this->app->storage('exports/' . basename($export['file_path'])));
        }
        $this->app->exports()->update($export['id'], ['status' => 'expired', 'file_path' => null]);
    }
}
