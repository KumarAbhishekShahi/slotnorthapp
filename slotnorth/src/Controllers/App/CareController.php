<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Care;

/** Clinical notes, progress and home exercises for one patient. Demo mode only. */
final class CareController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $patient = $this->patient($request, $params);
        $this->audit($request, 'care.viewed', 'patient', $patient['id']);

        return $this->render($request, $patient);
    }

    public function save(Request $request, array $params): Response
    {
        $patient = $this->patient($request, $params);
        $actor = $this->actor($request);
        $clinic = $actor->clinicId;
        $care = $this->app->care();
        $in = new Input($request);
        $back = '/app/care/' . $patient['id'];
        $now = $this->app->clock()->sql();
        switch ($request->input('action')) {
            case 'note':
                $text = [];
                foreach (Care::PARTS as $part) {
                    $text[$part] = $in->text($part, 2000, $part === 'subjective');
                }
                if (!$in->ok()) {
                    return $this->render($request, $patient, $in);
                }
                $sealed = $this->app->careNotes()->seal($text);
                $signed = $request->input('sign') === '1' ? $now : null;
                $open = $this->openNote($clinic, $patient['id']);
                if ($open === null) {
                    $care->addNote($clinic, $patient['id'], $actor->name, $sealed, $now, $signed);
                } else {
                    $care->saveNote($clinic, $open['id'], $sealed, $signed, $now);
                }
                $this->audit($request, $signed === null ? 'care.note_saved' : 'care.note_signed', 'patient', $patient['id']);

                return $this->done($back, $signed === null ? 'state.saved' : 'care.signed_now');
            case 'score':
                $pain = $in->int('pain', 0, 10);
                $function = $in->int('function', 0, 100);
                if (!$in->ok()) {
                    return $this->render($request, $patient, $in);
                }
                $care->addScore($clinic, $patient['id'], $pain, $function, $this->app->availability()->today($actor->clinic));

                return $this->done($back . '#progress', 'state.saved');
            case 'exercise':
                $exercise = $in->choice('exercise', array_keys(Care::EXERCISES));
                $repeats = $in->int('repeats', 1, 50);
                if (!$in->ok()) {
                    return $this->render($request, $patient, $in);
                }
                $care->setExercise($clinic, $patient['id'], $exercise, $repeats, $now);

                return $this->done($back . '#exercises', 'state.saved');
            case 'remove':
                $care->removeExercise($clinic, $patient['id'], (int) $request->input('exercise'));

                return $this->done($back . '#exercises', 'state.saved');
            default:
                return $this->done($back);
        }
    }

    private function render(Request $request, array $patient, ?Input $in = null): Response
    {
        $clinic = $this->actor($request)->clinicId;
        $draft = $request->queryText('draft') === '1' ? $this->app->careNotes()->draftFromForm($clinic, $patient['id'], $request->attributes['locale']) : null;
        $open = $this->openNote($clinic, $patient['id']);
        $text = $open['text'] ?? [];
        if ($draft !== null) {
            $text['subjective'] = trim(($text['subjective'] ?? '') . "\n" . $draft);
        }

        return $this->page($request, 'app/care', [
            'patient' => $patient, 'parts' => Care::PARTS, 'text' => $text, 'drafted' => $draft !== null, 'no_draft' => $draft === null && $request->queryText('draft') === '1',
            'notes' => array_values(array_filter($this->app->careNotes()->notes($clinic, $patient['id']), static fn (array $note) => $note['signed_at'] !== null)),
            'scores' => $this->app->care()->scores($clinic, $patient['id']),
            'exercises' => array_map(static fn (array $row) => $row + ['picture' => Care::EXERCISES[$row['exercise']] ?? 'muscle', 'count' => count(array_filter(explode(',', $row['days_done'])))], $this->app->care()->exercises($clinic, $patient['id'])),
            'library' => array_keys(Care::EXERCISES),
        ], $in);
    }

    /** @return array<string, mixed>|null the note that is not signed yet */
    private function openNote(int $clinicId, int $patientId): ?array
    {
        foreach ($this->app->careNotes()->notes($clinicId, $patientId) as $note) {
            if ($note['signed_at'] === null) {
                return $note;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function patient(Request $request, array $params): array
    {
        $actor = $this->require($request, 'care');

        return $this->found($this->app->patients()->find($actor->clinicId, $this->id($params), $actor->onlyPractitioner()));
    }
}
