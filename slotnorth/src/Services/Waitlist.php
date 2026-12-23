<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;

/** Offers each cancelled time to one person at a time, oldest request first. */
final class Waitlist
{
    public const MAX_ROUNDS = 5;
    private const FIRST_HOUR = 8;
    private const LAST_HOUR = 21;
    private const LEAST_NOTICE = 7200;

    public function __construct(private readonly App $app)
    {
    }

    /** @param array{date_from: string, date_to: string, weekdays: list<string>, day_part: string, practitioner_id: int|null} $wishes */
    public function join(array $clinic, int $serviceId, int $patientId, array $wishes, string $locale, string $ip): int
    {
        return $this->app->db()->transaction(function () use ($clinic, $serviceId, $patientId, $wishes, $locale, $ip): int {
            $now = $this->app->clock()->sql();
            $later = null;
            foreach (array_reverse($this->app->appointments()->ofPatient($clinic['id'], $patientId)) as $visit) {
                if ($later === null && $visit['service_id'] === $serviceId && $visit['status'] === 'booked' && $visit['starts_at'] > $now) {
                    $later = $visit['id'];
                }
            }
            $values = [
                'practitioner_id' => $wishes['practitioner_id'], 'existing_appointment_id' => $later, 'date_from' => $wishes['date_from'], 'date_to' => $wishes['date_to'],
                'weekdays' => implode(',', $wishes['weekdays']), 'day_part' => $wishes['day_part'],
            ];
            foreach ($this->app->waitlistEntries()->active($clinic['id'], $serviceId) as $entry) {
                if ($entry['patient_id'] === $patientId) {
                    // Asking again changes the wishes and keeps the place in the line.
                    $this->app->waitlistEntries()->updateEntry($clinic['id'], $entry['id'], $values, $now);

                    return $entry['id'];
                }
            }
            $id = $this->app->waitlistEntries()->createEntry($clinic['id'], $values + [
                'public_id' => Ids::publicId(), 'patient_id' => $patientId, 'service_id' => $serviceId, 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->app->consents()->forPatient($clinic['id'], $patientId, 'waitlist_messages', true, $this->app->content()->version('privacy'), $locale, $ip, $now);
            $this->app->notifier()->toPatient($clinic['id'], $patientId, null, 'email', 'waitlist_joined', $locale, 'waitlist_joined:' . $id, ['entry_id' => $id]);

            return $id;
        });
    }

    public function leave(array $entry, string $ip, string $actor = 'patient', ?int $userId = null): void
    {
        $this->app->db()->transaction(function () use ($entry, $ip, $actor, $userId): void {
            $now = $this->app->clock()->sql();
            $this->app->waitlistEntries()->updateEntry($entry['clinic_id'], $entry['id'], ['status' => 'left'], $now);
            $this->app->db()->run("UPDATE waitlist_offers SET status = 'withdrawn', responded_at = :now WHERE clinic_id = :clinic AND entry_id = :entry AND status = 'open'", ['now' => $now, 'clinic' => $entry['clinic_id'], 'entry' => $entry['id']]);
            $this->app->consents()->forPatient($entry['clinic_id'], $entry['patient_id'], 'waitlist_messages', false, $this->app->content()->version('privacy'), $entry['locale'], $ip, $now);
            $this->app->audit()->write($actor, 'waitlist.left', $entry['clinic_id'], $userId, 'waitlist_entry', $entry['id']);
        });
    }

    /** One run of the job: ends old offers, then makes the next one for each free time. @return int offers made */
    public function tick(): int
    {
        $now = $this->app->clock()->now();
        $sql = $now->format(Clock::SQL);
        $this->app->db()->run("UPDATE waitlist_offers SET status = 'expired' WHERE status = 'open' AND expires_at <= :now", ['now' => $sql]);
        $made = 0;
        $freed = $this->app->db()->all(
            "SELECT a.id, a.clinic_id, a.practitioner_id FROM appointments a JOIN clinics c ON c.id = a.clinic_id AND c.status = 'live'
              WHERE a.status = 'cancelled' AND a.offers_closed_at IS NULL AND a.starts_at > :soonest AND a.cancelled_at <= a.starts_at - INTERVAL 2 HOUR
                AND EXISTS (SELECT 1 FROM waitlist_entries w WHERE w.clinic_id = a.clinic_id AND w.service_id = a.service_id AND w.status = 'active')
                AND NOT EXISTS (SELECT 1 FROM waitlist_offers o WHERE o.freed_appointment_id = a.id AND o.status IN ('open', 'accepted'))
              ORDER BY a.starts_at, a.id",
            ['soonest' => $now->modify('+' . self::LEAST_NOTICE . ' seconds')->format(Clock::SQL)],
        );
        $clinics = [];
        foreach ($freed as $row) {
            $clinic = $clinics[$row['clinic_id']] ??= $this->app->clinics()->find($row['clinic_id']);
            $hour = (int) $now->setTimezone(new DateTimeZone($clinic['timezone']))->format('G');
            if ($hour >= self::FIRST_HOUR && $hour < self::LAST_HOUR) {
                $made += $this->app->booking()->locked($clinic['id'], $row['practitioner_id'], fn () => $this->offerNext($clinic, $row['id'])) ? 1 : 0;
            }
        }
        foreach ($this->app->db()->all("SELECT DISTINCT c.id, c.timezone FROM clinics c JOIN waitlist_entries w ON w.clinic_id = c.id AND w.status = 'active'") as $clinic) {
            $this->app->db()->run("UPDATE waitlist_entries SET status = 'expired', updated_at = :now WHERE clinic_id = :clinic AND status = 'active' AND date_to < :today", ['now' => $sql, 'clinic' => $clinic['id'], 'today' => $this->app->availability()->today($clinic)]);
        }

        return $made;
    }

    /** Runs under the practitioner's lock. */
    private function offerNext(array $clinic, int $appointmentId): bool
    {
        $freed = $this->app->appointments()->find($clinic['id'], $appointmentId);
        $before = $this->app->waitlistEntries()->offersFor($clinic['id'], $appointmentId);
        foreach ($before as $offer) {
            if (in_array($offer['status'], ['open', 'accepted'], true)) {
                return false;
            }
        }
        $service = $this->app->services()->find($clinic['id'], $freed['service_id']);
        $start = Availability::unix($freed['starts_at']);
        // The time may have been filled, or the clinic may have closed that day.
        if (count($before) >= self::MAX_ROUNDS || $freed['offers_closed_at'] !== null || !$this->app->availability()->isOpen($clinic, $service, $freed['practitioner_id'], $start, false)) {
            $this->app->appointments()->update($clinic['id'], $appointmentId, ['offers_closed_at' => $this->app->clock()->sql()]);

            return false;
        }
        $entry = $this->nextMatch($clinic, $freed, $start, array_column($before, 'entry_id'));
        if ($entry === null) {
            return false;
        }
        $now = $this->app->clock()->now();
        $minutes = $start - $now->getTimestamp() < 86400 ? 15 : 30;
        $expires = $now->modify("+{$minutes} minutes")->format(Clock::SQL);
        $id = $this->app->waitlistEntries()->createOffer($clinic['id'], [
            'public_id' => Ids::publicId(), 'entry_id' => $entry['id'], 'practitioner_id' => $freed['practitioner_id'], 'freed_appointment_id' => $appointmentId,
            'starts_at' => $freed['starts_at'], 'ends_at' => Availability::sql($start + $service['duration_min'] * 60), 'blocks_until' => Availability::sql($start + ($service['duration_min'] + $service['buffer_min']) * 60),
            'round' => count($before) + 1, 'expires_at' => $expires, 'created_at' => $now->format(Clock::SQL),
        ]);
        $this->app->waitlistEntries()->updateEntry($clinic['id'], $entry['id'], ['offers_sent' => $entry['offers_sent'] + 1], $now->format(Clock::SQL));
        $params = ['offer_id' => $id, 'date_utc' => $freed['starts_at'], 'time_utc' => $freed['starts_at'], 'expiry_utc' => $expires];
        $this->app->notifier()->toPatient($clinic['id'], $entry['patient_id'], null, 'email', 'waitlist_offer', $entry['locale'], 'waitlist_offer:email:' . $id, $params);
        if ($entry['sms_opt_in'] === 1) {
            $this->app->notifier()->toPatient($clinic['id'], $entry['patient_id'], null, 'sms', 'waitlist_offer', $entry['locale'], 'waitlist_offer:sms:' . $id, $params);
        }

        return true;
    }

    /** @param list<int> $asked @return array<string, mixed>|null */
    private function nextMatch(array $clinic, array $freed, int $start, array $asked): ?array
    {
        $local = (new DateTimeImmutable('@' . $start))->setTimezone(new DateTimeZone($clinic['timezone']));
        $date = $local->format('Y-m-d');
        $part = match (true) {
            (int) $local->format('G') < 12 => 'morning',
            (int) $local->format('G') < 17 => 'afternoon',
            default => 'evening',
        };
        $now = $this->app->clock()->sql();
        $holding = $this->app->waitlistEntries()->entriesWithOpenOffer($clinic['id'], $now);
        $entries = $this->app->waitlistEntries()->active($clinic['id']);
        $busyPeople = array_column(array_filter($entries, static fn (array $entry) => in_array($entry['id'], $holding, true)), 'patient_id');
        foreach ($entries as $entry) {
            $fits = $entry['service_id'] === $freed['service_id']
                && ($entry['practitioner_id'] === null || $entry['practitioner_id'] === $freed['practitioner_id'])
                && $date >= $entry['date_from'] && $date <= $entry['date_to']
                && in_array($local->format('N'), explode(',', $entry['weekdays']), true)
                && in_array($entry['day_part'], ['any', $part], true)
                && !in_array($entry['id'], $asked, true)
                && !in_array($entry['patient_id'], $busyPeople, true)
                // Someone who just gave up this very time does not want it back.
                && $entry['patient_id'] !== $freed['patient_id'];
            if ($fits && !$this->hasVisitAt($clinic['id'], $entry['patient_id'], $freed)) {
                return $entry;
            }
        }

        return null;
    }

    private function hasVisitAt(int $clinicId, int $patientId, array $freed): bool
    {
        return $this->app->db()->value(
            "SELECT id FROM appointments WHERE clinic_id = :clinic AND patient_id = :patient AND status <> 'cancelled' AND starts_at < :until AND ends_at > :from LIMIT 1",
            ['clinic' => $clinicId, 'patient' => $patientId, 'until' => $freed['ends_at'], 'from' => $freed['starts_at']],
        ) !== null;
    }

    /** Same lock as an online booking. @return array<string, mixed> the new appointment */
    public function accept(array $clinic, array $offer, string $ip): array
    {
        return $this->app->booking()->locked($clinic['id'], $offer['practitioner_id'], function () use ($clinic, $offer, $ip): array {
            $current = $this->app->db()->row('SELECT * FROM waitlist_offers WHERE id = :id AND clinic_id = :clinic FOR UPDATE', ['id' => $offer['id'], 'clinic' => $clinic['id']]);
            if ($current['status'] !== 'open' || $current['expires_at'] <= $this->app->clock()->sql() || in_array($clinic['status'], ['suspended', 'closed'], true)) {
                throw new BookingRefused('ended');
            }
            $entry = $this->app->waitlistEntries()->entry($clinic['id'], $current['entry_id']);
            $service = $this->app->services()->find($clinic['id'], $entry['service_id']);
            $appointment = $this->app->booking()->bookFromOffer($clinic, $service, $current, $entry);
            $now = $this->app->clock()->sql();
            $this->app->waitlistEntries()->updateOffer($clinic['id'], $current['id'], ['status' => 'accepted', 'responded_at' => $now, 'booked_appointment_id' => $appointment['id']]);
            $this->app->waitlistEntries()->updateEntry($clinic['id'], $entry['id'], ['status' => 'booked'], $now);
            $this->app->booking()->confirm($clinic, $appointment, 'waitlist_booked');
            $this->app->booking()->tellPractitioner($clinic, $appointment);
            $this->app->audit()->write('patient', 'waitlist.accepted', $clinic['id'], null, 'appointment', $appointment['id'], [], $ip);

            return $appointment;
        });
    }

    public function decline(array $offer): void
    {
        $this->app->db()->run("UPDATE waitlist_offers SET status = 'declined', responded_at = :now WHERE id = :id AND clinic_id = :clinic AND status = 'open'", ['now' => $this->app->clock()->sql(), 'id' => $offer['id'], 'clinic' => $offer['clinic_id']]);
    }

    /** The visit that this person could give up: a later one for the same service. @return array<string, mixed>|null */
    public function laterVisit(int $clinicId, array $entry, string $offerStart): ?array
    {
        $found = null;
        foreach ($this->app->appointments()->ofPatient($clinicId, $entry['patient_id']) as $visit) {
            if ($visit['service_id'] === $entry['service_id'] && $visit['status'] === 'booked' && $visit['starts_at'] > $offerStart) {
                $found = $visit;
            }
        }

        return $found;
    }

    /** Staff keep a cancelled time for themselves, or give it back to public booking. */
    public function stop(int $clinicId, int $appointmentId): void
    {
        $this->app->db()->transaction(function () use ($clinicId, $appointmentId): void {
            $now = $this->app->clock()->sql();
            $this->app->appointments()->update($clinicId, $appointmentId, ['offers_closed_at' => $now]);
            $this->app->db()->run("UPDATE waitlist_offers SET status = 'withdrawn', responded_at = :now WHERE clinic_id = :clinic AND freed_appointment_id = :appointment AND status = 'open'", ['now' => $now, 'clinic' => $clinicId, 'appointment' => $appointmentId]);
        });
    }
}
