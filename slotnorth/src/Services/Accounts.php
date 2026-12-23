<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Request;
use SlotNorth\Security\Password;
use SlotNorth\Security\Totp;

/** Registration, sign-in, password reset and invitations: F07 steps 1 to 4, F08 and F09. */
final class Accounts
{
    public const RECOVERY_CODES = 10;

    public function __construct(private readonly App $app)
    {
    }

    /** Null when the password may be used, otherwise a language key. */
    public function passwordProblem(#[\SensitiveParameter] string $password, string ...$personal): ?string
    {
        if (mb_strlen($password) < 12 || mb_strlen($password) > 128) {
            return 'err.password_length';
        }
        $plain = mb_strtolower($password);
        $common = file($this->app->root . '/config/common-passwords.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        if (in_array($plain, $common, true) || preg_match('/^(.)\1+$/u', $plain) === 1) {
            return 'err.password_common';
        }
        foreach ($personal as $word) {
            if ($word !== '' && $plain === mb_strtolower($word)) {
                return 'err.password_common';
            }
        }

        return null;
    }

    /**
     * Creates the clinic and its owner. When the email already has an account nothing is created,
     * and that person gets an email offering sign-in, so the page can stay the same.
     *
     * @param array{full_name: string, email: string, password: string, clinic_name: string, province: string, postal_code: string, news: bool} $form
     */
    public function register(#[\SensitiveParameter] array $form, string $locale, Request $request): void
    {
        $hash = Password::hash($form['password']);
        $now = $this->app->clock()->now();
        $sql = $now->format(Clock::SQL);
        $this->app->db()->transaction(function () use ($form, $locale, $request, $hash, $now, $sql): void {
            $existing = $this->app->users()->findByEmail($form['email']);
            if ($existing !== null) {
                $this->app->notifier()->toUser($existing['id'], 'signup_existing', $existing['locale'], 'signup_existing:' . $existing['id'] . ':' . $now->format('YmdH'), ['link' => '/login']);

                return;
            }
            $userId = $this->app->users()->create($form['email'], $hash, $form['full_name'], $locale, $sql, false, $form['news']);
            $version = $this->app->content()->version('agreement');
            $clinicId = $this->app->clinics()->create([
                'slug' => $this->freeSlug($form['clinic_name']),
                'name' => $form['clinic_name'],
                'province' => $form['province'],
                'postal_code' => $form['postal_code'],
                'email' => $form['email'],
                'default_locale' => $locale,
                'privacy_contact_name' => $form['full_name'],
                'privacy_contact_email' => $form['email'],
                'agreement_version' => $version,
                'agreement_accepted_at' => $sql,
                'created_at' => $sql,
                'updated_at' => $sql,
            ]);
            $this->app->memberships()->add($clinicId, $userId, 'owner', $sql);
            $trial = $now->modify('+' . $this->app->plans()['trial']['days'] . ' days')->format(Clock::SQL);
            $this->app->subscriptions()->create($clinicId, ['plan' => 'trial', 'status' => 'trialing', 'trial_ends_at' => $trial, 'updated_at' => $sql]);
            $this->app->consents()->forUser($clinicId, $userId, 'clinic_agreement', true, $version, $locale, $request->truncatedIp(), $sql);
            $this->app->consents()->forUser($clinicId, $userId, 'privacy_notice', true, $this->app->content()->version('privacy'), $locale, $request->truncatedIp(), $sql);
            if ($form['news']) {
                $this->app->consents()->forUser($clinicId, $userId, 'marketing_email', true, $version, $locale, $request->truncatedIp(), $sql);
            }
            $this->app->audit()->write('staff', 'clinic.created', $clinicId, $userId, 'clinic', $clinicId, ip: $request->ip);
            $this->sendVerification($userId, $form['email'], $locale);
        });
    }

    public function sendVerification(int $userId, string $email, string $locale): void
    {
        $this->sendToken('verify_email', $userId, $email, $locale, '+24 hours', '/verify/');
    }

    /** @return array<string, mixed>|null the person, once */
    public function verifyEmail(string $token): ?array
    {
        return $this->app->db()->transaction(function () use ($token): ?array {
            $now = $this->app->clock()->sql();
            $row = $this->app->authTokens()->findUsable('verify_email', Ids::tokenHash($token), $now);
            if ($row === null || !$this->app->authTokens()->use($row['id'], $now)) {
                return null;
            }
            $this->app->users()->markVerified($row['user_id'], $now);
            $user = $this->app->users()->find($row['user_id']);
            $this->app->notifier()->toUser($user['id'], 'welcome', $user['locale'], 'welcome:' . $user['id'], ['link' => '/app/setup']);
            $this->app->audit()->write('staff', 'user.verified', null, $user['id'], 'user', $user['id']);

            return $user;
        });
    }

    /** Checks email and password. The time taken does not depend on whether the account exists. */
    public function checkPassword(string $email, #[\SensitiveParameter] string $password): ?array
    {
        $user = $this->app->users()->findByEmail($email);
        // The hash of a random value, made by the same algorithm on this server.
        $hash = $user['password_hash'] ?? $this->app->dummyHash();
        $right = Password::verify($password, $hash);
        if (!$right || $user === null || $user['status'] !== 'active') {
            return null;
        }
        if (Password::needsRehash($user['password_hash'])) {
            $this->app->users()->setPassword($user['id'], Password::hash($password), $this->app->clock()->sql(), false);
        }

        return $user;
    }

    /** An app code works once; a recovery code is used up. */
    public function checkCode(array $user, string $code): bool
    {
        $code = strtolower((string) preg_replace('/[\s\-]/', '', $code));
        if (preg_match('/^\d{6}$/D', $code) === 1) {
            $secret = $this->app->crypto()->decrypt((string) $user['totp_secret_enc']);
            $step = $secret === null ? null : Totp::verify($secret, $code, $this->app->clock()->timestamp());

            return $step !== null && $this->app->limiter()->hit('totp-used', $user['id'] . ':' . $step, 1, 180);
        }

        return $this->app->db()->transaction(function () use ($user, $code): bool {
            $row = $this->app->db()->row('SELECT recovery_codes_json FROM users WHERE id = :id FOR UPDATE', ['id' => $user['id']]);
            $hashes = json_decode((string) $row['recovery_codes_json'], true) ?: [];
            $hash = $this->recoveryHash($user['id'], $code);
            $left = array_values(array_filter($hashes, static fn (string $stored) => !hash_equals($stored, $hash)));
            if (count($left) === count($hashes)) {
                return false;
            }
            $this->app->users()->setRecoveryCodes($user['id'], $left);
            $this->app->audit()->write('staff', 'user.recovery_code_used', null, $user['id'], 'user', $user['id']);

            return true;
        });
    }

    /** @return list<string> ten new codes, shown once */
    public function newRecoveryCodes(int $userId): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $code = substr(Ids::publicId(), 0, 10);
            $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
        }
        $this->app->users()->setRecoveryCodes($userId, array_map(fn (string $code) => $this->recoveryHash($userId, str_replace('-', '', $code)), $codes));

        return $codes;
    }

    /** @return list<string> recovery codes */
    public function saveTotp(int $userId, string $secret): array
    {
        $this->app->users()->setTotp($userId, $this->app->crypto()->encrypt($secret), []);
        $this->app->audit()->write('staff', 'user.two_step_on', null, $userId, 'user', $userId);

        return $this->newRecoveryCodes($userId);
    }

    public function requestReset(string $email): void
    {
        $user = $this->app->users()->findByEmail($email);
        if ($user !== null && $user['status'] === 'active') {
            $this->app->db()->transaction(fn () => $this->sendToken('reset_password', $user['id'], $email, $user['locale'], '+60 minutes', '/reset/'));
        }
    }

    public function resetPassword(string $token, #[\SensitiveParameter] string $password): bool
    {
        $hash = Password::hash($password);

        return $this->app->db()->transaction(function () use ($token, $hash): bool {
            $now = $this->app->clock()->sql();
            $row = $this->app->authTokens()->findUsable('reset_password', Ids::tokenHash($token), $now);
            if ($row === null || !$this->app->authTokens()->use($row['id'], $now)) {
                return false;
            }
            $this->app->users()->markVerified($row['user_id'], $now);
            $this->changePassword($row['user_id'], $hash);

            return true;
        });
    }

    /** Ends every session of this person. */
    public function changePassword(int $userId, string $hash): void
    {
        $now = $this->app->clock()->sql();
        $this->app->users()->setPassword($userId, $hash, $now);
        $user = $this->app->users()->find($userId);
        $this->app->notifier()->toUser($userId, 'password_changed', $user['locale'], 'password_changed:' . $userId . ':' . $user['session_version'], ['link' => '/contact']);
        $this->app->audit()->write('staff', 'user.password_changed', null, $userId, 'user', $userId);
    }

    public function invite(int $clinicId, int $byUserId, string $byName, string $email, string $role, string $locale, string $clinicName): void
    {
        $this->app->db()->transaction(function () use ($clinicId, $byName, $email, $role, $locale, $clinicName): void {
            $now = $this->app->clock()->now();
            $sql = $now->format(Clock::SQL);
            $token = Ids::token();
            $this->app->authTokens()->cancelInvites($clinicId, $email, $sql);
            $id = $this->app->authTokens()->create('invite', Ids::tokenHash($token), null, $email, $now->modify('+7 days')->format(Clock::SQL), $sql, $clinicId, $role);
            $this->app->notifier()->toAddress($clinicId, 'team_invite', $locale, 'team_invite:' . $id, ['to' => $email, 'name' => $byName, 'clinic' => $clinicName, 'link' => '/invite/' . $token]);
        });
    }

    private function sendToken(string $purpose, int $userId, string $email, string $locale, string $lasts, string $path): void
    {
        $now = $this->app->clock()->now();
        $sql = $now->format(Clock::SQL);
        $token = Ids::token();
        $this->app->authTokens()->cancelUnused($purpose, $userId, $sql);
        $this->app->notifications()->skipQueuedForUser($userId, $purpose);
        $this->app->authTokens()->create($purpose, Ids::tokenHash($token), $userId, $email, $now->modify($lasts)->format(Clock::SQL), $sql);
        $this->app->notifier()->toUser($userId, $purpose, $locale, $purpose . ':' . Ids::tokenHash($token), ['link' => $path . $token]);
    }

    /** maple-lane-physio, then maple-lane-physio-2 and so on. */
    private function freeSlug(string $name): string
    {
        $ascii = (string) transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $name);
        $base = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-'), 0, 55), '-');
        $base = strlen($base) < 3 ? 'clinic-' . substr(Ids::publicId(), 0, 6) : $base;
        $slug = $base;
        for ($i = 2; $this->app->clinics()->slugTaken($slug); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    private function recoveryHash(int $userId, string $code): string
    {
        return hash_hmac('sha256', 'recovery|' . $userId . '|' . $code, $this->app->config->key('app.hash_key'));
    }
}
