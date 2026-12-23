<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Lang;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Password;

final class ProfileController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        return $this->render($request);
    }

    public function save(Request $request, array $params): Response
    {
        return match ($request->input('action')) {
            'password' => $this->password($request),
            'recovery' => $this->recovery($request),
            'clinic' => $this->switchClinic($request),
            default => $this->details($request),
        };
    }

    public function signOutAll(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $this->app->users()->endSessions($actor->userId);
        $this->audit($request, 'user.signed_out_everywhere', 'user', $actor->userId);
        $this->app->session()->signOut();

        return $this->done('/login', 'profile.signed_out');
    }

    private function details(Request $request): Response
    {
        $actor = $this->actor($request);
        $in = new Input($request);
        $name = $in->name('full_name', max: 120);
        $language = $in->choice('language', Lang::ALL);
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $this->app->users()->updateProfile($actor->userId, $name, $language, $this->app->clock()->sql());
        $this->audit($request, 'user.profile_changed', 'user', $actor->userId, ['full_name', 'locale']);
        $response = $this->done('/app/profile', 'state.saved');
        $response->cookie(Lang::COOKIE, $language, $this->app->clock()->timestamp() + 31536000);

        return $response;
    }

    private function password(Request $request): Response
    {
        $actor = $this->actor($request);
        $this->limit($request, 'password-check', 10, 900, (string) $actor->userId);
        $user = $this->app->users()->find($actor->userId);
        $in = new Input($request);
        if (!Password::verify($in->secret('current_password'), $user['password_hash'])) {
            $in->fail('current_password', 'profile.wrong_password');
        }
        $new = $in->secret('new_password');
        $problem = $this->app->accounts()->passwordProblem($new, $user['email'], $user['full_name']);
        if ($problem !== null) {
            $in->fail('new_password', $problem);
        }
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $hash = Password::hash($new);
        $this->app->db()->transaction(fn () => $this->app->accounts()->changePassword($actor->userId, $hash));
        // Every other session ends; this one goes on under a new ID.
        $this->app->session()->signIn($actor->userId, $actor->clinicId, $user['session_version'] + 1);

        return $this->done('/app/profile', 'profile.password_changed');
    }

    private function recovery(Request $request): Response
    {
        $actor = $this->actor($request);
        $this->limit($request, 'password-check', 10, 900, (string) $actor->userId);
        $in = new Input($request);
        if (!Password::verify($in->secret('confirm_password'), $this->app->users()->find($actor->userId)['password_hash'])) {
            $in->fail('confirm_password', 'profile.wrong_password');

            return $this->render($request, $in);
        }
        $codes = $this->app->accounts()->newRecoveryCodes($actor->userId);
        $this->audit($request, 'user.recovery_codes_renewed', 'user', $actor->userId);

        return $this->page($request, 'account/recovery', ['codes' => $codes, 'next' => '/app/profile']);
    }

    private function switchClinic(Request $request): Response
    {
        $actor = $this->actor($request);
        $clinicId = (int) $request->input('clinic_id');
        $this->found($this->app->memberships()->findActive($clinicId, $actor->userId));
        $version = $this->app->users()->find($actor->userId)['session_version'];
        $this->app->session()->signIn($actor->userId, $clinicId, $version);

        return Response::redirect('/app');
    }

    private function render(Request $request, ?Input $in = null): Response
    {
        $actor = $this->actor($request);

        return $this->page($request, 'app/profile', [
            'user' => array_intersect_key($this->app->users()->find($actor->userId), ['email' => 1, 'full_name' => 1, 'locale' => 1]),
            'clinics' => $this->app->memberships()->clinicsOf($actor->userId),
            'current' => $actor->clinicId,
        ], $in);
    }
}
