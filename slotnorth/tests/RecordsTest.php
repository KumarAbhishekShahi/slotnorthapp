<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Core\Csv;
use SlotNorth\Core\Lang;
use SlotNorth\Jobs\Cleanup;
use SlotNorth\Jobs\ExportsBuild;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\QueueReminders;
use SlotNorth\Jobs\RetentionList;
use SlotNorth\Security\Totp;

/** A visit straight into the table, for reports. */
function pastVisit(App $app, array $clinic, int $patient, string $utc, string $status): int
{
    return $app->appointments()->create($clinic['id'], ['public_id' => \SlotNorth\Core\Ids::publicId(), 'practitioner_id' => $clinic['prac'], 'service_id' => $clinic['service'], 'patient_id' => $patient,
        'starts_at' => $utc, 'ends_at' => $utc, 'blocks_until' => $utc, 'status' => $status, 'source' => 'staff', 'created_at' => $utc, 'updated_at' => $utc]);
}

/** An owner who can type a password and a code. @return array{0: Browser, 1: string} */
function realOwner(App $app, array $clinic, FakeClock $clock): array
{
    [$id, $secret] = person($app, 'owner@example.com');
    $app->memberships()->add($clinic['id'], $id, 'owner', $clock->sql());

    return [signedIn($clinic['id'], $id, PILOT, $clock), $secret];
}

/** @return array<string, string> the files in a ZIP */
function unzip(string $file): array
{
    $zip = new \ZipArchive();
    same(true, $zip->open($file));
    $files = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }

    return $files;
}

test('T-14-1', '8 completed and 2 missed visits make a missed rate of 20.0%', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $patient = book($app, $clinic, '2027-03-17 09:00')['patient_id'];
    for ($i = 1; $i <= 10; $i++) {
        pastVisit($app, $clinic, $patient, "2027-03-0{$i} 15:00:00" === '2027-03-010 15:00:00' ? '2027-02-25 15:00:00' : "2027-03-0{$i} 15:00:00", $i <= 8 ? 'completed' : 'no_show');
    }
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $page = $owner->get('/app/reports')->body;
    contains('<dd>20.0%</dd>', $page);
    contains('2 of 10', $page);
    lacks('Avery', $page);
    $french = $owner;
    $french->cookies['__Host-locale'] = 'fr-CA';
    contains('20,0 %', $french->get('/app/reports')->body);
    $csv = $owner->get('/app/reports.csv')->body;
    ok(str_starts_with($csv, "\u{feff}"), 'opens in Excel with accents');
    contains("Taux d'absence %,20", $csv);
    lacks('Avery', $csv);
});

test('T-14-2', 'With no visits, rates show a dash and not 0%', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $page = signedIn($clinic['id'], $clinic['owner'])->get('/app/reports')->body;
    contains('Not enough visits yet.', $page);
    same(3, substr_count($page, '<dd>–</dd>'));
    lacks('0.0%', $page);
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    same(404, $desk->get('/app/reports')->status);
    same(404, $desk->get('/app/reports.csv')->status);
});

test('T-14', 'Days follow the clinic\'s clock across the March change; refill and form rates; spreadsheet formulas', function (): void {
    $app = dbApp(new FakeClock('2027-03-20 15:00:00'));
    $clinic = liveClinic($app);
    $patient = $app->patientRecords()->findOrCreate($clinic['id'], ['first_name' => 'A', 'last_name' => 'B', 'preferred_name' => '', 'dob' => '1980-01-01', 'email' => 'a@example.com', 'phone' => '', 'contact_name' => '', 'contact_relationship' => ''], 'en-CA')['id'];
    // 11:30 p.m. on the 13th (UTC-5) and 11:30 p.m. on the 14th (UTC-4)
    pastVisit($app, $clinic, $patient, '2027-03-14 04:30:00', 'completed');
    pastVisit($app, $clinic, $patient, '2027-03-15 03:30:00', 'completed');
    $row = $app->clinics()->find($clinic['id']);
    same(1, $app->reports()->figures($row, '2027-03-13', '2027-03-13')['completed']);
    same(1, $app->reports()->figures($row, '2027-03-14', '2027-03-14')['completed']);
    same(0, $app->reports()->figures($row, '2027-03-15', '2027-03-15')['completed']);
    foreach (['accepted', 'expired'] as $status) {
        $freed = pastVisit($app, $clinic, $patient, '2027-03-16 15:00:00', 'cancelled');
        $entry = $app->waitlistEntries()->createEntry($clinic['id'], ['public_id' => \SlotNorth\Core\Ids::publicId(), 'patient_id' => $patient, 'service_id' => $clinic['service'], 'date_from' => '2027-03-01', 'date_to' => '2027-04-01', 'created_at' => '2027-03-01 00:00:00', 'updated_at' => '2027-03-01 00:00:00']);
        foreach ($status === 'accepted' ? ['expired', 'accepted'] : ['expired'] as $round => $result) {
            $app->waitlistEntries()->createOffer($clinic['id'], ['public_id' => \SlotNorth\Core\Ids::publicId(), 'entry_id' => $entry, 'practitioner_id' => $clinic['prac'], 'freed_appointment_id' => $freed, 'starts_at' => '2027-03-16 15:00:00', 'ends_at' => '2027-03-16 16:00:00', 'blocks_until' => '2027-03-16 16:00:00', 'round' => $round + 1, 'status' => $result, 'expires_at' => '2027-03-15 00:00:00', 'created_at' => '2027-03-15 00:00:00']);
        }
    }
    $figures = $app->reports()->figures($row, '2027-03-01', '2027-03-31');
    same([2, 1, 0.5], [$figures['offered'], $figures['refilled'], $figures['refill_rate']]);
    same("'=1+1,'+1,\"'@a,b\",-5,Émile,\"say \"\"hi\"\"\"\r\n", Csv::line(['=1+1', '+1', '@a,b', -5, 'Émile', 'say "hi"']));
    contains('366 days at most', signedIn($clinic['id'], $clinic['owner'], [], new FakeClock('2027-03-20 15:00:00'))->get('/app/reports?from=2020-01-01&to=2027-03-20')->body);
});

test('T-15-1', 'A closed or lapsed clinic can still export everything, with password and code', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00', ['last_name' => "O'Exemple"]);
    fillIn(new Browser(), linkIn($app, queued($app, 'form_request')[0]));
    $app->clinics()->update($clinic['id'], ['status' => 'read_only'], $clock->sql());
    [$owner, $secret] = realOwner($app, $clinic, $clock);
    $owner->get('/app/privacy');
    same(422, $owner->post('/app/exports', ['scope' => 'clinic', 'export_password' => GOOD_PASSWORD, 'export_code' => '000000'])->status);
    same(303, $owner->post('/app/exports', ['scope' => 'clinic', 'export_password' => GOOD_PASSWORD, 'export_code' => Totp::code($secret, $clock->timestamp())])->status);
    same(true, (new JobRunner($app))->run(new ExportsBuild($app))->ok);
    $export = $app->exports()->recent($clinic['id'], false)[0];
    same('ready', $export['status']);
    $message = $app->messages()->build(queued($app, 'export_ready')[0]);
    contains('Sign in to download it within 7 days', $message['text']);
    $response = $owner->get('/app/exports/' . $export['id']);
    $files = unzip($response->file);
    contains("O'Exemple", $files['patients.csv']);
    contains('1984-02-29', $files['patients.csv']);
    same('Knee assessment', json_decode($files['appointments.json'], true)[0]['service']);
    $form = 'forms/form-' . $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0]['id'] . '-patient-' . $visit['patient_id'];
    ok(str_starts_with($files[$form . '.pdf'], '%PDF'), 'the form as PDF');
    same('My knee hurts when I drive', json_decode($files[$form . '.json'], true)['answers']['help_with']);
    foreach (['clinic', 'practitioners', 'services', 'weekly_hours', 'closures_and_extra_hours', 'team', 'audit_log', 'waitlist', 'consents', 'messages', 'privacy_requests', 'appointment_events', 'forms'] as $name) {
        ok(isset($files[$name . '.csv'], $files[$name . '.json']) && json_decode($files[$name . '.json'], true) !== null, $name);
    }
    lacks('password_hash', implode('', array_keys($files)) . $files['team.csv']);
    $clock->advance('+31 seconds');
    $owner->post('/app/exports', ['scope' => 'clinic', 'export_password' => GOOD_PASSWORD, 'export_code' => Totp::code($secret, $clock->timestamp())]);
    contains('You can make one full export every 24 hours.', $owner->get('/app/privacy')->body);
    // Nothing else can be changed while read-only.
    $owner->post('/app/settings', ['clinic_name' => 'Changed']);
    contains('This account is read-only.', $owner->get('/app')->body);
    same('Maple Lane Physio', $app->clinics()->find($clinic['id'])['name']);
});

test('T-15-2', 'A ready export needs sign-in, the right clinic and the right role', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $id = $app->exports()->request($clinic['id'], null, $clinic['owner'], $app->clock()->sql());
    $one = $app->exports()->request($clinic['id'], $visit['patient_id'], $clinic['owner'], $app->clock()->sql());
    $app->exporter()->buildNext();
    $app->exporter()->buildNext();
    same('/login', (new Browser())->get('/app/exports/' . $id)->headers['Location']);
    $rival = liveClinic($app, 'rival');
    same(404, signedIn($rival['id'], $rival['owner'])->get('/app/exports/' . $id)->status);
    $manager = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'manager'));
    same(404, $manager->get('/app/exports/' . $id)->status, 'managers export one patient only');
    same(404, $manager->post('/app/exports', ['scope' => 'clinic'])->status);
    same(200, $manager->get('/app/exports/' . $one)->status);
    same(404, signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'))->get('/app/exports/' . $one)->status);
});

test('T-15-3', 'After 7 days the file is gone', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $id = $app->exports()->request($clinic['id'], null, $clinic['owner'], $clock->sql());
    $app->exporter()->buildNext();
    $file = $app->storage('exports/' . $app->exports()->find($clinic['id'], $id)['file_path']);
    $clock->advance('+6 days');
    (new JobRunner($app))->run(new Cleanup($app));
    ok(is_file($file), 'day 6');
    $clock->advance('+1 day');
    $owner = signedIn($clinic['id'], $clinic['owner'], [], $clock);
    same(303, $owner->get('/app/exports/' . $id)->status, 'refused even before the job runs');
    (new JobRunner($app))->run(new Cleanup($app));
    ok(!is_file($file), 'day 7');
    same('expired', $app->exports()->find($clinic['id'], $id)['status']);
});

test('T-15', 'An export with 5,000 patients is complete and stays within shared-hosting memory', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $dob = $app->crypto()->encrypt('1980-01-01');
    $app->db()->transaction(function () use ($app, $clinic, $dob): void {
        for ($i = 0; $i < 5000; $i++) {
            $app->patients()->create($clinic['id'], ['first_name' => 'P' . $i, 'last_name' => 'Large', 'date_of_birth_enc' => $dob, 'dob_hash' => str_repeat('0', 64), 'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00']);
        }
    });
    $app->exports()->request($clinic['id'], null, $clinic['owner'], $app->clock()->sql());
    memory_reset_peak_usage();
    $before = memory_get_usage();
    same(true, $app->exporter()->buildNext());
    ok(memory_get_peak_usage() - $before < 64_000_000, 'extra memory ' . (memory_get_peak_usage() - $before));
    $export = $app->exports()->recent($clinic['id'], false)[0];
    same(5000, count(json_decode(unzip($app->storage('exports/' . $export['file_path']))['patients.json'], true)));
});

test('T-16-2', 'A record past its date stays until an owner approves', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $app->db()->run("UPDATE appointments SET starts_at = '2016-03-01 14:00:00', ends_at = '2016-03-01 15:00:00', blocks_until = '2016-03-01 15:00:00', status = 'completed'");
    $app->patientRecords()->refreshVisits($app->clinics()->find($clinic['id']), $visit['patient_id']);
    same('2026-03-01', $app->patients()->find($clinic['id'], $visit['patient_id'])['retain_until']);
    $runner = new JobRunner($app);
    same(1, $runner->run(new RetentionList($app))->items);
    $runner->run(new Cleanup($app));
    ok($app->patients()->find($clinic['id'], $visit['patient_id']) !== null, 'still there');
    [$owner] = realOwner($app, $clinic, $clock);
    contains('keep until March 1, 2026', $owner->get('/app/privacy')->body);
    same(422, $owner->post('/app/privacy', ['action' => 'delete', 'records' => [(string) $visit['patient_id']], 'delete_password' => 'wrong'])->status);
    $manager = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'manager'), PILOT, $clock);
    same(404, $manager->post('/app/privacy', ['action' => 'delete', 'records' => [(string) $visit['patient_id']]])->status);
    same(303, $owner->post('/app/privacy', ['action' => 'delete', 'records' => [(string) $visit['patient_id']], 'delete_password' => GOOD_PASSWORD])->status);
    same(null, $app->patients()->find($clinic['id'], $visit['patient_id']));
});

test('T-16-3', 'After an approved deletion no table holds the patient; the log keeps the record number', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $unique = ['first_name' => 'Zebulonia', 'last_name' => 'Quixwright', 'email' => 'zebulonia@example.com', 'phone' => '613-555-0177', 'sms' => '1', 'contact_name' => 'Yolandera Kin', 'contact_relationship' => 'other', 'for_other' => '1'];
    $visit = book($app, $clinic, '2027-03-17 09:00', $unique);
    fillIn(new Browser(), linkIn($app, queued($app, 'form_request')[0]));
    $freed = book($app, $clinic, '2027-03-18 09:00', $unique);
    join($clinic, 'Other');
    join($clinic, 'Zebulonia', ['last_name' => 'Quixwright', 'dob_y' => '1984', 'dob_m' => '2', 'dob_d' => '29', 'email' => 'zebulonia@example.com', 'phone' => '6135550177']);
    $app->booking()->cancel($app->clinics()->find($clinic['id']), $freed, 'patient', 'Quixwright is away', null, '');
    tick($app);
    $app->exports()->request($clinic['id'], null, $clinic['owner'], $clock->sql());
    $app->exports()->request($clinic['id'], $visit['patient_id'], $clinic['owner'], $clock->sql());
    $app->exporter()->buildNext();
    $app->exporter()->buildNext();
    same(2, count(glob($app->storage('exports/*.zip'))));
    [$owner] = realOwner($app, $clinic, $clock);
    $owner->get('/app/privacy');
    $owner->post('/app/privacy', ['patient' => $visit['patient_id'], 'request_kind' => 'deletion', 'details' => 'Quixwright asked by phone']);
    $request = (int) $app->db()->value('SELECT id FROM privacy_requests');
    lacks('Quixwright', (string) $app->db()->value('SELECT detail_enc FROM privacy_requests'));
    contains('Quixwright asked by phone', $owner->get('/app/privacy')->body);
    $decide = ['action' => 'decide', 'id' => $request, 'decision' => 'completed'];
    same(422, $owner->post('/app/privacy', $decide + ['decide_password' => GOOD_PASSWORD])->status, 'a reason is needed');
    same(422, $owner->post('/app/privacy', $decide + ['decision_reason' => 'Asked'])->status, 'the password is needed');
    same(303, $owner->post('/app/privacy', $decide + ['decision_reason' => 'Asked', 'decide_password' => GOOD_PASSWORD])->status);
    foreach ($app->db()->all('SHOW TABLES') as $table) {
        $name = reset($table);
        $rows = json_encode($app->db()->all("SELECT * FROM `{$name}`"), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        foreach (['Zebulonia', 'zebulonia', 'Quixwright', '5550177', 'Yolandera'] as $value) {
            lacks($value, $rows);
        }
        if (array_key_exists('patient_id', $app->db()->row("SELECT * FROM `{$name}` LIMIT 1") ?? [])) {
            same(0, (int) $app->db()->value("SELECT COUNT(*) FROM `{$name}` WHERE patient_id = :id", ['id' => $visit['patient_id']]), $name);
        }
    }
    same([], glob($app->storage('exports/*.zip')), 'old exports held the patient');
    same($visit['patient_id'], $app->db()->value("SELECT subject_id FROM audit_log WHERE action = 'patient.deleted'"));
    same(true, $app->audit()->verify()['ok']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM waitlist_entries'), 'the other person stays');
});

test('T-16', 'A refused deletion, the reminder a week before, and closing the account', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    [$owner] = realOwner($app, $clinic, $clock);
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'), PILOT, $clock);
    same(303, $desk->post('/app/privacy', ['patient' => $visit['patient_id'], 'request_kind' => 'deletion'])->status, 'reception may log');
    $id = (int) $app->db()->value('SELECT id FROM privacy_requests');
    same(404, $desk->post('/app/privacy', ['action' => 'decide', 'id' => $id, 'decision' => 'refused', 'decision_reason' => 'x'])->status, 'but not decide');
    same('2027-04-08 15:00:00', $app->db()->value('SELECT due_at FROM privacy_requests'));
    $runner = new JobRunner($app);
    $clock->advance('+22 days');
    $runner->run(new QueueReminders($app));
    same(0, count(queued($app, 'privacy_request_due')));
    $clock->advance('+1 day');
    $runner->run(new QueueReminders($app));
    $runner->run(new QueueReminders($app));
    same(2, count(queued($app, 'privacy_request_due')), 'one for each owner');
    $clock->advance('2027-03-09 15:00:00');
    same(303, $owner->post('/app/privacy', ['action' => 'decide', 'id' => $id, 'decision' => 'refused', 'decision_reason' => 'College rules: 10 years'])->status);
    contains('Refused', $owner->get('/app/privacy')->body);
    ok($app->patients()->find($clinic['id'], $visit['patient_id']) !== null, 'patient kept');

    same(422, $owner->post('/app/close-account', ['close_password' => GOOD_PASSWORD])->status, 'must confirm the export');
    same(303, $owner->post('/app/close-account', ['close_password' => GOOD_PASSWORD, 'have_export' => '1'])->status);
    same(['closed', '2027-06-07 15:00:00'], [$app->clinics()->find($clinic['id'])['status'], $app->clinics()->find($clinic['id'])['closes_at']]);
    same(404, (new Browser())->get('/c/maple')->status);
    same(200, $owner->get('/app/privacy')->status, 'export still open');
    same(2, count(queued($app, 'account_closing')));
    $runner->run(new Cleanup($app));
    ok($app->clinics()->find($clinic['id']) !== null, 'not yet');
    $clock->advance('2027-06-07 15:00:00');
    $runner->run(new Cleanup($app));
    same(null, $app->clinics()->find($clinic['id']));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM patients'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM users'));
});

test('T-19-2', 'The real log page: "not found" for reception and practitioners; filters and CSV for owners', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    foreach (['reception', 'practitioner'] as $role) {
        $browser = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], $role));
        same(404, $browser->get('/app/audit')->status, $role);
        same(404, $browser->get('/app/audit.csv')->status, $role);
    }
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $owner->get('/app/patients/' . $visit['patient_id']);
    $page = $owner->get('/app/audit')->body;
    contains('Patient viewed', $page);
    contains('Visit booked', $page);
    contains('Avery Testwood', $page);
    $only = $owner->get('/app/audit?action=patient.viewed&patient=testwood&from=2027-03-09&to=2027-03-09')->body;
    same(1, substr_count($only, '<tr><td'));
    contains('Nothing matches these filters.', $owner->get('/app/audit?from=2027-03-10')->body);
    contains('patient.viewed', $owner->get('/app/audit.csv')->body);
    $rival = liveClinic($app, 'rival');
    lacks('Avery', signedIn($rival['id'], $rival['owner'])->get('/app/audit?patient=' . $visit['patient_id'])->body);
});

test('T-23', 'Every action written to the log has a name in both languages', function (): void {
    $english = (new Lang(ROOT . '/lang'))->all('en-CA');
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ROOT . '/src', \FilesystemIterator::SKIP_DOTS));
    $found = 0;
    foreach ($files as $file) {
        preg_match_all("/'((?:admin|agreement|appointment|audit|clinic|consent|content|export|form|form_template|hours|message|patient|plan|practitioner|privacy|report|service|team|ticket|user|waitlist)\\.[a-z_]+)'/", (string) file_get_contents($file->getPathname()), $names);
        foreach (preg_grep('/audit\(|->write\(/', file($file->getPathname())) as $line) {
            preg_match_all("/'([a-z_]+\\.[a-z_]+)'/", $line, $names);
            foreach ($names[1] as $name) {
                $found++;
                ok(isset($english['audit.' . $name]), 'audit.' . $name);
            }
        }
    }
    ok($found > 40, 'found ' . $found);
});
