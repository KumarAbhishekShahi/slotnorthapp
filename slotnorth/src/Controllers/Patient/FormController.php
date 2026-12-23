<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Core\Format;
use SlotNorth\Core\Input;
use SlotNorth\Core\Lang;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;
use SlotNorth\Services\FormContent;
use SlotNorth\Services\Forms;

/** Page B5. A link and the date of birth open the form; each step saves. */
final class FormController extends LinkController
{
    public function show(Request $request, array $params): Response
    {
        [$form, $clinic] = $this->open($request, $params['id']);
        if ($form === null) {
            return $this->badLink($request, $clinic);
        }
        if (in_array($form['status'], ['submitted', 'reviewed'], true)) {
            return $this->thanks($request, $clinic, $form);
        }
        if (!$this->unlocked($form)) {
            return $this->start($request, $clinic, $form);
        }
        // Someone who uses the language button on an open form wants the form in that language.
        $chosen = $request->cookie(Lang::COOKIE);
        if ($chosen !== $form['locale'] && in_array($form['locale'], Lang::ALL, true) && in_array($chosen, Lang::ALL, true) && in_array($chosen, $this->app->formService()->languages($form['form_version_id']), true)) {
            $this->app->forms()->updateAssignment($clinic['id'], $form['id'], ['locale' => $chosen]);
            $form['locale'] = $chosen;
        }
        $content = $this->app->formService()->content($form, $form['locale']);
        $steps = $content->steps();
        $asked = $request->queryText('step');
        // Without a number, the patient goes on where they stopped, on any device.
        $step = ctype_digit($asked) ? max(1, min((int) $asked, count($steps) + 1)) : min($form['last_step'] ?? 1, count($steps) + 1);

        return $step > count($steps) ? $this->review($request, $clinic, $form, $content) : $this->step($request, $clinic, $form, $content, $step);
    }

    public function unlock(Request $request, array $params): Response
    {
        [$form, $clinic] = $this->open($request, $params['id']);
        if ($form === null || !in_array($form['status'], ['sent', 'in_progress'], true)) {
            return $this->badLink($request, $clinic);
        }
        $this->limit($request, 'form-unlock', 30, 900);
        if ($form['dob_attempts'] >= Forms::MAX_ATTEMPTS) {
            return $this->start($request, $clinic, $form, null, true);
        }
        $in = new Input($request);
        $language = $in->choice('language', $this->app->formService()->languages($form['form_version_id']));
        $dob = $in->birthDate('dob', $this->app->availability()->today($clinic));
        if (!$in->ok()) {
            return $this->start($request, $clinic, $form, $in);
        }
        if (!hash_equals($form['dob_hash'], $this->app->patientRecords()->dobHash($clinic['id'], $dob))) {
            $this->app->forms()->countAttempt($clinic['id'], $form['id']);
            $form = $this->app->forms()->assignment($clinic['id'], $form['id']);
            if ($form['dob_attempts'] >= Forms::MAX_ATTEMPTS) {
                $this->app->audit()->write('patient', 'form.locked', $clinic['id'], null, 'form_assignment', $form['id'], [], $request->ip);
            }
            $in->fail('dob', 'form.wrong_dob', ['left' => max(0, Forms::MAX_ATTEMPTS - $form['dob_attempts'])]);

            return $this->start($request, $clinic, $form, $in);
        }
        $this->app->forms()->updateAssignment($clinic['id'], $form['id'], ['dob_attempts' => 0, 'locale' => $language]);
        $this->app->session()->set('form', ['id' => $form['id'], 'version' => $form['link_version']]);
        $response = Response::redirect($this->link($request, $params['id']));
        if (in_array($language, Lang::ALL, true)) {
            $response->cookie(Lang::COOKIE, $language, $this->app->clock()->timestamp() + 31536000);
        }

        return $response;
    }

    public function save(Request $request, array $params): Response
    {
        [$form, $clinic] = $this->open($request, $params['id']);
        if ($form === null || !in_array($form['status'], ['sent', 'in_progress'], true) || !$this->unlocked($form)) {
            return $this->wantsJson($request) ? $this->json(['saved' => false], 403) : Response::redirect($this->link($request, $params['id']));
        }
        $content = $this->app->formService()->content($form, $form['locale']);
        $steps = $content->steps();
        $number = $this->id($params, 'n');
        if (!isset($steps[$number - 1])) {
            $this->found(null);
        }
        $in = new Input($request);
        $answers = $content->read($in, $steps[$number - 1], $this->app->formService()->answers($form));
        if (!$in->ok()) {
            return $this->wantsJson($request) ? $this->json(['saved' => false, 'errors' => array_keys($in->errors)], 422) : $this->step($request, $clinic, $form, $content, $number, $in);
        }
        $this->app->formService()->saveStep($form, $answers, $number);
        $next = $this->link($request, $params['id']) . '&step=' . ($number + 1);

        return $this->wantsJson($request) ? $this->json(['saved' => true, 'next' => $next]) : Response::redirect($next);
    }

    public function submit(Request $request, array $params): Response
    {
        [$form, $clinic] = $this->open($request, $params['id']);
        if ($form === null) {
            return $this->badLink($request, $clinic);
        }
        if (in_array($form['status'], ['submitted', 'reviewed'], true)) {
            return $this->thanks($request, $clinic, $form);
        }
        if (!$this->unlocked($form)) {
            return Response::redirect($this->link($request, $params['id']));
        }
        $content = $this->app->formService()->content($form, $form['locale']);
        $missing = $content->firstIncomplete($this->app->formService()->answers($form));
        if ($missing !== null) {
            return $this->done($this->link($request, $params['id']) . '&step=' . $missing, 'form.incomplete', kind: 'warning');
        }
        $in = new Input($request);
        $name = $in->name('signature', max: 120);
        if (!$in->ok()) {
            return $this->review($request, $clinic, $form, $content, $in);
        }
        $this->app->formService()->submit($clinic, $form, $name, $request->ip);

        return $this->thanks($request, $clinic, $form);
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function open(Request $request, string $publicId): array
    {
        $form = $this->app->forms()->assignmentByPublicId($publicId);
        if ($form === null || !$this->app->links()->isGenuine('form', $publicId, $form['link_version'], $request->queryText('e'), $request->queryText('s'))) {
            return [null, null];
        }
        $clinic = $this->app->clinics()->find($form['clinic_id']);
        // The visit may have moved since the link was made, so the stored date decides, not the one in the link.
        if ($form['status'] === 'void' || Availability::unix($form['expires_at']) <= $this->app->clock()->timestamp()) {
            return [null, $clinic];
        }

        return [$form, $clinic];
    }

    private function unlocked(array $form): bool
    {
        return $this->app->session()->get('form') === ['id' => $form['id'], 'version' => $form['link_version']];
    }

    private function link(Request $request, string $publicId): string
    {
        return '/f/' . $publicId . '?' . http_build_query(array_intersect_key($request->query, ['e' => 1, 's' => 1]));
    }

    private function start(Request $request, array $clinic, array $form, ?Input $in = null, bool $locked = false): Response
    {
        $locked = $locked || $form['dob_attempts'] >= Forms::MAX_ATTEMPTS;
        $names = ['en-CA' => 'English', 'fr-CA' => 'Français', 'pa' => 'ਪੰਜਾਬੀ', 'zh-Hans' => '简体中文', 'es' => 'Español'];
        $languages = array_intersect_key($names, array_flip($this->app->formService()->languages($form['form_version_id'])));

        return $this->patientPage($request, $clinic, $locked ? 'form_locked' : 'form_start', [
            'languages' => $languages,
            'language' => isset($languages[$request->attributes['locale']]) && $form['status'] === 'sent' ? $request->attributes['locale'] : $form['locale'],
            'action' => str_replace('?', '/unlock?', $this->link($request, $form['public_id'])),
            'phone' => Format::phone($clinic['phone']),
        ], $locked ? null : $in, $locked ? 423 : 200);
    }

    /** @return array<string, string> */
    private function wording(array $form, FormContent $content): array
    {
        return in_array($form['locale'], Lang::ALL, true) ? [] : ($content->strings['page'] ?? []);
    }

    private function step(Request $request, array $clinic, array $form, FormContent $content, int $number, ?Input $in = null): Response
    {
        $answers = $this->app->formService()->answers($form);
        $questions = [];
        $step = $content->steps()[$number - 1];
        $here = array_column($step['questions'], 'key');
        foreach ($step['questions'] as $question) {
            $rule = $question['show_if'] ?? null;
            // A question that depends on an earlier step is left out when it does not apply.
            if ($rule !== null && !in_array($rule['question'], $here, true) && !$content->applies($question, $answers)) {
                continue;
            }
            $questions[] = [
                'key' => $question['key'], 'type' => $question['type'], 'required' => $question['required'], 'text' => $content->text($question['key']), 'help' => $content->help($question['key']),
                'options' => array_map(static fn (string $option) => ['value' => $option, 'text' => $content->option($question['key'], $option)], $question['options'] ?? []),
                'answer' => $answers[$question['key']] ?? null,
                'show_if' => $rule !== null && in_array($rule['question'], $here, true) ? $rule['question'] . '=' . $rule['value'] : null,
            ];
        }
        $request = $this->inFormLanguage($request, $form);

        return $this->patientPage($request, $clinic, 'form_step', [
            'title' => $content->title(),
            'heading' => $content->stepName($step['key']),
            'questions' => $questions,
            'number' => $number,
            'total' => count($content->steps()) + 1,
            'form_locale' => $form['locale'],
            'action' => str_replace('?', '/step/' . $number . '?', $this->link($request, $form['public_id'])),
            'previous' => $number > 1 ? $this->link($request, $form['public_id']) . '&step=' . ($number - 1) : null,
        ], $in, 200, $this->wording($form, $content));
    }

    private function review(Request $request, array $clinic, array $form, FormContent $content, ?Input $in = null): Response
    {
        $answers = $this->app->formService()->answers($form);
        $wording = $this->wording($form, $content);
        $lang = $this->app->lang();
        $yes = $wording['state.yes'] ?? $lang->get($form['locale'], 'state.yes');
        $no = $wording['state.no'] ?? $lang->get($form['locale'], 'state.no');
        $steps = [];
        foreach ($content->steps() as $index => $step) {
            $rows = [];
            foreach ($step['questions'] as $question) {
                if ($content->applies($question, $answers)) {
                    $rows[] = ['text' => $content->text($question['key']), 'answer' => $content->display($question, $answers[$question['key']] ?? null, $yes, $no)];
                }
            }
            $steps[] = ['name' => $content->stepName($step['key']), 'rows' => $rows, 'link' => $this->link($request, $form['public_id']) . '&step=' . ($index + 1)];
        }

        return $this->patientPage($this->inFormLanguage($request, $form), $clinic, 'form_review', [
            'title' => $content->title(),
            'steps' => $steps,
            'total' => count($steps) + 1,
            'agreement' => $content->text($content->signature()['key']),
            'form_locale' => $form['locale'],
            'action' => str_replace('?', '/submit?', $this->link($request, $form['public_id'])),
            'previous' => $this->link($request, $form['public_id']) . '&step=' . count($steps),
        ], $in, 200, $wording);
    }

    private function thanks(Request $request, array $clinic, array $form): Response
    {
        $content = $this->app->formService()->content($form, $form['locale']);

        return $this->patientPage($this->inFormLanguage($request, $form), $clinic, 'form_done', ['form_locale' => $form['locale']], wording: $this->wording($form, $content));
    }

    /** Once a form is open, its own language is used rather than the site's. */
    private function inFormLanguage(Request $request, array $form): Request
    {
        if (in_array($form['locale'], Lang::ALL, true)) {
            $request->attributes['locale'] = $form['locale'];
        }

        return $request;
    }

    private function wantsJson(Request $request): bool
    {
        return $request->header('accept') === 'application/json';
    }

    private function json(array $data, int $status = 200): Response
    {
        $response = new Response($status, json_encode($data, JSON_THROW_ON_ERROR));
        $response->headers['Content-Type'] = 'application/json; charset=utf-8';

        return $response;
    }
}
