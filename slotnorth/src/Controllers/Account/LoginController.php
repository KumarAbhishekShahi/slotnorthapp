<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Account;

use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Markup;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Totp;

/** Password, then a code. Nobody is signed in until both are right. */
final class LoginController extends Controller
{
    private const PENDING_SECONDS = 600;
    private const DEVICE_COOKIE = '__Host-device';

    public function show(Request $request, array $params): Response
    {
        return $this->page($request, 'account/login');
    }

    public function password(Request $request, array $params): Response
    {
        $in = new Input($request);
        $email = $in->email('email');
        $password = $in->secret('password');
        $limiter = $this->app->limiter();
        if ($limiter->isBlocked('login-account', $email, 5) || $limiter->isBlocked('login-ip', $request->ip, 20)) {
            throw new HttpException(429, 'login.pause');
        }
        $user = $in->ok() && $password !== '' ? $this->app->accounts()->checkPassword($email, $password) : null;
        $adminRefused = $user !== null && $user['is_platform_admin'] === 1
            && ($this->app->config->isDemo() || !in_array($request->ip, (array) $this->app->config->get('ops.allowed_ips'), true));
        if ($user === null || $adminRefused) {
            $limiter->hit('login-account', $email, 5, 900);
            $limiter->hit('login-ip', $request->ip, 20, 900);
            $in->errors = [];
            $in->fail('email', 'login.error');

            return $this->page($request, 'account/login', [], $in);
        }
        $limiter->clear('login-account', $email);
        $this->startTwoStep($user);

        return Response::redirect($user['totp_secret_enc'] === null ? '/login/setup' : '/login/code');
    }

    /** Also used after an email link or invitation has proved who the person is. */
    public function startTwoStep(array $user): void
    {
        $this->app->session()->signOut();
        $this->app->session()->set('pending', ['user' => $user['id'], 'version' => $user['session_version'], 'until' => $this->app->clock()->timestamp() + self::PENDING_SECONDS]);
    }

    public function askCode(Request $request, array $params): Response
    {
        $user = $this->pending();

        return $user === null || $user['totp_secret_enc'] === null ? Response::redirect('/login') : $this->page($request, 'account/code');
    }

    public function code(Request $request, array $params): Response
    {
        $user = $this->pending();
        if ($user === null || $user['totp_secret_enc'] === null) {
            return Response::redirect('/login');
        }
        $in = new Input($request);
        $code = $in->text('code', 20);
        if (!$this->app->limiter()->hit('login-code', (string) $user['id'], 5, 900)) {
            throw new HttpException(429, 'login.pause');
        }
        if (!$in->ok() || !$this->app->accounts()->checkCode($user, $code)) {
            $in->fail('code', 'login.code_error');

            return $this->page($request, 'account/code', [], $in);
        }
        $this->app->limiter()->clear('login-code', (string) $user['id']);

        return $this->finish($request, $user);
    }

    public function setup(Request $request, array $params): Response
    {
        $user = $this->pending();
        if ($user === null || $user['totp_secret_enc'] !== null) {
            return Response::redirect('/login');
        }

        return $this->setupPage($request, $user);
    }

    public function saveSetup(Request $request, array $params): Response
    {
        $user = $this->pending();
        if ($user === null || $user['totp_secret_enc'] !== null) {
            return Response::redirect('/login');
        }
        $secret = $this->newSecret();
        $in = new Input($request);
        $code = (string) preg_replace('/\s/', '', $in->text('code', 20));
        if (!$this->app->limiter()->hit('login-code', (string) $user['id'], 10, 900)) {
            throw new HttpException(429, 'login.pause');
        }
        if (!$in->ok() || Totp::verify($secret, $code, $this->app->clock()->timestamp()) === null) {
            $in->fail('code', 'login.code_error');

            return $this->setupPage($request, $user, $in);
        }
        $codes = $this->app->accounts()->saveTotp($user['id'], $secret);
        $response = $this->finish($request, $user);

        return $this->showRecovery($request, $codes, $response);
    }

    public function logout(Request $request, array $params): Response
    {
        $this->app->session()->signOut();

        return Response::redirect('/login');
    }

    /** @param list<string> $codes */
    private function showRecovery(Request $request, array $codes, Response $next): Response
    {
        $page = $this->page($request, 'account/recovery', ['codes' => $codes, 'next' => $next->headers['Location']]);
        $page->cookies = $next->cookies;

        return $page;
    }

    private function setupPage(Request $request, array $user, ?Input $in = null): Response
    {
        $secret = $this->newSecret();
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class, 'outputBase64' => false, 'svgUseFillAttributes' => true, 'drawLightModules' => false,
            'svgAddXmlHeader' => false, 'addQuietzone' => true, 'quietzoneSize' => 2, 'connectPaths' => true,
        ]);
        $picture = (new QRCode($options))->render(Totp::uri($secret, $user['email'], $this->t($request, 'app.name')));

        return $this->page($request, 'account/two_step', [
            'qr' => new Markup($picture),
            'secret' => trim(chunk_split($secret, 4, ' ')),
        ], $in);
    }

    private function newSecret(): string
    {
        $session = $this->app->session();
        $stored = $session->get('new_totp');
        $secret = is_string($stored) ? $this->app->crypto()->decrypt((string) base64_decode($stored, true)) : null;
        if ($secret === null) {
            $secret = Totp::secret();
            $session->set('new_totp', base64_encode($this->app->crypto()->encrypt($secret)));
        }

        return $secret;
    }

    private function finish(Request $request, array $user): Response
    {
        $clinics = $this->app->memberships()->clinicsOf($user['id']);
        $isAdmin = $user['is_platform_admin'] === 1;
        if ($clinics === [] && !$isAdmin) {
            $this->app->session()->signOut();

            return $this->done('/login', 'login.no_clinic', kind: 'warning');
        }
        $clinicId = $clinics[0]['clinic_id'] ?? null;
        $this->app->session()->signIn($user['id'], $clinicId, $user['session_version']);
        $now = $this->app->clock()->now();
        $device = hash_hmac('sha256', 'device|' . $user['id'], $this->app->config->key('app.link_key'));
        if ($user['last_login_at'] !== null && !hash_equals($device, $request->cookie(self::DEVICE_COOKIE))) {
            $sql = $now->format('Y-m-d H:i:s');
            $this->app->notifier()->toUser($user['id'], 'new_device_signin', $user['locale'], 'new_device:' . $user['id'] . ':' . $now->getTimestamp(), ['date_utc' => $sql, 'time_utc' => $sql, 'link' => '/contact'], $clinicId);
        }
        $this->app->users()->signedIn($user['id'], $now->format('Y-m-d H:i:s'));
        $this->app->audit()->write($isAdmin ? 'platform_admin' : 'staff', 'user.signed_in', $clinicId, $user['id'], 'user', $user['id'], ip: $request->ip);
        $response = Response::redirect($isAdmin ? '/ops/clinics' : '/app');
        $response->cookie(self::DEVICE_COOKIE, $device, $now->getTimestamp() + 31536000);

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function pending(): ?array
    {
        $pending = $this->app->session()->get('pending');
        if (!is_array($pending) || $pending['until'] < $this->app->clock()->timestamp()) {
            return null;
        }
        $user = $this->app->users()->find($pending['user']);

        return $user !== null && $user['status'] === 'active' && $user['session_version'] === $pending['version'] ? $user : null;
    }
}
