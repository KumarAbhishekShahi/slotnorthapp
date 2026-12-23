<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;
use SlotNorth\Services\BookingRefused;
use SlotNorth\Services\WaitlistWishes;

/** Pages B6 and B7. Opening a link never answers an offer; only the buttons do. */
final class WaitlistController extends LinkController
{
    public function show(Request $request, array $params): Response
    {
        [$clinic, $services] = $this->clinic($params['slug']);

        return $this->form($request, $clinic, $services);
    }

    public function join(Request $request, array $params): Response
    {
        [$clinic, $services] = $this->clinic($params['slug']);
        $in = new Input($request);
        $data = $this->app->patientRecords()->read($in, $clinic);
        $serviceId = (int) $in->choice('service', array_map('strval', array_column($services, 'id')));
        $wishes = WaitlistWishes::read($in, $this->app->availability()->today($clinic), array_column($this->app->practitioners()->forService($clinic['id'], $serviceId, true), 'id'));
        if (!$in->checked('agree_offers')) {
            $in->fail('agree_offers', 'wait.need_agree');
        }
        if (!$in->ok()) {
            return $this->form($request, $clinic, $services, $in);
        }
        $this->limit($request, 'waitlist', 10, 3600);
        $locale = $request->attributes['locale'];
        $this->app->db()->transaction(function () use ($request, $clinic, $data, $serviceId, $wishes, $locale): void {
            $patient = $this->app->patientRecords()->findOrCreate($clinic['id'], $data, $locale);
            $this->app->consents()->forPatient($clinic['id'], $patient['id'], 'privacy_notice', true, $this->app->content()->version('privacy'), $locale, $request->truncatedIp(), $this->app->clock()->sql());
            $this->app->patientRecords()->chooseTexts($clinic['id'], $patient['id'], $data['sms'], $locale, $request->truncatedIp());
            $id = $this->app->waitlist()->join($clinic, $serviceId, $patient['id'], $wishes, $locale, $request->truncatedIp());
            $this->app->audit()->write('patient', 'waitlist.joined', $clinic['id'], null, 'waitlist_entry', $id, [], $request->ip);
        });

        return $this->patientPage($request, $clinic, 'waitlist_joined');
    }

    public function askLeave(Request $request, array $params): Response
    {
        [$entry, $clinic] = $this->entry($request, $params['id']);

        return $entry === null ? $this->badLink($request, $clinic) : $this->patientPage($request, $clinic, 'waitlist_leave', ['entry' => $entry]);
    }

    public function leave(Request $request, array $params): Response
    {
        [$entry, $clinic] = $this->entry($request, $params['id']);
        if ($entry === null) {
            return $this->badLink($request, $clinic);
        }
        $this->app->waitlist()->leave($entry, $request->truncatedIp());

        return $this->patientPage($request, $clinic, 'waitlist_left');
    }

    public function offer(Request $request, array $params): Response
    {
        [$offer, $clinic, $entry] = $this->offered($request, $params['id']);
        if ($offer === null) {
            return $this->badLink($request);
        }
        $left = Availability::unix($offer['expires_at']) - $this->app->clock()->timestamp();
        if ($offer['status'] !== 'open' || $left <= 0) {
            return $this->gone($request, $clinic);
        }

        return $this->patientPage($request, $clinic, 'offer', [
            'offer' => $offer,
            'practitioner' => $this->app->practitioners()->find($clinic['id'], $offer['practitioner_id'])['display_name'],
            'minutes' => (int) ceil($left / 60),
            'later' => $this->app->waitlist()->laterVisit($clinic['id'], $entry, $offer['starts_at']),
            'accept' => str_replace('?', '/accept?', $this->here($request, $params['id'])),
            'decline' => str_replace('?', '/decline?', $this->here($request, $params['id'])),
        ]);
    }

    public function accept(Request $request, array $params): Response
    {
        [$offer, $clinic, $entry] = $this->offered($request, $params['id']);
        if ($offer === null) {
            return $this->badLink($request);
        }
        $later = $this->app->waitlist()->laterVisit($clinic['id'], $entry, $offer['starts_at']);
        if ($later !== null && !in_array($request->input('replace'), ['yes', 'no'], true)) {
            return $this->done($this->here($request, $params['id']), 'wait.choose_later', kind: 'warning');
        }
        try {
            $appointment = $this->app->waitlist()->accept($clinic, $offer, $request->ip);
        } catch (BookingRefused) {
            return $this->gone($request, $clinic);
        }
        if ($later !== null && $request->input('replace') === 'yes') {
            try {
                $this->app->booking()->cancel($clinic, $later, 'patient', '', null, $request->truncatedIp());
            } catch (BookingRefused) {
                // It was cancelled in the meantime, which is what the patient wanted.
            }
        }

        return Response::redirect($this->local($this->bookedLink($appointment, $request->attributes['locale'])));
    }

    public function decline(Request $request, array $params): Response
    {
        [$offer, $clinic] = $this->offered($request, $params['id']);
        if ($offer === null) {
            return $this->badLink($request);
        }
        $this->app->waitlist()->decline($offer);

        return $this->patientPage($request, $clinic, 'offer_declined');
    }

    private function gone(Request $request, array $clinic): Response
    {
        return $this->patientPage($request, $clinic, 'offer_gone', status: 409);
    }

    private function here(Request $request, string $id): string
    {
        return '/o/' . $id . '?' . http_build_query(array_intersect_key($request->query, ['e' => 1, 's' => 1]));
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null, 2: array<string, mixed>|null} */
    private function offered(Request $request, string $publicId): array
    {
        $offer = $this->app->waitlistEntries()->offerByPublicId($publicId);
        if ($offer === null || !$this->signed($request, 'offer', $publicId, 1)) {
            return [null, null, null];
        }

        return [$offer, $this->app->clinics()->find($offer['clinic_id']), $this->app->waitlistEntries()->entry($offer['clinic_id'], $offer['entry_id'])];
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function entry(Request $request, string $publicId): array
    {
        $entry = $this->app->waitlistEntries()->entryByPublicId($publicId);
        if ($entry === null || !$this->signed($request, 'waitlist', $publicId, 1)) {
            return [null, null];
        }

        return [$entry['status'] === 'active' ? $entry : null, $this->app->clinics()->find($entry['clinic_id'])];
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function clinic(string $slug): array
    {
        $clinic = $this->found($this->app->clinics()->findBySlug($slug));
        $services = $this->app->services()->online($clinic['id']);
        if ($clinic['status'] !== 'live' || $services === []) {
            throw HttpException::notFound();
        }

        return [$clinic, $services];
    }

    private function form(Request $request, array $clinic, array $services, ?Input $in = null): Response
    {
        $chosen = (int) ($request->input('service') ?: $request->queryText('service'));
        $today = $this->app->availability()->today($clinic);

        return $this->patientPage($request, $clinic, 'waitlist', [
            'services' => $services,
            'service' => $chosen,
            'practitioners' => array_values(array_filter($this->app->practitioners()->all($clinic['id']), static fn (array $one) => $one['accepts_online'] === 1)),
            'today' => $today,
            'last' => (new \DateTimeImmutable($today))->modify('+' . min(WaitlistWishes::MAX_DAYS, $clinic['max_days_ahead']) . ' days')->format('Y-m-d'),
        ], $in);
    }
}
