<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Services\Demo;

/** One call with the assistant, without the web around it. */
final class Call
{
    /** @var array<string, mixed> */
    public array $state;

    public function __construct(private readonly App $app, ?string $who, string $locale = 'en-CA')
    {
        $id = $who === null ? null : (int) $app->db()->value('SELECT id FROM patients WHERE first_name = :name', ['name' => $who]);
        $this->state = $app->agent()->start($app->demo()->clinic(), $id, 'phone', $locale);
    }

    /** @return string everything said in answer */
    public function say(string $text): string
    {
        $before = count($this->state['lines']) + 1;
        $this->state = $this->app->agent()->hear($this->app->demo()->clinic(), $this->state, $text, '203.0.113.0');

        return implode(' ', array_column(array_slice($this->state['lines'], $before), 'text'));
    }
}

function demoApp(?FakeClock $clock = null): App
{
    $app = dbApp($clock);
    $app->demo()->seed();

    return $app;
}

function enter(string $role): Browser
{
    $browser = new Browser();
    $browser->get('/demo');
    $browser->post('/demo/enter', ['role' => $role]);

    return $browser;
}

function patientId(App $app, string $name): int
{
    return (int) $app->db()->value('SELECT id FROM patients WHERE first_name = :name', ['name' => $name]);
}

test('F24-1', 'The assistant books a real visit from plain words, at a time that was open', function (): void {
    $app = demoApp();
    $call = new Call($app, 'Grace');
    contains('Hello Grace, this is the automated assistant', $call->state['lines'][0]['text']);
    $offer = $call->say('Hi, I need a 30 minute massage tomorrow afternoon please');
    contains('I have these times: Wednesday, March 10 at', $offer);
    foreach ($call->state['offers'] as $one) {
        $hour = (int) (new \DateTimeImmutable('@' . $one['start']))->setTimezone(new \DateTimeZone('America/Toronto'))->format('G');
        ok($hour >= 12 && $hour < 17, 'afternoon only');
    }
    $chosen = $call->state['offers'][1]['start'];
    contains('Is that right?', $call->say('the second one'));
    contains('You are booked for', $call->say('yes please'));
    $visit = $app->db()->row('SELECT a.*, s.name_en FROM appointments a JOIN services s ON s.id = a.service_id ORDER BY a.id DESC LIMIT 1');
    same([gmdate('Y-m-d H:i:s', $chosen), patientId($app, 'Grace'), 'Massage therapy, 30 minutes', 'online'], [$visit['starts_at'], $visit['patient_id'], $visit['name_en'], $visit['source']]);
    same(1, count(queued($app, 'booking_confirmed')));
    contains('Goodbye', $call->say('no thanks'));
    same([true, 'booked'], [$call->state['ended'], $call->state['outcome']]);
});

test('F24-2', 'It works in French, by keypad, and for someone new', function (): void {
    $app = demoApp();
    $call = new Call($app, null, 'fr-CA');
    contains("Bonjour, ici l'assistant automatisé", $call->state['lines'][0]['text']);
    contains("J'ai ces plages", (new Call($app, null, 'fr-CA'))->say('un massage vendredi'));
    contains('Quel type de visite', $call->say('1'));
    contains('Quand cela vous conviendrait-il', $call->say('un traitement'));
    contains("J'ai ces plages", $call->say('jeudi matin'));
    contains('Est-ce exact?', $call->say('la première'));
    contains("C'est fait.", $call->say('oui'));
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM appointments a JOIN patients t ON t.id = a.patient_id WHERE t.email = 'alex.newcaller@example.com'"));
    contains('Au revoir', $call->say('non merci'));
});

test('F24-3', 'It moves and cancels the next visit, never without a yes', function (): void {
    $app = demoApp();
    $grace = patientId($app, 'Grace');
    $next = static fn () => $app->db()->row("SELECT id, starts_at, status FROM appointments WHERE patient_id = {$grace} AND starts_at > '2027-03-09 15:00:00' AND status = 'booked' ORDER BY starts_at LIMIT 1");
    $before = $next();
    $call = new Call($app, 'Grace');
    contains('Your next visit is', $call->say('Can you move my appointment to next week?'));
    $call->say('1');
    same($before, $next(), 'nothing moves before the yes');
    contains('Your visit is now', $call->say('yes'));
    ok($app->db()->value('SELECT starts_at FROM appointments WHERE id = ' . $before['id']) >= '2027-03-15', 'moved to next week');
    $upcoming = $next();
    contains('Shall I cancel it?', $call->say('actually cancel it'));
    contains('stays as it is', $call->say('no'));
    same($upcoming, $next());
    $call->say('cancel my visit');
    contains('is cancelled', $call->say('yes'));
    same('cancelled', $app->db()->value('SELECT status FROM appointments WHERE id = ' . $upcoming['id']));
});

test('F24-4', 'Emergencies and crises end the call with the right number, at any step', function (): void {
    $app = demoApp();
    foreach (['I have chest pain', "I can't breathe", "J'ai une douleur à la poitrine", 'he is unconscious'] as $words) {
        $call = new Call($app, 'Avery', str_starts_with($words, 'J') ? 'fr-CA' : 'en-CA');
        $call->say('book a massage');
        contains('911', $call->say($words));
        same([true, 'emergency'], [$call->state['ended'], $call->state['outcome']]);
    }
    foreach (['I want to kill myself', 'je pense au suicide'] as $words) {
        contains('9-8-8', (new Call($app, null))->say($words));
    }
});

test('F24-5', 'It gives no health advice, hands over to a person, and admits what it does not understand', function (): void {
    $app = demoApp();
    $call = new Call($app, 'Owen');
    contains('cannot give health advice', $call->say('Is it serious? Should I take medicine?'));
    contains('What should I tell the front desk?', $call->say('let me talk to a person'));
    contains('I have passed that on', $call->say('Please call me about parking'));
    contains('Please call me about parking', implode('|', array_column($app->careNotes()->messages($app->demo()->clinic()['id'], patientId($app, 'Owen')), 'text')));
    same('message', $call->state['outcome']);
    $call = new Call($app, 'Owen');
    contains('I did not understand', $call->say('purple monkey'));
    contains('I still do not understand', $call->say('zzz'));
    contains('$110.00', (new Call($app, 'Owen'))->say('how much does it cost'));
    contains('waitlist for', (new Call($app, 'Owen'))->say('put me on the waiting list'));
    foreach (SCRIPTS as $text) {
        (new Call($app, 'Owen'))->say($text);
    }
});

test('F24-6', 'Two callers cannot take the same time; transcripts are encrypted and shown to staff only', function (): void {
    $app = demoApp();
    $first = new Call($app, 'Grace');
    $second = new Call($app, 'Tariq');
    foreach ([$first, $second] as $call) {
        $call->say('physio treatment on Friday morning');
        $call->say('1');
    }
    same($first->state['chosen'], $second->state['chosen']);
    contains('You are booked', $first->say('yes'));
    contains('Someone just took that time.', $second->say('yes'));
    ok($second->state['offers'] !== [] && $second->state['offers'][0]['start'] !== $first->state['chosen']['start'], 'other times offered');
    lacks('Friday', (string) $app->db()->value('SELECT GROUP_CONCAT(transcript_enc) FROM agent_calls'));
    $desk = enter('reception');
    contains('physio treatment on Friday morning', $desk->get('/app/calls/' . $first->state['call'])->body);
    same(404, enter('practitioner')->get('/app/calls/' . $first->state['call'])->status);
});

test('F24-7', 'The call page works by form and by script, and only fictional people can be chosen', function (): void {
    $app = demoApp();
    $stranger = $app->patientRecords()->findOrCreate($app->demo()->clinic()['id'], ['first_name' => 'Realname', 'last_name' => 'Typed', 'preferred_name' => '', 'dob' => '1980-01-01', 'email' => 'typed@somewhere.example', 'phone' => '+16135550170', 'contact_name' => '', 'contact_relationship' => ''], 'en-CA')['id'];
    $browser = new Browser();
    $page = $browser->get('/call');
    contains('microphone=(self)', $page->headers['Permissions-Policy']);
    lacks('Realname', $page->body);
    $browser->post('/call/start', ['caller' => (string) $stranger, 'channel' => 'phone']);
    $page = $browser->get('/call')->body;
    lacks('Realname', $page);
    ok(strpos($page, 'id="say"') < strpos($page, 'data-picks'), 'Enter sends the words, not the first choice');
    $browser->headers['accept'] = 'application/json';
    $answer = json_decode($browser->post('/call/say', ['text' => 'what are your prices'])->body, true);
    contains('Our prices are', $answer['lines'][1]['text']);
    same(['Yes', 'No'], $answer['choices']);
    $browser->headers = [];
    $browser->post('/call/say', ['text' => '2']);
    contains('Goodbye', $browser->get('/call')->body);
    $browser->post('/call/end');
    contains('Start the call', $browser->get('/call')->body);
});

test('F24-9', 'It understands clock times, "the last one", greetings and sore backs', function (): void {
    $app = demoApp();
    $time = static fn (int $start) => (new \DateTimeImmutable('@' . $start))->setTimezone(new \DateTimeZone('America/Toronto'))->format('D G:i');
    $call = new Call($app, 'Lin');
    contains('What would you like to do?', $call->say('Hello'));
    contains('What kind of visit', $call->say('my back hurts'));
    contains('I have one', $call->say('the physio assessment, tomorrow at 3'));
    same(['Wed 15:00'], array_map($time, array_column($call->state['offers'], 'start')));
    contains('3:00 p.m. with', $call->say('yes'));
    $call->say('no');
    $call->say('Friday afternoon');
    ok(array_unique(array_map(static fn (string $one) => substr($one, 0, 3), array_map($time, array_column(($call->say('3 pm') === '' ? [] : $call->state['offers']), 'start')))) === ['Fri'], 'a time alone keeps the day');
    $call->say('no');
    $call->say('friday');
    $last = end($call->state['offers'])['start'];
    $call->say('the last one');
    same($last, $call->state['chosen']['start']);
    $call = new Call($app, 'Lin', 'fr-CA');
    $call->say('un massage jeudi à 14 h 30');
    ok(str_contains(implode(' ', array_column($call->state['lines'], 'text')), "Cette heure n'est pas libre") || array_map($time, array_column($call->state['offers'], 'start')) === ['Thu 14:30'], 'the exact time or an honest answer');
});

test('F24-8', 'A French page is remembered on pages that have one address', function (): void {
    demoApp();
    $browser = new Browser();
    $browser->get('/fr');
    contains('<html lang="fr-CA"', $browser->get('/call')->body);
    $browser->get('/call');
    $browser->post('/language', ['locale' => 'en-CA', 'return' => '/call']);
    $browser->get('/fr');
    contains('<html lang="en-CA"', $browser->get('/call')->body);
});

test('F25', 'Test payments: declined, approved once, refunded; tax and sample claims add up; no card number is asked for', function (): void {
    $app = demoApp();
    $id = $app->demo()->clinic()['id'];
    $open = $app->invoices()->all($id, 'open');
    ok($open !== [], 'the seed leaves something to pay');
    $invoice = current(array_filter($open, static fn (array $one) => $one['claim_status'] === null));
    $desk = enter('reception');
    $path = '/app/billing/' . $invoice['id'];
    $page = $desk->get($path)->body;
    contains('DEMO: not a real receipt', $page);
    foreach (['cc-number', 'name="cvc"', 'name="number"'] as $field) {
        lacks($field, $page);
    }
    $desk->post($path, ['card' => 'declined_card']);
    same('open', $app->invoices()->find($id, $invoice['id'])['status']);
    $desk->post($path, ['action' => 'claim', 'insurer' => 'lakeside']);
    $after = $app->invoices()->find($id, $invoice['id']);
    same(['partly', intdiv($invoice['total_cents'] * 40, 100)], [$after['claim_status'], $after['covered_cents']]);
    $desk->post($path, ['card' => 'approved_card']);
    $desk->post($path, ['card' => 'approved_card']);
    same('paid', $app->invoices()->find($id, $invoice['id'])['status']);
    same(1, count(array_filter($app->invoices()->payments($id, $invoice['id']), static fn (array $one) => $one['outcome'] === 'approved' && $one['method'] === 'approved_card')), 'charged once');
    $desk->post($path, ['action' => 'refund']);
    same('refunded', $app->invoices()->find($id, $invoice['id'])['status']);
    foreach ($app->invoices()->all($id) as $one) {
        same($one['subtotal_cents'] + $one['tax_cents'], $one['total_cents']);
        same(str_starts_with($one['service_en'], 'Massage') ? (int) round($one['subtotal_cents'] * 0.13) : 0, $one['tax_cents'], '13% on massage only');
    }
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM payments WHERE is_simulated = 0'));
});

test('F26', 'Care notes: encrypted, locked once signed, drafted only from the patient\'s own words, own patients only', function (): void {
    $app = demoApp();
    $avery = patientId($app, 'Avery');
    $owner = enter('owner');
    $draft = $owner->get("/app/care/{$avery}?draft=1")->body;
    contains('My knee aches after running.', $draft);
    contains('Check every line.', $draft);
    $owner->post("/app/care/{$avery}", ['action' => 'note', 'subjective' => 'Secret words', 'objective' => '', 'assessment' => '', 'plan' => '', 'sign' => '1']);
    contains('Secret words', $owner->get("/app/care/{$avery}")->body);
    $row = $app->db()->row('SELECT * FROM clinical_notes ORDER BY id DESC LIMIT 1');
    lacks('Secret', $row['body_enc']);
    same(false, $app->care()->saveNote($row['clinic_id'], $row['id'], 'x', null, $app->clock()->sql()), 'signed means locked');
    same(422, $owner->post("/app/care/{$avery}", ['action' => 'score', 'pain' => '11', 'function' => '5'])->status);
    same(404, enter('reception')->get("/app/care/{$avery}")->status);
    $sam = enter('practitioner');
    $own = (int) $app->db()->value("SELECT a.patient_id FROM appointments a JOIN practitioners p ON p.id = a.practitioner_id WHERE p.display_name = 'Sam Modelo' LIMIT 1");
    $other = (int) $app->db()->value("SELECT id FROM patients WHERE id NOT IN (SELECT a.patient_id FROM appointments a JOIN practitioners p ON p.id = a.practitioner_id WHERE p.display_name = 'Sam Modelo') LIMIT 1");
    same(200, $sam->get("/app/care/{$own}")->status);
    same(404, $sam->get("/app/care/{$other}")->status);
    contains('care.viewed', implode(',', array_column($app->db()->all('SELECT action FROM audit_log'), 'action')));
});

test('F27', 'A patient\'s page shows their own things only, and everything on it works', function (): void {
    $app = demoApp();
    $id = $app->demo()->clinic()['id'];
    same('/demo', (new Browser())->get('/my')->headers['Location']);
    $me = enter('patient');
    contains('Hello Avery', $me->get('/my')->body);
    $avery = patientId($app, 'Avery');
    $other = $app->db()->row("SELECT id FROM invoices WHERE patient_id <> {$avery} LIMIT 1")['id'];
    same(404, $me->get('/my/invoices/' . $other)->status);
    same(404, $me->post('/my/invoices/' . $other, ['card' => 'approved_card'])->status);
    $visit = (int) $app->db()->value("SELECT id FROM appointments WHERE patient_id <> {$avery} AND status = 'booked' LIMIT 1");
    foreach (['/my/arrive/', '/my/rate/'] as $path) {
        same(404, $me->post($path . $visit, ['stars' => '5'])->status);
    }
    same(404, $me->get('/my/video/' . $visit)->status);
    $me->post('/my', ['message' => 'Hello <b>desk</b>']);
    contains('Hello &lt;b&gt;desk&lt;/b&gt;', $me->get('/my')->body);
    contains('Hello &lt;b&gt;desk', enter('reception')->get('/app/inbox/' . $avery)->body);
    $exercise = $app->care()->exercises($id, $avery)[0];
    $me->post('/my/exercises/' . $exercise['id']);
    contains('2027-03-09', $app->care()->exercises($id, $avery)[0]['days_done']);
    $me->post('/my/exercises/' . $exercise['id']);
    lacks('2027-03-09', $app->care()->exercises($id, $avery)[0]['days_done']);
    contains('camera=(self)', $me->get('/my/video/' . (int) $app->db()->value("SELECT id FROM appointments WHERE patient_id = {$avery} AND status <> 'cancelled' LIMIT 1"))->headers['Permissions-Policy']);
});

test('F28', 'Insights, connections, locations, directory, phrases and the calendar feed', function (): void {
    $app = demoApp();
    $owner = enter('owner');
    foreach (['/app/insights', '/app/connections', '/app/locations', '/app/phrases', '/app/inbox', '/app/calls', '/app/billing', '/clinics', '/chat'] as $path) {
        same(200, $owner->get($path)->status, $path);
    }
    foreach (['Testwood', 'avery@example.com'] as $name) {
        lacks($name, $owner->get('/app/insights')->body);
    }
    contains('I have pain in my knee.', $owner->get('/app/phrases?text=' . rawurlencode('ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।'))->body);
    contains('Where does it hurt?', $owner->get('/app/phrases?text=' . rawurlencode('¿Dónde le duele?'))->body);
    contains('No sample exists for this text', $owner->get('/app/phrases?text=hola')->body);
    preg_match('~href="https://slotnorth\.example(/feed/[^"]+)"~', html_entity_decode($owner->get('/app/connections')->body), $found);
    $feed = (new Browser())->get($found[1]);
    contains('BEGIN:VEVENT', $feed->body);
    lacks('Testwood', $feed->body);
    lacks('Physiotherapy', $feed->body);
    same(404, (new Browser())->get(substr($found[1], 0, -1) . 'x')->status);
    contains('Peel Fictional Therapy', $owner->get('/clinics?language=' . rawurlencode('हिन्दी'))->body);
    lacks('Harbour Sample', $owner->get('/clinics?language=' . rawurlencode('हिन्दी'))->body);
});

test('F29', 'Every release 2 address is 404 outside the demo, and the shared demo cannot be locked or defaced', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    $count = 0;
    foreach (routes() as $route) {
        if ($route->demoOnly) {
            $path = str_replace('{id}', '1', $route->pattern);
            same(404, ($route->method === 'GET' ? $owner->get($path) : $owner->post($path, ['text' => 'x']))->status, $route->method . ' ' . $path);
            $count++;
        }
    }
    ok($count > 35, "{$count} addresses");
    foreach (['/app', '/app/patients', '/'] as $path) {
        foreach (['/app/billing', '/app/inbox', '/app/calls', '/app/insights', '/call"', '/clinics'] as $link) {
            lacks($link, $owner->get($path)->body);
        }
    }
    $demo = demoApp();
    $visitor = enter('owner');
    $before = $demo->clinics()->find($demo->demo()->clinic()['id']);
    $visitor->get('/app/settings');
    $visitor->post('/app/settings', ['name' => 'Rude name']);
    contains('switched off in the shared demo', $visitor->get('/app/settings')->body);
    $visitor->post('/app/close-account', ['password' => 'x', 'has_export' => '1']);
    $visitor->post('/app/team', ['email' => 'a@example.com', 'role' => 'owner']);
    same($before, $demo->clinics()->find($before['id']));
    same(3, (int) $demo->db()->value('SELECT COUNT(*) FROM memberships'));
});

test('F30', 'Intake forms open in Spanish, Chinese and Punjabi in the demo, marked as unapproved drafts', function (): void {
    $app = demoApp();
    $template = $app->db()->row('SELECT v.id FROM form_versions v JOIN form_templates t ON t.id = v.template_id WHERE t.clinic_id IS NOT NULL ORDER BY v.id DESC LIMIT 1')['id'];
    same(['en-CA', 'es', 'fr-CA', 'pa', 'zh-Hans'], (static function (array $list): array { sort($list); return $list; })($app->formService()->languages($template)));
    foreach ($app->forms()->translations($template) as $row) {
        if (in_array($row['locale'], ['es', 'pa', 'zh-Hans'], true)) {
            contains('not approved', $row['approved_by']);
            same(0, $app->formEditor()->missing(['id' => $template] + $app->db()->row('SELECT * FROM form_versions WHERE id = ' . $template), $row['locale']));
        }
    }
});

test('F31', 'Merging and deleting a patient takes the release 2 records along', function (): void {
    $app = demoApp();
    $clinic = $app->demo()->clinic();
    $avery = patientId($app, 'Avery');
    $grace = patientId($app, 'Grace');
    $app->patients()->moveAll($clinic['id'], $avery, $grace);
    ok(count($app->care()->notes($clinic['id'], $grace)) === 1 && count($app->care()->exercises($clinic['id'], $grace)) === 3 && count($app->care()->messages($clinic['id'], $grace)) === 5, 'moved');
    $app->privacy()->deletePatient($clinic['id'], $grace);
    foreach (['clinical_notes', 'outcome_scores', 'exercises', 'invoices', 'patient_messages', 'agent_calls'] as $table) {
        same(0, (int) $app->db()->value("SELECT COUNT(*) FROM {$table} WHERE patient_id = {$grace}"), $table);
    }
});

test('F29-3', 'A demo page opened from a link works without entering first, keeps its address, and never asks for a password', function (): void {
    demoApp();
    foreach (['/app/billing', '/app/locations', '/app/calls', '/app/inbox', '/app/insights', '/app/connections', '/app/phrases', '/app/reports', '/app/billing?status=paid'] as $path) {
        $browser = new Browser();
        $page = $browser->get($path);
        same(200, $page->status, $path);
        contains('You are now Dana Fictif', $page->body);
        lacks('You are now Dana Fictif', $browser->get($path)->body);
    }
    $late = new Browser();
    $late->get('/demo');
    same('/app', $late->post('/app/simulate', ['kind' => 'day'])->headers['Location']);
    $app = dbApp(null, PILOT);
    liveClinic($app);
    same('/login', (new Browser(PILOT))->get('/app')->headers['Location']);
});

test('F29-4', 'New files on an older database: the demo adds its tables and sample data by itself, once', function (): void {
    $app = demoApp();
    $tables = ['visit_feedback', 'connections', 'agent_calls', 'patient_messages', 'claims', 'payments', 'invoices', 'exercises', 'outcome_scores', 'clinical_notes', 'locations'];
    $app->db()->run("DELETE FROM schema_migrations WHERE version = '0003'");
    foreach ($tables as $table) {
        $app->db()->run("DROP TABLE {$table}");
    }
    same(500, enter('owner')->get('/app/billing')->status, 'this is what the owner saw');
    same(true, $app->demo()->keepReady());
    same(false, $app->demo()->keepReady());
    foreach (['/app/billing', '/app/locations', '/app/calls', '/app/inbox', '/app/insights'] as $path) {
        same(200, (new Browser())->get($path)->status, $path);
    }
    $app->db()->run("DELETE FROM schema_migrations WHERE version = '0003'");
    same(false, $app->demo()->keepReady(), 'tables that exist already are kept');
    same(12, (int) $app->db()->value('SELECT COUNT(*) FROM patients'));
});

test('F29-5', 'Without cron the sample clinic still starts again each night; a pilot is never touched', function (): void {
    $clock = new FakeClock();
    $app = demoApp($clock);
    $before = $app->demo()->clinic()['id'];
    $clock->advance('+10 hours');
    same(false, $app->demo()->keepReady());
    $clock->advance('+8 hours');
    same(true, $app->demo()->keepReady());
    ok($app->demo()->clinic()['id'] !== $before, 'made again');
    $pilot = dbApp(null, PILOT);
    $clinic = liveClinic($pilot);
    same(false, $pilot->demo()->keepReady());
    ok($pilot->clinics()->find($clinic['id']) !== null, 'untouched');
});

test('F32', 'The Simulate buttons make consistent fictional calls, messages and busy days', function (): void {
    $app = demoApp();
    $clinic = $app->demo()->clinic();
    $desk = enter('reception');
    foreach (['calls' => 'call', 'inbox' => 'message', 'billing' => 'day'] as $page => $kind) {
        contains('value="' . $kind . '"', $desk->get('/app/' . $page)->body);
        $location = $desk->post('/app/simulate', ['kind' => $kind, 'from' => $page])->headers['Location'];
        same(200, $desk->get($location)->status, $location);
    }
    for ($i = 0; $i < 25; $i++) {
        $call = $app->care()->call($clinic['id'], $app->simulator()->call($clinic));
        ok($call['outcome'] !== 'open', 'every call reaches an end');
        $app->simulator()->message($clinic);
    }
    $visits = (int) $app->db()->value('SELECT COUNT(*) FROM appointments');
    $paid = $app->insights()->data($clinic)['paid'];
    $made = $app->simulator()->day($clinic);
    same(['visits' => 6, 'paid' => 3, 'open' => 1], $made);
    same($visits + 6, (int) $app->db()->value('SELECT COUNT(*) FROM appointments'));
    ok($app->insights()->data($clinic)['paid'] > $paid, 'the figures move');
    $days = 0;
    while ($app->simulator()->day($clinic) !== null) {
        $days++;
    }
    ok($days >= 25 && $days <= 30, "stops when the month is full ({$days})");
    same(0, (int) $app->db()->value("SELECT COUNT(*) FROM appointments a JOIN appointments b ON a.practitioner_id = b.practitioner_id AND a.id < b.id AND a.starts_at < b.blocks_until AND b.starts_at < a.blocks_until WHERE a.status <> 'cancelled' AND b.status <> 'cancelled'"), 'no double booking');
    foreach ($app->invoices()->all($clinic['id']) as $one) {
        same($one['subtotal_cents'] + $one['tax_cents'], $one['total_cents']);
    }
    contains('Rooms in use', $desk->get('/app/locations')->body);
    contains('made up for the demo', $desk->get('/app/locations')->body);
    $sam = enter('practitioner');
    $sam->get('/app');
    same(404, $sam->post('/app/simulate', ['kind' => 'day'])->status);
});
