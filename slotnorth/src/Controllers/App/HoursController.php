<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Repositories\HoursRepository;
use SlotNorth\Services\Availability;
use SlotNorth\Services\CalendarFile;

/** Page C12. Changing hours never touches existing appointments; it lists the ones that no longer fit. */
final class HoursController extends Controller
{
    private const MAX_FILE = 2_097_152;
    private const PERIODS = 3;

    public function show(Request $request, array $params): Response
    {
        return $this->render($request);
    }

    public function save(Request $request, array $params): Response
    {
        return match ($request->input('action')) {
            'exception' => $this->addException($request),
            'remove' => $this->removeException($request),
            'message' => $this->messagePatients($request),
            default => $this->weekly($request),
        };
    }

    public function import(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'hours');
        $practitioner = $this->practitioner($request, $actor);
        $in = new Input($request);
        try {
            $file = $request->file('calendar', self::MAX_FILE);
        } catch (HttpException $error) {
            $file = null;
            $in->fail('calendar', $error->key);
        }
        if ($file === null) {
            $in->fail('calendar', 'err.calendar');

            return $this->render($request, $in);
        }
        $now = $this->app->clock()->timestamp();
        $busy = CalendarFile::busy((string) file_get_contents($file), $actor->clinic['timezone'], $now, $now + 366 * 86400);
        if ($busy === null) {
            $in->fail('calendar', 'err.calendar');

            return $this->render($request, $in);
        }
        $this->app->db()->transaction(function () use ($request, $actor, $practitioner, $busy): void {
            $this->app->hours()->removeImported($actor->clinicId, $practitioner['id']);
            foreach ($busy as [$start, $end]) {
                $this->app->hours()->addException($actor->clinicId, $practitioner['id'], 'closed', Availability::sql($start), Availability::sql($end), HoursRepository::IMPORTED, $this->app->clock()->sql());
            }
            $this->audit($request, 'hours.imported', 'practitioner', $practitioner['id']);
        });

        return $this->done('/app/hours?practitioner=' . $practitioner['id'], 'hours.imported', ['count' => count($busy)]);
    }

    private function weekly(Request $request): Response
    {
        $actor = $this->require($request, 'hours');
        $practitioner = $this->practitioner($request, $actor);
        $in = new Input($request);
        $rules = [];
        for ($day = 1; $day <= 7; $day++) {
            $today = [];
            for ($n = 1; $n <= self::PERIODS; $n++) {
                $field = "h_{$day}_{$n}";
                if ($in->raw($field . '_start') === '' && $in->raw($field . '_end') === '') {
                    continue;
                }
                [$start, $end] = [$in->time($field . '_start'), $in->time($field . '_end')];
                if ($start === '' || $end === '') {
                    continue;
                }
                if ($start >= $end) {
                    $in->fail($field . '_start', 'err.hours_order');
                }
                foreach ($today as $other) {
                    if ($start < $other['end'] && $end > $other['start']) {
                        $in->fail($field . '_start', 'err.hours_overlap', ['from' => $this->clockTime($request, $other['start']), 'to' => $this->clockTime($request, $other['end'])]);
                    }
                }
                $today[] = ['weekday' => $day, 'start' => $start, 'end' => $end];
            }
            array_push($rules, ...$today);
        }
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $this->app->db()->transaction(function () use ($request, $actor, $practitioner, $rules): void {
            $this->app->hours()->replaceRules($actor->clinicId, $practitioner['id'], $rules);
            $this->audit($request, 'hours.changed', 'practitioner', $practitioner['id']);
        });
        $conflicts = count($this->conflicts($actor, $practitioner['id']));

        return $this->done('/app/hours?practitioner=' . $practitioner['id'] . ($conflicts > 0 ? '#conflicts' : ''), 'state.saved');
    }

    private function addException(Request $request): Response
    {
        $actor = $this->require($request, 'hours');
        $in = new Input($request);
        $everyone = $request->input('scope') === 'clinic' && $actor->role !== 'practitioner';
        $practitioner = $everyone ? null : $this->practitioner($request, $actor);
        $kind = $in->choice('kind', ['closed', 'extra']);
        $from = $in->date('from_date');
        $to = $in->date('to_date', false) ?: $from;
        $start = $in->raw('from_time') === '' ? '00:00' : $in->time('from_time');
        $end = $in->raw('to_time') === '' ? '' : $in->time('to_time');
        $label = $in->text('label', 80, false) ?: null;
        if ($label === HoursRepository::IMPORTED) {
            $label = null;
        }
        if ($in->ok()) {
            $zone = $actor->clinic['timezone'];
            $utcFrom = Availability::toUtc("$from $start", $zone);
            $utcTo = $end === '' ? Availability::toUtc("$to +1 day 00:00", $zone) : Availability::toUtc("$to $end", $zone);
            if ($utcTo <= $utcFrom) {
                $in->fail('to_date', 'err.hours_order');
            }
        }
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $id = $this->app->db()->transaction(function () use ($request, $actor, $practitioner, $kind, $utcFrom, $utcTo, $label): int {
            $id = $this->app->hours()->addException($actor->clinicId, $practitioner['id'] ?? null, $kind, $utcFrom, $utcTo, $label, $this->app->clock()->sql());
            $this->audit($request, 'hours.exception_added', 'availability_exception', $id, [$kind]);

            return $id;
        });
        $back = '/app/hours?' . ($practitioner === null ? '' : 'practitioner=' . $practitioner['id'] . '&');

        return $this->done($back . ($kind === 'closed' ? 'closure=' . $id . '#affected' : ''), 'state.saved');
    }

    private function removeException(Request $request): Response
    {
        $actor = $this->require($request, 'hours');
        $row = $this->exception($actor, (int) $request->input('id'));
        $this->app->hours()->removeException($actor->clinicId, $row['id']);
        $this->audit($request, 'hours.exception_removed', 'availability_exception', $row['id']);

        return $this->done('/app/hours' . ($row['practitioner_id'] === null ? '' : '?practitioner=' . $row['practitioner_id']), 'hours.removed');
    }

    /** Asks affected patients to choose a new time. Their appointments stay until they, or staff, change them. */
    private function messagePatients(Request $request): Response
    {
        $actor = $this->require($request, 'hours');
        $closure = $this->exception($actor, (int) $request->input('id'));
        $sent = 0;
        foreach ($this->affected($actor, $closure) as $row) {
            $sent += $this->app->notifier()->toPatient($actor->clinicId, $row['patient_id'], $row['id'], 'email', 'clinic_closure', $row['locale'], "clinic_closure:{$closure['id']}:{$row['id']}", ['start' => $row['starts_at']]) ? 1 : 0;
        }
        $this->audit($request, 'hours.closure_messaged', 'availability_exception', $closure['id']);

        return $this->done('/app/hours?closure=' . $closure['id'] . '#affected', 'hours.messaged', ['count' => $sent]);
    }

    /** @return array<string, mixed> */
    private function exception(Actor $actor, int $id): array
    {
        $row = $this->found($this->app->hours()->exception($actor->clinicId, $id));
        if ($actor->role === 'practitioner' && $row['practitioner_id'] !== $actor->practitionerId) {
            throw HttpException::notFound();
        }

        return $row;
    }

    /** @return array<string, mixed> */
    private function practitioner(Request $request, Actor $actor): array
    {
        if ($actor->role === 'practitioner') {
            return $this->found($this->app->practitioners()->find($actor->clinicId, (int) $actor->practitionerId));
        }
        $wanted = (int) ($request->input('practitioner') ?: $request->queryText('practitioner'));
        if ($wanted === 0) {
            $wanted = $this->app->practitioners()->all($actor->clinicId)[0]['id'] ?? 0;
        }

        return $this->found($this->app->practitioners()->find($actor->clinicId, $wanted));
    }

    /** @return list<array<string, mixed>> */
    private function affected(Actor $actor, array $closure): array
    {
        return array_values(array_filter(
            $this->app->appointments()->between($actor->clinicId, $closure['starts_at'], $closure['ends_at'], $closure['practitioner_id']),
            fn (array $row) => $row['status'] === 'booked' && $row['starts_at'] > $this->app->clock()->sql(),
        ));
    }

    /** Future appointments that no longer fit the hours. @return list<array<string, mixed>> */
    private function conflicts(Actor $actor, int $practitionerId): array
    {
        $now = $this->app->clock()->now();
        $rows = array_filter(
            $this->app->appointments()->between($actor->clinicId, $now->format('Y-m-d H:i:s'), $now->modify('+400 days')->format('Y-m-d H:i:s'), $practitionerId),
            static fn (array $row) => $row['status'] === 'booked',
        );
        $conflicts = [];
        foreach ($rows as $row) {
            $start = Availability::unix($row['starts_at']);
            $day = $now->setTimestamp($start)->setTimezone(new \DateTimeZone($actor->clinic['timezone']))->format('Y-m-d');
            $fits = false;
            foreach ($this->app->availability()->freePeriods($actor->clinic, [$practitionerId], $day, 1, $row['id'])[$practitionerId] as [$from, $to]) {
                $fits = $fits || ($from <= $start && $to >= Availability::unix($row['ends_at']));
            }
            if (!$fits) {
                $conflicts[] = $row;
            }
        }

        return $conflicts;
    }

    private function clockTime(Request $request, string $time): string
    {
        return $this->app->format()->when("2000-01-01 $time:00", 'time', $request->attributes['locale'], 'UTC');
    }

    private function render(Request $request, ?Input $in = null): Response
    {
        $actor = $this->require($request, 'hours');
        $all = $actor->role === 'practitioner' ? [] : $this->app->practitioners()->all($actor->clinicId);
        if ($actor->role !== 'practitioner' && $all === []) {
            return $this->page($request, 'app/hours_empty');
        }
        $practitioner = $this->practitioner($request, $actor);
        $weekly = [];
        foreach ($this->app->hours()->rules($actor->clinicId, $practitioner['id']) as $rule) {
            $weekly[$rule['weekday']][] = [substr($rule['start_local'], 0, 5), substr($rule['end_local'], 0, 5)];
        }
        $now = $this->app->clock()->now();
        $closure = $request->queryText('closure') === '' ? null : $this->exception($actor, (int) $request->queryText('closure'));

        return $this->page($request, 'app/hours', [
            'practitioners' => $all,
            'practitioner' => $practitioner,
            'weekly' => $weekly,
            'periods' => self::PERIODS,
            'exceptions' => $this->app->hours()->exceptions($actor->clinicId, $now->format('Y-m-d H:i:s'), $now->modify('+400 days')->format('Y-m-d H:i:s'), $practitioner['id']),
            'closure' => $closure,
            'affected' => $closure === null ? [] : $this->affected($actor, $closure),
            'conflicts' => $closure === null ? $this->conflicts($actor, $practitioner['id']) : [],
            'own' => $actor->role === 'practitioner',
        ], $in);
    }
}
