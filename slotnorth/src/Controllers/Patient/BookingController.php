<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Core\HttpException;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Input;
use SlotNorth\Core\LocalePath;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;
use SlotNorth\Services\BookingRefused;
use SlotNorth\Services\Messages;

/** Pages B2 and B3: details, review, confirm. Each step works without JavaScript. */
final class BookingController extends LinkController
{
    private const FIELDS = ['first_name', 'last_name', 'preferred_name', 'dob_y', 'dob_m', 'dob_d', 'email', 'phone', 'for_other', 'contact_name', 'contact_relationship', 'sms'];

    public function details(Request $request, array $params): Response
    {
        [$clinic, $service, $practitioner, $start] = $this->choice($params['slug'], $request->query);
        if (!$this->app->availability()->isOpen($clinic, $service, $practitioner['id'], $start)) {
            return $this->taken($request, $clinic, $service, $practitioner, $start, [], 409);
        }

        return $this->form($request, $clinic, $service, $practitioner, $start);
    }

    public function save(Request $request, array $params): Response
    {
        [$clinic, $service, $practitioner, $start] = $this->choice($params['slug'], $request->post);
        $step = $request->input('step');
        if ($step === 'edit') {
            // Show the form again with everything that was typed.
            $this->app->session()->keepInput($request->path, $request->post);

            return $this->form($request, $clinic, $service, $practitioner, $start);
        }
        $in = new Input($request);
        $data = $this->app->patientRecords()->read($in, $clinic);
        if (!$in->ok()) {
            return $this->form($request, $clinic, $service, $practitioner, $start, $in);
        }
        $typed = array_filter(array_map($in->raw(...), array_combine(self::FIELDS, self::FIELDS)), static fn (string $value) => $value !== '');
        $key = preg_match('/^[0-9a-z]{26}$/D', $request->input('submission_key')) === 1 ? $request->input('submission_key') : Ids::publicId();
        if ($step !== 'confirm') {
            if (!$this->app->availability()->isOpen($clinic, $service, $practitioner['id'], $start)) {
                return $this->taken($request, $clinic, $service, $practitioner, $start, $typed + ['submission_key' => $key], 409);
            }

            return $this->patientPage($request, $clinic, 'review', $this->summary($clinic, $service, $practitioner, $start) + ['data' => $data, 'typed' => $typed, 'submission_key' => $key]);
        }
        $this->limit($request, 'booking', 10, 3600);
        try {
            $appointment = $this->app->booking()->bookOnline($clinic, $service, $practitioner['id'], $start, $data, $key, $request->attributes['locale'], $request->truncatedIp());
        } catch (BookingRefused $refused) {
            if ($refused->reason === 'too_many') {
                return $this->patientPage($request, $clinic, 'too_many', status: 429);
            }

            return $this->taken($request, $clinic, $service, $practitioner, $start, $typed + ['submission_key' => $key], 409);
        }

        return Response::redirect($this->local($this->bookedLink($appointment, $request->attributes['locale'])));
    }

    public function booked(Request $request, array $params): Response
    {
        [$appointment, $clinic] = $this->opened($request, $params['id']);
        if ($appointment === null) {
            return $this->badLink($request, $clinic);
        }
        $forms = [];
        foreach ($this->app->forms()->ofAppointment($clinic['id'], $appointment['id']) as $form) {
            if (in_array($form['status'], ['sent', 'in_progress'], true)) {
                $forms[] = $this->local($this->app->messages()->link('/f/', 'form', $form['public_id'], $form['link_version'], Availability::unix($form['expires_at']), $request->attributes['locale']));
            }
        }

        return $this->patientPage($request, $clinic, 'booked', [
            'appointment' => $appointment,
            'forms' => $forms,
            'manage' => $this->local($this->manageLink($appointment, $request->attributes['locale'])),
            'calendar' => str_replace('?', '.ics?', $this->local($this->bookedLink($appointment, $request->attributes['locale']))),
        ]);
    }

    /** No service name or reason, because calendars are often shared. */
    public function calendar(Request $request, array $params): Response
    {
        [$appointment, $clinic] = $this->opened($request, $params['id']);
        if ($appointment === null) {
            return $this->badLink($request, $clinic);
        }
        $escape = static fn (string $text) => addcslashes(str_replace(["\r", "\n"], ' ', $text), ',;\\');
        $time = static fn (string $utc) => gmdate('Ymd\THis\Z', Availability::unix($utc));
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SlotNorth//Booking//EN', 'BEGIN:VEVENT',
            'UID:' . $appointment['public_id'] . '@slotnorth',
            'DTSTAMP:' . gmdate('Ymd\THis\Z', $this->app->clock()->timestamp()),
            'DTSTART:' . $time($appointment['starts_at']),
            'DTEND:' . $time($appointment['ends_at']),
            'SUMMARY:' . $escape($this->t($request, 'booked.calendar_title', ['clinic' => $clinic['name']])),
            'LOCATION:' . $escape(Messages::address($clinic)),
            'END:VEVENT', 'END:VCALENDAR', '',
        ];
        $response = new Response(200, implode("\r\n", array_map(static fn (string $line) => implode("\r\n ", mb_str_split($line, 60)), $lines)));
        $response->headers['Content-Type'] = 'text/calendar; charset=utf-8';
        $response->headers['Content-Disposition'] = 'attachment; filename="appointment.ics"';

        return $response;
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function opened(Request $request, string $publicId): array
    {
        $appointment = $this->app->appointments()->findByPublicId($publicId);
        if ($appointment === null || !$this->signed($request, 'booked', $publicId, $appointment['link_version'])) {
            return [null, null];
        }
        $clinic = $this->app->clinics()->find($appointment['clinic_id']);

        return [$appointment['status'] === 'cancelled' ? null : $appointment, $clinic];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>, 3: int} */
    private function choice(string $slug, array $from): array
    {
        $clinic = $this->found($this->app->clinics()->findBySlug($slug));
        $preview = $clinic['status'] === 'setup' && $this->app->session()->get('clinic_id') === $clinic['id'];
        if ($clinic['status'] !== 'live' && !$preview) {
            throw HttpException::notFound();
        }
        $number = static fn (string $name) => is_string($from[$name] ?? null) && preg_match('/^\d{1,12}$/D', $from[$name]) === 1 ? (int) $from[$name] : 0;
        $service = null;
        foreach ($this->app->services()->online($clinic['id']) as $one) {
            $service = $one['id'] === $number('service') ? $one : $service;
        }
        $service = $this->found($service);
        $practitioner = null;
        foreach ($this->app->practitioners()->forService($clinic['id'], $service['id'], true) as $one) {
            $practitioner = $one['id'] === $number('practitioner') ? $one : $practitioner;
        }

        return [$clinic, $service, $this->found($practitioner), $number('start')];
    }

    /** @return array<string, mixed> */
    private function summary(array $clinic, array $service, array $practitioner, int $start): array
    {
        return ['service' => $service, 'practitioner' => $practitioner, 'start' => $start, 'starts_at' => Availability::sql($start)];
    }

    private function form(Request $request, array $clinic, array $service, array $practitioner, int $start, ?Input $in = null): Response
    {
        return $this->patientPage($request, $clinic, 'details', $this->summary($clinic, $service, $practitioner, $start) + ['submission_key' => $request->input('submission_key') ?: Ids::publicId()], $in);
    }

    /** @param array<string, string> $typed */
    private function taken(Request $request, array $clinic, array $service, array $practitioner, int $start, array $typed, int $status): Response
    {
        $people = array_column($this->app->practitioners()->forService($clinic['id'], $service['id'], true), 'id');
        $closest = $this->app->availability()->closest($clinic, $service, [$practitioner['id']], $start, 3);
        if (count($closest) < 3) {
            $closest = $this->app->availability()->closest($clinic, $service, $people, $start, 3);
        }
        unset($typed['_csrf']);

        return $this->patientPage($request, $clinic, 'taken', [
            'service' => $service,
            'closest' => $closest,
            'typed' => $typed,
            'again' => LocalePath::build('/c/' . $clinic['slug'], $request->attributes['locale']) . '?service=' . $service['id'],
        ], null, $status);
    }
}
