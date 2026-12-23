<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;

/** Makes invented activity in the demo clinic on request, so that a visitor can watch the pages change. */
final class Simulator
{
    private const SLOTS = [[8, 0], [12, 0], [16, 45]];

    public function __construct(private readonly App $app)
    {
    }

    /** A fictional patient talks to the real assistant. @return int the call */
    public function call(array $clinic): int
    {
        $scripts = $this->data()['calls'];
        [$locale, $channel, $lines] = $scripts[random_int(0, count($scripts) - 1)];
        $state = $this->app->agent()->start($clinic, $this->patients($clinic['id'], 1)[0]['id'], $channel, $locale);
        foreach ([...$lines, $locale === 'fr-CA' ? 'non merci' : 'no thanks', 'bye'] as $line) {
            $state = $this->app->agent()->hear($clinic, $state, $line, '');
        }

        return $state['call'];
    }

    /** A fictional patient writes, and sometimes the desk has answered already. @return int the patient */
    public function message(array $clinic): int
    {
        $samples = $this->data()['messages'];
        [$text, $answer] = $samples[random_int(0, count($samples) - 1)];
        $patient = $this->patients($clinic['id'], 1)[0];
        $this->app->careNotes()->write($clinic['id'], $patient['id'], 'patient', $patient['first_name'] . ' ' . $patient['last_name'], $text);
        if ($answer !== null) {
            $this->app->care()->markRead($clinic['id'], $patient['id'], 'patient', $this->app->clock()->sql());
            $this->app->careNotes()->write($clinic['id'], $patient['id'], 'staff', 'Marcus Pretend', $answer);
        }

        return $patient['id'];
    }

    /**
     * Six more visits on the latest day with room for them, with invoices, payments, claims and ratings.
     *
     * @return array{visits: int, paid: int, open: int}|null null when the last 30 days are full
     */
    public function day(array $clinic): ?array
    {
        return $this->app->db()->transaction(function () use ($clinic): ?array {
            $id = $clinic['id'];
            $this->app->db()->run('SELECT id FROM practitioners WHERE clinic_id = :clinic FOR UPDATE', ['clinic' => $id]);
            for ($back = 1; $back <= 30; $back++) {
                $slots = $this->freeSlots($clinic, $back);
                if (count($slots) >= 4) {
                    break;
                }
                $slots = [];
            }
            if ($slots === []) {
                return null;
            }
            $patients = $this->patients($id, count($slots));
            shuffle($slots);
            $now = $this->app->clock()->sql();
            $result = ['visits' => 0, 'paid' => 0, 'open' => 0];
            foreach ($slots as $index => [$service, $start]) {
                $end = $start->modify('+' . $service['duration_min'] . ' minutes');
                $status = [4 => 'no_show', 5 => 'cancelled'][$index] ?? 'completed';
                $patient = $patients[$index % count($patients)];
                $made = $start->modify('-3 days')->format(Clock::SQL);
                $visit = $this->app->appointments()->create($id, [
                    'public_id' => Ids::publicId(), 'practitioner_id' => $service['practitioner_id'], 'service_id' => $service['id'], 'patient_id' => $patient['id'],
                    'starts_at' => $start->format(Clock::SQL), 'ends_at' => $end->format(Clock::SQL), 'blocks_until' => $end->modify('+' . $service['buffer_min'] . ' minutes')->format(Clock::SQL),
                    'status' => $status, 'source' => ['online', 'online', 'staff', 'waitlist', 'online', 'staff'][$index], 'locale' => $patient['locale'],
                    'cancelled_by' => $status === 'cancelled' ? 'patient' : null, 'cancelled_at' => $status === 'cancelled' ? $start->modify('-1 day')->format(Clock::SQL) : null,
                    'created_at' => $made, 'updated_at' => $made,
                ]);
                $this->app->appointments()->addEvent($visit, 'created', 'system', null, null, null, $made);
                $result['visits']++;
                if ($status !== 'completed') {
                    continue;
                }
                $invoice = $this->app->money()->invoiceFor($clinic, $this->app->appointments()->find($id, $visit), $end->format(Clock::SQL));
                if ($index === 1) {
                    $this->app->money()->claim($id, $invoice, Money::INSURERS[random_int(0, 2)]);
                }
                if ($index >= 2) {
                    $this->app->money()->pay($id, $invoice, 'declined_card'); // One of these tries again and succeeds.
                }
                if ($index !== 3) {
                    $this->app->money()->pay($id, $invoice, 'approved_card');
                }
                $result[$index === 3 ? 'open' : 'paid']++;
                if ($index < 2) {
                    $this->app->care()->addFeedback($id, $visit, random_int(4, 5), null, $now);
                }
                $this->app->patientRecords()->refreshVisits($clinic, $patient['id']);
            }

            return $result;
        });
    }

    /** @return list<array{0: array<string, mixed>, 1: DateTimeImmutable}> a service and a start time in UTC */
    private function freeSlots(array $clinic, int $back): array
    {
        $day = $this->app->clock()->now()->setTimezone(new DateTimeZone($clinic['timezone']))->setTime(0, 0)->modify("-{$back} days");
        $services = $this->app->db()->all(
            'SELECT s.id, s.duration_min, s.buffer_min, ps.practitioner_id FROM services s JOIN practitioner_services ps ON ps.service_id = s.id AND ps.clinic_id = s.clinic_id WHERE s.clinic_id = :clinic AND s.active = 1 AND s.duration_min <= 45 ORDER BY s.id',
            ['clinic' => $clinic['id']],
        );
        $free = [];
        foreach ($services as $service) {
            foreach (self::SLOTS as [$hour, $minute]) {
                $start = $day->setTime($hour, $minute)->setTimezone(new DateTimeZone('UTC'));
                $until = $start->modify('+' . ($service['duration_min'] + $service['buffer_min']) . ' minutes');
                $taken = (int) $this->app->db()->value(
                    "SELECT COUNT(*) FROM appointments WHERE clinic_id = :clinic AND practitioner_id = :who AND status <> 'cancelled' AND starts_at < :until AND blocks_until > :start",
                    ['clinic' => $clinic['id'], 'who' => $service['practitioner_id'], 'until' => $until->format(Clock::SQL), 'start' => $start->format(Clock::SQL)],
                );
                if ($taken === 0) {
                    $free[] = [$service, $start];
                }
            }
        }

        return $free;
    }

    /** @return list<array<string, mixed>> fictional people only, in a random order */
    private function patients(int $clinicId, int $count): array
    {
        $rows = $this->app->db()->all("SELECT id, first_name, last_name, locale FROM patients WHERE clinic_id = :clinic AND deleted_at IS NULL AND email LIKE '%@example.com' ORDER BY id LIMIT 12", ['clinic' => $clinicId]);
        shuffle($rows);

        return array_slice($rows, 0, $count);
    }

    /** @return array<string, list<array<int, mixed>>> */
    private function data(): array
    {
        return require $this->app->root . '/database/demo_simulations.php';
    }
}
