<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

final class Reminders
{
    private const STOP_WORDS = ['STOP', 'ARRET', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'];
    private const WARN_AT = [80, 100];

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Queues every reminder that is due, for all clinics. Times come from the clinic's settings at this
     * moment. A visit booked after its reminder was due gets none, because the confirmation just went out.
     *
     * @return int how many were added
     */
    public function queueDue(): int
    {
        $now = $this->app->clock()->sql();
        $added = 0;
        foreach (['email' => 'c.reminder_email_hours', 'sms' => 'c.reminder_sms_hours'] as $channel => $hours) {
            $rows = $this->app->db()->all(
                "SELECT a.id, a.clinic_id, a.patient_id, a.starts_at, a.locale FROM appointments a
                   JOIN clinics c ON c.id = a.clinic_id AND c.status <> 'closed'
                   JOIN patients t ON t.id = a.patient_id AND t.clinic_id = a.clinic_id
                  WHERE a.status = 'booked' AND a.starts_at > :now1 AND a.starts_at <= :now2 + INTERVAL {$hours} HOUR
                    AND a.created_at <= a.starts_at - INTERVAL {$hours} HOUR AND "
                . ($channel === 'sms' ? 't.sms_opt_in = 1 AND t.phone IS NOT NULL' : 't.email_opt_out = 0 AND t.email IS NOT NULL'),
                ['now1' => $now, 'now2' => $now],
            );
            foreach ($rows as $row) {
                $template = 'reminder_' . $channel;
                $added += $this->app->notifier()->toPatient($row['clinic_id'], $row['patient_id'], $row['id'], $channel, $template, $row['locale'], "{$template}:{$row['id']}:{$row['starts_at']}", ['start' => $row['starts_at']]) ? 1 : 0;
            }
        }

        return $added + $this->queueFormReminders($now) + $this->app->privacy()->remindOwners();
    }

    /** 24 hours before the visit, when the form is not submitted. */
    private function queueFormReminders(string $now): int
    {
        $added = 0;
        $rows = $this->app->db()->all(
            "SELECT f.id AS form_id, a.id, a.clinic_id, a.patient_id, a.starts_at, a.locale FROM form_assignments f
               JOIN appointments a ON a.id = f.appointment_id AND a.clinic_id = f.clinic_id
               JOIN clinics c ON c.id = a.clinic_id AND c.status <> 'closed'
              WHERE f.status IN ('sent', 'in_progress') AND f.dob_attempts < :most AND a.status = 'booked'
                AND a.starts_at > :now1 AND a.starts_at <= :now2 + INTERVAL 24 HOUR AND f.created_at <= a.starts_at - INTERVAL 24 HOUR",
            ['most' => Forms::MAX_ATTEMPTS, 'now1' => $now, 'now2' => $now],
        );
        foreach ($rows as $row) {
            $added += $this->app->notifier()->toPatient($row['clinic_id'], $row['patient_id'], $row['id'], 'email', 'form_reminder', $row['locale'], "form_reminder:{$row['form_id']}:{$row['starts_at']}", ['form_id' => $row['form_id'], 'start' => $row['starts_at']]) ? 1 : 0;
        }

        return $added;
    }

    /** Is there room for this many parts in the clinic's plan this month? */
    public function mayText(int $clinicId, int $segments): bool
    {
        if ($this->used($clinicId) + $segments <= $this->app->billing()->limits($clinicId)['sms_segments']) {
            return true;
        }
        $this->warn($clinicId, 100);

        return false;
    }

    public function used(int $clinicId): int
    {
        [$from, $to] = $this->month($clinicId);

        return $this->app->notifications()->smsSegments($clinicId, $from, $to);
    }

    /** Tells the owners once at 80% and once at 100%. */
    public function warnAboutTexts(int $clinicId): void
    {
        $percent = $this->used($clinicId) * 100 / $this->app->billing()->limits($clinicId)['sms_segments'];
        foreach (self::WARN_AT as $level) {
            if ($percent >= $level) {
                $this->warn($clinicId, $level);
            }
        }
    }

    private function warn(int $clinicId, int $percent): void
    {
        $month = $this->month($clinicId)[0];
        foreach ($this->app->memberships()->usersWithRoles($clinicId, ['owner']) as $owner) {
            $this->app->notifier()->toUser($owner['user_id'], 'sms_limit_warning', $owner['locale'], "sms_limit:{$clinicId}:{$owner['user_id']}:{$month}:{$percent}", ['percent' => $percent], $clinicId);
        }
    }

    /** @return array{0: string, 1: string} this calendar month where the clinic is, in UTC */
    private function month(int $clinicId): array
    {
        $zone = new DateTimeZone($this->app->clinics()->find($clinicId)['timezone']);
        $first = $this->app->clock()->now()->setTimezone($zone)->modify('first day of this month midnight');
        $utc = new DateTimeZone('UTC');

        return [$first->setTimezone($utc)->format(Clock::SQL), $first->modify('+1 month')->setTimezone($utc)->format(Clock::SQL)];
    }

    public static function isStop(string $text): bool
    {
        $word = strtoupper((string) transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC', trim($text, " \t\r\n.!\"'«»")));

        return in_array($word, self::STOP_WORDS, true);
    }

    /** A texted STOP covers every record with that number. */
    public function stopNumber(string $phone): int
    {
        $stopped = 0;
        foreach ($this->app->patients()->withPhone($phone) as $patient) {
            if ($patient['sms_opt_in'] === 1) {
                $this->stopTexts($patient['clinic_id'], $patient['id'], $patient['locale'], '');
                $stopped++;
            }
        }

        return $stopped;
    }

    public function stopTexts(int $clinicId, int $patientId, string $locale, string $ip): void
    {
        $this->app->db()->transaction(function () use ($clinicId, $patientId, $locale, $ip): void {
            $this->app->patientRecords()->chooseTexts($clinicId, $patientId, false, $locale, $ip);
            $this->app->db()->run("UPDATE notifications SET status = 'skipped', params_enc = NULL WHERE clinic_id = :clinic AND patient_id = :patient AND channel = 'sms' AND status = 'queued'", ['clinic' => $clinicId, 'patient' => $patientId]);
            $this->app->audit()->write('patient', 'consent.texts_stopped', $clinicId, null, 'patient', $patientId, [], $ip);
        });
    }
}
