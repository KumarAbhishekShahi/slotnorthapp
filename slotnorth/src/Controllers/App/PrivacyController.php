<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Clock;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Security\Password;
use SlotNorth\Security\Policy;

/** Page C16: requests, records past retention, exports and closing the account. */
final class PrivacyController extends Controller
{
    private const KINDS = ['access', 'correction', 'deletion'];

    public function show(Request $request, array $params): Response
    {
        return $this->render($request, $this->require($request, 'privacy_log'));
    }

    public function save(Request $request, array $params): Response
    {
        return match ($request->input('action')) {
            'decide' => $this->decide($request),
            'delete' => $this->deletePast($request),
            default => $this->log($request),
        };
    }

    public function export(Request $request, array $params): Response
    {
        $one = $request->input('scope') === 'patient';
        $actor = $this->require($request, $one ? 'export_patient' : 'export');
        $patient = $one ? $this->found($this->app->patients()->find($actor->clinicId, (int) $request->input('patient'))) : null;
        $in = new Input($request);
        $this->confirmIdentity($request, $in, $actor, 'export_password', true);
        if (!$in->ok()) {
            return $this->render($request, $actor, $in, $patient);
        }
        $now = $this->app->clock()->now();
        if (!$one && $this->app->exports()->fullSince($actor->clinicId, $now->modify('-24 hours')->format(Clock::SQL))) {
            return $this->done('/app/privacy#exports', 'export.once', kind: 'warning');
        }
        $id = $this->app->exports()->request($actor->clinicId, $patient['id'] ?? null, $actor->userId, $now->format(Clock::SQL));
        $this->audit($request, 'export.requested', $one ? 'patient' : 'export', $patient['id'] ?? $id);

        return $this->done('/app/privacy#exports', 'export.preparing');
    }

    public function download(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'export_patient');
        $export = $this->found($this->app->exports()->find($actor->clinicId, $this->id($params)));
        if ($export['patient_id'] === null && !Policy::allows($actor->role, 'export')) {
            throw HttpException::notFound();
        }
        $file = $this->app->storage('exports/' . basename((string) $export['file_path']));
        if ($export['status'] !== 'ready' || $export['expires_at'] <= $this->app->clock()->sql() || !is_file($file)) {
            return $this->done('/app/privacy#exports', 'export.gone', kind: 'warning');
        }
        $this->app->exports()->update($export['id'], ['downloaded_at' => $this->app->clock()->sql()]);
        $this->audit($request, 'export.downloaded', 'export', $export['id']);
        $response = new Response(200);
        $response->file = $file;
        $response->headers['Content-Type'] = 'application/zip';
        $response->headers['Content-Length'] = (string) filesize($file);
        $response->headers['Content-Disposition'] = 'attachment; filename="slotnorth-export-' . substr($export['created_at'], 0, 10) . '.zip"';

        return $response;
    }

    public function close(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'export');
        $in = new Input($request);
        if (!$in->checked('have_export')) {
            $in->fail('have_export', 'close.need_export');
        }
        $this->confirmIdentity($request, $in, $actor, 'close_password');
        $plan = $this->app->subscriptions()->find($actor->clinicId);
        if ($plan !== null && $plan['stripe_subscription_id'] !== null && in_array($plan['status'], ['active', 'past_due'], true) && $plan['cancel_at_period_end'] === 0) {
            $in->fail('have_export', 'close.plan_first');
        }
        if ($actor->clinic['status'] === 'closed') {
            return Response::redirect('/app/privacy');
        }
        if (!$in->ok()) {
            return $this->render($request, $actor, $in);
        }
        $this->app->privacy()->closeAccount($actor->clinic);
        $this->audit($request, 'clinic.closed', 'clinic', $actor->clinicId);

        return $this->done('/app/privacy', 'close.done');
    }

    private function log(Request $request): Response
    {
        $actor = $this->require($request, 'privacy_log');
        $patient = $this->found($this->app->patients()->find($actor->clinicId, (int) $request->input('patient')));
        $in = new Input($request);
        $kind = $in->choice('request_kind', self::KINDS);
        $details = $in->text('details', 2000, false);
        if (!$in->ok()) {
            return $this->render($request, $actor, $in, $patient);
        }
        $id = $this->app->privacy()->log($actor->clinicId, $patient['id'], $kind, $details);
        $this->audit($request, 'privacy.logged', 'privacy_request', $id, [$kind]);

        return $this->done('/app/privacy', 'state.saved');
    }

    private function decide(Request $request): Response
    {
        $actor = $this->require($request, 'privacy_decide');
        $item = $this->found($this->app->privacyRequests()->find($actor->clinicId, (int) $request->input('id')));
        if ($item['status'] !== 'open') {
            return $this->done('/app/privacy', 'visit.not_allowed', kind: 'warning');
        }
        $in = new Input($request);
        $decision = $in->choice('decision', ['completed', 'refused']);
        $reason = $in->text('decision_reason', 400);
        $deletes = $item['kind'] === 'deletion' && $decision === 'completed';
        if ($deletes) {
            // Before the retention date this needs the password as well as the reason.
            $this->confirmIdentity($request, $in, $actor, 'decide_password');
        }
        if (!$in->ok()) {
            return $this->render($request, $actor, $in);
        }
        if ($deletes) {
            $this->audit($request, 'patient.deleted', 'patient', $item['patient_id'], [$this->isPast($actor, $item['retain_until']) ? 'after_retention' : 'before_retention']);
            $this->app->privacy()->deletePatient($actor->clinicId, $item['patient_id']);
        } else {
            $this->app->privacyRequests()->decide($actor->clinicId, $item['id'], $decision, $actor->userId, $reason, $this->app->clock()->sql());
            $this->audit($request, 'privacy.decided', 'privacy_request', $item['id'], [$decision]);
        }

        return $this->done('/app/privacy', 'privacy.recorded');
    }

    /** The owner approves records that are past their date. */
    private function deletePast(Request $request): Response
    {
        $actor = $this->require($request, 'privacy_decide');
        $in = new Input($request);
        $past = array_column($this->app->privacyRequests()->pastRetention($actor->clinicId, $this->app->availability()->today($actor->clinic)), 'id');
        $chosen = array_map('intval', $in->choices('records', array_map('strval', $past), true));
        $this->confirmIdentity($request, $in, $actor, 'delete_password');
        if (!$in->ok()) {
            return $this->render($request, $actor, $in);
        }
        foreach ($chosen as $id) {
            $this->audit($request, 'patient.deleted', 'patient', $id, ['after_retention']);
            $this->app->privacy()->deletePatient($actor->clinicId, $id);
        }

        return $this->done('/app/privacy', 'privacy.deleted', ['count' => count($chosen)]);
    }

    private function isPast(Actor $actor, ?string $date): bool
    {
        return $date !== null && $date < $this->app->availability()->today($actor->clinic);
    }

    /** Demo visitors have no password, and everything they see is fictional. */
    private function confirmIdentity(Request $request, Input $in, Actor $actor, string $field, bool $withCode = false): void
    {
        if ($this->app->config->isDemo() && $actor->clinic['is_demo'] === 1) {
            return;
        }
        $this->limit($request, 'password-check', 10, 900, (string) $actor->userId);
        $user = $this->app->users()->find($actor->userId);
        if (!Password::verify($in->secret($field), $user['password_hash'])) {
            $in->fail($field, 'profile.wrong_password');
        } elseif ($withCode && !$this->app->accounts()->checkCode($user, $in->raw('export_code'))) {
            $in->fail('export_code', 'login.code_error');
        }
    }

    private function render(Request $request, Actor $actor, ?Input $in = null, ?array $patient = null): Response
    {
        $wanted = (int) $request->queryText('patient');
        $patient ??= $wanted === 0 ? null : $this->found($this->app->patients()->find($actor->clinicId, $wanted));
        $search = $request->queryText('q');
        $crypto = $this->app->crypto();
        $all = Policy::allows($actor->role, 'export');

        return $this->page($request, 'app/privacy', [
            'requests' => array_map(static fn (array $row) => ['details' => $row['detail_enc'] === null ? '' : (string) $crypto->decrypt($row['detail_enc'])] + array_diff_key($row, ['detail_enc' => 1]), $this->app->privacyRequests()->all($actor->clinicId)),
            'past' => $all ? $this->app->privacyRequests()->pastRetention($actor->clinicId, $this->app->availability()->today($actor->clinic)) : [],
            'exports' => Policy::allows($actor->role, 'export_patient') ? $this->app->exports()->recent($actor->clinicId, !$all) : [],
            'patient' => $patient === null ? null : ['id' => $patient['id'], 'name' => $patient['first_name'] . ' ' . $patient['last_name']],
            'search' => $search,
            'found' => mb_strlen($search) >= 2 ? array_map(static fn (array $one) => ['id' => $one['id'], 'name' => $one['first_name'] . ' ' . $one['last_name']], $this->app->patients()->search($actor->clinicId, $search, 1)) : [],
            'today' => $this->app->availability()->today($actor->clinic),
            'years' => $actor->clinic['retention_years'],
            'closes_at' => $actor->clinic['closes_at'],
            'needs_password' => !($this->app->config->isDemo() && $actor->clinic['is_demo'] === 1),
            'days' => \SlotNorth\Services\Privacy::CLOSE_DAYS,
        ], $in);
    }
}
