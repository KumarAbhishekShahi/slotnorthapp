<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Demo;

/** Page D1. These routes exist only in demo mode. */
final class DemoController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        return $this->page($request, 'demo/start', ['title' => $this->t($request, 'nav.demo'), 'ready' => $this->app->demo()->clinic() !== null]);
    }

    public function enter(Request $request, array $params): Response
    {
        $clinic = $this->app->demo()->clinic();
        if ($clinic === null) {
            return $this->done('/demo', 'demo.not_ready', kind: 'warning');
        }
        $role = $request->input('role');
        if (!isset(Demo::STAFF[$role])) {
            $this->app->session()->signOut();
            if ($role === 'patient') {
                $this->app->session()->set('demo_patient', (int) $this->app->db()->value('SELECT id FROM patients WHERE clinic_id = :clinic AND email = :email ORDER BY id LIMIT 1', ['clinic' => $clinic['id'], 'email' => Demo::PATIENT]));

                return Response::redirect('/my');
            }

            return Response::redirect(($request->attributes['locale'] === 'fr-CA' ? '/fr' : '') . '/c/' . $clinic['slug']);
        }
        $user = $this->app->users()->findByEmail(Demo::STAFF[$role]);
        $this->app->session()->signIn($user['id'], $clinic['id'], $user['session_version']);
        $this->app->users()->signedIn($user['id'], $this->app->clock()->sql());

        return Response::redirect('/app');
    }

    public function outbox(Request $request, array $params): Response
    {
        $clinic = $this->app->demo()->clinic();

        return $this->page($request, 'demo/outbox', ['title' => $this->t($request, 'demo.outbox'), 'messages' => $clinic === null ? [] : $this->app->demo()->outbox($clinic['id'])]);
    }
}
