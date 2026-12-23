<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Jobs\BackupRun;
use SlotNorth\Jobs\Cleanup;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\SendMessages;
use SlotNorth\Services\BackupException;

test('REL-01', 'A backup is encrypted, restores every row into an empty database, and refuses damage', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $app->demo()->seed();
    $app->audit()->write('system', 'clinic.deleted');
    file_put_contents($app->storage('logos/test.png'), "\x89PNG fake");
    $tables = array_map(static fn (array $row) => (string) reset($row), $app->db()->all('SHOW TABLES'));
    $sums = static fn () => array_map(static fn (string $table) => $app->db()->all("CHECKSUM TABLE `{$table}`")[0]['Checksum'], array_combine($tables, $tables));
    $file = $app->backup()->create();
    $before = $sums();
    $contents = (string) file_get_contents($file);
    foreach (['Testwood', 'example.com', 'clinics', 'Maple'] as $word) {
        lacks($word, $contents);
    }
    same('0600', substr(sprintf('%o', fileperms($file)), -4));
    throws(BackupException::class, static fn () => $app->backup()->restore($file));
    $app = dbApp($clock);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM patients'));
    unlink($app->storage('logos/test.png'));
    foreach ([substr($contents, 0, -10), substr_replace($contents, 'x', 4000, 1), 'nonsense'] as $index => $damaged) {
        $bad = $app->storage("cache/damaged{$index}");
        file_put_contents($bad, $damaged);
        throws(BackupException::class, static fn () => $app->backup()->restore($bad));
        unlink($bad);
    }
    $other = app(['app' => ['key' => base64_encode(str_repeat('z', 32))]]);
    throws(BackupException::class, static fn () => $other->backup()->restore($file));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM clinics'), 'a refused file writes nothing');
    $counts = $app->backup()->restore($file);
    same([12, 40], [$counts['patients'], $counts['appointments']]);
    same($before, $sums());
    same("\x89PNG fake", file_get_contents($app->storage('logos/test.png')));
    same(true, $app->audit()->verify()['ok']);
    $patient = $app->db()->row("SELECT * FROM patients WHERE first_name = 'Avery'");
    same('1984-02-29', $app->patientRecords()->dob($patient));
    unlink($app->storage('logos/test.png'));
});

test('P10-BACKUP', 'Backups are kept 35 days, and long tables are read in parts', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    for ($i = 0; $i < 450; $i++) {
        $app->db()->run("INSERT INTO rate_limits (bucket, hits, window_ends_at) VALUES ('" . hash('sha256', (string) $i) . "', 1, '2027-01-01 00:00:00')");
        $app->db()->run("INSERT INTO cron_runs (job, started_at) VALUES ('x', '2027-01-01 00:00:00')");
    }
    array_map('unlink', glob($app->storage('backups/*')) ?: []);
    touch($app->storage('backups/slotnorth-2027-02-01.backup'));
    touch($app->storage('backups/slotnorth-2027-02-02.backup'));
    $result = (new JobRunner($app))->run(new BackupRun($app));
    contains('Saved slotnorth-2027-03-09.backup', $result->message);
    same(['slotnorth-2027-02-02.backup', 'slotnorth-2027-03-09.backup'], array_map('basename', glob($app->storage('backups/*'))));
    $app = dbApp($clock);
    $counts = $app->backup()->restore($app->storage('backups/slotnorth-2027-03-09.backup'));
    same([450, 451], [$counts['rate_limits'], $counts['cron_runs']]);
    array_map('unlink', glob($app->storage('backups/*')) ?: []);
});

test('P10-ALERT', 'The operator gets one email for each new kind of error in an hour, without any detail of people', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $app->users()->createPlatformAdmin('ops@example.com', 'x', 'en-CA', $clock->sql());
    @unlink($app->storage('cache/alerts.json'));
    array_map('unlink', glob($app->storage('logs/*')) ?: []);
    $app->replace(\SlotNorth\Integrations\Mail\Mailer::class, new \SlotNorth\Integrations\Mail\DemoMailer());
    $break = static function () use ($clock): void {
        $browser = new Browser(PILOT);
        $browser->clock = $clock;
        same(500, $browser->get('/test/crash')->status);
    };
    $all = static fn () => (int) $app->db()->value("SELECT COUNT(*) FROM notifications WHERE template = 'error_alert'");
    $break();
    $break();
    (new JobRunner($app))->run(new SendMessages($app));
    same(1, $all());
    $break();
    (new JobRunner($app))->run(new SendMessages($app));
    same(1, $all(), 'the same kind in the same hour');
    $clock->advance('+1 hour');
    $break();
    (new \SlotNorth\Services\ErrorAlerts($app))->queue();
    same(2, $all());
    $text = $app->messages()->build(queued($app, 'error_alert')[0])['text'];
    contains('RuntimeException in Fixtures.php:', $text);
    lacks('Avery', $text);
});

test('P10-LOGS', 'Log files are dated and deleted after 30 days', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    touch($app->storage('logs/app-2027-02-06.log'));
    touch($app->storage('logs/app-2027-02-07.log'));
    (new JobRunner($app))->run(new Cleanup($app));
    ok(!is_file($app->storage('logs/app-2027-02-06.log')) && is_file($app->storage('logs/app-2027-02-07.log')), 'one deleted, one kept');
    unlink($app->storage('logs/app-2027-02-07.log'));
});

test('SEC-05', 'Every address with a number gives 404 for another clinic\'s record', function (): void {
    $app = dbApp(null, PILOT);
    $ours = liveClinic($app);
    $theirs = liveClinic($app, 'birch');
    $template = healthForm($app, $theirs);
    $visit = book($app, $theirs, '2027-03-17 09:00');
    $form = (int) $app->db()->value('SELECT MAX(id) FROM form_assignments');
    $app->db()->run("UPDATE form_assignments SET status = 'submitted', submitted_at = '2027-03-10 00:00:00' WHERE id = {$form}");
    $app->forms()->saveResponse($form, $app->crypto()->encrypt('{}'), 6, '2027-03-10 00:00:00');
    $request = $app->privacy()->log($theirs['id'], $visit['patient_id'], 'access', '');
    $export = $app->exports()->request($theirs['id'], null, $theirs['owner'], $app->clock()->sql());
    $ticket = $app->tickets()->create($theirs['id'], $theirs['owner'], 'x@example.com', 'S', 'question', 'M', $app->clock()->sql());
    $ids = [
        '/app/appointments/{id}' => $visit['id'], '/app/patients/{id}' => $visit['patient_id'], '/app/services/{id}' => $theirs['service'], '/app/team/{id}' => $theirs['owner'],
        '/app/forms/{id}' => (int) $app->db()->value("SELECT MAX(id) FROM form_templates WHERE clinic_id = {$theirs['id']}"), '/app/responses/{id}' => $form, '/app/exports/{id}' => is_int($export) ? $export : (int) $app->db()->value('SELECT MAX(id) FROM exports'), '/app/support/{id}' => $ticket,
    ];
    $tables = ['clinics', 'appointments', 'patients', 'services', 'memberships', 'practitioners', 'form_templates', 'form_assignments', 'support_tickets', 'support_messages', 'privacy_requests'];
    $state = static fn () => array_map(static fn (string $table) => $app->db()->all("CHECKSUM TABLE {$table}")[0]['Checksum'], $tables);
    $before = $state();
    $owner = signedIn($ours['id'], $ours['owner'], PILOT);
    $checked = 0;
    foreach (routes() as $route) {
        if (!str_starts_with($route->pattern, '/app') || !str_contains($route->pattern, '{') || $route->demoOnly) {
            continue;
        }
        $base = null;
        foreach ($ids as $pattern => $id) {
            $base = str_starts_with($route->pattern, $pattern) ? (string) $id : $base;
        }
        ok($base !== null, 'no foreign record prepared for ' . $route->pattern);
        $path = str_replace('{id}', $base, $route->pattern);
        $response = $route->method === 'GET' ? $owner->get($path) : $owner->post($path, ['name_en' => 'x', 'duration_min' => '30', 'buffer_min' => '0', 'message' => 'x', 'role' => 'manager', 'other' => '1', 'start' => (string) at('2027-03-18 09:00')]);
        same(404, $response->status, $route->method . ' ' . $route->pattern);
        $checked++;
    }
    same($before, $state(), 'nothing changed');
    ok($checked >= 15, "{$checked} addresses");
    // Numbers inside forms: the other clinic's service, practitioner, patient and request.
    foreach ([
        ['/app/appointments', ['patient' => $visit['patient_id'], 'service' => $theirs['service'], 'practitioner' => $theirs['prac'], 'start' => at('2027-03-18 09:00')]],
        ['/app/privacy', ['action' => 'decide', 'id' => $request, 'decision' => 'completed', 'decision_reason' => 'x']],
        ['/app/hours', ['practitioner' => $theirs['prac']]],
    ] as [$path, $post]) {
        $response = $owner->post($path, $post);
        ok($response->status !== 500, $path . ' ' . $response->status);
    }
    same($before, $state(), 'nothing changed through form values');
});

test('SEC-06', 'Every page sends the headers of section 9; patient, link and staff pages are never stored', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'booking_confirmed')[0]);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    foreach (['/' => false, '/pricing' => false, '/help' => false, '/c/maple' => false, $link => true, '/app' => true, '/app/patients/' . $visit['patient_id'] => true, '/app/plan' => true, '/no-page' => false] as $path => $private) {
        $headers = $owner->get($path)->headers;
        contains("default-src 'none'", $headers['Content-Security-Policy']);
        contains("script-src 'self'", $headers['Content-Security-Policy']);
        contains("frame-ancestors 'none'", $headers['Content-Security-Policy']);
        lacks('unsafe-inline', $headers['Content-Security-Policy']);
        same('nosniff', $headers['X-Content-Type-Options']);
        contains('max-age=', $headers['Strict-Transport-Security']);
        if ($private) {
            contains('no-store', $headers['Cache-Control']);
            contains('noindex', $headers['X-Robots-Tag']);
        }
    }
    same('no-referrer', $owner->get($link)->headers['Referrer-Policy']);
});

test('EML-01', 'Every message in both languages is complete, with a plain-text part and no empty value', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00', ['sms' => '1']);
    $app->patientRecords()->chooseTexts($clinic['id'], $visit['patient_id'], true, 'en-CA', '');
    $form = (int) $app->db()->value('SELECT MAX(id) FROM form_assignments');
    $entry = $app->waitlistEntries()->createEntry($clinic['id'], ['public_id' => \SlotNorth\Core\Ids::publicId(), 'patient_id' => $visit['patient_id'], 'service_id' => $clinic['service'], 'date_from' => '2027-03-09', 'date_to' => '2027-04-01', 'created_at' => $app->clock()->sql(), 'updated_at' => $app->clock()->sql()]);
    $offer = $app->waitlistEntries()->createOffer($clinic['id'], ['public_id' => \SlotNorth\Core\Ids::publicId(), 'entry_id' => $entry, 'practitioner_id' => $clinic['prac'], 'freed_appointment_id' => $visit['id'], 'starts_at' => $visit['starts_at'], 'ends_at' => $visit['ends_at'], 'blocks_until' => $visit['blocks_until'], 'round' => 1, 'expires_at' => '2027-03-09 15:30:00', 'created_at' => $app->clock()->sql()]);
    $soon = '2027-03-19 14:00:00';
    $params = ['date_utc' => $soon, 'time_utc' => $soon, 'expiry_utc' => '2027-03-09 15:30:00', 'link' => '/app', 'form_id' => $form, 'entry_id' => $entry, 'offer_id' => $offer, 'name' => 'Dana', 'percent' => 80, 'refilled' => 3, 'forms' => 4, 'number' => 7, 'reason' => 'Test', 'ref' => 'ABC', 'type' => 'Error', 'place' => 'x.php:1'];
    $toPatients = ['booking_confirmed', 'booking_changed', 'booking_cancelled', 'form_request', 'form_reminder', 'reminder_email', 'reminder_sms', 'waitlist_joined', 'waitlist_offer', 'waitlist_booked', 'clinic_closure'];
    $toStaff = ['verify_email', 'welcome', 'reset_password', 'password_changed', 'new_device_signin', 'team_invite', 'new_booking', 'form_submitted', 'sms_limit_warning', 'export_ready', 'privacy_request_due', 'account_closing', 'trial_ending', 'payment_failed', 'plan_cancelled', 'ticket_received', 'ticket_reply', 'clinic_suspended', 'terms_updated', 'audit_alert', 'error_alert'];
    foreach (['en-CA', 'fr-CA'] as $locale) {
        foreach ([...$toPatients, ...$toStaff] as $template) {
            $patient = in_array($template, $toPatients, true);
            $message = $app->messages()->build([
                'template' => $template, 'locale' => $locale, 'channel' => $template === 'reminder_sms' ? 'sms' : 'email', 'clinic_id' => $clinic['id'], 'patient_id' => $patient ? $visit['patient_id'] : null,
                'user_id' => $patient ? null : $clinic['owner'], 'appointment_id' => $patient || $template === 'new_booking' ? $visit['id'] : null, 'params_enc' => $app->crypto()->encrypt(json_encode($params)),
            ]);
            ok(is_array($message), $template . ': ' . json_encode($message));
            foreach ($template === 'reminder_sms' ? ['text'] : ['subject', 'text', 'html'] as $part) {
                ok(trim($message[$part]) !== '' && preg_match('/\{\w+\}|\*\*/', $part === 'html' ? strip_tags((string) preg_replace('~<style.*?</style>~s', '', $message[$part])) : $message[$part]) === 0, "{$template} {$locale} {$part}: {$message[$part]}");
            }
            // EML-02: no service, reason or answers, whoever the message is for
            foreach (['Knee', 'genou', 'assessment', 'Testwood', '1984'] as $word) {
                lacks($word, $message['text'] . $message['html'] . $message['subject']);
            }
        }
    }
});

test('PERF-01', 'Open times for 5 practitioners over 7 days in 300 ms or less', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $people = [$clinic['prac']];
    for ($i = 0; $i < 4; $i++) {
        $people[] = $id = $app->practitioners()->create($clinic['id'], ['display_name' => "P{$i}", 'title_en' => 'RMT', 'created_at' => $app->clock()->sql()]);
        $app->hours()->replaceRules($clinic['id'], $id, array_map(static fn (int $day) => ['weekday' => $day, 'start' => '08:00', 'end' => '20:00'], range(1, 7)));
    }
    $app->services()->setPractitioners($clinic['id'], $clinic['service'], $people);
    $browser = new Browser();
    $browser->get('/c/maple');
    $times = [];
    for ($i = 0; $i < 10; $i++) {
        $start = hrtime(true);
        same(200, $browser->get("/c/maple/times?service={$clinic['service']}")->status);
        $times[] = (hrtime(true) - $start) / 1e6;
    }
    sort($times);
    ok($times[8] <= 300, 'took ' . round($times[8]) . ' ms');
});

test('P10-KEYS', 'After a key change, old values can still be read and new ones use the new key', function (): void {
    $old = base64_encode(str_repeat('a', 32));
    $new = base64_encode(str_repeat('n', 32));
    $before = app()->crypto()->encrypt('kept');
    $after = app(['app' => ['key' => $new, 'old_keys' => [$old]]])->crypto();
    same('kept', $after->decrypt($before));
    same(2, ord($after->encrypt('x')[0]));
    same(null, app(['app' => ['key' => $new]])->crypto()->decrypt($before));
});
