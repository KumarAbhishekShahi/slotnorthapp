<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\WaitlistWishes;

/** Page C9. */
final class StaffWaitlistController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        return $this->render($request, $this->require($request, 'waitlist'));
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'waitlist');
        switch ($request->input('action')) {
            case 'stop':
                $appointment = $this->found($this->app->appointments()->find($actor->clinicId, (int) $request->input('id')));
                $this->app->waitlist()->stop($actor->clinicId, $appointment['id']);
                $this->audit($request, 'waitlist.offers_stopped', 'appointment', $appointment['id']);

                return $this->done('/app/waitlist', 'wait.stopped');
            case 'remove':
                $entry = $this->found($this->app->waitlistEntries()->entry($actor->clinicId, (int) $request->input('id')));
                $this->app->waitlist()->leave($entry, '', 'staff', $actor->userId);

                return $this->done('/app/waitlist', 'hours.removed');
            default:
                return $this->add($request, $actor);
        }
    }

    private function add(Request $request, Actor $actor): Response
    {
        $patient = $this->found($this->app->patients()->find($actor->clinicId, (int) $request->input('patient')));
        $in = new Input($request);
        $services = $this->app->services()->all($actor->clinicId, true);
        $serviceId = (int) $in->choice('service', array_map('strval', array_column($services, 'id')));
        $wishes = WaitlistWishes::read($in, $this->app->availability()->today($actor->clinic), array_column($this->app->practitioners()->forService($actor->clinicId, $serviceId, false), 'id'));
        // Offers need the patient's agreement, so staff confirm that they asked.
        if (!$in->checked('asked')) {
            $in->fail('asked', 'wait.need_asked');
        }
        if ($patient['email'] === null) {
            $in->fail('asked', 'wait.no_email');
        }
        if (!$in->ok()) {
            return $this->render($request, $actor, $in);
        }
        $id = $this->app->waitlist()->join($actor->clinic, $serviceId, $patient['id'], $wishes, $patient['locale'], '');
        $this->audit($request, 'waitlist.added', 'waitlist_entry', $id);

        return $this->done('/app/waitlist', 'state.saved');
    }

    private function render(Request $request, Actor $actor, ?Input $in = null): Response
    {
        $now = $this->app->clock()->now();
        $search = $request->queryText('q');
        $patientId = (int) ($request->input('patient') ?: $request->queryText('patient'));
        $offers = $this->app->waitlistEntries()->recentOffers($actor->clinicId);
        $today = $this->app->availability()->today($actor->clinic);

        return $this->page($request, 'app/waitlist', [
            'entries' => $this->app->waitlistEntries()->active($actor->clinicId),
            'open' => array_values(array_filter($offers, static fn (array $offer) => $offer['status'] === 'open' && $offer['expires_at'] > $now->format('Y-m-d H:i:s'))),
            'results' => array_values(array_filter($offers, static fn (array $offer) => $offer['status'] !== 'open')),
            'freed' => $this->app->db()->all(
                "SELECT a.id, a.starts_at, p.display_name AS practitioner_name FROM appointments a JOIN practitioners p ON p.id = a.practitioner_id AND p.clinic_id = a.clinic_id
                  WHERE a.clinic_id = :clinic AND a.status = 'cancelled' AND a.offers_closed_at IS NULL AND a.starts_at > :now
                    AND NOT EXISTS (SELECT 1 FROM waitlist_offers o WHERE o.freed_appointment_id = a.id AND o.status = 'accepted') ORDER BY a.starts_at LIMIT 20",
                ['clinic' => $actor->clinicId, 'now' => $now->format('Y-m-d H:i:s')],
            ),
            'search' => $search,
            'found' => mb_strlen($search) >= 2 ? array_map(static fn (array $one) => ['id' => $one['id'], 'name' => $one['first_name'] . ' ' . $one['last_name']], $this->app->patients()->search($actor->clinicId, $search, 1)) : [],
            'patient' => $patientId === 0 ? null : array_intersect_key($this->found($this->app->patients()->find($actor->clinicId, $patientId)), ['id' => 1, 'first_name' => 1, 'last_name' => 1]),
            'services' => $this->app->services()->all($actor->clinicId, true),
            'practitioners' => $this->app->practitioners()->all($actor->clinicId),
            'today' => $today,
            'last' => (new \DateTimeImmutable($today))->modify('+60 days')->format('Y-m-d'),
        ], $in);
    }
}
