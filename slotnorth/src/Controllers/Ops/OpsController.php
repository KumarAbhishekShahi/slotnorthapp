<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Ops;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Lang;
use SlotNorth\Core\Markdown;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Health;

/** Pages X1 to X4. No query here reads anything about a patient. Records are only counted. */
final class OpsController extends Controller
{
    public function clinics(Request $request, array $params): Response
    {
        $search = $request->queryText('q');
        $like = '%' . addcslashes($search, '\\%_') . '%';
        $since = $this->app->clock()->now()->modify('-30 days')->format('Y-m-d H:i:s');
        $rows = $this->app->db()->all(
            "SELECT c.id, c.name, c.slug, c.status, c.is_demo, c.created_at, s.plan, s.status AS plan_status,
                    (SELECT COUNT(*) FROM appointments a WHERE a.clinic_id = c.id AND a.created_at > :since) AS bookings,
                    (SELECT COUNT(*) FROM practitioners p WHERE p.clinic_id = c.id AND p.active = 1) AS practitioners,
                    (SELECT MAX(u.last_login_at) FROM memberships m JOIN users u ON u.id = m.user_id WHERE m.clinic_id = c.id AND m.status = 'active') AS last_login_at
               FROM clinics c LEFT JOIN subscriptions s ON s.clinic_id = c.id WHERE c.name LIKE :name OR c.slug LIKE :slug ORDER BY c.id DESC LIMIT 200",
            ['since' => $since, 'name' => $like, 'slug' => $like],
        );

        return $this->ops($request, 'clinics', ['clinics' => $rows, 'search' => $search]);
    }

    public function clinic(Request $request, array $params): Response
    {
        return $this->clinicPage($request, $this->id($params));
    }

    public function saveClinic(Request $request, array $params): Response
    {
        $clinic = $this->found($this->app->clinics()->find($this->id($params)));
        $now = $this->app->clock()->sql();
        if ($request->input('action') === 'restore') {
            if ($clinic['status'] === 'suspended') {
                $this->app->clinics()->update($clinic['id'], ['status' => 'live'], $now);
                $this->app->audit()->write('platform_admin', 'clinic.restored', $clinic['id'], $request->attributes['admin_id'], 'clinic', $clinic['id'], [], $request->ip);
            }

            return $this->done('/ops/clinics/' . $clinic['id'], 'ops.restored');
        }
        $in = new Input($request);
        $reason = $in->text('reason', 400);
        if (!$in->ok()) {
            return $this->clinicPage($request, $clinic['id'], $in);
        }
        if ($clinic['status'] !== 'live') {
            return $this->done('/ops/clinics/' . $clinic['id'], 'ops.only_live', kind: 'warning');
        }
        $this->app->db()->transaction(function () use ($request, $clinic, $reason, $now): void {
            $this->app->clinics()->update($clinic['id'], ['status' => 'suspended'], $now);
            $this->app->audit()->write('platform_admin', 'clinic.suspended', $clinic['id'], $request->attributes['admin_id'], 'clinic', $clinic['id'], [], $request->ip);
            foreach ($this->app->memberships()->usersWithRoles($clinic['id'], ['owner']) as $owner) {
                $this->app->notifier()->toUser($owner['user_id'], 'clinic_suspended', $owner['locale'], "clinic_suspended:{$clinic['id']}:{$owner['user_id']}:{$now}", ['reason' => rtrim($reason, '.')], $clinic['id']);
            }
        });

        return $this->done('/ops/clinics/' . $clinic['id'], 'ops.suspended');
    }

    public function support(Request $request, array $params): Response
    {
        return $this->ops($request, 'support', ['tickets' => $this->app->tickets()->queue()]);
    }

    public function ticket(Request $request, array $params): Response
    {
        $ticket = $this->found($this->app->tickets()->find($this->id($params)));

        return $this->ops($request, 'ticket', ['ticket' => $ticket, 'messages' => $this->app->tickets()->messages($ticket['id'])]);
    }

    public function replyTicket(Request $request, array $params): Response
    {
        $ticket = $this->found($this->app->tickets()->find($this->id($params)));
        $admin = $request->attributes['admin_id'];
        if ($request->input('action') === 'close') {
            $this->app->tickets()->setStatus($ticket['id'], 'closed', $this->app->clock()->sql());
            $this->app->audit()->write('platform_admin', 'ticket.closed', $ticket['clinic_id'], $admin, 'support_ticket', $ticket['id'], [], $request->ip);

            return $this->done('/ops/support', 'state.saved');
        }
        $in = new Input($request);
        $body = $in->text('message', 5000);
        if (!$in->ok()) {
            return $this->ops($request, 'ticket', ['ticket' => $ticket, 'messages' => $this->app->tickets()->messages($ticket['id'])], $in);
        }
        $this->app->support()->reply($ticket, $body);
        $this->app->audit()->write('platform_admin', 'ticket.replied', $ticket['clinic_id'], $admin, 'support_ticket', $ticket['id'], [], $request->ip);

        return $this->done('/ops/support/' . $ticket['id'], 'ops.replied');
    }

    public function content(Request $request, array $params): Response
    {
        return $this->contentPage($request, $request->queryText('page'), $request->queryText('version'));
    }

    public function saveContent(Request $request, array $params): Response
    {
        $in = new Input($request);
        $slug = $in->text('slug', 60);
        $version = $in->text('version', 20);
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/D', $slug) !== 1) {
            $in->fail('slug', 'err.slug');
        }
        if (preg_match('/^[A-Za-z0-9.\-]+$/D', $version) !== 1) {
            $in->fail('version', 'content.version');
        }
        $back = '/ops/content?page=' . rawurlencode($slug) . '&version=' . rawurlencode($version);
        if (!$in->ok()) {
            return $this->contentPage($request, $slug, $version, $in);
        }
        if ($request->input('action') === 'publish') {
            $problem = $this->app->content()->publish($slug, $version, $request->attributes['admin_id'], $request->ip);

            return $problem === null ? $this->done($back, 'content.published') : $this->done($back, $problem, kind: 'error');
        }
        $texts = [];
        foreach (['en' => Lang::EN, 'fr' => Lang::FR] as $short => $locale) {
            $texts[$locale] = [$in->text('title_' . $short, 140, false), $in->text('body_' . $short, 200000, false)];
        }
        if (!$in->ok()) {
            return $this->contentPage($request, $slug, $version, $in);
        }
        foreach ($texts as $locale => [$title, $body]) {
            if ($title === '' && $body === '') {
                continue;
            }
            if (!$this->app->contentPages()->saveDraft($slug, $locale, $version, $title, $body, $request->attributes['admin_id'], $this->app->clock()->sql())) {
                return $this->done($back, 'content.fixed', kind: 'error');
            }
        }

        return $this->done($back, 'state.saved');
    }

    public function system(Request $request, array $params): Response
    {
        return $this->ops($request, 'system', [
            'jobs' => $this->app->health()->jobs(),
            'counts' => $this->app->health()->messages(),
            'storage' => $this->app->health()->storage(),
            'zones' => Health::timeZoneDataIsCurrent(),
            'errors' => $this->app->db()->all("SELECT template, channel, last_error, COUNT(*) AS total FROM notifications WHERE status = 'failed' AND created_at > :since GROUP BY template, channel, last_error ORDER BY total DESC LIMIT 20", ['since' => $this->app->clock()->now()->modify('-7 days')->format('Y-m-d H:i:s')]),
        ]);
    }

    /** Puts failed messages of the last week back in the queue. */
    public function retry(Request $request, array $params): Response
    {
        $count = $this->app->db()->run(
            "UPDATE notifications SET status = 'queued', attempts = 0, send_after = :now, last_error = NULL WHERE status = 'failed' AND params_enc IS NOT NULL AND created_at > :since",
            ['now' => $this->app->clock()->sql(), 'since' => $this->app->clock()->now()->modify('-7 days')->format('Y-m-d H:i:s')],
        )->rowCount();

        return $this->done('/ops/system', 'ops.retried', ['count' => $count]);
    }

    private function clinicPage(Request $request, int $id, ?Input $in = null): Response
    {
        $clinic = $this->found($this->app->clinics()->find($id));
        $count = fn (string $sql) => (int) $this->app->db()->value($sql, ['clinic' => $id]);

        return $this->ops($request, 'clinic', [
            'clinic' => array_intersect_key($clinic, array_flip(['id', 'name', 'slug', 'status', 'city', 'province', 'created_at', 'closes_at'])),
            'plan' => $this->app->subscriptions()->find($id),
            'owners' => array_values(array_filter($this->app->memberships()->people($id), static fn (array $one) => $one['role'] === 'owner')),
            'usage' => [
                'practitioners' => $count('SELECT COUNT(*) FROM practitioners WHERE clinic_id = :clinic AND active = 1'),
                'patients' => $count('SELECT COUNT(*) FROM patients WHERE clinic_id = :clinic'),
                'appointments' => $count('SELECT COUNT(*) FROM appointments WHERE clinic_id = :clinic'),
                'offers' => $count('SELECT COUNT(*) FROM waitlist_offers WHERE clinic_id = :clinic'),
                'texts' => $this->app->reminders()->used($id),
            ],
        ], $in);
    }

    private function contentPage(Request $request, string $slug, string $version, ?Input $in = null): Response
    {
        $this->app->content()->ensureStarters();
        $versions = $slug === '' ? [] : $this->app->contentPages()->versions($slug);
        $known = $version !== '' ? $version : ($versions[0]['version'] ?? '');
        $english = $slug === '' ? null : $this->app->contentPages()->find($slug, Lang::EN, $known);
        $french = $slug === '' ? null : $this->app->contentPages()->find($slug, Lang::FR, $known);
        $preview = [];
        foreach (['en-CA' => $english, 'fr-CA' => $french] as $locale => $page) {
            if ($page !== null) {
                $preview[$locale] = ['title' => $page['title'], 'body' => Markdown::html($page['body_md'])];
            }
        }

        return $this->ops($request, 'content', [
            'slugs' => $this->app->contentPages()->slugs(), 'slug' => $slug, 'version' => $known, 'versions' => $versions, 'english' => $english, 'french' => $french,
            'published' => ($english['published_at'] ?? null) !== null, 'preview' => $preview,
        ], $in);
    }

    /** @param array<string, mixed> $data */
    private function ops(Request $request, string $template, array $data, ?Input $in = null): Response
    {
        return $this->app->page($request, 'pages/ops/' . $template, $data, 200, $in, 'layouts/ops');
    }
}
