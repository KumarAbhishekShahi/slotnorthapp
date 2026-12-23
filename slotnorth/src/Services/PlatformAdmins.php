<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use InvalidArgumentException;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Lang;
use SlotNorth\Security\Password;

final class PlatformAdmins
{
    public const LINK_MINUTES = 60;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Creates the admin, or sends an existing admin a new link. No password is ever chosen here.
     *
     * @return bool true when a new account was made
     */
    public function create(string $email): bool
    {
        $email = mb_strtolower(trim($email));
        if (strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('That is not a valid email address.');
        }

        return $this->app->db()->transaction(function () use ($email): bool {
            $now = $this->app->clock()->now();
            $nowSql = $now->format(Clock::SQL);
            $user = $this->app->users()->findByEmail($email);
            if ($user !== null && $user['is_platform_admin'] !== 1) {
                throw new InvalidArgumentException('That email belongs to a clinic account. Use a separate address for the admin.');
            }
            if ($user !== null && $user['status'] !== 'active') {
                throw new InvalidArgumentException('That admin account is disabled.');
            }
            $userId = $user['id'] ?? $this->app->users()->createPlatformAdmin($email, Password::unusable(), Lang::EN, $nowSql);

            $token = Ids::token();
            $this->app->authTokens()->cancelUnused('reset_password', $userId, $nowSql);
            $this->app->notifications()->skipQueuedForUser($userId, 'reset_password');
            $this->app->authTokens()->create(
                'reset_password',
                Ids::tokenHash($token),
                $userId,
                $email,
                $now->modify('+' . self::LINK_MINUTES . ' minutes')->format(Clock::SQL),
                $nowSql,
            );
            $this->app->notifier()->toUser(
                $userId,
                'reset_password',
                $user['locale'] ?? Lang::EN,
                'reset_password:' . Ids::tokenHash($token),
                ['link' => '/reset/' . $token],
            );
            $this->app->audit()->write('system', $user === null ? 'admin.created' : 'admin.link_sent', subjectType: 'user', subjectId: $userId);

            return $user === null;
        });
    }
}
