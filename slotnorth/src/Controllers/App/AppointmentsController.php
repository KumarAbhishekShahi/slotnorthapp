<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;
use SlotNorth\Services\BookingRefused;

/** Page C3 and staff booking. */
final class AppointmentsController extends Controller
{
    public function create(Request $request, array $params): Response
    {
        return $this->form($request, $this->require($request, 'appointments'));
    }

    public function store(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'appointments');
        $clinic = $actor->clinic;
        $in = new Input($request);
        [$practitionerId, $start] = $this->when($in, $actor);
        $service = $this->app->services()->find($actor->clinicId, (int) $in->raw('service'));
        if ($service === null) {
            $in->fail('service', 'err.choose', ['field' => '@service']);
        }
        $patientId = (int) $in->raw('patient');
        $new = $in->raw('patient') === 'new';
        $data = $new ? $this->app->patientRecords()->read($in, $clinic, true) : [];
        if (!$new && $this->app->patients()->find($actor->clinicId, $patientId, $actor->onlyPractitioner()) === null) {
            $in->fail('patient', 'err.choose', ['field' => '@patient']);
        }
        if (!$in->ok()) {
            return $this->form($request, $actor, $in);
        }
        if ($in->raw('warned') !== '1' && $this->app->booking()->needsWarning($clinic, $service, $practitionerId, $start)) {
            return $this->form($request, $actor, null, true);
        }
        try {
            $appointment = $this->app->db()->transaction(function () use ($request, $actor, $clinic, $service, $practitionerId, $start, $new, $data, $patientId, $in): array {
                // Lock first, so that nothing read before the lock is out of date.
                return $this->app->booking()->locked($actor->clinicId, $practitionerId, function () use ($request, $actor, $clinic, $service, $practitionerId, $start, $new, $data, $patientId, $in): array {
                    if ($new) {
                        $patientId = $this->app->patientRecords()->findOrCreate($actor->clinicId, $data, $clinic['default_locale'])['id'];
                        $this->audit($request, 'patient.created', 'patient', $patientId);
                    }
                    $appointment = $this->app->booking()->bookByStaff($clinic, $service, $practitionerId, $start, $patientId, $actor->userId, $in->checked('confirm'));
                    $this->audit($request, 'appointment.created', 'appointment', $appointment['id']);

                    return $appointment;
                });
            });
        } catch (BookingRefused) {
            $in->fail('time', 'today.taken');

            return $this->form($request, $actor, $in);
        }

        return $this->done('/app?date=' . $in->raw('date') . '&new=' . $appointment['id'] . '#a' . $appointment['id'], 'today.booked');
    }

    public function show(Request $request, array $params): Response
    {
        return $this->render($request, $this->appointment($request, $params));
    }

    /** Changes the status. */
    public function update(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $appointment = $this->appointment($request, $params);
        try {
            $this->app->booking()->setStatus($actor->clinic, $appointment, $request->input('status'), $actor->userId);
        } catch (BookingRefused) {
            return $this->done('/app/appointments/' . $appointment['id'], 'visit.not_allowed', kind: 'warning');
        }
        $this->audit($request, 'appointment.status_changed', 'appointment', $appointment['id'], ['status']);
        $back = $request->input('back') === 'today' ? '/app?date=' . $this->localDate($actor, $appointment) . '#a' . $appointment['id'] : '/app/appointments/' . $appointment['id'];

        return $this->done($back, 'state.saved');
    }

    public function move(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $appointment = $this->appointment($request, $params);
        $in = new Input($request);
        [$practitionerId, $start] = $this->when($in, $actor);
        if (!$in->ok()) {
            return $this->render($request, $appointment, $in);
        }
        $service = $this->app->services()->find($actor->clinicId, $appointment['service_id']);
        if ($in->raw('warned') !== '1' && $this->app->booking()->needsWarning($actor->clinic, $service, $practitionerId, $start, $appointment['id'])) {
            return $this->render($request, $appointment, null, true);
        }
        try {
            $this->app->booking()->moveByStaff($actor->clinic, $appointment, $practitionerId, $start, $actor->userId, $in->checked('confirm'));
        } catch (BookingRefused $refused) {
            $in->fail('time', $refused->reason === 'taken' ? 'today.taken' : 'visit.not_allowed');

            return $this->render($request, $appointment, $in);
        }
        $this->audit($request, 'appointment.moved', 'appointment', $appointment['id'], ['starts_at']);

        return $this->done('/app/appointments/' . $appointment['id'], 'visit.moved');
    }

    public function cancel(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $appointment = $this->appointment($request, $params);
        $in = new Input($request);
        $reason = $in->text('reason', 200, false);
        if (!$in->ok()) {
            return $this->render($request, $appointment, $in);
        }
        try {
            $this->app->booking()->cancel($actor->clinic, $appointment, $in->raw('by') === 'patient' ? 'patient' : 'clinic', $reason, $actor->userId, $request->truncatedIp(), $in->checked('confirm'));
        } catch (BookingRefused) {
            return $this->done('/app/appointments/' . $appointment['id'], 'visit.not_allowed', kind: 'warning');
        }

        return $this->done('/app/appointments/' . $appointment['id'], 'visit.cancelled');
    }

    /** Sends a failed message, the confirmation or a form link again. */
    public function resend(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $appointment = $this->appointment($request, $params);
        $what = $request->input('message');
        $key = ':' . $appointment['id'] . ':again:' . $this->app->clock()->timestamp();
        if ($what === 'form') {
            $form = $this->found($this->app->forms()->assignment($actor->clinicId, (int) $request->input('form')));
            if ($form['appointment_id'] !== $appointment['id']) {
                throw HttpException::notFound();
            }
            $this->app->formService()->unlockAndResend($actor->clinic, $form);
            $this->audit($request, 'form.resent', 'form_assignment', $form['id']);
        } elseif (in_array($what, ['booking_confirmed', 'reminder_email', 'reminder_sms'], true) && $appointment['status'] === 'booked') {
            $this->app->notifier()->toPatient($actor->clinicId, $appointment['patient_id'], $appointment['id'], $what === 'reminder_sms' ? 'sms' : 'email', $what, $appointment['locale'], $what . $key, ['start' => $appointment['starts_at']]);
            $this->audit($request, 'message.resent', 'appointment', $appointment['id'], [$what]);
        } else {
            return $this->done('/app/appointments/' . $appointment['id'], 'visit.not_allowed', kind: 'warning');
        }

        return $this->done('/app/appointments/' . $appointment['id'], 'visit.resent');
    }

    /** @return array<string, mixed> */
    private function appointment(Request $request, array $params): array
    {
        $actor = $this->require($request, 'appointments');

        return $this->found($this->app->appointments()->find($actor->clinicId, $this->id($params), $actor->onlyPractitioner()));
    }

    /** @return array{0: int, 1: int} practitioner and start */
    private function when(Input $in, Actor $actor): array
    {
        $only = $actor->onlyPractitioner();
        $practitionerId = $only ?? (int) $in->raw('practitioner');
        if ($this->app->practitioners()->find($actor->clinicId, $practitionerId) === null) {
            $in->fail('practitioner', 'err.choose', ['field' => '@practitioner']);
        }
        $date = $in->date('date');
        $time = $in->time('time');
        $start = $date === '' || $time === '' ? 0 : (new DateTimeImmutable("$date $time", new DateTimeZone($actor->clinic['timezone'])))->getTimestamp();

        return [$practitionerId, $start];
    }

    private function localDate(Actor $actor, array $appointment): string
    {
        return (new DateTimeImmutable($appointment['starts_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($actor->clinic['timezone']))->format('Y-m-d');
    }

    private function form(Request $request, Actor $actor, ?Input $in = null, bool $warn = false): Response
    {
        $get = static fn (string $name) => $request->method === 'POST' ? $request->input($name) : $request->queryText($name);
        $search = $get('q');
        $patient = $get('patient');
        $known = ctype_digit($patient) ? $this->app->patients()->find($actor->clinicId, (int) $patient, $actor->onlyPractitioner()) : null;
        $only = $actor->onlyPractitioner();
        if ($warn) {
            $this->app->session()->keepInput($request->path, $request->post);
        }

        return $this->page($request, 'app/book', [
            'values' => [
                'practitioner' => $get('practitioner') ?: (string) ($only ?? ''), 'date' => $get('date') ?: $this->app->availability()->today($actor->clinic),
                'time' => $get('time'), 'service' => $get('service'),
            ],
            'practitioners' => array_values(array_filter($this->app->practitioners()->all($actor->clinicId), static fn (array $one) => $only === null || $one['id'] === $only)),
            'services' => $this->app->services()->all($actor->clinicId, true),
            'search' => $search,
            'results' => mb_strlen($search) >= 2 ? array_slice($this->withYear($this->app->patients()->search($actor->clinicId, $search, 1, $only)), 0, 25) : [],
            'patient' => $known === null ? null : $this->withYear([$known])[0],
            'is_new' => $patient === 'new',
            'warn' => $warn,
        ], $in, $warn ? 409 : 200);
    }

    /** @param list<array<string, mixed>> $patients @return list<array<string, mixed>> */
    private function withYear(array $patients): array
    {
        return array_map(fn (array $one) => [
            'id' => $one['id'], 'first_name' => $one['first_name'], 'last_name' => $one['last_name'], 'born' => substr($this->app->patientRecords()->dob($one), 0, 4),
        ], $patients);
    }

    private function render(Request $request, array $appointment, ?Input $in = null, bool $warn = false): Response
    {
        $actor = $this->actor($request);
        $only = $actor->onlyPractitioner();
        $local = (new DateTimeImmutable($appointment['starts_at'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($actor->clinic['timezone']));
        if ($warn) {
            $this->app->session()->keepInput($request->path, $request->post);
        }

        return $this->page($request, 'app/appointment', [
            'appointment' => $appointment,
            'statuses' => $this->app->booking()->allowedStatuses($actor->clinic, $appointment),
            'events' => $this->app->appointments()->events($actor->clinicId, $appointment['id']),
            'messages' => $this->app->notifications()->ofAppointment($actor->clinicId, $appointment['id']),
            'forms' => $this->app->forms()->ofAppointment($actor->clinicId, $appointment['id']),
            'practitioners' => array_values(array_filter($this->app->practitioners()->all($actor->clinicId), static fn (array $one) => $only === null || $one['id'] === $only)),
            'local_date' => $local->format('Y-m-d'),
            'local_time' => $local->format('H:i'),
            'upcoming' => $appointment['status'] === 'booked' && Availability::unix($appointment['ends_at']) > $this->app->clock()->timestamp(),
            'attempts' => \SlotNorth\Services\Forms::MAX_ATTEMPTS,
            'warn' => $warn,
        ], $in, $warn ? 409 : 200);
    }
}
