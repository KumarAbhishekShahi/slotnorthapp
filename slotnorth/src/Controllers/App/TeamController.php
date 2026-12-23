<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

final class TeamController extends Controller
{
    private const ROLES = ['owner', 'manager', 'reception', 'practitioner'];

    public function show(Request $request, array $params): Response
    {
        return $this->render($request);
    }

    public function save(Request $request, array $params): Response
    {
        return match ($request->input('action')) {
            'practitioner' => $this->savePractitioner($request),
            default => $this->invite($request),
        };
    }

    public function change(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'team');
        $id = $this->id($params);
        $remove = $request->input('action') === 'remove';
        $in = new Input($request);
        $role = $remove ? '' : $in->choice('role', self::ROLES);
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $changed = $this->app->db()->transaction(function () use ($request, $actor, $id, $remove, $role): bool {
            $owners = $this->app->memberships()->countOwnersForUpdate($actor->clinicId);
            $person = $this->found($this->app->memberships()->find($actor->clinicId, $id));
            if ($person['role'] === 'owner' && $owners < 2 && $role !== 'owner') {
                return false;
            }
            if ($remove) {
                $this->app->memberships()->remove($actor->clinicId, $id);
                $this->audit($request, 'team.removed', 'user', $person['user_id']);
            } else {
                $this->app->memberships()->setRole($actor->clinicId, $id, $role);
                $this->audit($request, 'team.role_changed', 'user', $person['user_id'], ['role']);
            }

            return true;
        });

        return $changed
            ? $this->done('/app/team', $remove ? 'team.removed' : 'state.saved')
            : $this->done('/app/team', 'team.last_owner', kind: 'error');
    }

    private function invite(Request $request): Response
    {
        $actor = $this->require($request, 'team');
        $in = new Input($request);
        $email = $in->email('email');
        $role = $in->choice('role', self::ROLES);
        foreach ($this->app->memberships()->people($actor->clinicId) as $person) {
            if ($person['email'] === $email) {
                $in->fail('email', 'team.already');
            }
        }
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        if (!$this->app->limiter()->hit('invite-send', (string) $actor->clinicId, 30, 86400)) {
            return $this->done('/app/team', 'err.many', kind: 'error');
        }
        $this->app->accounts()->invite($actor->clinicId, $actor->userId, $actor->name, $email, $role, $request->attributes['locale'], $actor->clinic['name']);
        $this->audit($request, 'team.invited', 'clinic', $actor->clinicId, [$role]);

        return $this->done('/app/team', 'team.sent', ['email' => $email]);
    }

    private function savePractitioner(Request $request): Response
    {
        $actor = $this->require($request, 'team');
        $id = (int) $request->input('practitioner_id');
        $people = array_column($this->app->memberships()->people($actor->clinicId), 'full_name', 'user_id');
        $in = new Input($request);
        $values = [
            'display_name' => $in->text('display_name', 120),
            'title_en' => $in->text('title_en', 80),
            'title_fr' => $in->text('title_fr', 80, false) ?: null,
            'languages' => $in->text('languages', 120, false) ?: null,
            'accepts_online' => $in->checked('accepts_online') ? 1 : 0,
            'active' => $in->checked('active') ? 1 : 0,
        ];
        $login = (int) $in->choice('user_id', ['0', ...array_map('strval', array_keys($people))]);
        $values['user_id'] = $login === 0 ? null : $login;
        if (!$in->ok()) {
            return $this->render($request, $in, $id);
        }
        $limit = $this->app->billing()->limits($actor->clinicId)['practitioners'];
        $saved = $this->app->db()->transaction(function () use ($request, $actor, $id, $values, $limit): bool {
            $before = $id === 0 ? null : $this->found($this->app->practitioners()->find($actor->clinicId, $id));
            $active = $this->app->practitioners()->countActiveForUpdate($actor->clinicId);
            if ($values['active'] === 1 && ($before['active'] ?? 0) === 0 && $active >= $limit) {
                return false;
            }
            if ($before === null) {
                $id = $this->app->practitioners()->create($actor->clinicId, $values + ['sort_order' => $active, 'created_at' => $this->app->clock()->sql()]);
            } else {
                $this->app->practitioners()->update($actor->clinicId, $id, $values);
            }
            $this->audit($request, 'practitioner.saved', 'practitioner', $id);

            return true;
        });

        return $saved ? $this->done('/app/team', 'state.saved') : $this->done('/app/team', 'team.limit', ['limit' => $limit], 'error');
    }

    private function render(Request $request, ?Input $in = null, int $editing = 0): Response
    {
        $actor = $this->require($request, 'team');
        $edit = $editing ?: (int) ($request->query['edit'] ?? 0);

        return $this->page($request, 'app/team', [
            'people' => $this->app->memberships()->people($actor->clinicId),
            'invites' => $this->app->authTokens()->openInvites($actor->clinicId, $this->app->clock()->sql()),
            'practitioners' => $this->app->practitioners()->all($actor->clinicId, false),
            'edit' => $edit === 0 ? null : $this->found($this->app->practitioners()->find($actor->clinicId, $edit)),
            'limit' => $this->app->billing()->limits($actor->clinicId)['practitioners'],
            'inviting' => $request->input('action') !== 'practitioner',
        ], $in);
    }
}
