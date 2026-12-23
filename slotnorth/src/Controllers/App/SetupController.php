<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Page C1: six steps, then publish. */
final class SetupController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'settings');

        return $this->render($request, $actor, []);
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'settings');
        $user = $this->app->users()->find($actor->userId);
        if ($request->input('action') === 'resend') {
            if ($user['email_verified_at'] === null && $this->app->limiter()->hit('verify-send', (string) $user['id'], 5, 3600)) {
                $this->app->db()->transaction(fn () => $this->app->accounts()->sendVerification($user['id'], $user['email'], $user['locale']));
            }

            return $this->done('/app/setup', 'setup.resent');
        }
        if ($actor->clinic['status'] !== 'setup') {
            return Response::redirect('/app/setup');
        }
        $missing = array_keys(array_filter($this->steps($actor), static fn (bool $done) => !$done));
        if ($user['email_verified_at'] === null) {
            $missing[] = 'verify';
        }
        if ($missing !== []) {
            return $this->render($request, $actor, $missing, 422);
        }
        $this->app->db()->transaction(function () use ($request, $actor): void {
            $this->app->clinics()->update($actor->clinicId, ['status' => 'live'], $this->app->clock()->sql());
            $this->audit($request, 'clinic.published', 'clinic', $actor->clinicId);
        });

        return $this->done('/app/setup', 'setup.live');
    }

    /** @return array<string, bool> step => done */
    private function steps(Actor $actor): array
    {
        $clinic = $actor->clinic;
        $online = $this->app->services()->online($clinic['id']);
        $withHours = array_column($this->app->hours()->rules($clinic['id']), 'practitioner_id');
        $ready = false;
        $formsReady = false;
        foreach ($online as $service) {
            $people = array_column($this->app->practitioners()->forService($clinic['id'], $service['id'], true), 'id');
            $ready = $ready || array_intersect($people, $withHours) !== [];
            $formsReady = $formsReady || $this->app->services()->forms($clinic['id'], $service['id']) !== [];
        }

        return [
            'clinic' => $clinic['address_line'] !== null && $clinic['city'] !== null && $clinic['phone'] !== null,
            'team' => $this->app->practitioners()->all($clinic['id']) !== [],
            'services' => $online !== [],
            'hours' => $ready,
            'forms' => $formsReady,
            'test' => $this->app->appointments()->anyExists($clinic['id']),
        ];
    }

    /** @param list<string> $missing */
    private function render(Request $request, Actor $actor, array $missing, int $status = 200): Response
    {
        $steps = $this->steps($actor);

        return $this->page($request, 'app/setup', [
            'steps' => $steps,
            'done' => count(array_filter($steps)),
            'missing' => $missing,
            'verified' => $this->app->users()->find($actor->userId)['email_verified_at'] !== null,
            'live' => $actor->clinic['status'] !== 'setup',
            'address' => $this->app->config->string('app.url') . '/c/' . $actor->clinic['slug'],
            'links' => ['clinic' => '/app/settings', 'team' => '/app/team#practitioners', 'services' => '/app/services', 'hours' => '/app/hours', 'forms' => '/app/forms', 'test' => '/c/' . $actor->clinic['slug']],
        ], status: $status);
    }
}
