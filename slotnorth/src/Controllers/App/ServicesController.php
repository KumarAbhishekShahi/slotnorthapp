<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Page C10. Services are hidden, never deleted, because past visits point to them. */
final class ServicesController extends Controller
{
    public function index(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'services');

        return $this->page($request, 'app/services', ['services' => $this->app->services()->all($actor->clinicId)]);
    }

    public function show(Request $request, array $params): Response
    {
        return $this->form($request, $params);
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'services');
        $id = ($params['id'] ?? 'new') === 'new' ? 0 : $this->id($params);
        if ($id !== 0) {
            $this->found($this->app->services()->find($actor->clinicId, $id));
        }
        $practitioners = array_map('strval', array_column($this->app->practitioners()->all($actor->clinicId), 'id'));
        $templates = array_map('strval', array_column($this->app->forms()->templates($actor->clinicId, true), 'id'));
        $in = new Input($request);
        $values = [
            'name_en' => $in->text('name_en', 100),
            'name_fr' => $in->text('name_fr', 100, false) ?: null,
            'description_en' => $in->text('description_en', 400, false) ?: null,
            'description_fr' => $in->text('description_fr', 400, false) ?: null,
            'duration_min' => $in->int('duration_min', 10, 240, 5),
            'buffer_min' => $in->int('buffer_min', 0, 60, 5),
            'price_cents' => $in->cents('price', 999999),
            'tax_note' => $in->choice('tax_note', ['not_shown', 'plus_tax', 'no_tax']),
            'bookable_online' => $in->checked('bookable_online') ? 1 : 0,
            'active' => $in->checked('active') ? 1 : 0,
        ];
        $chosen = array_map('intval', $in->choices('practitioners', $practitioners));
        $forms = [];
        foreach ($in->choices('forms', $templates) as $template) {
            $forms[(int) $template] = $in->raw('applies_' . $template) === 'every_visit' ? 'every_visit' : 'new_patients';
        }
        if (!$in->ok()) {
            return $this->form($request, $params, $in);
        }
        $this->app->db()->transaction(function () use ($request, $actor, $id, $values, $chosen, $forms): void {
            if ($id === 0) {
                $id = $this->app->services()->create($actor->clinicId, $values + ['sort_order' => count($this->app->services()->all($actor->clinicId)), 'created_at' => $this->app->clock()->sql()]);
            } else {
                $this->app->services()->update($actor->clinicId, $id, $values);
            }
            $this->app->services()->setPractitioners($actor->clinicId, $id, $chosen);
            $this->app->services()->setForms($id, $forms);
            $this->audit($request, 'service.saved', 'service', $id);
        });

        return $this->done('/app/services', 'state.saved');
    }

    private function form(Request $request, array $params, ?Input $in = null): Response
    {
        $actor = $this->require($request, 'services');
        $new = ($params['id'] ?? 'new') === 'new';
        $service = $new ? null : $this->found($this->app->services()->find($actor->clinicId, $this->id($params)));

        return $this->page($request, 'app/service', [
            'service' => $service,
            'example' => $new ? $this->example($request) : null,
            'practitioners' => $this->app->practitioners()->all($actor->clinicId),
            'chosen' => $new ? array_column($this->app->practitioners()->all($actor->clinicId), 'id') : $this->app->services()->practitionerIds($actor->clinicId, $service['id']),
            'templates' => $this->app->forms()->templates($actor->clinicId, true),
            'forms' => $new ? [] : $this->app->services()->forms($actor->clinicId, $service['id']),
        ], $in);
    }

    /** Three starting points for an empty list. @return array<string, mixed>|null */
    private function example(Request $request): ?array
    {
        return [
            'first' => ['name_en' => 'First visit', 'name_fr' => 'Première visite', 'duration_min' => 60, 'buffer_min' => 15],
            'followup' => ['name_en' => 'Follow-up visit', 'name_fr' => 'Visite de suivi', 'duration_min' => 30, 'buffer_min' => 0],
            'massage' => ['name_en' => 'Massage therapy', 'name_fr' => 'Massothérapie', 'duration_min' => 60, 'buffer_min' => 15],
        ][$request->queryText('example')] ?? null;
    }
}
