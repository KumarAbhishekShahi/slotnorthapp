<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;

/** Page C2: a day for every practitioner, or a week for one. */
final class TodayController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'appointments');
        if ($actor->role === 'owner' && $actor->clinic['is_demo'] === 0 && $this->mustAccept($actor->userId, $actor->clinic)) {
            return Response::redirect('/app/agreement');
        }
        if ($actor->clinic['status'] === 'setup' && $request->query === [] && !$this->app->appointments()->anyExists($actor->clinicId) && $this->allowsSetup($actor->role)) {
            return Response::redirect('/app/setup');
        }
        $clinic = $actor->clinic;
        $today = $this->app->availability()->today($clinic);
        $date = Input::isDate($request->queryText('date')) ? $request->queryText('date') : $today;
        $only = $actor->onlyPractitioner();
        $people = array_values(array_filter($this->app->practitioners()->all($actor->clinicId), static fn (array $one) => $only === null || $one['id'] === $only));
        $week = $request->queryText('view') === 'week';
        $chosen = $people[0] ?? null;
        foreach ($people as $one) {
            $chosen = (string) $one['id'] === $request->queryText('practitioner') ? $one : $chosen;
        }
        $first = $week ? (new DateTimeImmutable($date))->modify('monday this week')->format('Y-m-d') : $date;
        $shown = $week ? ($chosen === null ? [] : [$chosen]) : $people;
        $columns = $this->columns($clinic, $shown, $first, $week ? 7 : 1);
        $step = $week ? 7 : 1;

        return $this->page($request, 'app/today', [
            'date' => $date,
            'today' => $today,
            'week' => $week,
            'first' => $first,
            'previous' => (new DateTimeImmutable($date))->modify("-{$step} days")->format('Y-m-d'),
            'following' => (new DateTimeImmutable($date))->modify("+{$step} days")->format('Y-m-d'),
            'people' => $people,
            'chosen' => $chosen['id'] ?? 0,
            'columns' => $columns,
            'highlight' => (int) $request->queryText('new'),
            'alerts' => $this->alerts($actor->clinicId, $only),
        ]);
    }

    /** A new version of the agreement or privacy page is put to the owner on their next visit. */
    private function mustAccept(int $userId, array $clinic): bool
    {
        if ($clinic['agreement_version'] !== $this->app->content()->version('agreement')) {
            return true;
        }
        $seen = $this->app->db()->value("SELECT wording_version FROM consents WHERE user_id = :user AND kind = 'privacy_notice' ORDER BY id DESC LIMIT 1", ['user' => $userId]);

        return $seen !== null && $seen !== $this->app->content()->version('privacy');
    }

    private function allowsSetup(string $role): bool
    {
        return in_array($role, ['owner', 'manager'], true);
    }

    /** @return list<array{person: array<string, mixed>, date: string, items: list<array<string, mixed>>}> */
    private function columns(array $clinic, array $people, string $first, int $days): array
    {
        $zone = new DateTimeZone($clinic['timezone']);
        $ids = array_column($people, 'id');
        $free = $ids === [] ? [] : $this->app->availability()->freePeriods($clinic, $ids, $first, $days);
        $from = Availability::toUtc($first . ' 00:00', $clinic['timezone']);
        $to = Availability::sql((new DateTimeImmutable($first . ' 00:00', $zone))->modify("+{$days} days")->getTimestamp());
        $rows = $this->app->appointments()->between($clinic['id'], $from, $to, count($ids) === 1 ? $ids[0] : null);
        $local = static fn (int $time) => (new DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d');
        $now = $this->app->clock()->timestamp();
        $columns = [];
        foreach ($people as $person) {
            foreach (Availability::dates($first, $days) as $date) {
                $items = [];
                foreach ($rows as $row) {
                    $start = Availability::unix($row['starts_at']);
                    if ($row['practitioner_id'] === $person['id'] && $local($start) === $date) {
                        $items[] = ['at' => $start, 'appointment' => $row, 'until' => null];
                    }
                }
                foreach ($free[$person['id']] as [$start, $end]) {
                    if ($local($start) === $date && $end > $now) {
                        $items[] = ['at' => max($start, (int) (ceil($now / Availability::STEP) * Availability::STEP)), 'appointment' => null, 'until' => Availability::sql($end)];
                    }
                }
                usort($items, static fn (array $a, array $b) => $a['at'] <=> $b['at']);
                $columns[] = ['person' => $person, 'date' => $date, 'items' => $items];
            }
        }

        return $columns;
    }

    /** @return list<array<string, mixed>> messages that could not be delivered this week */
    private function alerts(int $clinicId, ?int $practitionerId): array
    {
        $since = $this->app->clock()->now()->modify('-7 days')->format('Y-m-d H:i:s');

        return $this->app->db()->all(
            "SELECT DISTINCT a.id, a.starts_at, t.first_name, t.last_name FROM notifications n
               JOIN appointments a ON a.id = n.appointment_id AND a.clinic_id = n.clinic_id
               JOIN patients t ON t.id = a.patient_id AND t.clinic_id = a.clinic_id
              WHERE n.clinic_id = :clinic AND n.status = 'failed' AND n.patient_id IS NOT NULL AND n.created_at > :since AND a.starts_at > :now AND a.status = 'booked'"
            . ($practitionerId === null ? '' : ' AND a.practitioner_id = :practitioner') . ' ORDER BY a.starts_at LIMIT 10',
            ['clinic' => $clinicId, 'since' => $since, 'now' => $this->app->clock()->sql()] + ($practitionerId === null ? [] : ['practitioner' => $practitionerId]),
        );
    }
}
