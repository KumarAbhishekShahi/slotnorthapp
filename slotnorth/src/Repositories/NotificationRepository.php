<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class NotificationRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * @param array<string, mixed> $row
     * @return bool whether a new row was added
     */
    public function queue(array $row): bool
    {
        $columns = array_keys($row);

        return $this->db->run(
            'INSERT INTO notifications (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ') ON DUPLICATE KEY UPDATE id = id',
            $row,
        )->rowCount() === 1;
    }

    /** Stops messages whose link has been replaced, and forgets the link. */
    public function skipQueuedForUser(int $userId, string $template): void
    {
        $this->db->run(
            "UPDATE notifications SET status = 'skipped', params_enc = NULL WHERE user_id = :user AND template = :template AND status = 'queued'",
            ['user' => $userId, 'template' => $template],
        );
    }

    /** @param list<string> $templates fixed names from the code */
    public function skipQueuedForAppointment(int $clinicId, int $appointmentId, array $templates): void
    {
        $names = implode(',', array_map(static fn (string $name) => "'" . preg_replace('/[^a-z_]/', '', $name) . "'", $templates));
        $this->db->run(
            "UPDATE notifications SET status = 'skipped', params_enc = NULL WHERE clinic_id = :clinic AND appointment_id = :appointment AND status = 'queued' AND template IN ({$names})",
            ['clinic' => $clinicId, 'appointment' => $appointmentId],
        );
    }

    /**
     * Claims due messages for this run. Another run at the same moment cannot claim the same rows.
     *
     * @return list<array<string, mixed>>
     */
    public function claim(int $limit, string $now, string $lockedUntil): array
    {
        return $this->db->transaction(function () use ($limit, $now, $lockedUntil): array {
            $rows = $this->db->all(
                "SELECT * FROM notifications
                  WHERE (status = 'queued' AND send_after <= :now1) OR (status = 'sending' AND locked_until < :now2)
                  ORDER BY send_after, id LIMIT {$limit} FOR UPDATE",
                ['now1' => $now, 'now2' => $now],
            );
            foreach ($rows as $row) {
                $this->db->run("UPDATE notifications SET status = 'sending', locked_until = :until, attempts = attempts + 1 WHERE id = :id", ['until' => $lockedUntil, 'id' => $row['id']]);
            }

            return $rows;
        });
    }

    /** @param array<string, mixed> $values */
    public function update(int $id, array $values): void
    {
        $this->db->update('notifications', $values, 'id = :id', ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(int $clinicId, int $patientId): array
    {
        return $this->db->all(
            'SELECT id, channel, template, status, sent_at, send_after, last_error FROM notifications WHERE clinic_id = :clinic AND patient_id = :patient ORDER BY id DESC LIMIT 50',
            ['clinic' => $clinicId, 'patient' => $patientId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function ofAppointment(int $clinicId, int $appointmentId): array
    {
        return $this->db->all(
            'SELECT id, channel, template, status, sent_at, send_after, last_error FROM notifications WHERE clinic_id = :clinic AND appointment_id = :appointment AND patient_id IS NOT NULL ORDER BY id DESC',
            ['clinic' => $clinicId, 'appointment' => $appointmentId],
        );
    }

    public function smsSegments(int $clinicId, string $from, string $to): int
    {
        return (int) $this->db->value(
            "SELECT COALESCE(SUM(segments), 0) FROM notifications WHERE clinic_id = :clinic AND channel = 'sms' AND sent_at >= :from AND sent_at < :to",
            ['clinic' => $clinicId, 'from' => $from, 'to' => $to],
        );
    }

    /** @return array<string, mixed>|null */
    public function findByProvider(string $providerId): ?array
    {
        return $this->db->row('SELECT * FROM notifications WHERE provider_id = :provider', ['provider' => $providerId]);
    }
}
