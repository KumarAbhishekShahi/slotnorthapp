<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\ConfigException;
use SlotNorth\Integrations\Mail\DemoMailer;
use SlotNorth\Integrations\Payments\DemoGateway;
use SlotNorth\Integrations\Sms\DemoSmsSender;
use SlotNorth\Integrations\Translation\DemoTranslator;
use SlotNorth\Jobs\DemoReset;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\SendMessages;
use SlotNorth\Services\Demo;

test('T-22', 'The seed matches section 7: people, visits, waitlist and forms, all fictional', function (): void {
    $app = dbApp();
    same(true, $app->demo()->seed());
    same(false, $app->demo()->seed(), 'a second run adds nothing');
    $clinic = $app->demo()->clinic();
    $count = static fn (string $table) => (int) $app->db()->value("SELECT COUNT(*) FROM {$table} WHERE clinic_id = {$clinic['id']}");
    same([2, 4, 12, 40, 5, 6], [$count('practitioners'), $count('services'), $count('patients'), $count('appointments'), $count('waitlist_entries'), $count('form_assignments')]);
    same('Maple Lane Physio (Demo)', $clinic['name']);
    foreach ($app->db()->all('SELECT email, phone FROM patients') as $row) {
        ok(preg_match('/^[a-z]+@example\.com$/', $row['email']) === 1 && preg_match('/^\+16135550[01]\d\d$/', $row['phone']) === 1, $row['email']);
    }
    // No two visits of one practitioner overlap.
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM appointments a JOIN appointments b ON a.practitioner_id = b.practitioner_id AND a.id < b.id AND a.status <> 'cancelled' AND b.status <> 'cancelled' AND a.starts_at < b.blocks_until AND a.blocks_until > b.starts_at"));
    $list = new Browser();
    same(200, $list->get('/c/' . Demo::SLUG)->status);
});

test('T-22-1', 'Demo mode has a stand-in for every outside service, and nothing else can open a connection', function (): void {
    $app = dbApp();
    ok($app->mailer() instanceof DemoMailer && $app->smsSender() instanceof DemoSmsSender && $app->payments() instanceof DemoGateway && $app->translator() instanceof DemoTranslator, 'stand-ins');
    $allowed = ['SmtpMailer.php', 'TwilioSender.php', 'StripeGateway.php'];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ROOT . '/src', \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!in_array($file->getFilename(), $allowed, true)) {
            same(0, preg_match('/\b(curl_\w+|fsockopen|pfsockopen|stream_socket_client|mail|get_headers|gethostbyname)\s*\(|new (PHPMailer|StripeClient)/', (string) file_get_contents($file->getPathname())), $file->getFilename());
        }
    }
    $app->demo()->seed();
    $clinic = $app->demo()->clinic();
    $visit = $app->db()->row("SELECT id FROM appointments WHERE clinic_id = :clinic AND status = 'booked' ORDER BY starts_at DESC LIMIT 1", ['clinic' => $clinic['id']]);
    $app->booking()->cancel($clinic, $app->appointments()->find($clinic['id'], $visit['id']), 'clinic', '', null, '');
    (new JobRunner($app))->run(new SendMessages($app));
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM notifications WHERE template = 'booking_cancelled' AND status = 'sent' AND is_simulated = 1"));
    contains('Appointment cancelled.', (new Browser())->get('/demo/outbox')->body);
});

test('T-22-2', 'The nightly reset brings the seed back and removes what visitors typed', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $app->demo()->seed();
    $clinic = $app->demo()->clinic();
    $service = $app->services()->all($clinic['id'])[0]['id'];
    $prac = $app->practitioners()->all($clinic['id'])[0]['id'];
    $visitor = new Browser();
    $visitor->get('/c/' . Demo::SLUG);
    $start = json_decode($visitor->get("/c/maple-lane-demo/times?service={$service}&practitioner={$prac}")->body, true);
    preg_match('/start=(\d+)/', $start['html'], $found);
    same(303, $visitor->post('/c/' . Demo::SLUG . '/book', bookingForm(['service' => $service, 'prac' => $prac], (int) $found[1], ['first_name' => 'Realname', 'last_name' => 'Typed', 'email' => 'typed@somewhere.example']))->status);
    (new JobRunner($app))->run(new SendMessages($app));
    $outbox = $visitor->get('/demo/outbox')->body;
    contains('an address typed by a visitor', $outbox);
    lacks('typed@somewhere.example', $outbox);
    $desk = new Browser();
    $desk->get('/demo');
    same('/app', $desk->post('/demo/enter', ['role' => 'reception'])->headers['Location']);
    same(200, $desk->get('/app')->status);
    $clock->advance('+1 day');
    same(true, (new JobRunner($app))->run(new DemoReset($app))->ok);
    same(12, (int) $app->db()->value('SELECT COUNT(*) FROM patients'));
    same(40, (int) $app->db()->value('SELECT COUNT(*) FROM appointments'));
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM patients WHERE last_name = 'Typed'"));
    same(12, (int) $app->db()->value('SELECT COUNT(*) FROM demo_translations'));
    contains('You are now Dana Fictif', $desk->get('/app')->body); // Yesterday's visit has ended, and the demo has no passwords.
    same(true, $app->audit()->verify()['ok']);
});

test('T-22-3', 'The demo bar is on every page; sign-up, payment and admin sign-in are off', function (): void {
    $app = dbApp();
    $app->demo()->seed();
    $desk = new Browser();
    $desk->get('/demo');
    $desk->post('/demo/enter', ['role' => 'reception']);
    $patient = (int) $app->db()->value('SELECT MIN(id) FROM patients');
    $form = (int) $app->db()->value('SELECT MIN(id) FROM form_assignments');
    foreach (['/', '/fr', '/pricing', '/help', '/contact', '/legal/privacy', '/demo', '/demo/outbox', '/login', '/reset', '/c/' . Demo::SLUG, '/nothing-here', '/app', '/app?view=week', '/app/patients', "/app/patients/{$patient}", '/app/waitlist', '/app/support', '/app/profile', "/app/responses/{$form}"] as $path) {
        contains('class="demo-bar"', $desk->get($path)->body);
    }
    contains('Demo: fictional data. Do not enter real details.', $desk->get('/pricing')->body);
    same('/demo', $desk->get('/signup')->headers['Location'] ?? null);
    lacks('Start your free 30-day trial', $desk->get('/')->body);
    same(404, $desk->get('/ops/clinics')->status);
    $pilot = new Browser(PILOT);
    foreach (['/demo', '/demo/outbox'] as $path) {
        same(404, $pilot->get($path)->status);
    }
});

test('T-22', 'Purge removes every demo row, a second run finds none, and pilot mode waits for it', function (): void {
    $app = dbApp();
    $real = liveClinic($app);
    $app->demo()->seed();
    $pilot = app(PILOT);
    throws(ConfigException::class, static fn () => $pilot->demo()->refuseOutsideDemo());
    throws(ConfigException::class, static fn () => $pilot->demo()->seed());
    throws(ConfigException::class, static fn () => $pilot->demo()->reset());
    $first = $pilot->demo()->purge();
    same([12, 40, 1, 3, 12], [$first['patients'], $first['appointments'], $first['clinics'], $first['users'], $first['demo_translations']]);
    same(0, array_sum($pilot->demo()->purge()));
    $pilot->demo()->refuseOutsideDemo();
    ok($app->clinics()->find($real['id']) !== null, 'real clinics stay');
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM users WHERE is_demo = 1'));
});

test('T-S01-1', 'Translate shows the Demo label and the sample notice, and never guesses', function (): void {
    $app = dbApp();
    $app->demo()->seed();
    $desk = new Browser();
    $desk->get('/demo');
    $desk->post('/demo/enter', ['role' => 'reception']);
    $form = static fn (string $first) => (int) $app->db()->value('SELECT f.id FROM form_assignments f JOIN patients p ON p.id = f.patient_id WHERE p.first_name = :name', ['name' => $first]);
    $ask = static function (string $name, string $question) use ($desk, $form): array {
        $desk->headers['accept'] = 'application/json';
        $answer = json_decode($desk->post('/app/responses/' . $form($name) . '/translate', ['question' => $question])->body, true);
        $desk->headers = [];

        return $answer;
    };
    $page = $desk->get('/app/responses/' . $form('Harjit'));
    contains('ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।', $page->body);
    contains('Translate', $page->body);
    $good = $ask('Harjit', 'help_with');
    same(['found', 'Demo', 'I have pain in my knee.', 0], [$good['outcome'], $good['label'], $good['text'], $good['wait']]);
    same("Sample translation. Not produced from this patient's answer by a real service.", $good['notice']);
    same(['found', 6], [$ask('Mateo', 'medicines')['outcome'], $ask('Mateo', 'medicines')['wait']]);
    same(['failed', 'Translation is not available. Try again.'], [$ask('Émile', 'medicines')['outcome'], $ask('Émile', 'medicines')['text']]);
    same(['unknown', 'No sample exists for this text'], [$ask('Avery', 'help_with')['outcome'], $ask('Avery', 'help_with')['text']]);
    same('unknown', $ask('Avery', 'no_such_question')['outcome']);
    // Without JavaScript the page comes back with the sample on it.
    $plain = $desk->post('/app/responses/' . $form('Béatrice') . '/translate', ['question' => 'help_with'])->body;
    contains('My lower back has hurt for two weeks.', $plain);
    contains('Sample translation.', $plain);
    foreach ($app->db()->all("SELECT source_text, english_text FROM demo_translations WHERE outcome = 'success'") as $row) {
        same($row['english_text'], $app->translator()->translate($row['source_text'], '', 'en-CA')->text);
    }
    same('unknown', $app->translator()->translate('Quiero volver a jugar futbol.', '', 'en-CA')->outcome, 'close is not enough');
});

test('T-S01-2', 'Pilot mode has no Translate button and no such address', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    book($app, $clinic, '2027-03-17 09:00', []);
    $form = (int) $app->db()->value('SELECT MAX(id) FROM form_assignments');
    $app->db()->run("UPDATE form_assignments SET status = 'submitted', submitted_at = '2027-03-10 00:00:00', locale = 'fr-CA' WHERE id = {$form}");
    $app->forms()->saveResponse($form, $app->crypto()->encrypt(json_encode(['help_with' => "J'ai mal"])), 6, '2027-03-10 00:00:00');
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    $page = $owner->get('/app/responses/' . $form)->body;
    contains('Ask a qualified interpreter', $page);
    lacks('translate', strtolower($page));
    same(404, $owner->post("/app/responses/{$form}/translate", ['question' => 'help_with'])->status);
});
