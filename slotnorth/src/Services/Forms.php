<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Lang;

/** Which form goes to whom, and when. */
final class Forms
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly App $app)
    {
    }

    /** Sends the forms attached to the service. Runs inside the booking transaction. */
    public function assignFor(array $clinic, array $appointment): void
    {
        foreach ($this->app->services()->forms($clinic['id'], $appointment['service_id']) as $templateId => $when) {
            $template = $this->app->forms()->template($clinic['id'], $templateId);
            $version = $template === null || $template['archived_at'] !== null ? null : $this->app->forms()->newestVersion($templateId, true);
            if ($version === null || ($when === 'new_patients' && $this->app->forms()->hasSubmitted($clinic['id'], $appointment['patient_id'], $templateId))) {
                continue;
            }
            $languages = $this->languages($version['id']);
            if ($languages === []) {
                continue;
            }
            $id = $this->app->forms()->createAssignment($clinic['id'], [
                'public_id' => Ids::publicId(),
                'patient_id' => $appointment['patient_id'],
                'appointment_id' => $appointment['id'],
                'form_version_id' => $version['id'],
                'locale' => in_array($appointment['locale'], $languages, true) ? $appointment['locale'] : $languages[0],
                'expires_at' => $this->expiry($appointment),
                'created_at' => $this->app->clock()->sql(),
            ]);
            $this->request($clinic, $appointment, $id, 1);
        }
    }

    /** The link lasts until 24 hours after the visit, wherever the visit moves. */
    public function followMove(array $clinic, array $appointment): void
    {
        foreach ($this->app->forms()->ofAppointment($clinic['id'], $appointment['id']) as $form) {
            if (in_array($form['status'], ['sent', 'in_progress'], true)) {
                $this->app->forms()->updateAssignment($clinic['id'], $form['id'], ['expires_at' => $this->expiry($appointment)]);
            }
        }
    }

    /** Clears the wrong tries, cancels the old link and sends a new one. */
    public function unlockAndResend(array $clinic, array $form): void
    {
        $this->app->db()->transaction(function () use ($clinic, $form): void {
            $version = $form['link_version'] + 1;
            $this->app->forms()->updateAssignment($clinic['id'], $form['id'], ['dob_attempts' => 0, 'link_version' => $version]);
            $appointment = $this->app->appointments()->find($clinic['id'], $form['appointment_id']);
            $this->request($clinic, $appointment, $form['id'], $version);
        });
    }

    /** The form as the patient or staff read it. */
    public function content(array $assignment, string $locale): FormContent
    {
        return FormContent::fromRows($assignment['structure_json'], $this->app->forms()->translations($assignment['form_version_id'])[$locale] ?? null);
    }

    /** @return array<string, mixed> question => answer */
    public function answers(array $assignment): array
    {
        $response = $this->app->forms()->response($assignment['clinic_id'], $assignment['id']);
        if ($response === null) {
            return [];
        }

        return json_decode((string) $this->app->crypto()->decrypt($response['answers_enc']), true) ?? [];
    }

    /** Saves one step on top of what is stored. */
    public function saveStep(array $assignment, array $answers, int $step): void
    {
        $all = $this->withoutHidden($this->content($assignment, $assignment['locale']), $answers + $this->answers($assignment));
        $this->app->db()->transaction(function () use ($assignment, $all, $step): void {
            $furthest = max($step + 1, $assignment['last_step'] ?? 1);
            $this->app->forms()->saveResponse($assignment['id'], $this->app->crypto()->encrypt(json_encode($all, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $furthest, $this->app->clock()->sql());
            if ($assignment['status'] === 'sent') {
                $this->app->forms()->updateAssignment($assignment['clinic_id'], $assignment['id'], ['status' => 'in_progress']);
            }
        });
    }

    /** Answers to questions that no longer apply are dropped. */
    private function withoutHidden(FormContent $content, array $answers): array
    {
        foreach ($content->questions() as $question) {
            if (!$content->applies($question, $answers)) {
                $answers[$question['key']] = null;
            }
        }

        return array_filter($answers, static fn ($answer) => $answer !== null);
    }

    /** After this, changes go through the clinic. */
    public function submit(array $clinic, array $assignment, string $signedName, string $ip): void
    {
        $this->app->db()->transaction(function () use ($clinic, $assignment, $signedName, $ip): void {
            $now = $this->app->clock()->sql();
            $row = $this->app->db()->row('SELECT status FROM form_assignments WHERE id = :id AND clinic_id = :clinic FOR UPDATE', ['id' => $assignment['id'], 'clinic' => $clinic['id']]);
            if (!in_array($row['status'], ['sent', 'in_progress'], true)) {
                return;
            }
            $this->app->forms()->finishResponse($assignment['id'], $signedName, $now);
            $this->app->forms()->updateAssignment($clinic['id'], $assignment['id'], ['status' => 'submitted', 'submitted_at' => $now]);
            $this->app->audit()->write('patient', 'form.submitted', $clinic['id'], null, 'form_assignment', $assignment['id'], [], $ip);
            if ($clinic['notify_form_submitted'] !== 1) {
                return;
            }
            $staff = array_column($this->app->memberships()->usersWithRoles($clinic['id'], ['owner', 'manager']), 'locale', 'user_id');
            $visit = $assignment['appointment_id'] === null ? null : $this->app->appointments()->find($clinic['id'], $assignment['appointment_id']);
            $practitioner = $visit === null ? null : $this->app->practitioners()->find($clinic['id'], $visit['practitioner_id']);
            if (($practitioner['user_id'] ?? null) !== null) {
                $staff += [$practitioner['user_id'] => $this->app->users()->find($practitioner['user_id'])['locale']];
            }
            foreach ($staff as $userId => $locale) {
                $this->app->notifier()->toUser($userId, 'form_submitted', $locale, "form_submitted:{$assignment['id']}:{$userId}", ['link' => '/app/responses/' . $assignment['id']], $clinic['id']);
            }
        });
    }

    /** @return list<string> languages whose wording is complete and approved; English and French first */
    public function languages(int $versionId): array
    {
        $rows = array_filter($this->app->forms()->translations($versionId), static fn (array $row) => $row['approved_at'] !== null);
        $order = [Lang::EN, Lang::FR];
        $names = array_keys($rows);
        usort($names, static fn (string $a, string $b) => (array_search($a, $order, true) === false ? 9 : array_search($a, $order, true)) <=> (array_search($b, $order, true) === false ? 9 : array_search($b, $order, true)));

        return $names;
    }

    private function request(array $clinic, array $appointment, int $formId, int $linkVersion): void
    {
        $this->app->notifier()->toPatient($clinic['id'], $appointment['patient_id'], $appointment['id'], 'email', 'form_request', $appointment['locale'], "form_request:{$formId}:{$linkVersion}", ['form_id' => $formId]);
    }

    private function expiry(array $appointment): string
    {
        return Availability::sql(Availability::unix($appointment['ends_at']) + 86400);
    }
}
