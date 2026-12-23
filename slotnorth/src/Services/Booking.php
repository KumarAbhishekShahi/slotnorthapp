<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Ids;

/** Every change to an appointment goes through here, under the lock from section 8. */
final class Booking
{
    public const MAX_FUTURE_ONLINE = 3;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * A visitor books online.
     *
     * @param array<string, mixed> $data from Patients::read
     * @return array<string, mixed> the appointment
     */
    public function bookOnline(array $clinic, array $service, int $practitionerId, int $start, array $data, string $submissionKey, string $locale, string $ip): array
    {
        $key = hash('sha256', $clinic['id'] . '|' . $submissionKey);

        return $this->locked($clinic['id'], $practitionerId, function () use ($clinic, $service, $practitionerId, $start, $data, $key, $locale, $ip): array {
            $again = $this->app->appointments()->findByIdempotencyKey($clinic['id'], $key);
            if ($again !== null) {
                return $this->app->appointments()->find($clinic['id'], $again['id']);
            }
            if (!$this->app->availability()->isOpen($clinic, $service, $practitionerId, $start)) {
                throw new BookingRefused('taken');
            }
            if ($this->app->appointments()->futureOnlineByEmail($clinic['id'], $data['email'], $this->app->clock()->sql()) >= self::MAX_FUTURE_ONLINE) {
                throw new BookingRefused('too_many');
            }
            $patient = $this->app->patientRecords()->findOrCreate($clinic['id'], $data, $locale);
            $this->app->consents()->forPatient($clinic['id'], $patient['id'], 'privacy_notice', true, $this->app->content()->version('privacy'), $locale, $ip, $this->app->clock()->sql());
            $this->app->patientRecords()->chooseTexts($clinic['id'], $patient['id'], $data['sms'], $locale, $ip);
            $appointment = $this->insert($clinic, $service, $practitionerId, $start, $patient['id'], 'online', $locale, 'patient', null, $key);
            $this->confirm($clinic, $appointment, 'booking_confirmed');
            $this->tellPractitioner($clinic, $appointment);
            $this->app->audit()->write('patient', 'appointment.created', $clinic['id'], null, 'appointment', $appointment['id'], ip: $ip);

            return $appointment;
        });
    }

    /** Staff may book outside hours, but nobody can book over another appointment. @return array<string, mixed> */
    public function bookByStaff(array $clinic, array $service, int $practitionerId, int $start, int $patientId, int $userId, bool $confirm): array
    {
        return $this->locked($clinic['id'], $practitionerId, function () use ($clinic, $service, $practitionerId, $start, $patientId, $userId, $confirm): array {
            $this->mustBeFree($practitionerId, $start, $service);
            $patient = $this->app->patients()->find($clinic['id'], $patientId);
            $appointment = $this->insert($clinic, $service, $practitionerId, $start, $patientId, 'staff', $patient['locale'], 'staff', $userId, null);
            if ($confirm) {
                $this->confirm($clinic, $appointment, 'booking_confirmed');
            }

            return $appointment;
        });
    }

    /** Someone accepts a waitlist offer. Runs inside the caller's lock on the practitioner. @return array<string, mixed> */
    public function bookFromOffer(array $clinic, array $service, array $offer, array $entry): array
    {
        $this->mustBeFree($offer['practitioner_id'], Availability::unix($offer['starts_at']), $service, 0, $offer['id'], $offer['blocks_until']);

        return $this->insert($clinic, $service, $offer['practitioner_id'], Availability::unix($offer['starts_at']), $entry['patient_id'], 'waitlist', $entry['locale'], 'patient', null, null, $offer);
    }

    /** A patient moves their own visit. Not offered after the cutoff. @return array<string, mixed> */
    public function moveByPatient(array $clinic, array $appointment, int $start, string $ip): array
    {
        $service = $this->app->services()->find($clinic['id'], $appointment['service_id']);

        return $this->locked($clinic['id'], $appointment['practitioner_id'], function () use ($clinic, $appointment, $service, $start, $ip): array {
            $current = $this->app->appointments()->find($clinic['id'], $appointment['id']);
            if ($current['status'] !== 'booked' || $this->isLate($clinic, $current)) {
                throw new BookingRefused('late');
            }
            if (!$this->app->availability()->isOpen($clinic, $service, $current['practitioner_id'], $start, true, $current['id'])) {
                throw new BookingRefused('taken');
            }
            $moved = $this->move($clinic, $current, $service, $current['practitioner_id'], $start, 'patient', null);
            $this->app->audit()->write('patient', 'appointment.moved', $clinic['id'], null, 'appointment', $current['id'], ['starts_at'], $ip);

            return $moved;
        });
    }

    /** @return array<string, mixed> */
    public function moveByStaff(array $clinic, array $appointment, int $practitionerId, int $start, int $userId, bool $confirm): array
    {
        $service = $this->app->services()->find($clinic['id'], $appointment['service_id']);

        return $this->locked($clinic['id'], $practitionerId, function () use ($clinic, $appointment, $service, $practitionerId, $start, $userId, $confirm): array {
            $current = $this->app->appointments()->find($clinic['id'], $appointment['id']);
            if ($current['status'] !== 'booked') {
                throw new BookingRefused('ended');
            }
            $this->mustBeFree($practitionerId, $start, $service, $current['id']);

            return $this->move($clinic, $current, $service, $practitionerId, $start, 'staff', $userId, $confirm);
        });
    }

    /** @param string $by patient or clinic */
    public function cancel(array $clinic, array $appointment, string $by, string $reason, ?int $userId, string $ip, bool $tell = true): void
    {
        $this->locked($clinic['id'], $appointment['practitioner_id'], function () use ($clinic, $appointment, $by, $reason, $userId, $ip, $tell): void {
            $current = $this->app->appointments()->find($clinic['id'], $appointment['id']);
            if ($current['status'] === 'cancelled') {
                throw new BookingRefused('ended');
            }
            $now = $this->app->clock()->sql();
            $this->app->appointments()->update($clinic['id'], $current['id'], [
                'status' => 'cancelled',
                'cancelled_by' => $by,
                'cancel_reason' => $reason === '' ? null : $reason,
                'cancelled_at' => $now,
                'late_cancel' => $by === 'patient' && $this->isLate($clinic, $current) ? 1 : 0,
                'link_version' => $current['link_version'] + 1,
                'updated_at' => $now,
            ]);
            $this->app->appointments()->addEvent($current['id'], 'cancelled', $by === 'patient' ? 'patient' : 'staff', $userId, $current['status'], 'cancelled', $now);
            $this->app->notifications()->skipQueuedForAppointment($clinic['id'], $current['id'], ['reminder_email', 'reminder_sms', 'form_request', 'form_reminder', 'booking_confirmed', 'booking_changed']);
            foreach ($this->app->forms()->ofAppointment($clinic['id'], $current['id']) as $form) {
                if (in_array($form['status'], ['sent', 'in_progress'], true)) {
                    $this->app->forms()->updateAssignment($clinic['id'], $form['id'], ['status' => 'void']);
                }
            }
            if ($tell) {
                $this->app->notifier()->toPatient($clinic['id'], $current['patient_id'], $current['id'], 'email', 'booking_cancelled', $current['locale'], 'booking_cancelled:' . $current['id']);
            }
            $this->app->audit()->write($by === 'patient' ? 'patient' : 'staff', 'appointment.cancelled', $clinic['id'], $userId, 'appointment', $current['id'], [], $ip);
        });
    }

    /** Arrived, completed, missed, or back to booked. */
    public function setStatus(array $clinic, array $appointment, string $status, int $userId): void
    {
        if (!in_array($status, $this->allowedStatuses($clinic, $appointment), true)) {
            throw new BookingRefused('not_allowed');
        }
        $this->app->db()->transaction(function () use ($clinic, $appointment, $status, $userId): void {
            $now = $this->app->clock()->sql();
            $this->app->appointments()->update($clinic['id'], $appointment['id'], ['status' => $status, 'updated_at' => $now]);
            $this->app->appointments()->addEvent($appointment['id'], 'status_changed', 'staff', $userId, $appointment['status'], $status, $now);
            $this->app->patientRecords()->refreshVisits($clinic, $appointment['patient_id']);
        });
    }

    /** "Missed" and "completed" only after the start; corrections until midnight at the end of the next day. @return list<string> */
    public function allowedStatuses(array $clinic, array $appointment): array
    {
        if ($appointment['status'] === 'cancelled') {
            return [];
        }
        $zone = new DateTimeZone($clinic['timezone']);
        $now = $this->app->clock()->now();
        $day = (new DateTimeImmutable($appointment['starts_at'], new DateTimeZone('UTC')))->setTimezone($zone);
        if ($now >= $day->modify('+2 days midnight')) {
            return [];
        }
        $statuses = $now->setTimezone($zone)->format('Y-m-d') >= $day->format('Y-m-d') ? ['booked', 'arrived'] : ['booked'];
        if ($now >= $day) {
            array_push($statuses, 'completed', 'no_show');
        }

        return array_values(array_diff($statuses, [$appointment['status']]));
    }

    public function isLate(array $clinic, array $appointment): bool
    {
        return Availability::unix($appointment['starts_at']) - $this->app->clock()->timestamp() < $clinic['cancel_cutoff_minutes'] * 60;
    }

    /** Does the start fall outside working hours or the minimum notice? Staff get a warning, not a refusal. */
    public function needsWarning(array $clinic, array $service, int $practitionerId, int $start, int $ignore = 0): bool
    {
        if ($start < $this->app->clock()->timestamp() + $clinic['min_notice_minutes'] * 60) {
            return true;
        }
        $day = (new DateTimeImmutable('@' . $start))->setTimezone(new DateTimeZone($clinic['timezone']))->format('Y-m-d');
        foreach ($this->app->availability()->freePeriods($clinic, [$practitionerId], $day, 1, $ignore)[$practitionerId] as [$from, $to]) {
            if ($from <= $start && $to >= $start + $service['duration_min'] * 60) {
                return false;
            }
        }

        return true;
    }

    /**
     * One transaction that begins by locking the practitioner's row. The lock comes before any other
     * read, so everything read afterwards includes what earlier bookings committed.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function locked(int $clinicId, int $practitionerId, callable $work): mixed
    {
        return $this->app->db()->transaction(function () use ($clinicId, $practitionerId, $work): mixed {
            $row = $this->app->db()->row('SELECT id FROM practitioners WHERE id = :prac AND clinic_id = :clinic FOR UPDATE', ['prac' => $practitionerId, 'clinic' => $clinicId]);
            if ($row === null) {
                throw HttpException::notFound();
            }

            return $work();
        });
    }

    private function mustBeFree(int $practitionerId, int $start, array $service, int $exceptAppointment = 0, int $exceptOffer = 0, ?string $blocksUntil = null): void
    {
        $from = Availability::sql($start);
        $until = $blocksUntil ?? Availability::sql($start + ($service['duration_min'] + $service['buffer_min']) * 60);
        $busy = $this->app->db()->value(
            "SELECT id FROM appointments WHERE practitioner_id = :prac AND status <> 'cancelled' AND id <> :this
                AND starts_at < :until AND blocks_until > :from LIMIT 1",
            ['prac' => $practitionerId, 'this' => $exceptAppointment, 'until' => $until, 'from' => $from],
        );
        $held = $this->app->db()->value(
            "SELECT id FROM waitlist_offers WHERE practitioner_id = :prac AND status = 'open' AND expires_at > :now AND id <> :this_offer
                AND starts_at < :until AND blocks_until > :from LIMIT 1",
            ['prac' => $practitionerId, 'now' => $this->app->clock()->sql(), 'this_offer' => $exceptOffer, 'until' => $until, 'from' => $from],
        );
        if ($busy !== null || $held !== null) {
            throw new BookingRefused('taken');
        }
    }

    /** @return array<string, mixed> */
    private function insert(array $clinic, array $service, int $practitionerId, int $start, int $patientId, string $source, string $locale, string $actor, ?int $userId, ?string $key, ?array $offer = null): array
    {
        $now = $this->app->clock()->sql();
        $id = $this->app->appointments()->create($clinic['id'], [
            'public_id' => Ids::publicId(),
            'practitioner_id' => $practitionerId,
            'service_id' => $service['id'],
            'patient_id' => $patientId,
            'starts_at' => Availability::sql($start),
            'ends_at' => $offer['ends_at'] ?? Availability::sql($start + $service['duration_min'] * 60),
            'blocks_until' => $offer['blocks_until'] ?? Availability::sql($start + ($service['duration_min'] + $service['buffer_min']) * 60),
            'source' => $source,
            'locale' => $locale,
            'idempotency_key' => $key,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->app->appointments()->addEvent($id, 'created', $actor, $userId, null, Availability::sql($start), $now);
        $appointment = $this->app->appointments()->find($clinic['id'], $id);
        $this->app->formService()->assignFor($clinic, $appointment);

        return $appointment;
    }

    /** @return array<string, mixed> */
    private function move(array $clinic, array $current, array $service, int $practitionerId, int $start, string $actor, ?int $userId, bool $tell = true): array
    {
        $now = $this->app->clock()->sql();
        $this->app->appointments()->update($clinic['id'], $current['id'], [
            'practitioner_id' => $practitionerId,
            'starts_at' => Availability::sql($start),
            'ends_at' => Availability::sql($start + $service['duration_min'] * 60),
            'blocks_until' => Availability::sql($start + ($service['duration_min'] + $service['buffer_min']) * 60),
            'updated_at' => $now,
        ]);
        $this->app->appointments()->addEvent($current['id'], 'rescheduled', $actor, $userId, $current['starts_at'], Availability::sql($start), $now);
        $this->app->notifications()->skipQueuedForAppointment($clinic['id'], $current['id'], ['reminder_email', 'reminder_sms', 'form_reminder', 'booking_confirmed', 'booking_changed']);
        $moved = $this->app->appointments()->find($clinic['id'], $current['id']);
        $this->app->formService()->followMove($clinic, $moved);
        if ($tell) {
            $this->confirm($clinic, $moved, 'booking_changed');
        }

        return $moved;
    }

    public function confirm(array $clinic, array $appointment, string $template): void
    {
        $this->app->notifier()->toPatient($clinic['id'], $appointment['patient_id'], $appointment['id'], 'email', $template, $appointment['locale'], "{$template}:{$appointment['id']}:" . Availability::unix($appointment['starts_at']) . ':' . $this->app->clock()->timestamp(), ['start' => $appointment['starts_at']]);
    }

    public function tellPractitioner(array $clinic, array $appointment): void
    {
        $practitioner = $this->app->practitioners()->find($clinic['id'], $appointment['practitioner_id']);
        if ($clinic['notify_new_booking'] !== 1 || $practitioner['user_id'] === null) {
            return;
        }
        $user = $this->app->users()->find($practitioner['user_id']);
        $this->app->notifier()->toUser($user['id'], 'new_booking', $user['locale'], 'new_booking:' . $appointment['id'], ['link' => '/app/appointments/' . $appointment['id']], $clinic['id'], $appointment['id']);
    }
}
