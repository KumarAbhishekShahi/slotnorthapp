<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Account;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Password;

/** Links from emails: confirm an address, set a new password, join a team. Opening one never changes anything. */
final class TokenController extends Controller
{
    /** Hides how long the work took, so nobody can tell whether an account exists. */
    private const RESET_MICROSECONDS = 300_000;

    public function verify(Request $request, array $params): Response
    {
        $row = $this->app->authTokens()->findUsable('verify_email', Ids::tokenHash($params['token']), $this->app->clock()->sql());

        return $row === null ? $this->gone($request) : $this->page($request, 'account/verify', ['email' => $row['email']]);
    }

    public function saveVerify(Request $request, array $params): Response
    {
        $user = $this->app->accounts()->verifyEmail($params['token']);
        if ($user === null) {
            return $this->gone($request);
        }
        if ($user['totp_secret_enc'] !== null) {
            return $this->done('/app/setup', 'verify.done');
        }
        (new LoginController($this->app))->startTwoStep($user);

        return Response::redirect('/login/setup');
    }

    public function askReset(Request $request, array $params): Response
    {
        return $this->page($request, 'account/reset');
    }

    public function sendReset(Request $request, array $params): Response
    {
        $started = hrtime(true);
        $in = new Input($request);
        $email = $in->email('email');
        if (!$in->ok()) {
            return $this->page($request, 'account/reset', [], $in);
        }
        $this->limit($request, 'reset-ip', 20, 3600);
        if ($this->app->limiter()->hit('reset-account', $email, 5, 3600)) {
            $this->app->accounts()->requestReset($email);
        }
        $response = $this->page($request, 'account/reset_sent');
        $left = self::RESET_MICROSECONDS - intdiv(hrtime(true) - $started, 1000);
        if ($left > 0) {
            usleep($left);
        }

        return $response;
    }

    public function newPassword(Request $request, array $params): Response
    {
        $row = $this->app->authTokens()->findUsable('reset_password', Ids::tokenHash($params['token']), $this->app->clock()->sql());

        return $row === null ? $this->gone($request) : $this->page($request, 'account/new_password');
    }

    public function savePassword(Request $request, array $params): Response
    {
        $row = $this->app->authTokens()->findUsable('reset_password', Ids::tokenHash($params['token']), $this->app->clock()->sql());
        if ($row === null) {
            return $this->gone($request);
        }
        $in = new Input($request);
        $password = $in->secret('password');
        $problem = $this->app->accounts()->passwordProblem($password, $row['email']);
        if ($problem !== null) {
            $in->fail('password', $problem);

            return $this->page($request, 'account/new_password', [], $in);
        }
        if (!$this->app->accounts()->resetPassword($params['token'], $password)) {
            return $this->gone($request);
        }
        $this->app->session()->signOut();

        return $this->done('/login', 'reset.done');
    }

    public function invite(Request $request, array $params): Response
    {
        $row = $this->invitation($params['token']);

        return $row === null ? $this->gone($request) : $this->page($request, 'account/invite', $this->inviteData($row));
    }

    public function acceptInvite(Request $request, array $params): Response
    {
        $row = $this->invitation($params['token']);
        if ($row === null) {
            return $this->gone($request);
        }
        $this->limit($request, 'invite', 20, 900);
        $existing = $this->app->users()->findByEmail($row['email']);
        $in = new Input($request);
        $password = $in->secret('password');
        $name = '';
        if ($existing === null) {
            $name = $in->name('full_name', max: 120);
            $problem = $this->app->accounts()->passwordProblem($password, $row['email'], $name);
            if ($problem !== null) {
                $in->fail('password', $problem);
            }
        } elseif ($existing['is_platform_admin'] === 1 || $this->app->accounts()->checkPassword($row['email'], $password) === null) {
            $in->fail('password', 'login.error');
        }
        if (!$in->ok()) {
            return $this->page($request, 'account/invite', $this->inviteData($row), $in);
        }
        $locale = $request->attributes['locale'];
        $hash = $existing === null ? Password::hash($password) : null;
        $userId = $this->app->db()->transaction(function () use ($row, $existing, $hash, $name, $locale, $request): ?int {
            $now = $this->app->clock()->sql();
            if (!$this->app->authTokens()->use($row['id'], $now)) {
                return null;
            }
            $userId = $existing['id'] ?? $this->app->users()->create($row['email'], $hash, $name, $locale, $now, true);
            $this->app->memberships()->add($row['clinic_id'], $userId, $row['role'], $now);
            $this->app->audit()->write('staff', 'team.joined', $row['clinic_id'], $userId, 'user', $userId, ip: $request->ip);

            return $userId;
        });
        if ($userId === null) {
            return $this->gone($request);
        }
        $user = $this->app->users()->find($userId);
        (new LoginController($this->app))->startTwoStep($user);

        return Response::redirect($user['totp_secret_enc'] === null ? '/login/setup' : '/login/code');
    }

    /** @return array<string, mixed>|null */
    private function invitation(string $token): ?array
    {
        return $this->app->authTokens()->findUsable('invite', Ids::tokenHash($token), $this->app->clock()->sql());
    }

    /** @return array<string, mixed> */
    private function inviteData(array $row): array
    {
        return [
            'clinic' => $this->app->clinics()->find($row['clinic_id'])['name'],
            'role' => $row['role'],
            'email' => $row['email'],
            'known' => $this->app->users()->findByEmail($row['email']) !== null,
        ];
    }

    private function gone(Request $request): Response
    {
        return $this->page($request, 'account/link_ended', status: 410);
    }
}
