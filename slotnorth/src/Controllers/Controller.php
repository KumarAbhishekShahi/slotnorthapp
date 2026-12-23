<?php

declare(strict_types=1);

namespace SlotNorth\Controllers;

use SlotNorth\Core\Actor;
use SlotNorth\Core\App;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Policy;

abstract class Controller
{
    final public function __construct(protected readonly App $app)
    {
    }

    /** @param array<string, mixed> $data */
    protected function page(Request $request, string $template, array $data = [], ?Input $input = null, int $status = 200): Response
    {
        return $this->app->page($request, 'pages/' . $template, $data, $status, $input);
    }

    /** @param array<string, string|int> $params */
    protected function done(string $location, ?string $notice = null, array $params = [], string $kind = 'success'): Response
    {
        if ($notice !== null) {
            $this->app->session()->setNotice($notice, $kind, $params);
        }

        return Response::redirect($location);
    }

    protected function actor(Request $request): Actor
    {
        return $request->attributes['actor'];
    }

    protected function require(Request $request, string $action): Actor
    {
        $actor = $this->actor($request);
        if (!Policy::allows($actor->role, $action, $actor->clinic['reception_can_view_forms'] === 1)) {
            throw HttpException::notFound();
        }

        return $actor;
    }

    /** @param list<string> $fields names of changed fields, never values */
    protected function audit(Request $request, string $action, ?string $type = null, ?int $id = null, array $fields = []): void
    {
        $actor = $request->attributes['actor'] ?? null;
        $admin = $request->attributes['admin_id'] ?? null;
        $this->app->audit()->write(
            $admin !== null ? 'platform_admin' : ($actor !== null ? 'staff' : 'patient'),
            $action,
            $actor?->clinicId,
            $admin ?? $actor?->userId,
            $type,
            $id,
            $fields,
            $request->ip,
        );
    }

    protected function limit(Request $request, string $action, int $limit, int $seconds, ?string $subject = null): void
    {
        if (!$this->app->limiter()->hit($action, $subject ?? $request->ip, $limit, $seconds)) {
            throw new HttpException(429, 'err.many');
        }
    }

    protected function t(Request $request, string $key, array $params = []): string
    {
        return $this->app->lang()->get($request->attributes['locale'], $key, $params);
    }

    protected function id(array $params, string $name = 'id'): int
    {
        if (preg_match('/^\d{1,18}$/D', $params[$name] ?? '') !== 1) {
            throw HttpException::notFound();
        }

        return (int) $params[$name];
    }

    /** @template T @param T|null $value @return T */
    protected function found(mixed $value): mixed
    {
        return $value ?? throw HttpException::notFound();
    }
}
