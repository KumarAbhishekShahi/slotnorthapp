<?php

declare(strict_types=1);

namespace SlotNorth\Core\Middleware;

use SlotNorth\Core\Actor;
use SlotNorth\Core\App;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;

/**
 * Loads the signed-in person's place in their clinic on every request, so a removed person,
 * a changed role or a changed password takes effect on the next page.
 */
final class ClinicMiddleware implements Middleware
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request, ?Route $route, callable $next): Response
    {
        if ($route === null || ($route->roles === [] && !$route->ops)) {
            return $next($request);
        }
        if ($route->ops) {
            return $this->admin($request, $next);
        }
        $session = $this->app->session();
        $userId = $session->get('user_id');
        $clinicId = $session->get('clinic_id');
        $member = is_int($userId) && is_int($clinicId) ? $this->app->memberships()->findActive($clinicId, $userId) : null;
        if ($member === null || $member['session_version'] !== $session->get('session_version')) {
            if ($userId !== null) {
                $session->signOut();
            }

            // The demo has no passwords. Anyone who opens a staff page from a link or a bookmark enters as the fictional owner.
            if ($this->app->config->isDemo() && $this->app->demo()->enterAs('owner')) {
                if ($request->method !== 'GET') {
                    return Response::redirect('/app');
                }
                $session->setNotice('demo.entered', 'info');

                return $this->handle($request, $route, $next);
            }

            return Response::redirect('/login');
        }
        $clinic = $this->app->clinics()->find($clinicId);
        $actor = new Actor($userId, $clinicId, $member['role'], $member['practitioner_id'], $clinic, $member['full_name']);
        $request->attributes['actor'] = $actor;
        $request->attributes['role'] = $member['role'];
        if ($request->attributes['locale_is_fallback'] === true) {
            $request->attributes['locale'] = $clinic['default_locale'];
        }
        if ($request->method === 'POST' && $actor->isReadOnly() && !$route->whenReadOnly) {
            $session->setNotice('state.readonly');

            return Response::redirect('/app');
        }

        return $next($request);
    }

    /** An address outside the allow-list, or anyone who is not an admin, sees "not found". Off in demo mode. */
    private function admin(Request $request, callable $next): Response
    {
        $session = $this->app->session();
        if ($this->app->config->isDemo() || !in_array($request->ip, (array) $this->app->config->get('ops.allowed_ips'), true)) {
            throw HttpException::notFound();
        }
        $userId = $session->get('user_id');
        $user = is_int($userId) ? $this->app->users()->find($userId) : null;
        if ($user === null || $user['is_platform_admin'] !== 1 || $user['status'] !== 'active' || $user['session_version'] !== $session->get('session_version')) {
            if ($userId === null) {
                return Response::redirect('/login');
            }
            throw HttpException::notFound();
        }
        $request->attributes['admin_id'] = $userId;

        return $next($request);
    }
}
