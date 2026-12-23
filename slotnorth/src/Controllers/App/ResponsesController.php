<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Integrations\Translation\TranslationResult;

/** Page C8. The address holds the number of the form that was sent. */
final class ResponsesController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $form = $this->form($request, $params);
        $this->audit($request, 'form.viewed', 'form_assignment', $form['id']);

        return $this->read($request, $form);
    }

    /** Demo only: sample English for a patient's own words. */
    public function translate(Request $request, array $params): Response
    {
        $form = $this->form($request, $params);
        $key = $request->input('question');
        $answer = $this->app->formService()->answers($form)[$key] ?? null;
        $result = $this->app->translator()->translate(is_string($answer) ? $answer : '', '', 'en-CA');
        $shown = [
            'outcome' => $result->outcome,
            'label' => $this->t($request, 'translate.label'),
            'notice' => $this->t($request, 'translate.notice'),
            'text' => $result->outcome === TranslationResult::FOUND ? $result->text : $this->t($request, 'translate.' . $result->outcome),
            'wait' => $result->waitSeconds,
        ];
        if (str_contains($request->header('accept'), 'application/json')) {
            $response = new Response(200, json_encode($shown, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $response->headers['Content-Type'] = 'application/json; charset=utf-8';

            return $response;
        }

        return $this->read($request, $form, ['question' => $key] + $shown);
    }

    /** @param array<string, mixed>|null $translated */
    private function read(Request $request, array $form, ?array $translated = null): Response
    {
        return $this->page($request, 'app/response', $this->app->formDocument()->data($form, $request->attributes['locale']) + [
            'translated' => $translated,
            'id' => $form['id'],
            'patient_id' => $form['patient_id'],
            'reviewed_at' => $form['reviewed_at'],
            'reviewed_by' => $form['reviewed_by'] === null ? '' : ($this->app->users()->find($form['reviewed_by'])['full_name'] ?? ''),
            'may_translate' => $this->app->config->isDemo() && $this->app->router()->has('/demo'),
        ]);
    }

    public function review(Request $request, array $params): Response
    {
        $form = $this->form($request, $params);
        $actor = $this->actor($request);
        if ($form['status'] === 'submitted') {
            $this->app->forms()->updateAssignment($actor->clinicId, $form['id'], ['status' => 'reviewed', 'reviewed_at' => $this->app->clock()->sql(), 'reviewed_by' => $actor->userId]);
            $this->audit($request, 'form.reviewed', 'form_assignment', $form['id']);
        }

        return $this->done('/app/responses/' . $form['id'], 'response.reviewed');
    }

    public function pdf(Request $request, array $params): Response
    {
        $form = $this->form($request, $params);
        $document = $this->app->formDocument()->make($form, $request->attributes['locale']);
        $this->audit($request, 'form.printed', 'form_assignment', $form['id']);
        $response = new Response(200, $document['body']);
        $response->headers['Content-Type'] = $document['type'] === 'pdf' ? 'application/pdf' : 'text/html; charset=utf-8';
        if ($document['type'] === 'pdf') {
            $response->headers['Content-Disposition'] = 'inline; filename="form-' . $form['id'] . '.pdf"';
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function form(Request $request, array $params): array
    {
        $actor = $this->require($request, 'form_answers');
        $form = $this->found($this->app->forms()->assignment($actor->clinicId, $this->id($params)));
        // Practitioners read the forms of their own patients only.
        $this->found($this->app->patients()->find($actor->clinicId, $form['patient_id'], $actor->onlyPractitioner()));
        if (!in_array($form['status'], ['submitted', 'reviewed'], true)) {
            throw HttpException::notFound();
        }

        return $form;
    }
}
