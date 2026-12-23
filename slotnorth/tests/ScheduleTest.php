<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Services\CalendarFile;

/** Open times on one date, as local HH:MM. @return list<string> */
function open(App $app, array $clinic, string $date, bool $public = true): array
{
    $row = $app->clinics()->find($clinic['id']);
    $times = $app->availability()->openTimes($row, $app->services()->find($clinic['id'], $clinic['service']), [$clinic['prac']], $date, 1, $public)[$date];

    return array_map(static fn (int $time) => (new \DateTimeImmutable('@' . $time))->setTimezone(new \DateTimeZone($row['timezone']))->format('H:i'), array_keys($times));
}

test('T-01-1', '45 minutes plus a 15-minute gap, closing at 5:00 p.m.: the last time is 4:00 p.m.', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $times = open($app, $clinic, '2027-03-10');
    same('09:00', $times[0]);
    same('16:00', end($times));
    same(29, count($times), 'every 15 minutes');
    $browser = new Browser();
    $page = $browser->get("/c/maple?service={$clinic['service']}&from=2027-03-10")->body;
    contains('4:00 p.m.', $page);
    lacks('4:15 p.m.', $page);
    contains('Times are shown in Eastern Time.', $page);
    contains('45 minutes', $page);
    contains('$95.00', $page);
    $json = json_decode($browser->get("/c/maple/times?service={$clinic['service']}&from=2027-03-10")->body, true);
    same('2027-03-10T14:00:00Z', $json['days']['2027-03-10'][0]);
    $french = $browser->get("/fr/c/maple?service={$clinic['service']}&from=2027-03-10")->body;
    contains('16 h 00', $french);
    contains('Évaluation du genou', $french);
    contains('95,00 $', $french);
});

test('T-01-2', 'A suspended clinic shows its phone and no times', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app, 'maple', ['status' => 'suspended']);
    $browser = new Browser();
    $page = $browser->get("/c/maple?service={$clinic['service']}")->body;
    contains('613-555-0123', $page);
    contains('Online booking is not available right now.', $page);
    lacks('class="times"', $page);
    same(404, $browser->get("/c/maple/times?service={$clinic['service']}")->status);
    same(404, $browser->get('/c/nowhere')->status);
});

test('T-01-3', 'Clock-change days in March and November follow the clinic\'s local hours', function (): void {
    $app = dbApp(new FakeClock('2027-03-09 15:00:00'));
    $clinic = liveClinic($app, 'maple', ['max_days_ahead' => 365]);
    $app->hours()->replaceRules($clinic['id'], $clinic['prac'], [['weekday' => 7, 'start' => '01:00', 'end' => '10:00'], ['weekday' => 6, 'start' => '09:00', 'end' => '10:00'], ['weekday' => 1, 'start' => '09:00', 'end' => '10:00']]);
    // March 14, 2027: 2:00 to 3:00 a.m. does not exist, so nine clock hours hold eight real ones.
    $march = open($app, $clinic, '2027-03-14');
    same('01:00', $march[0]);
    same('09:00', end($march));
    ok(!array_filter($march, static fn (string $time) => str_starts_with($time, '02:')), 'no 2 a.m.');
    same(8 * 4 - 3, count($march));
    // November 7, 2027: 1:00 to 2:00 a.m. happens twice.
    $november = open($app, $clinic, '2027-11-07');
    same('01:00', $november[0]);
    same('09:00', end($november));
    same(10 * 4 - 3, count($november));
    foreach (['2027-03-13' => '14:00', '2027-03-15' => '13:00', '2027-11-06' => '13:00', '2027-11-08' => '14:00'] as $date => $utc) {
        same(['09:00'], open($app, $clinic, $date));
        same("{$date} {$utc}:00", \SlotNorth\Services\Availability::toUtc("$date 09:00", 'America/Toronto'));
    }
});

test('T-01', 'Minimum notice, booking window, no services, and a clinic in Central Time', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    // It is 10:00. Two hours of notice means noon at the earliest.
    same('12:00', open($app, $clinic, '2027-03-09')[0]);
    same('10:00', open($app, $clinic, '2027-03-09', false)[0]);
    ok(open($app, $clinic, '2027-05-07') !== [], 'day 59 is open');
    same([], open($app, $clinic, '2027-05-10'), 'day 62 is beyond the window');
    $app->clinics()->update($clinic['id'], ['timezone' => 'America/Winnipeg'], $app->clock()->sql());
    // Northwestern Ontario no longer changes its clocks, so it is an hour behind Toronto only in summer.
    same('12:00', open($app, $clinic, '2027-03-09')[0]);
    same('2027-03-17 13:00:00', \SlotNorth\Services\Availability::toUtc('2027-03-17 09:00', 'America/Toronto'));
    same('2027-03-17 14:00:00', \SlotNorth\Services\Availability::toUtc('2027-03-17 09:00', 'America/Winnipeg'));
    contains('9:00 a.m.', (new Browser())->get("/c/maple?service={$clinic['service']}&from=2027-03-17")->body);
    contains('Times are shown in Central Time, northwestern Ontario.', (new Browser())->get("/c/maple?service={$clinic['service']}")->body);
    $app->services()->update($clinic['id'], $clinic['service'], ['bookable_online' => 0]);
    contains('no services to book online yet', (new Browser())->get('/c/maple')->body);
});

test('T-01', 'An empty week names the next open time; closures and extra hours count', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $now = $app->clock()->sql();
    $app->hours()->addException($clinic['id'], null, 'closed', '2027-03-09 05:00:00', '2027-03-22 04:00:00', null, $now);
    same([], open($app, $clinic, '2027-03-10'));
    $page = (new Browser())->get("/c/maple?service={$clinic['service']}")->body;
    contains('No open times this week. The next open time is Monday, March 22, 2027.', $page);
    contains('Next available', $page);
    $app->hours()->addException($clinic['id'], $clinic['prac'], 'extra', '2027-03-27 14:00:00', '2027-03-27 16:00:00', null, $now);
    same(['10:00', '10:15', '10:30', '10:45', '11:00'], open($app, $clinic, '2027-03-27'), 'extra Saturday');
    // A half-day closure in the middle of a day.
    $app->hours()->addException($clinic['id'], $clinic['prac'], 'closed', '2027-03-24 14:00:00', '2027-03-24 19:00:00', null, $now);
    same(['09:00', '15:00', '15:15', '15:30', '15:45', '16:00'], open($app, $clinic, '2027-03-24'));
});

test('T-10-1', 'A new closure lists its eight visits and cancels none; patients can be messaged', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    foreach (range(9, 16) as $hour) {
        book($app, $clinic, "2027-03-17 {$hour}:00", ['email' => "p{$hour}@example.com"]);
    }
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $response = $owner->post('/app/hours', ['action' => 'exception', 'scope' => 'clinic', 'kind' => 'closed', 'from_date' => '2027-03-17']);
    $page = $owner->get($response->headers['Location'])->body;
    contains('Visits during this closure: 8', $page);
    same(8, substr_count($page, 'Avery Testwood'));
    same(8, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
    $closure = (int) $app->db()->value('SELECT MAX(id) FROM availability_exceptions');
    $owner->post('/app/hours', ['action' => 'message', 'id' => $closure]);
    $owner->post('/app/hours', ['action' => 'message', 'id' => $closure]);
    same(8, count(queued($app, 'clinic_closure')), 'one message each');
    same(8, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-10-2', 'A PHP file renamed to .png is refused as a logo; a real picture is drawn again', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $form = ['clinic_name' => 'Maple', 'address_line' => '1 A St', 'city' => 'Ottawa', 'postal_code' => 'K1A0B1', 'phone' => '6135550123', 'email' => 'a@example.com', 'timezone' => 'America/Toronto', 'language' => 'en-CA', 'privacy_name' => 'Dana', 'privacy_email' => 'a@example.com', 'min_notice_hours' => '2', 'max_days_ahead' => '60', 'cancel_cutoff_hours' => '24', 'reminder_email_hours' => '48', 'reminder_sms_hours' => '24'];
    foreach (['<?php echo 1; ?>', "\x89PNG\r\n\x1a\n<?php echo 1; ?>", "GIF89a<?php echo 1; ?>"] as $bad) {
        $response = upload($owner, '/app/settings', $form, 'logo', $bad);
        same(422, $response->status);
        contains('Use a PNG or JPEG picture.', $response->body);
    }
    same(422, upload($owner, '/app/settings', $form, 'logo', str_repeat('x', 1_048_577))->status, 'over 1 MB');
    $picture = imagecreatetruecolor(20, 10);
    ob_start();
    imagepng($picture);
    $png = ob_get_clean() . '<?php echo "hidden"; ?>';
    same(303, upload($owner, '/app/settings', $form, 'logo', $png)->status);
    $logo = (new Browser())->get('/c/maple/logo');
    same('image/png', $logo->headers['Content-Type']);
    lacks('hidden', $logo->body);
});

test('T-10-3', 'Ten calendar events become ten closed periods, and no title is stored', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $events = '';
    for ($i = 0; $i < 10; $i++) {
        $events .= "BEGIN:VEVENT\r\nUID:e{$i}\r\nSUMMARY:Secret title {$i}\r\nDTSTART;TZID=America/Toronto:202703" . (15 + $i) . "T090000\r\nDTEND;TZID=America/Toronto:202703" . (15 + $i) . "T100000\r\nEND:VEVENT\r\n";
    }
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $calendar = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n";
    foreach ([1, 2] as $time) {
        same(303, upload($owner, '/app/hours/import', ['practitioner' => (string) $clinic['prac']], 'calendar', $calendar)->status);
        $rows = $app->db()->all('SELECT * FROM availability_exceptions');
        same(10, count($rows), 'import ' . $time);
    }
    same('2027-03-15 13:00:00', $rows[0]['starts_at']);
    same(['Imported'], array_values(array_unique(array_column($rows, 'label'))));
    foreach ($app->db()->all('SHOW TABLES') as $table) {
        lacks('Secret title', json_encode($app->db()->all('SELECT * FROM `' . reset($table) . '`'), JSON_INVALID_UTF8_SUBSTITUTE));
    }
    same('10:00', open($app, $clinic, '2027-03-15')[0]);
    same(422, upload($owner, '/app/hours/import', ['practitioner' => (string) $clinic['prac']], 'calendar', 'not a calendar')->status);
    same(422, upload($owner, '/app/hours/import', ['practitioner' => (string) $clinic['prac']], 'calendar', str_repeat('x', 2_097_153))->status, 'over 2 MB');
});

test('T-10', 'Repeating events, exceptions to them, whole days, and free events', function (): void {
    $event = static fn (string $lines) => "BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:a\n{$lines}\nEND:VEVENT\nEND:VCALENDAR";
    $busy = static fn (string $text) => array_map(
        static fn (array $period) => (new \DateTimeImmutable('@' . $period[0]))->setTimezone(new \DateTimeZone('America/Toronto'))->format('m-d H:i'),
        CalendarFile::busy($text, 'America/Toronto', at('2027-03-09'), at('2027-04-30')),
    );
    same(['03-10 09:00', '03-12 09:00', '03-15 09:00', '03-17 09:00'], $busy($event("DTSTART;TZID=America/Toronto:20270310T090000\nDTEND;TZID=America/Toronto:20270310T100000\nRRULE:FREQ=WEEKLY;BYDAY=MO,WE,FR;COUNT=4")), 'clocks change on the 14th');
    same(['03-10 09:00', '03-24 09:00'], $busy($event("DTSTART;TZID=America/Toronto:20270310T090000\nDURATION:PT1H\nRRULE:FREQ=WEEKLY;UNTIL=20270324T235959Z\nEXDATE;TZID=America/Toronto:20270317T090000")));
    same(['03-31 10:00'], $busy($event("DTSTART:20270331T140000Z\nDTEND:20270331T150000Z\nRRULE:FREQ=MONTHLY")), 'April has no 31st');
    same(['03-20 00:00'], $busy($event("DTSTART;VALUE=DATE:20270320\nDTEND;VALUE=DATE:20270321")));
    same([], $busy($event("DTSTART:20270331T140000Z\nDTEND:20270331T150000Z\nTRANSP:TRANSPARENT")));
    same([], $busy($event("DTSTART:20270331T140000Z\nDTEND:20270331T150000Z\nSTATUS:CANCELLED")));
    $moved = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nUID:a\nDTSTART:20270310T140000Z\nDTEND:20270310T150000Z\nRRULE:FREQ=DAILY;COUNT=2\nEND:VEVENT\nBEGIN:VEVENT\nUID:a\nRECURRENCE-ID:20270311T140000Z\nDTSTART:20270311T180000Z\nDTEND:20270311T190000Z\nEND:VEVENT\nEND:VCALENDAR";
    same(['03-10 09:00', '03-11 13:00'], $busy($moved), 'one day moved');
});

test('T-10', 'Overlapping hours are refused with the time; new hours keep existing visits and list conflicts', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    book($app, $clinic, '2027-03-17 09:00');
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $page = $owner->post('/app/hours', ['practitioner' => (string) $clinic['prac'], 'h_1_1_start' => '13:00', 'h_1_1_end' => '15:00', 'h_1_2_start' => '14:00', 'h_1_2_end' => '16:00']);
    same(422, $page->status);
    contains('These hours overlap with 1:00 p.m. to 3:00 p.m.', $page->body);
    $owner->post('/app/hours', ['practitioner' => (string) $clinic['prac'], 'h_3_1_start' => '10:00', 'h_3_1_end' => '15:00']);
    $page = $owner->get('/app/hours?practitioner=' . $clinic['prac'])->body;
    contains('Visits outside these hours: 1', $page);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-07-1', 'Publishing needs a confirmed email, with a resend button', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app, 'maple', ['status' => 'setup']);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $page = $owner->post('/app/setup', ['action' => 'publish']);
    same(422, $page->status);
    contains('href="#verify">Confirm your email', $page->body);
    contains('Send the email again', $page->body);
    same('setup', $app->clinics()->find($clinic['id'])['status']);
    $owner->post('/app/setup', ['action' => 'resend']);
    same(1, count(queued($app, 'verify_email')));
});

test('T-07-3', 'Each missing step is named and linked; a finished checklist publishes', function (): void {
    $app = dbApp();
    $id = makeClinic($app->db(), 'fresh');
    $user = makeMember($app->db(), $id, 'owner');
    $app->users()->markVerified($user, $app->clock()->sql());
    $owner = signedIn($id, $user);
    $page = $owner->post('/app/setup', ['action' => 'publish'])->body;
    foreach (['/app/settings">Clinic details', '/app/team#practitioners">Practitioners', '/app/services">Services', '/app/hours">Hours', '/app/forms">Forms', '/c/fresh">Test booking'] as $item) {
        contains('<li><a href="' . $item, $page);
    }
    contains('0 of 6 done', $page);

    $clinic = liveClinic($app, 'ready', ['status' => 'setup']);
    $app->users()->markVerified($clinic['owner'], $app->clock()->sql());
    $template = $app->forms()->createTemplate($clinic['id'], 'Health history', $app->clock()->sql());
    $app->services()->setForms($clinic['service'], [$template => 'new_patients']);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    same(404, (new Browser())->get('/c/ready/book?service=' . $clinic['service'])->status, 'strangers cannot book before publishing');
    contains('Preview: only your team can see this page.', $owner->get('/c/ready')->body);
    same(303, $owner->post('/c/ready/book', bookingForm($clinic, at('2027-03-17 09:00')))->status, 'test booking');
    same('/app/setup', $owner->post('/app/setup', ['action' => 'publish'])->headers['Location']);
    contains('Your booking page is live.', $owner->get('/app/setup')->body);
    same('live', $app->clinics()->find($clinic['id'])['status']);
});
