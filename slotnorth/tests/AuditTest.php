<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Jobs\AuditVerify;
use SlotNorth\Jobs\JobRunner;

function auditApp(int $rows = 6): App
{
    $app = dbApp();
    for ($i = 1; $i <= $rows; $i++) {
        $app->audit()->write('staff', 'patient.viewed', 1, 2, 'patient', $i, ['email', 'phone'], '203.0.113.77');
    }

    return $app;
}

test('T-19-1', 'One changed row: the nightly check fails and every platform admin is alerted once', function (): void {
    $app = auditApp();
    $db = $app->db();
    foreach (['a@example.com' => 'en-CA', 'b@example.com' => 'fr-CA'] as $email => $locale) {
        $app->users()->createPlatformAdmin($email, 'x', $locale, $app->clock()->sql());
    }
    $runner = new JobRunner($app);
    same(true, $runner->run(new AuditVerify($app))->ok);
    same(0, (int) $db->value('SELECT COUNT(*) FROM notifications'));

    $id = (int) $db->value('SELECT id FROM audit_log ORDER BY id LIMIT 1 OFFSET 2');
    $db->run('UPDATE audit_log SET subject_id = 999 WHERE id = :id', ['id' => $id]);
    $result = $runner->run(new AuditVerify($app));
    same(false, $result->ok);
    contains("row {$id} (content)", $result->message);
    $runner->run(new AuditVerify($app));
    $alerts = $db->all("SELECT * FROM notifications WHERE template = 'audit_alert' ORDER BY user_id");
    same(2, count($alerts));
    same(['en-CA', 'fr-CA'], array_column($alerts, 'locale'));
    $params = json_decode((string) $app->crypto()->decrypt($alerts[0]['params_enc']), true);
    same('/ops/system', $params['link']);
    same(['ok', 'failed', 'failed'], array_column($db->all('SELECT status FROM cron_runs ORDER BY id'), 'status'));
});

test('T-19', 'Every column is covered: changing any one of them is noticed', function (): void {
    $changes = [
        'clinic_id' => 9, 'user_id' => 9, 'actor' => 'system', 'action' => 'other', 'subject_type' => 'user', 'subject_id' => 9,
        'detail' => 'none', 'ip_truncated' => null, 'created_at' => '2020-01-01 00:00:00', 'prev_hash' => str_repeat('a', 64), 'row_hash' => str_repeat('a', 64),
    ];
    foreach ($changes as $column => $value) {
        $app = auditApp(3);
        $id = (int) $app->db()->value('SELECT id FROM audit_log ORDER BY id LIMIT 1 OFFSET 1');
        $app->db()->run("UPDATE audit_log SET {$column} = :value WHERE id = :id", ['value' => $value, 'id' => $id]);
        same(false, $app->audit()->verify()['ok'], $column);
    }
});

test('T-19', 'Removed rows are noticed: first, middle and last', function (): void {
    foreach (['first' => 'ASC LIMIT 1', 'middle' => 'ASC LIMIT 1 OFFSET 3', 'last' => 'DESC LIMIT 1'] as $where => $order) {
        $app = auditApp();
        same(true, $app->audit()->verify()['ok']);
        $id = (int) $app->db()->value("SELECT id FROM audit_log ORDER BY id {$order}");
        $app->db()->run('DELETE FROM audit_log WHERE id = :id', ['id' => $id]);
        same(false, $app->audit()->verify()['ok'], $where);
    }
});

test('T-19', 'An inserted row is noticed, and so is a history rewritten with fresh hashes', function (): void {
    $app = auditApp();
    $db = $app->db();
    same(true, $app->audit()->verify()['ok']);
    $row = $db->row('SELECT * FROM audit_log ORDER BY id DESC LIMIT 1');
    unset($row['id']);
    $db->insert('audit_log', $row);
    same(false, $app->audit()->verify()['ok']);

    // Same row count and a perfect chain, but not the history that was checked before.
    $db->run('DELETE FROM audit_log');
    $db->run('ALTER TABLE audit_log AUTO_INCREMENT = 1');
    for ($i = 1; $i <= 40; $i++) {
        $app->audit()->write('staff', 'patient.viewed', 1, 3, 'patient', $i);
    }
    same(false, $app->audit()->verify()['ok']);
});

test('T-19', 'The log takes field names only, and shortens addresses', function (): void {
    $app = auditApp(1);
    same('203.0.113.0', $app->db()->value('SELECT ip_truncated FROM audit_log'));
    same('email,phone', $app->db()->value('SELECT detail FROM audit_log'));
    throws(\InvalidArgumentException::class, fn () => $app->audit()->write('staff', 'patient.changed', 1, 2, 'patient', 1, ['Avery Testwood']));
    throws(\InvalidArgumentException::class, fn () => $app->audit()->write('staff', 'patient.changed', 1, 2, 'patient', 1, ['avery@example.com']));
});

test('T-19', 'Eight processes writing together, in and out of transactions, make one unbroken chain', function (): void {
    $app = dbApp();
    $processes = [];
    for ($i = 0; $i < 8; $i++) {
        $processes[] = proc_open([PHP_BINARY, __DIR__ . '/support/audit_writer.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    foreach ($processes as $i => $process) {
        $output = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]);
        same(0, proc_close($process), $output);
    }
    $check = $app->audit()->verify();
    same(true, $check['ok'], (string) $check['reason']);
    same(8 * (8 + 7 * 2), $check['rows']);
});

test('T-19-2', 'Reception and practitioners get "not found"; owners and managers get the page (page itself: Phase 7)', function (): void {
    $app = dbApp();
    $db = $app->db();
    $clinic = makeClinic($db, 'one');
    $expected = ['owner' => 200, 'manager' => 200, 'reception' => 404, 'practitioner' => 404];
    $missing = (new Browser())->get('/no-such-page');
    foreach ($expected as $role => $status) {
        $browser = new Browser();
        $browser->get('/test/form');
        $browser->store->data += ['user_id' => makeMember($db, $clinic, $role), 'clinic_id' => $clinic, 'session_version' => 1];
        $response = $browser->get('/test/audit');
        same($status, $response->status, $role);
        if ($status === 404) {
            contains('We could not find that page.', $response->body);
            same(array_keys($missing->headers), array_keys($response->headers));
        }
    }
});

test('P0-CLINIC', 'Each request re-checks membership: removed, changed role, new password, other clinic', function (): void {
    $app = dbApp();
    $db = $app->db();
    $one = makeClinic($db, 'one', 'fr-CA');
    $two = makeClinic($db, 'two');
    $user = makeMember($db, $one, 'owner');
    $signedIn = function (int $clinic) use ($user): Browser {
        $browser = new Browser();
        $browser->get('/test/form');
        $browser->store->data += ['user_id' => $user, 'clinic_id' => $clinic, 'session_version' => 1];

        return $browser;
    };
    $browser = $signedIn($one);
    $response = $browser->get('/test/audit');
    same(200, $response->status);
    contains('lang="fr-CA"', $response->body);
    same('/login', $signedIn($two)->get('/test/staff')->headers['Location'] ?? null);
    same('/login', (new Browser())->get('/test/staff')->headers['Location'] ?? null);

    $db->run("UPDATE memberships SET role = 'reception' WHERE user_id = :id", ['id' => $user]);
    same(404, $browser->get('/test/audit')->status, 'new role on next page');
    $db->run('UPDATE users SET session_version = 2 WHERE id = :id', ['id' => $user]);
    same(303, $browser->get('/test/staff')->status, 'password changed elsewhere');
    ok(!isset($browser->store->data['user_id']), 'signed out');
    $db->run('UPDATE users SET session_version = 1 WHERE id = :id', ['id' => $user]);
    $browser = $signedIn($one);
    $db->run("UPDATE memberships SET status = 'removed' WHERE user_id = :id", ['id' => $user]);
    same(303, $browser->get('/test/staff')->status, 'removed');
});
