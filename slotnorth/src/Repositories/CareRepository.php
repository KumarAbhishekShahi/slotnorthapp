<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Notes, scores, exercises, messages, feedback, locations and connections. Demo mode only. */
final class CareRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /** @return list<array<string, mixed>> newest first */
    public function notes(int $clinicId, int $patientId): array
    {
        return $this->db->all('SELECT * FROM clinical_notes WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY created_at DESC, id DESC', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    /** @return array<string, mixed>|null */
    public function note(int $clinicId, int $patientId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM clinical_notes WHERE clinic_id = :clinic AND patient_id = :patient AND id = :id', ['clinic' => $clinicId, 'patient' => $patientId, 'id' => $id]);
    }

    public function addNote(int $clinicId, int $patientId, string $author, string $body, string $now, ?string $signed = null): int
    {
        return $this->db->insert('clinical_notes', ['clinic_id' => $clinicId, 'patient_id' => $patientId, 'author_name' => $author, 'body_enc' => $body, 'signed_at' => $signed, 'created_at' => $now, 'updated_at' => $now]);
    }

    /** A signed note can no longer be changed. */
    public function saveNote(int $clinicId, int $id, string $body, ?string $signed, string $now): bool
    {
        return $this->db->run('UPDATE clinical_notes SET body_enc = :body, signed_at = :signed, updated_at = :now WHERE clinic_id = :clinic AND id = :id AND signed_at IS NULL', ['body' => $body, 'signed' => $signed, 'now' => $now, 'clinic' => $clinicId, 'id' => $id])->rowCount() === 1;
    }

    /** @return list<array<string, mixed>> oldest first */
    public function scores(int $clinicId, int $patientId): array
    {
        return $this->db->all('SELECT pain, function_score, measured_on FROM outcome_scores WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY measured_on, id LIMIT 60', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    public function addScore(int $clinicId, int $patientId, int $pain, int $function, string $date): void
    {
        $this->db->insert('outcome_scores', ['clinic_id' => $clinicId, 'patient_id' => $patientId, 'pain' => $pain, 'function_score' => $function, 'measured_on' => $date]);
    }

    /** @return list<array<string, mixed>> */
    public function exercises(int $clinicId, int $patientId): array
    {
        return $this->db->all('SELECT * FROM exercises WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY id', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    public function setExercise(int $clinicId, int $patientId, string $exercise, int $repeats, string $now): void
    {
        $this->db->run('INSERT INTO exercises (clinic_id, patient_id, exercise, repeats, created_at) VALUES (:clinic, :patient, :exercise, :repeats, :now) ON DUPLICATE KEY UPDATE repeats = :again', ['clinic' => $clinicId, 'patient' => $patientId, 'exercise' => $exercise, 'repeats' => $repeats, 'now' => $now, 'again' => $repeats]);
    }

    public function removeExercise(int $clinicId, int $patientId, int $id): void
    {
        $this->db->run('DELETE FROM exercises WHERE clinic_id = :clinic AND patient_id = :patient AND id = :id', ['clinic' => $clinicId, 'patient' => $patientId, 'id' => $id]);
    }

    public function saveDays(int $clinicId, int $patientId, int $id, string $days): void
    {
        $this->db->run('UPDATE exercises SET days_done = :days WHERE clinic_id = :clinic AND patient_id = :patient AND id = :id', ['days' => $days, 'clinic' => $clinicId, 'patient' => $patientId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> oldest first */
    public function messages(int $clinicId, int $patientId): array
    {
        return $this->db->all('SELECT * FROM patient_messages WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY id DESC LIMIT 100', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    public function addMessage(int $clinicId, int $patientId, string $author, string $name, string $body, string $now, ?string $read = null): void
    {
        $this->db->insert('patient_messages', ['clinic_id' => $clinicId, 'patient_id' => $patientId, 'author' => $author, 'author_name' => $name, 'body_enc' => $body, 'read_at' => $read, 'created_at' => $now]);
    }

    public function markRead(int $clinicId, int $patientId, string $author, string $now): void
    {
        $this->db->run('UPDATE patient_messages SET read_at = :now WHERE clinic_id = :clinic AND patient_id = :patient AND author = :author AND read_at IS NULL', ['now' => $now, 'clinic' => $clinicId, 'patient' => $patientId, 'author' => $author]);
    }

    public function unread(int $clinicId): int
    {
        return (int) $this->db->value("SELECT COUNT(DISTINCT patient_id) FROM patient_messages WHERE clinic_id = :clinic AND author = 'patient' AND read_at IS NULL", ['clinic' => $clinicId]);
    }

    /** One row for each patient with messages. @return list<array<string, mixed>> */
    public function conversations(int $clinicId): array
    {
        return $this->db->all(
            "SELECT t.id, t.first_name, t.last_name, m.body_enc, m.author, m.created_at,
                    (SELECT COUNT(*) FROM patient_messages u WHERE u.patient_id = t.id AND u.author = 'patient' AND u.read_at IS NULL) AS unread
               FROM patient_messages m JOIN patients t ON t.id = m.patient_id AND t.clinic_id = m.clinic_id
              WHERE m.clinic_id = :clinic AND m.id IN (SELECT MAX(id) FROM patient_messages WHERE clinic_id = :same GROUP BY patient_id)
              ORDER BY m.id DESC LIMIT 100",
            ['clinic' => $clinicId, 'same' => $clinicId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function locations(int $clinicId): array
    {
        return $this->db->all('SELECT * FROM locations WHERE clinic_id = :clinic ORDER BY sort_order, id', ['clinic' => $clinicId]);
    }

    /** @param array<string, mixed> $values */
    public function addLocation(int $clinicId, array $values): void
    {
        $this->db->insert('locations', ['clinic_id' => $clinicId] + $values);
    }

    /** @return array<string, array<string, mixed>> service => row */
    public function connections(int $clinicId): array
    {
        return array_column($this->db->all('SELECT service, synced_at, items FROM connections WHERE clinic_id = :clinic', ['clinic' => $clinicId]), null, 'service');
    }

    public function connect(int $clinicId, string $service, int $items, string $now): void
    {
        $this->db->run('INSERT INTO connections (clinic_id, service, synced_at, items) VALUES (:clinic, :service, :now, :items) ON DUPLICATE KEY UPDATE synced_at = VALUES(synced_at), items = VALUES(items)', ['clinic' => $clinicId, 'service' => $service, 'now' => $now, 'items' => $items]);
    }

    public function disconnect(int $clinicId, string $service): void
    {
        $this->db->run('DELETE FROM connections WHERE clinic_id = :clinic AND service = :service', ['clinic' => $clinicId, 'service' => $service]);
    }

    public function addFeedback(int $clinicId, int $appointmentId, int $stars, ?string $comment, string $now): void
    {
        $this->db->run('INSERT INTO visit_feedback (clinic_id, appointment_id, stars, comment_enc, created_at) VALUES (:clinic, :appointment, :stars, :comment, :now) ON DUPLICATE KEY UPDATE stars = VALUES(stars), comment_enc = VALUES(comment_enc)', ['clinic' => $clinicId, 'appointment' => $appointmentId, 'stars' => $stars, 'comment' => $comment, 'now' => $now]);
    }

    /** @return list<array<string, mixed>> */
    public function feedback(int $clinicId, int $limit = 6): array
    {
        return $this->db->all('SELECT stars, comment_enc, created_at FROM visit_feedback WHERE clinic_id = :clinic ORDER BY created_at DESC, id DESC LIMIT ' . $limit, ['clinic' => $clinicId]);
    }

    /** @return list<int> appointments already rated */
    public function rated(int $clinicId, int $patientId): array
    {
        return array_column($this->db->all('SELECT f.appointment_id FROM visit_feedback f JOIN appointments a ON a.id = f.appointment_id WHERE f.clinic_id = :clinic AND a.patient_id = :patient', ['clinic' => $clinicId, 'patient' => $patientId]), 'appointment_id');
    }

    public function startCall(int $clinicId, ?int $patientId, string $channel, string $locale, string $transcript, string $now, string $outcome = 'open'): int
    {
        return $this->db->insert('agent_calls', ['clinic_id' => $clinicId, 'patient_id' => $patientId, 'channel' => $channel, 'locale' => $locale, 'outcome' => $outcome, 'transcript_enc' => $transcript, 'started_at' => $now, 'updated_at' => $now]);
    }

    public function saveCall(int $clinicId, int $id, ?int $patientId, string $outcome, string $transcript, string $now): void
    {
        $this->db->run('UPDATE agent_calls SET patient_id = :patient, outcome = :outcome, transcript_enc = :transcript, updated_at = :now WHERE clinic_id = :clinic AND id = :id', ['patient' => $patientId, 'outcome' => $outcome, 'transcript' => $transcript, 'now' => $now, 'clinic' => $clinicId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function calls(int $clinicId): array
    {
        return $this->db->all('SELECT c.id, c.channel, c.locale, c.outcome, c.started_at, c.updated_at, t.first_name, t.last_name FROM agent_calls c LEFT JOIN patients t ON t.id = c.patient_id AND t.clinic_id = c.clinic_id WHERE c.clinic_id = :clinic ORDER BY c.id DESC LIMIT 100', ['clinic' => $clinicId]);
    }

    /** @return array<string, mixed>|null */
    public function call(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT c.*, t.first_name, t.last_name FROM agent_calls c LEFT JOIN patients t ON t.id = c.patient_id AND t.clinic_id = c.clinic_id WHERE c.clinic_id = :clinic AND c.id = :id', ['clinic' => $clinicId, 'id' => $id]);
    }
}
