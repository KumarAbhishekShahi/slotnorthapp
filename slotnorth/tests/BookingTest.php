<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Services\Patients;

test('T-02', 'Book in steps without JavaScript: time, details, review, edit, confirm', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $browser = new Browser();
    $page = $browser->get("/c/maple?service={$clinic['service']}&from=2027-03-10")->body;
    preg_match('~href="(/c/maple/book\?[^"]+)"~', $page, $found);
    $link = html_entity_decode($found[1]);
    $page = $browser->get($link)->body;
    contains('Messages may pass through servers outside Canada', $page);
    ok(preg_match('/<input type="checkbox" value="1" id="sms"[^>]*checked/', $page) === 0, 'text box starts unticked');
    $form = bookingForm($clinic, at('2027-03-10 09:00'), ['step' => '']);
    $bad = $browser->post('/c/maple/book', ['first_name' => 'R2D2', 'dob_m' => '13', 'phone' => '113-555-0101', 'email' => 'x'] + $form);
    same(422, $bad->status);
    foreach (['Use letters', 'Enter a real date of birth', 'Enter a 10-digit phone number', 'Enter an email address like name@example.com.'] as $message) {
        contains($message, $bad->body);
    }
    contains('value="Testwood"', $bad->body);
    $review = $browser->post('/c/maple/book', $form);
    contains('Check your booking', $review->body);
    contains('February 29, 1984', $review->body);
    contains('613-555-0101', $review->body);
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM appointments'));
    contains('value="Testwood"', $browser->post('/c/maple/book', ['step' => 'edit'] + $form)->body);
    $done = $browser->post('/c/maple/book', ['step' => 'confirm'] + $form);
    same(303, $done->status);
    $page = $browser->get($done->headers['Location'])->body;
    contains('You are booked.', $page);
    contains('Wednesday, March 10, 2027, 9:00 a.m.', $page);
    preg_match('~href="(/booked/[^"]+\.ics[^"]+)"~', $page, $found);
    $calendar = $browser->get(html_entity_decode($found[1]));
    contains('DTSTART:20270310T140000Z', $calendar->body);
    lacks('Knee', $calendar->body);
    $message = $app->messages()->build(queued($app, 'booking_confirmed')[0]);
    contains('Wednesday, March 10, 2027 at 9:00 a.m. with Dana Testowner', $message['text']);
    contains('Maple Lane Physio, 10 Maple Lane, Ottawa, ON K1A 0B1. Sent for Maple Lane Physio by SlotNorth.', $message['text']);
    lacks('Knee', $message['text'] . $message['html']);
});

test('T-02-1', 'Twenty people confirm the same time together: one appointment, everyone else gets three alternatives', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $go = microtime(true) + 3.0;
    $processes = [];
    for ($i = 1; $i <= 20; $i++) {
        $processes[$i] = proc_open([PHP_BINARY, __DIR__ . '/support/book_once.php', (string) $clinic['id'], 'maple', (string) $clinic['service'], (string) $clinic['prac'], (string) at('2027-03-10 10:00'), (string) $i, (string) $go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $answers = [];
    foreach ($processes as $i => $process) {
        $answers[] = trim(stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]));
        proc_close($process);
    }
    $count = array_count_values($answers);
    same(['303 0' => 1, '409 3' => 19], [...['303 0' => 0, '409 3' => 0], ...$count], json_encode($count));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM appointments'));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM patients'));
    same(true, $app->audit()->verify()['ok']);
});

test('T-02-2', 'With the text box unticked, no text consent is stored', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    book($app, $clinic, '2027-03-10 09:00');
    same(['privacy_notice'], array_column($app->db()->all('SELECT kind FROM consents'), 'kind'));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM notifications WHERE channel = 'sms'"));
    book($app, $clinic, '2027-03-10 11:00', ['sms' => '1']);
    same('given', $app->consents()->latest($clinic['id'], 1 * (int) $app->db()->value('SELECT id FROM patients'), 'sms_reminders'));
    book($app, $clinic, '2027-03-10 13:00');
    same('withdrawn', $app->consents()->latest($clinic['id'], (int) $app->db()->value('SELECT id FROM patients'), 'sms_reminders'));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM patients'), 'same person each time');
    same('draft-1', $app->db()->value('SELECT wording_version FROM consents LIMIT 1'));
});

test('T-02-3', 'A known email with another date of birth makes a new flagged record, and the page gives no hint', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $first = book($app, $clinic, '2027-03-10 09:00');
    $same = book($app, $clinic, '2027-03-10 10:00', ['last_name' => 'TESTWOOD', 'email' => 'Avery@Example.com']);
    same($first['patient_id'], $same['patient_id']);
    $browser = new Browser();
    $browser->get('/c/maple');
    $review = $browser->post('/c/maple/book', ['step' => ''] + bookingForm($clinic, at('2027-03-10 11:00'), ['dob_y' => '1990', 'dob_d' => '1']))->body;
    lacks('duplicate', strtolower($review));
    $other = book($app, $clinic, '2027-03-10 11:00', ['dob_y' => '1990', 'dob_d' => '1']);
    ok($other['patient_id'] !== $first['patient_id'], 'new record');
    same($first['patient_id'], $app->patients()->find($clinic['id'], $other['patient_id'])['possible_duplicate_of']);
    $stored = $app->db()->row('SELECT date_of_birth_enc, dob_hash FROM patients LIMIT 1');
    lacks('1984', $stored['date_of_birth_enc'] . $stored['dob_hash']);
});

test('T-02', 'Pressing twice books once; long names, a child, and at most three future visits', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $browser = new Browser();
    $browser->get('/c/maple');
    $long = str_repeat('Ñandú-', 13) . 'O’';
    $form = bookingForm($clinic, at('2027-03-10 09:00'), ['first_name' => $long, 'last_name' => "ਨਮੂਨਾ", 'for_other' => '1', 'contact_name' => 'Parent Person', 'contact_relationship' => 'parent', 'dob_y' => '2019']);
    same(422, $browser->post('/c/maple/book', $form)->status, 'February 29, 2019 does not exist');
    $form['dob_d'] = '28';
    $one = $browser->post('/c/maple/book', $form);
    $two = $browser->post('/c/maple/book', $form);
    same($one->headers['Location'], $two->headers['Location']);
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM appointments'));
    $patient = $app->db()->row('SELECT * FROM patients');
    same([$long, 'ਨਮੂਨਾ', 'Parent Person', 'parent'], [$patient['first_name'], $patient['last_name'], $patient['contact_name'], $patient['contact_relationship']]);
    book($app, $clinic, '2027-03-10 10:00');
    book($app, $clinic, '2027-03-10 11:00');
    $page = $browser->post('/c/maple/book', bookingForm($clinic, at('2027-03-10 13:00')));
    same(429, $page->status);
    contains('You already have three visits booked here.', $page->body);
    $limited = new Browser([], '192.0.2.9');
    $limited->get('/c/maple');
    for ($i = 0; $i < 10; $i++) {
        ok($limited->post('/c/maple/book', bookingForm($clinic, at('2027-03-10 13:00')))->status === 429, 'too many visits');
    }
    contains('Too many tries', $limited->post('/c/maple/book', bookingForm($clinic, at('2027-03-10 13:00'), ['email' => 'new@example.com']))->body);
});

test('T-03-1', 'Opening a link, or any step of it, changes nothing', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $before = book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'booking_confirmed')[0]);
    $browser = new Browser();
    foreach (['', '&step=cancel', '&step=change', '&step=change&from=2027-03-18&start=' . at('2027-03-18 09:00')] as $step) {
        same(200, $browser->get($link . $step)->status);
        same(200, $browser->send('HEAD', $link . $step)->status);
    }
    same($before, $app->appointments()->find($clinic['id'], $before['id']));
    same('no-referrer', $browser->get($link)->headers['Referrer-Policy']);
    same('no-store', $browser->get($link)->headers['Cache-Control']);
});

test('T-03-2', 'Cancelling 20 hours ahead with a 24-hour limit shows the policy first and marks the visit late', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-10 09:00');
    $link = linkIn($app, queued($app, 'booking_confirmed')[0]);
    $browser = new Browser();
    $browser->clock->advance('+3 hours');
    $page = $browser->get($link . '&step=cancel')->body;
    contains("It is less than 24 hours before your appointment. The clinic's policy is: Please give us 24 hours.", html_entity_decode($page, ENT_QUOTES | ENT_HTML5));
    lacks('step=change', $browser->get($link)->body);
    contains('Your appointment is cancelled.', $browser->post(str_replace('?', '/cancel?', $link), ['reason' => 'Away'])->body);
    $row = $app->appointments()->find($clinic['id'], $visit['id']);
    same(['cancelled', 'patient', 1, 'Away'], [$row['status'], $row['cancelled_by'], $row['late_cancel'], $row['cancel_reason']]);
    same(1, count(queued($app, 'booking_cancelled')));
    // Cancel twice
    $again = $browser->post(str_replace('?', '/cancel?', $link));
    same(410, $again->status);
    contains('This link no longer works. Please call Maple Lane Physio at 613-555-0123.', $again->body);
    same(1, count(queued($app, 'booking_cancelled')));
});

test('T-03-3', 'One altered character shows no appointment and no clinic', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'booking_confirmed')[0]);
    $browser = new Browser();
    [$path, $query] = explode('?', $link);
    parse_str($query, $parts);
    $altered = [
        substr($path, 0, -1) . (str_ends_with($path, '2') ? '3' : '2') . '?' . $query,
        $path . '?e=' . ($parts['e'] + 1) . '&s=' . $parts['s'],
        $path . '?e=' . $parts['e'] . '&s=' . strrev($parts['s']),
        $path,
    ];
    foreach ($altered as $target) {
        $page = $browser->get($target);
        same(404, $page->status);
        foreach (['Maple', 'Dana', 'March', 'Avery', '613'] as $detail) {
            lacks($detail, $page->body);
        }
        ok(in_array($browser->post(str_replace('?', '/cancel?', $target))->status, [403, 404], true), 'cannot cancel');
    }
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-03', 'Move to a new time; a taken time is refused; links follow the visit; nothing works after the visit', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    book($app, $clinic, '2027-03-18 09:00', ['email' => 'other@example.com', 'last_name' => 'Other']);
    $link = linkIn($app, queued($app, 'booking_confirmed')[1]);
    $browser = new Browser();
    $browser->get($link);
    $change = str_replace('?', '/change?', $link);
    contains('step=change', $browser->post($change, ['start' => at('2027-03-18 09:15')])->headers['Location']);
    contains('Someone just took that time.', $browser->get($link . '&step=change')->body);
    // Overlapping its own old time is fine.
    $response = $browser->post($change, ['start' => at('2027-03-17 09:15')]);
    contains('9:15 a.m.', $browser->get($response->headers['Location'])->body);
    same('2027-03-17 13:15:00', $app->appointments()->find($clinic['id'], $visit['id'])['starts_at']);
    same(200, $browser->get($link)->status, 'the first link follows the visit');
    lacks('a.m..', $app->messages()->build(queued($app, 'booking_changed')[0])['text']);
    $new = linkIn($app, queued($app, 'booking_changed')[0]);
    same(200, $browser->get($new)->status);
    $browser->clock->advance('+9 days');
    same(410, $browser->get($new)->status, 'after the visit');
});

test('T-11-1', 'Staff cannot book over another visit, but may book outside hours after a warning', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-10 10:00');
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    $form = ['patient' => $visit['patient_id'], 'service' => $clinic['service'], 'practitioner' => $clinic['prac'], 'date' => '2027-03-10', 'time' => '10:30', 'confirm' => '1', 'warned' => '1'];
    $page = $desk->post('/app/appointments', $form);
    same(422, $page->status);
    contains('That time was just taken.', $page->body);
    unset($form['warned']);
    $page = $desk->post('/app/appointments', ['time' => '19:00'] + $form);
    same(409, $page->status);
    contains('This time is outside working hours or very soon.', $page->body);
    contains('name="warned" value="1"', $page->body);
    $response = $desk->post('/app/appointments', ['time' => '19:00', 'warned' => '1'] + $form);
    same(303, $response->status);
    contains('visit--new', $desk->get(strtok($response->headers['Location'], '#'))->body);
    $response = $desk->post('/app/appointments', ['patient' => 'new', 'time' => '13:00', 'first_name' => 'Walk', 'last_name' => 'In', 'dob_y' => '1970', 'dob_m' => '1', 'dob_d' => '1'] + $form);
    same(303, $response->status, 'a new patient without email or phone');
});

test('T-11-2', '"Missed" appears only after the start, and corrections end at midnight the next day', function (): void {
    $app = dbApp(new FakeClock('2027-03-09 15:00:00'));
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-09 15:00');
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    $path = '/app/appointments/' . $visit['id'];
    $times = ['2027-03-09 19:00:00' => [false, true], '2027-03-09 20:00:00' => [true, true], '2027-03-11 04:59:00' => [true, true], '2027-03-11 05:00:00' => [false, false]];
    foreach ($times as $time => [$missed, $arrived]) {
        $desk->clock = new FakeClock($time);
        $desk->store->data = ['seen' => $desk->clock->timestamp(), 'created' => $desk->clock->timestamp()] + $desk->store->data;
        $page = $desk->get($path)->body;
        same($missed, str_contains($page, 'Mark missed'), $time);
        same($arrived, str_contains($page, 'Mark arrived'), $time);
        if (!$missed) {
            $desk->post($path, ['status' => 'no_show']);
            same('booked', $app->appointments()->find($clinic['id'], $visit['id'])['status']);
        }
    }
    $desk->clock = new FakeClock('2027-03-09 21:00:00');
    $desk->store->data = ['seen' => $desk->clock->timestamp(), 'created' => $desk->clock->timestamp()] + $desk->store->data;
    $desk->post($path, ['status' => 'completed']);
    $patient = $app->patients()->find($clinic['id'], $visit['patient_id']);
    same(['2027-03-09 20:00:00', '2037-03-09'], [$patient['last_visit_at'], $patient['retain_until']]);
});

test('T-11', 'Today and week show visits, gaps and names; staff move and cancel', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-10 10:00', ['preferred_name' => 'Ave']);
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    contains('No appointments today.', $desk->get('/app')->body);
    $page = $desk->get('/app?date=2027-03-10')->body;
    contains('Ave Testwood', $page);
    contains('Open 9:00 a.m. to 10:00 a.m.', $page);
    contains('Open 11:00 a.m. to 5:00 p.m.', $page);
    contains('Ave Testwood', $desk->get('/app?date=2027-03-12&view=week')->body);
    same(303, $desk->post("/app/appointments/{$visit['id']}/move", ['practitioner' => $clinic['prac'], 'date' => '2027-03-11', 'time' => '09:00', 'confirm' => '1'])->status);
    same(1, count(queued($app, 'booking_changed')));
    same(0, count(queued($app, 'booking_confirmed')), 'old confirmation not sent');
    $desk->post("/app/appointments/{$visit['id']}/cancel", ['by' => 'clinic', 'reason' => 'Closed']);
    $page = $desk->get('/app/appointments/' . $visit['id'])->body;
    contains('Cancelled', $page);
    contains('Moved', $page);
    same(0, count(queued($app, 'booking_cancelled')), 'patient not told when the box is empty');
});

test('T-12-1', '"sing" finds patients among 5,000 in under a second', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $dob = $app->crypto()->encrypt('1980-01-01');
    $app->db()->transaction(function () use ($app, $clinic, $dob): void {
        for ($i = 0; $i < 5000; $i++) {
            $app->patients()->create($clinic['id'], [
                'first_name' => ['Noah', 'Émile', 'Lin', 'Priya'][$i % 4], 'last_name' => $i % 100 === 0 ? 'Singh' : 'Person' . chr(97 + $i % 26), 'date_of_birth_enc' => $dob,
                'dob_hash' => str_repeat('0', 64), 'email' => "p{$i}@example.com", 'phone' => '+1613555' . str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00',
            ]);
        }
    });
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    $started = microtime(true);
    $page = $desk->get('/app/patients?q=sing')->body;
    $took = microtime(true) - $started;
    ok($took < 1.0, "took {$took}");
    same(25, substr_count($page, 'Singh, '));
    contains('page=2', $page);
    same(25, substr_count($desk->get('/app/patients?q=sing&page=2')->body, 'Singh, '));
    contains('Émile', $desk->get('/app/patients?q=Emile')->body);
    contains('No patients match “zzz”.', $desk->get('/app/patients?q=zzz')->body);
    contains('Singh, Noah', $desk->get('/app/patients?q=613-555-0100')->body);
    lacks('Singh, ', $desk->get('/app/patients?q=s')->body);
    lacks('Singh, ', $desk->get('/app/patients?q=' . rawurlencode('%%'))->body);
});

test('T-12-2', 'Merging keeps the stricter message choice and moves everything', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $one = book($app, $clinic, '2027-03-10 09:00', ['sms' => '1']);
    $two = book($app, $clinic, '2027-03-10 10:00', ['dob_y' => '1985', 'dob_d' => '1', 'preferred_name' => 'Ave']);
    $manager = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'manager'));
    contains('Possible duplicate', $manager->get('/app/patients')->body);
    contains('This cannot be undone.', $manager->get("/app/patients/{$one['patient_id']}?merge={$two['patient_id']}")->body);
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    same(404, $desk->post("/app/patients/{$one['patient_id']}/merge", ['other' => $two['patient_id']])->status);
    same(303, $manager->post("/app/patients/{$one['patient_id']}/merge", ['other' => $two['patient_id'], 'take_dob' => 'other'])->status);
    $kept = $app->patients()->find($clinic['id'], $one['patient_id']);
    same([0, 'Ave', '1985-02-01', null], [$kept['sms_opt_in'], $kept['preferred_name'], $app->patientRecords()->dob($kept), $kept['possible_duplicate_of']]);
    same(2, count($app->appointments()->ofPatient($clinic['id'], $kept['id'])));
    same(null, $app->patients()->find($clinic['id'], $two['patient_id']));
});

test('T-12-3', 'Opening a profile is logged with who, whom and when', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-10 09:00');
    $user = makeMember($app->db(), $clinic['id'], 'reception');
    $desk = signedIn($clinic['id'], $user);
    $path = '/app/patients/' . $visit['patient_id'];
    contains('Do not record clinical notes here.', $desk->get($path)->body);
    $row = $app->db()->row("SELECT * FROM audit_log WHERE action = 'patient.viewed'");
    same([$clinic['id'], $user, 'patient', $visit['patient_id'], '2027-03-09 15:00:00'], [$row['clinic_id'], $row['user_id'], $row['subject_type'], $row['subject_id'], $row['created_at']]);
    $form = ['first_name' => 'Avery', 'last_name' => 'Testwood', 'dob_y' => '1984', 'dob_m' => '2', 'dob_d' => '29', 'email' => 'avery@example.com', 'language' => 'fr-CA', 'note' => 'Prefers mornings'];
    same(303, $desk->post($path, $form)->status);
    lacks('mornings', json_encode($app->db()->all('SELECT notes_enc FROM patients'), JSON_INVALID_UTF8_SUBSTITUTE));
    contains('Prefers mornings', $desk->get($path)->body);
    $detail = $app->db()->value("SELECT detail FROM audit_log WHERE action = 'patient.changed'");
    same('phone,locale,note', $detail);
});

test('PERM-02', 'A practitioner sees only their own patients and visits; other clinics see nothing', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-10 09:00');
    $user = makeMember($app->db(), $clinic['id'], 'practitioner');
    $other = $app->practitioners()->create($clinic['id'], ['display_name' => 'Other', 'title_en' => 'RMT', 'user_id' => $user, 'created_at' => $app->clock()->sql()]);
    $browser = signedIn($clinic['id'], $user);
    foreach (["/app/patients/{$visit['patient_id']}", "/app/appointments/{$visit['id']}"] as $path) {
        same(404, $browser->get($path)->status);
        same(404, $browser->post($path, ['status' => 'arrived'])->status);
    }
    lacks('Testwood', $browser->get('/app/patients?q=test')->body);
    lacks('Testwood', $browser->get('/app?date=2027-03-10')->body);
    $app->practitioners()->update($clinic['id'], $other, ['user_id' => null]);
    $app->practitioners()->update($clinic['id'], $clinic['prac'], ['user_id' => $user]);
    same(200, $browser->get("/app/patients/{$visit['patient_id']}")->status);
    contains('Testwood', $browser->get('/app?date=2027-03-10')->body);

    $rival = liveClinic($app, 'rival');
    $stranger = signedIn($rival['id'], $rival['owner']);
    foreach (["/app/patients/{$visit['patient_id']}", "/app/appointments/{$visit['id']}", "/app/services/{$clinic['service']}", "/app/hours?practitioner={$clinic['prac']}"] as $path) {
        same(404, $stranger->get($path)->status, $path);
    }
    foreach (['move', 'cancel', 'resend'] as $action) {
        same(404, $stranger->post("/app/appointments/{$visit['id']}/{$action}")->status);
    }
    same(404, $stranger->post("/app/patients/{$visit['patient_id']}/merge", ['other' => $visit['patient_id']])->status);
});

test('T-16-1', 'Retention: a child last seen at age 10 is kept until the 28th birthday', function (): void {
    same('2045-06-15', Patients::retainUntil('2017-06-15', '2027-07-01', 10));
    same('2037-03-09', Patients::retainUntil('1984-02-29', '2027-03-09', 10));
    same('2046-02-28', substr(Patients::retainUntil('2018-02-28', '2027-03-09', 10), 0, 10));
});
