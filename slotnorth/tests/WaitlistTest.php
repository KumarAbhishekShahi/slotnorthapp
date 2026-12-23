<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\WaitlistTick;

/** Joins through the public page. */
function join(array $clinic, string $name, array $changes = [], ?FakeClock $clock = null): \SlotNorth\Core\Response
{
    $browser = new Browser([], '198.51.100.' . random_int(1, 250));
    $browser->clock = $clock ?? $browser->clock;
    $browser->get("/c/{$clinic['slug']}/waitlist");

    return $browser->post("/c/{$clinic['slug']}/waitlist", $changes + [
        'service' => $clinic['service'], 'practitioner' => '', 'date_from' => '2027-03-09', 'date_to' => '2027-04-30', 'weekdays' => ['1', '2', '3', '4', '5'], 'day_part' => 'any', 'agree_offers' => '1',
        'first_name' => $name, 'last_name' => 'Waiting', 'dob_y' => '1980', 'dob_m' => '5', 'dob_d' => '6', 'email' => strtolower($name) . '@example.com', 'phone' => '6135550111',
    ]);
}

function tick(App $app): int
{
    return (int) (new JobRunner($app))->run(new WaitlistTick($app))?->items;
}

function cancelVisit(App $app, array $clinic, array $visit): void
{
    $app->booking()->cancel($app->clinics()->find($clinic['id']), $visit, 'patient', '', null, '');
}

/** @return list<string> who was offered a time, in order */
function offeredTo(App $app): array
{
    return array_column($app->db()->all('SELECT CONCAT(t.first_name, " ", o.status) AS who FROM waitlist_offers o JOIN waitlist_entries w ON w.id = o.entry_id JOIN patients t ON t.id = w.patient_id ORDER BY o.id'), 'who');
}

test('T-05-1', 'Three people match: the first does not answer, the second declines, the third takes it', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    foreach (['One', 'Two', 'Three'] as $name) {
        same(200, join($clinic, $name, ['sms' => $name === 'One' ? '1' : ''], $clock)->status);
        $clock->advance('+1 minute');
    }
    same(3, count(queued($app, 'waitlist_joined')));
    same(0, tick($app), 'nothing is free yet');
    cancelVisit($app, $clinic, $visit);
    same(1, tick($app));
    same(0, tick($app), 'one offer at a time');
    same(['One open'], offeredTo($app));
    same(['email', 'sms'], array_column(array_reverse(queued($app, 'waitlist_offer')), 'channel'));
    $clock->advance('+29 minutes');
    same(0, tick($app));
    $clock->advance('+1 minute');
    same(1, tick($app));
    same(['One expired', 'Two open'], offeredTo($app));
    $browser = new Browser();
    $browser->clock = $clock;
    $link = linkIn($app, queued($app, 'waitlist_offer')[0]);
    contains('A time has opened. Please answer by 11:03 a.m.', $browser->get($link)->body);
    contains('You have about 30 minutes to answer.', $browser->get($link)->body);
    contains('You are still on the list.', $browser->post(str_replace('?', '/decline?', $link))->body);
    same(1, tick($app));
    same(['One expired', 'Two declined', 'Three open'], offeredTo($app));
    $link = linkIn($app, queued($app, 'waitlist_offer')[0]);
    $browser->get($link);
    $response = $browser->post(str_replace('?', '/accept?', $link));
    contains('You are booked.', $browser->get($response->headers['Location'])->body);
    same('waitlist', $app->db()->value("SELECT source FROM appointments WHERE status = 'booked'"));
    contains('/m/', $app->messages()->build(queued($app, 'waitlist_booked')[0])['text']);
    same(0, tick($app));
    same(['active', 'active', 'booked'], array_column($app->db()->all('SELECT status FROM waitlist_entries ORDER BY id'), 'status'));
});

test('T-05-2', 'A time on offer is hidden from the booking page and cannot be booked', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    join($clinic, 'One');
    cancelVisit($app, $clinic, $visit);
    ok(in_array('10:00', open($app, $clinic, '2027-03-17'), true), 'open before the offer');
    tick($app);
    same(false, in_array('10:00', open($app, $clinic, '2027-03-17'), true), 'held');
    $browser = new Browser();
    $browser->get('/c/maple');
    same(409, $browser->post('/c/maple/book', bookingForm($clinic, at('2027-03-17 10:00')))->status);
    $desk = signedIn($clinic['id'], $clinic['owner']);
    $form = ['patient' => $visit['patient_id'], 'service' => $clinic['service'], 'practitioner' => $clinic['prac'], 'date' => '2027-03-17', 'time' => '10:00', 'warned' => '1'];
    same(422, $desk->post('/app/appointments', $form)->status, 'staff must stop the offer first');
    contains('Stop offers', $desk->get('/app/waitlist')->body);
    $desk->post('/app/waitlist', ['action' => 'stop', 'id' => $visit['id']]);
    same(['One withdrawn'], offeredTo($app));
    same(303, $desk->post('/app/appointments', $form)->status);
    same(0, tick($app));
});

test('T-05-3', 'Cancelled at 10:30 p.m.: nothing goes out before 8:00 a.m.', function (): void {
    $clock = new FakeClock('2027-03-10 03:30:00');
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00', [], $clock);
    join($clinic, 'One', [], $clock);
    cancelVisit($app, $clinic, $visit);
    foreach (['2027-03-10 03:31:00' => 0, '2027-03-10 08:00:00' => 0, '2027-03-10 12:59:00' => 0, '2027-03-10 13:00:00' => 1] as $time => $offers) {
        $clock->advance($time);
        same($offers, tick($app), $time);
    }
    $clock->advance('2027-03-11 01:59:00');
    book($app, $clinic, '2027-03-18 10:00', ['email' => 'late@example.com'], $clock);
    join($clinic, 'Two', [], $clock);
    cancelVisit($app, $clinic, $app->appointments()->find($clinic['id'], (int) $app->db()->value('SELECT MAX(id) FROM appointments')));
    same(2, tick($app), '8:59 p.m., for both free times');
    $clock->advance('2027-03-11 02:29:00');
    same(0, tick($app), '9:29 p.m.');
});

test('T-05-4', 'Opening an offer changes nothing; a late or altered answer is refused', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    join($clinic, 'One');
    cancelVisit($app, $clinic, $visit);
    tick($app);
    $link = linkIn($app, queued($app, 'waitlist_offer')[0]);
    $browser = new Browser();
    $browser->clock = $clock;
    for ($i = 0; $i < 3; $i++) {
        $browser->get($link);
        $browser->send('HEAD', $link);
    }
    same(['One open'], offeredTo($app));
    same(404, $browser->get(str_replace('&s=', '&s=x', $link))->status);
    $clock->advance('+31 minutes');
    same(409, $browser->get($link)->status);
    $page = $browser->post(str_replace('?', '/accept?', $link));
    same(409, $page->status);
    contains('This time has been taken or the offer has ended. You are still on the list.', $page->body);
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-05', 'Matching: day, time of day, dates, practitioner, and 15 minutes for a visit within 24 hours', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $other = $app->practitioners()->create($clinic['id'], ['display_name' => 'Other', 'title_en' => 'RMT', 'created_at' => $clock->sql()]);
    $app->services()->setPractitioners($clinic['id'], $clinic['service'], [$clinic['prac'], $other]);
    $visit = book($app, $clinic, '2027-03-10 09:00');
    join($clinic, 'Weekend', ['weekdays' => ['1', '2']]);
    join($clinic, 'Evening', ['day_part' => 'evening']);
    join($clinic, 'Later', ['date_from' => '2027-03-20']);
    join($clinic, 'Loyal', ['practitioner' => $other]);
    cancelVisit($app, $clinic, $visit);
    same(0, tick($app), 'nobody matches');
    ok(in_array('09:00', open($app, $clinic, '2027-03-10'), true), 'still open to the public');
    join($clinic, 'Match', ['day_part' => 'morning', 'practitioner' => $clinic['prac']]);
    same(1, tick($app));
    same(['Match open'], offeredTo($app));
    same('2027-03-09 15:15:00', $app->db()->value('SELECT expires_at FROM waitlist_offers'), '15 minutes, 23 hours ahead');
    same(422, join($clinic, 'Long', ['date_to' => '2027-07-01'])->status, 'over 90 days');
    same(422, join($clinic, 'No', ['agree_offers' => ''])->status, 'agreement needed');
    // Under two hours ahead there is no offer.
    $soon = book($app, $clinic, '2027-03-09 13:00', ['email' => 'soon@example.com'], $clock);
    $clock->advance('2027-03-09 16:30:00');
    cancelVisit($app, $clinic, $soon);
    join($clinic, 'Quick', [], $clock);
    tick($app);
    same(0, count($app->waitlistEntries()->offersFor($clinic['id'], $soon['id'])));
});

test('T-05', 'After five rounds the time goes back to the public', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $name) {
        join($clinic, $name);
    }
    cancelVisit($app, $clinic, $visit);
    for ($round = 1; $round <= 5; $round++) {
        same(1, tick($app), 'round ' . $round);
        $clock->advance('+30 minutes');
    }
    same(0, tick($app));
    same(5, count(offeredTo($app)));
    ok(in_array('10:00', open($app, $clinic, '2027-03-17'), true), 'open again');
});

test('T-05', 'A later booking is cancelled only when the person agrees', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $person = ['first_name' => 'One', 'last_name' => 'Waiting', 'dob_y' => '1980', 'dob_m' => '5', 'dob_d' => '6', 'email' => 'one@example.com'];
    $later = book($app, $clinic, '2027-03-24 10:00', $person);
    $freed = book($app, $clinic, '2027-03-17 10:00');
    join($clinic, 'One');
    same($later['patient_id'], $app->db()->value('SELECT patient_id FROM waitlist_entries'));
    cancelVisit($app, $clinic, $freed);
    tick($app);
    $link = linkIn($app, queued($app, 'waitlist_offer')[0]);
    $browser = new Browser();
    contains('You already have a visit on Wednesday, March 24, 2027, 10:00 a.m.', $browser->get($link)->body);
    same(303, $browser->post(str_replace('?', '/accept?', $link))->status);
    same(['One open'], offeredTo($app), 'no choice, no booking');
    $browser->get($link);
    $browser->post(str_replace('?', '/accept?', $link), ['replace' => 'yes']);
    same('cancelled', $app->appointments()->find($clinic['id'], $later['id'])['status']);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-05', 'Two devices accept the same offer together: one visit', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    join($clinic, 'One');
    cancelVisit($app, $clinic, $visit);
    tick($app);
    $link = str_replace('?', '/accept?', linkIn($app, queued($app, 'waitlist_offer')[0]));
    $go = microtime(true) + 1.5;
    $processes = [];
    for ($i = 0; $i < 6; $i++) {
        $processes[$i] = proc_open([PHP_BINARY, __DIR__ . '/support/post_once.php', $link, (string) $go], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $answers = [];
    foreach ($processes as $i => $process) {
        $answers[] = trim(stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]));
        proc_close($process);
    }
    sort($answers);
    same(['303', '409', '409', '409', '409', '409'], $answers);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM appointments WHERE status = 'booked'"));
});

test('T-05', 'Leaving the list by link, and adding someone at the desk', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-17 10:00');
    join($clinic, 'One');
    $link = linkIn($app, queued($app, 'waitlist_joined')[0]);
    $browser = new Browser();
    contains('Leave the waitlist', $browser->get($link)->body);
    same('active', $app->db()->value('SELECT status FROM waitlist_entries'));
    contains('You have left the waitlist.', $browser->post($link)->body);
    same(410, $browser->get($link)->status);
    same(0, tick($app));
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    contains('Nobody is waiting.', $desk->get('/app/waitlist')->body);
    $form = ['patient' => $visit['patient_id'], 'service' => $clinic['service'], 'practitioner' => '', 'date_from' => '2027-03-09', 'date_to' => '2027-04-01', 'weekdays' => ['1'], 'day_part' => 'any'];
    same(422, $desk->post('/app/waitlist', $form)->status);
    same(303, $desk->post('/app/waitlist', $form + ['asked' => '1'])->status);
    contains('Avery Testwood', $desk->get('/app/waitlist')->body);
});
