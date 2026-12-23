<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Page B8. The link names a clinic and a patient, and is signed. */
final class PreferencesController extends LinkController
{
    public function show(Request $request, array $params): Response
    {
        [$clinic, $patient] = $this->open($request, $params['id']);

        return $patient === null ? $this->badLink($request) : $this->patientPage($request, $clinic, 'preferences', [
            'email_on' => $patient['email_opt_out'] === 0,
            'texts_on' => $patient['sms_opt_in'] === 1,
            'has_phone' => $patient['phone'] !== null,
        ]);
    }

    public function save(Request $request, array $params): Response
    {
        [$clinic, $patient] = $this->open($request, $params['id']);
        if ($patient === null) {
            return $this->badLink($request);
        }
        $emailOff = $request->input('email_reminders') !== '1';
        $texts = $request->input('sms') === '1' && $patient['phone'] !== null;
        $locale = $request->attributes['locale'];
        $this->app->db()->transaction(function () use ($request, $clinic, $patient, $emailOff, $texts, $locale): void {
            $this->app->patients()->update($clinic['id'], $patient['id'], ['email_opt_out' => $emailOff ? 1 : 0], $this->app->clock()->sql());
            if ($texts) {
                $this->app->patientRecords()->chooseTexts($clinic['id'], $patient['id'], true, $locale, $request->truncatedIp());
            } elseif ($patient['sms_opt_in'] === 1) {
                $this->app->reminders()->stopTexts($clinic['id'], $patient['id'], $locale, $request->ip);
            }
            $this->app->audit()->write('patient', 'consent.preferences_saved', $clinic['id'], null, 'patient', $patient['id'], ['email_opt_out', 'sms_opt_in'], $request->ip);
        });

        return $this->done('/prefs/' . $params['id'] . '?' . http_build_query($request->query), 'form.saved');
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function open(Request $request, string $id): array
    {
        if (preg_match('/^(\d{1,12})-(\d{1,12})$/D', $id, $found) !== 1 || !$this->signed($request, 'prefs', $id, 1)) {
            return [null, null];
        }

        return [$this->app->clinics()->find((int) $found[1]), $this->app->patients()->find((int) $found[1], (int) $found[2])];
    }
}
