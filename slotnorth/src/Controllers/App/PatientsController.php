<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Pages C4 and C5. Opening a profile is always logged. */
final class PatientsController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'patients');
        $search = $request->queryText('q');
        $page = max(1, min(1000, (int) $request->queryText('page')));
        $rows = mb_strlen($search) >= 2 ? $this->app->patients()->search($actor->clinicId, $search, $page, $actor->onlyPractitioner(), self::PER_PAGE) : [];
        $more = count($rows) > self::PER_PAGE;
        $people = [];
        foreach (array_slice($rows, 0, self::PER_PAGE) as $row) {
            $people[] = ['id' => $row['id'], 'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'preferred_name' => $row['preferred_name'], 'born' => substr($this->app->patientRecords()->dob($row), 0, 4), 'last_visit_at' => $row['last_visit_at'], 'duplicate' => $row['possible_duplicate_of'] !== null];
        }

        return $this->page($request, 'app/patients', [
            'search' => $search,
            'people' => $people,
            'page_number' => $page,
            'more' => $more,
            'duplicates' => $search === '' && $this->allowsMerge($actor) ? $this->app->patients()->possibleDuplicates($actor->clinicId) : [],
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        if ($params['id'] === 'new') {
            $actor = $this->require($request, 'patients');
            if ($actor->role === 'practitioner') {
                $this->found(null);
            }

            return $this->page($request, 'app/patient_new');
        }
        $actor = $this->require($request, 'patients');
        $patient = $this->patient($actor, $this->id($params));
        if ($request->queryText('merge') !== '' && $this->allowsMerge($actor)) {
            $other = $this->patient($actor, (int) $request->queryText('merge'));
            if ($other['id'] === $patient['id']) {
                $this->found(null);
            }
            $this->audit($request, 'patient.viewed', 'patient', $patient['id']);
            $this->audit($request, 'patient.viewed', 'patient', $other['id']);

            return $this->page($request, 'app/merge', ['keep' => $this->readable($patient), 'other' => $this->readable($other)]);
        }
        $this->audit($request, 'patient.viewed', 'patient', $patient['id']);

        return $this->render($request, $actor, $patient);
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'patients');
        $in = new Input($request);
        if ($params['id'] === 'new') {
            if ($actor->role === 'practitioner') {
                $this->found(null);
            }
            $data = $this->app->patientRecords()->read($in, $actor->clinic, true);
            if (!$in->ok()) {
                return $this->page($request, 'app/patient_new', [], $in);
            }
            $id = $this->app->db()->transaction(function () use ($request, $actor, $data): int {
                $id = $this->app->patientRecords()->findOrCreate($actor->clinicId, $data, $actor->clinic['default_locale'])['id'];
                $this->audit($request, 'patient.created', 'patient', $id);

                return $id;
            });

            return $this->done('/app/patients/' . $id, 'state.saved');
        }
        $patient = $this->patient($actor, $this->id($params));
        $data = $this->app->patientRecords()->read($in, $actor->clinic, true);
        $note = $in->text('note', 1000, false);
        $locale = $in->choice('language', ['en-CA', 'fr-CA']);
        if (!$in->ok()) {
            return $this->render($request, $actor, $patient, $in);
        }
        $values = [
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'preferred_name' => $data['preferred_name'] ?: null,
            'email' => $data['email'] ?: null, 'phone' => $data['phone'] ?: null, 'locale' => $locale,
            'contact_name' => $data['contact_name'] ?: null, 'contact_relationship' => $data['contact_relationship'] ?: null,
        ];
        $changed = array_keys(array_filter($values, static fn ($value, $name) => $value !== $patient[$name], ARRAY_FILTER_USE_BOTH));
        if ($data['dob'] !== $this->app->patientRecords()->dob($patient)) {
            $values += ['date_of_birth_enc' => $this->app->crypto()->encrypt($data['dob']), 'dob_hash' => $this->app->patientRecords()->dobHash($actor->clinicId, $data['dob'])];
            $changed[] = 'date_of_birth';
        }
        if ($note !== $this->app->patientRecords()->note($patient)) {
            $values['notes_enc'] = $note === '' ? null : $this->app->crypto()->encrypt($note);
            $changed[] = 'note';
        }
        if ($in->checked('not_duplicate')) {
            $values['possible_duplicate_of'] = null;
        }
        $this->app->db()->transaction(function () use ($request, $actor, $patient, $values, $changed): void {
            $this->app->patients()->update($actor->clinicId, $patient['id'], $values, $this->app->clock()->sql());
            $this->app->patientRecords()->refreshVisits($actor->clinic, $patient['id']);
            $this->audit($request, 'patient.changed', 'patient', $patient['id'], $changed);
        });

        return $this->done('/app/patients/' . $patient['id'], 'state.saved');
    }

    public function merge(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'merge');
        $keep = $this->patient($actor, $this->id($params));
        $other = $this->patient($actor, (int) $request->input('other'));
        if ($keep['id'] === $other['id']) {
            $this->found(null);
        }
        $choices = [];
        foreach (['first_name', 'last_name', 'preferred_name', 'dob', 'email', 'phone', 'locale', 'contact_name', 'contact_relationship'] as $field) {
            $choices[$field] = $request->input('take_' . $field);
        }
        $this->app->db()->transaction(function () use ($request, $actor, $keep, $other, $choices): void {
            $this->app->patientRecords()->merge($actor->clinic, $keep['id'], $other['id'], $choices);
            $this->audit($request, 'patient.merged', 'patient', $keep['id'], ['from:' . $other['id']]);
        });

        return $this->done('/app/patients/' . $keep['id'], 'patient.merged');
    }

    private function allowsMerge(Actor $actor): bool
    {
        return \SlotNorth\Security\Policy::allows($actor->role, 'merge');
    }

    /** @return array<string, mixed> */
    private function patient(Actor $actor, int $id): array
    {
        return $this->found($this->app->patients()->find($actor->clinicId, $id, $actor->onlyPractitioner()));
    }

    /** @return array<string, mixed> */
    private function readable(array $patient): array
    {
        $dob = $this->app->patientRecords()->dob($patient);
        $note = $this->app->patientRecords()->note($patient);
        unset($patient['date_of_birth_enc'], $patient['notes_enc'], $patient['dob_hash']);

        return $patient + ['dob' => $dob, 'note' => $note];
    }

    private function render(Request $request, Actor $actor, array $patient, ?Input $in = null): Response
    {
        return $this->page($request, 'app/patient', [
            'patient' => $this->readable($patient),
            'visits' => $this->app->appointments()->ofPatient($actor->clinicId, $patient['id'], $actor->onlyPractitioner()),
            'forms' => $this->app->forms()->ofPatient($actor->clinicId, $patient['id']),
            'messages' => $this->app->notifications()->ofPatient($actor->clinicId, $patient['id']),
            'consents' => $this->app->consents()->ofPatient($actor->clinicId, $patient['id']),
        ], $in);
    }
}
