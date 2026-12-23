<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;
use SlotNorth\Services\BookingRefused;

/** Page B4. Opening the link, or any step of it, changes nothing. Only the final button does. */
final class ManageController extends LinkController
{
    public function show(Request $request, array $params): Response
    {
        [$appointment, $clinic] = $this->open($request, $params['id']);
        if ($appointment === null) {
            return $this->badLink($request, $clinic);
        }
        $late = $this->app->booking()->isLate($clinic, $appointment);
        $step = $request->queryText('step');
        $data = [
            'appointment' => $appointment,
            'late' => $late,
            'hours' => intdiv($clinic['cancel_cutoff_minutes'], 60),
            'link' => '/m/' . $params['id'] . '?' . http_build_query(array_intersect_key($request->query, ['e' => 1, 's' => 1])),
        ];
        if ($step === 'cancel') {
            return $this->patientPage($request, $clinic, 'cancel', $data);
        }
        if ($step === 'change' && !$late && $appointment['status'] === 'booked') {
            return $this->patientPage($request, $clinic, 'change', $data + $this->times($request, $clinic, $appointment));
        }

        return $this->patientPage($request, $clinic, 'manage', $data);
    }

    public function change(Request $request, array $params): Response
    {
        [$appointment, $clinic] = $this->open($request, $params['id']);
        if ($appointment === null) {
            return $this->badLink($request, $clinic);
        }
        $this->limit($request, 'manage', 20, 3600);
        try {
            $moved = $this->app->booking()->moveByPatient($clinic, $appointment, (int) $request->input('start'), $request->truncatedIp());
        } catch (BookingRefused $refused) {
            $back = '/m/' . $params['id'] . '?' . http_build_query(array_intersect_key($request->query, ['e' => 1, 's' => 1]));

            return $refused->reason === 'late'
                ? $this->done($back, 'manage.too_late', kind: 'warning')
                : $this->done($back . '&step=change&from=' . $request->input('from'), 'book.taken', kind: 'warning');
        }

        return Response::redirect($this->local($this->bookedLink($moved, $request->attributes['locale'])));
    }

    public function cancel(Request $request, array $params): Response
    {
        [$appointment, $clinic] = $this->open($request, $params['id']);
        if ($appointment === null) {
            return $this->badLink($request, $clinic);
        }
        $in = new Input($request);
        $reason = $in->text('reason', 200, false);
        if (!$in->ok()) {
            return $this->patientPage($request, $clinic, 'cancel', [
                'appointment' => $appointment,
                'late' => $this->app->booking()->isLate($clinic, $appointment),
                'hours' => intdiv($clinic['cancel_cutoff_minutes'], 60),
                'link' => '/m/' . $params['id'] . '?' . http_build_query(array_intersect_key($request->query, ['e' => 1, 's' => 1])),
            ], $in);
        }
        try {
            $this->app->booking()->cancel($clinic, $appointment, 'patient', $reason, null, $request->truncatedIp());
        } catch (BookingRefused) {
            return $this->badLink($request, $clinic);
        }

        return $this->patientPage($request, $clinic, 'cancelled', ['appointment' => $appointment]);
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function open(Request $request, string $publicId): array
    {
        $appointment = $this->app->appointments()->findByPublicId($publicId);
        if ($appointment === null) {
            return [null, null];
        }
        $clinic = $this->app->clinics()->find($appointment['clinic_id']);
        if (!$this->signed($request, 'manage', $publicId, $appointment['link_version'])) {
            // A genuine link that is out of date may name the clinic. An altered one may not.
            $genuine = false;
            for ($version = $appointment['link_version']; $version >= 1 && !$genuine; $version--) {
                $genuine = $this->app->links()->isGenuine('manage', $publicId, $version, $request->queryText('e'), $request->queryText('s'));
            }

            return [null, $genuine ? $clinic : null];
        }
        if ($appointment['status'] === 'cancelled' || Availability::unix($appointment['ends_at']) <= $this->app->clock()->timestamp()) {
            return [null, $clinic];
        }

        return [$appointment, $clinic];
    }

    /** @return array<string, mixed> */
    private function times(Request $request, array $clinic, array $appointment): array
    {
        $availability = $this->app->availability();
        $today = $availability->today($clinic);
        $from = $request->queryText('from');
        $from = Input::isDate($from) && $from >= $today ? $from : $today;
        $service = $this->app->services()->find($clinic['id'], $appointment['service_id']);
        $last = (new \DateTimeImmutable($today))->modify('+' . $clinic['max_days_ahead'] . ' days')->format('Y-m-d');
        $later = (new \DateTimeImmutable($from))->modify('+7 days')->format('Y-m-d');
        $chosen = (int) $request->queryText('start');

        return [
            'days' => $availability->openTimes($clinic, $service, [$appointment['practitioner_id']], $from, 7, true, $appointment['id']),
            'from' => $from,
            'earlier' => $from > $today ? max($today, (new \DateTimeImmutable($from))->modify('-7 days')->format('Y-m-d')) : null,
            'later' => $later <= $last ? $later : null,
            'chosen' => $chosen > 0 && $availability->isOpen($clinic, $service, $appointment['practitioner_id'], $chosen, true, $appointment['id']) ? $chosen : null,
        ];
    }
}
