<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Core\Config;
use SlotNorth\Core\Markdown;
use SlotNorth\Core\Request;
use SlotNorth\Integrations\Payments\PaymentGateway;
use SlotNorth\Integrations\Payments\StripeGateway;
use SlotNorth\Jobs\BillingCheck;
use SlotNorth\Jobs\JobRunner;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/** Answers like Stripe without any network, and remembers what was asked. */
final class FakeStripe implements ClientInterface
{
    /** @var list<array{0: string, 1: string, 2: array<string, mixed>}> */
    public static array $calls = [];
    /** @var array<string, array<string, mixed>> */
    public static array $subscriptions = [];
    public static bool $down = false;

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url($absUrl, PHP_URL_PATH);
        self::$calls[] = [strtoupper($method), $path, $params];
        $answer = match (true) {
            $path === '/v1/tax_rates' && strtolower($method) === 'get' => ['object' => 'list', 'data' => [], 'has_more' => false, 'url' => '/v1/tax_rates'],
            $path === '/v1/tax_rates' => ['object' => 'tax_rate', 'id' => 'txr_1'],
            $path === '/v1/checkout/sessions' => ['object' => 'checkout.session', 'id' => 'cs_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_1'],
            $path === '/v1/billing_portal/sessions' => ['object' => 'billing_portal.session', 'id' => 'bps_1', 'url' => 'https://billing.stripe.com/p/session/1'],
            isset(self::$subscriptions[basename($path)]) => ['object' => 'subscription'] + self::$subscriptions[basename($path)],
            default => null,
        };
        if (self::$down) {
            return ['{"error":{"message":"down"}}', 500, []];
        }

        return $answer === null ? [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => 'none']]), 404, []] : [json_encode($answer), 200, []];
    }

    public static function reset(): void
    {
        self::$calls = [];
        self::$subscriptions = [];
        ApiRequestor::setHttpClient(new self());
    }
}

/** @return array<string, mixed> */
function stripeSubscription(int $clinicId, array $changes = []): array
{
    return $changes + ['id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'active', 'cancel_at_period_end' => false, 'metadata' => ['clinic_id' => (string) $clinicId, 'plan' => 'solo'],
        'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'price' => ['id' => 'price_solo'], 'current_period_end' => at('2027-04-09 10:00')]]]];
}

/** Sends a signed webhook. */
function webhook(string $id, string $type, array $object, ?string $secret = null): int
{
    $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $time = time();
    $signature = "t={$time},v1=" . hash_hmac('sha256', "{$time}.{$payload}", $secret ?? 'whsec_test');
    $app = app(PILOT);

    return (new \SlotNorth\Core\Kernel($app))->handle(new Request('POST', '/hooks/stripe', headers: ['stripe-signature' => $signature], raw: $payload))->status;
}

/** A platform admin on an allowed address. */
function adminBrowser(App $app, string $ip = '203.0.113.77'): Browser
{
    $id = $app->users()->createPlatformAdmin('ops' . random_int(1, 99999) . '@example.com', 'x', 'en-CA', $app->clock()->sql());
    $browser = new Browser(array_replace_recursive(PILOT, ['ops' => ['allowed_ips' => ['203.0.113.77']]]), $ip);
    $browser->get('/test/form');
    $browser->store->data = ['user_id' => $id, 'clinic_id' => null, 'session_version' => 1] + $browser->store->data;

    return $browser;
}

test('T-17-1', 'The same webhook twice changes the plan once', function (): void {
    FakeStripe::reset();
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $app->subscriptions()->create($clinic['id'], ['plan' => 'trial', 'status' => 'trialing', 'trial_ends_at' => '2027-04-01 00:00:00', 'updated_at' => $app->clock()->sql()]);
    FakeStripe::$subscriptions['sub_1'] = stripeSubscription($clinic['id']);
    same(200, webhook('evt_1', 'customer.subscription.created', FakeStripe::$subscriptions['sub_1']));
    same(200, webhook('evt_1', 'customer.subscription.created', FakeStripe::$subscriptions['sub_1']));
    $plan = $app->subscriptions()->find($clinic['id']);
    same(['solo', 'active', 'cus_1', '2027-04-09 14:00:00'], [$plan['plan'], $plan['status'], $plan['stripe_customer_id'], $plan['current_period_end']]);
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'plan.changed'"));
    same([['status' => 'done']], $app->db()->all('SELECT status FROM stripe_events'), 'one event');
    // The same message again, after Stripe's state has moved on, is not acted on.
    FakeStripe::$subscriptions['sub_1']['status'] = 'past_due';
    same(200, webhook('evt_1', 'customer.subscription.created', FakeStripe::$subscriptions['sub_1']));
    same('active', $app->subscriptions()->find($clinic['id'])['status']);
    FakeStripe::$subscriptions['sub_1']['status'] = 'active';
    // Stripe does not answer: the message is kept for another try, not lost.
    FakeStripe::$down = true;
    same(500, webhook('evt_2', 'invoice.payment_failed', ['id' => 'in_1', 'subscription' => 'sub_1']));
    FakeStripe::$down = false;
    FakeStripe::$subscriptions['sub_1']['status'] = 'past_due';
    same(200, webhook('evt_2', 'invoice.payment_failed', ['id' => 'in_1', 'subscription' => 'sub_1']));
    same('past_due', $app->subscriptions()->find($clinic['id'])['status']);
    FakeStripe::$subscriptions['sub_1']['status'] = 'active';
    // An older message that arrives late: Stripe is asked for the present state.
    same(200, webhook('evt_0', 'customer.subscription.updated', stripeSubscription($clinic['id'], ['status' => 'past_due'])));
    same('active', $app->subscriptions()->find($clinic['id'])['status']);
});

test('T-17-2', 'Solo in Ontario: $29.00 plus $3.77 HST, $32.77 in all', function (): void {
    FakeStripe::reset();
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    $response = $owner->get('/app/plan');
    foreach (['$29.00', '$3.77', '$32.77', 'HST 13%'] as $part) {
        contains($part, $response->body);
    }
    contains("form-action 'self' https://checkout.stripe.com", $response->headers['Content-Security-Policy']);
    // Prices are not in plans.php until you add your own, so the button says so.
    $owner->post('/app/plan/checkout', ['plan' => 'solo']);
    contains('This plan is not on sale yet.', $owner->get('/app/plan')->body);

    $gateway = new StripeGateway(Config::fromArray(config(PILOT)));
    $order = ['plan' => 'solo', 'price_id' => 'price_solo', 'clinic_id' => 7, 'email' => 'o@example.com', 'customer_id' => null, 'tax_label' => 'HST', 'tax_rate' => 13.0, 'province' => 'ON', 'locale' => 'fr-CA'];
    same('https://checkout.stripe.com/c/pay/cs_1', $gateway->checkout($order, 'https://x/ok', 'https://x/no'));
    $rate = FakeStripe::$calls[1][2];
    same(['HST', 13.0, 'ON'], [$rate['display_name'], (float) $rate['percentage'], $rate['jurisdiction']]);
    $sent = FakeStripe::$calls[2][2];
    same(['subscription', 'price_solo', ['txr_1'], 'fr-CA', '7'], [$sent['mode'], $sent['line_items'][0]['price'], $sent['line_items'][0]['tax_rates'], $sent['locale'], $sent['subscription_data']['metadata']['clinic_id']]);
});

test('TAX-01', 'Ontario totals on both plans: $32.77 and $44.07', function (): void {
    $billing = app()->billing();
    same([377, 3277], [$billing->quote(['province' => 'ON'], 'solo')['tax'], $billing->quote(['province' => 'ON'], 'solo')['total']]);
    same([507, 4407], [$billing->quote(['province' => 'ON'], 'clinic')['tax'], $billing->quote(['province' => 'ON'], 'clinic')['total']]);
});

test('T-17-3', 'A webhook with a bad signature is refused with 400', function (): void {
    FakeStripe::reset();
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    same(400, webhook('evt_1', 'customer.subscription.created', stripeSubscription($clinic['id']), 'whsec_wrong'));
    same(0, (int) $app->db()->value('SELECT COUNT(*) FROM stripe_events'));
    same(400, app(PILOT)->payments()->event('{}', '') === null ? 400 : 200);
});

test('T-17', 'Failed renewal: 14 days of grace, then read-only; paying opens the clinic again', function (): void {
    FakeStripe::reset();
    $clock = new FakeClock();
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    $app->audit()->write('staff', 'clinic.published', $clinic['id'], $clinic['owner'], 'clinic', $clinic['id']);
    $app->subscriptions()->create($clinic['id'], ['plan' => 'solo', 'status' => 'active', 'stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_1', 'updated_at' => $clock->sql()]);
    FakeStripe::$subscriptions['sub_1'] = stripeSubscription($clinic['id'], ['status' => 'past_due']);
    $app->billing()->handle(['id' => 'evt_a', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'subscription' => 'sub_1']]]);
    $app->billing()->handle(['id' => 'evt_b', 'type' => 'invoice.payment_failed', 'data' => ['object' => ['id' => 'in_1', 'parent' => ['subscription_details' => ['subscription' => 'sub_1']]]]]);
    same(1, count(queued($app, 'payment_failed')));
    contains('Update your card by Tuesday, March 23, 2027', $app->messages()->build(queued($app, 'payment_failed')[0])['text']);
    $check = static fn () => (new JobRunner($app))->run(new BillingCheck($app));
    $clock->advance('+13 days');
    $check();
    same('live', $app->clinics()->find($clinic['id'])['status']);
    $clock->advance('+1 day');
    $check();
    same('read_only', $app->clinics()->find($clinic['id'])['status']);
    contains('Online booking is not available right now.', (new Browser())->get('/c/maple')->body);
    FakeStripe::$subscriptions['sub_1'] = stripeSubscription($clinic['id']);
    $app->billing()->handle(['id' => 'evt_c', 'type' => 'invoice.paid', 'data' => ['object' => ['id' => 'in_1', 'subscription' => 'sub_1']]]);
    same('live', $app->clinics()->find($clinic['id'])['status']);
    same(null, $app->subscriptions()->find($clinic['id'])['past_due_at']);
    // Cancelling: told once, open until the end of the month, then read-only.
    FakeStripe::$subscriptions['sub_1'] = stripeSubscription($clinic['id'], ['cancel_at_period_end' => true]);
    $app->billing()->handle(['id' => 'evt_d', 'type' => 'customer.subscription.updated', 'data' => ['object' => FakeStripe::$subscriptions['sub_1']]]);
    contains('Access continues until Friday, April 9, 2027', $app->messages()->build(queued($app, 'plan_cancelled')[0])['text']);
    same('live', $app->clinics()->find($clinic['id'])['status']);
    FakeStripe::$subscriptions['sub_1'] = stripeSubscription($clinic['id'], ['cancel_at_period_end' => true, 'status' => 'canceled']);
    $app->billing()->handle(['id' => 'evt_e', 'type' => 'customer.subscription.deleted', 'data' => ['object' => FakeStripe::$subscriptions['sub_1']]]);
    same('read_only', $app->clinics()->find($clinic['id'])['status']);
    same(1, count(queued($app, 'plan_cancelled')));
});

test('T-17', 'Trial emails 7 days and 1 day before, then read-only; Solo is blocked with 3 practitioners', function (): void {
    FakeStripe::reset();
    $clock = new FakeClock('2027-03-09 09:00:00');
    $app = dbApp($clock, PILOT);
    $clinic = liveClinic($app);
    $app->subscriptions()->create($clinic['id'], ['plan' => 'trial', 'status' => 'trialing', 'trial_ends_at' => '2027-03-20 12:00:00', 'updated_at' => $clock->sql()]);
    $told = [];
    for ($day = 9; $day <= 21; $day++) {
        $clock->advance(sprintf('2027-03-%02d 09:00:00', $day));
        (new JobRunner($app))->run(new BillingCheck($app));
        $told[$day] = count(queued($app, 'trial_ending'));
    }
    same([0, 1, 1, 2], [$told[13], $told[14], $told[18], $told[20]]);
    contains('So far: 0 times refilled, 0 forms completed.', $app->messages()->build(queued($app, 'trial_ending')[0])['text']);
    same('read_only', $app->clinics()->find($clinic['id'])['status']);
    foreach (['B', 'C'] as $name) {
        $app->practitioners()->create($clinic['id'], ['display_name' => $name, 'title_en' => 'RMT', 'created_at' => $clock->sql()]);
    }
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT, $clock);
    contains('Your trial has ended.', $owner->get('/app/plan')->body);
    $owner->post('/app/plan/checkout', ['plan' => 'solo']);
    contains('You have 3 active practitioners and this plan allows 1.', $owner->get('/app/plan')->body);
    $owner->post('/app/plan/checkout', ['plan' => 'clinic']);
    contains('This plan is not on sale yet.', $owner->get('/app/plan')->body);
    same('trial', $app->subscriptions()->find($clinic['id'])['plan'], 'the page itself changes nothing');
});

test('T-18-1', 'Our reply sends a link and no message text; a closed request opens again', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    contains('Please do not include patient names.', $owner->get('/app/support')->body);
    $response = $owner->post('/app/support', ['subject' => 'Calendar', 'category' => 'problem', 'message' => 'The import fails']);
    $id = (int) basename($response->headers['Location']);
    contains("Sent. Reference {$id}.", $owner->get('/app/support/' . $id)->body);
    contains("Reference {$id}.", $app->messages()->build(queued($app, 'ticket_received')[0])['text']);
    $admin = adminBrowser($app);
    contains('The import fails', $admin->get('/ops/support/' . $id)->body);
    $admin->post('/ops/support/' . $id, ['message' => 'Secret answer text']);
    $message = $app->messages()->build(queued($app, 'ticket_reply')[0]);
    contains('/app/support/' . $id, $message['text']);
    lacks('Secret answer', $message['text'] . $message['html']);
    contains('Secret answer text', $owner->get('/app/support/' . $id)->body);
    $admin->post('/ops/support/' . $id, ['action' => 'close']);
    same('closed', $app->tickets()->find($id)['status']);
    $owner->post('/app/support/' . $id, ['message' => 'It still fails']);
    same('open', $app->tickets()->find($id)['status']);
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'), PILOT);
    same(404, $desk->get('/app/support/' . $id)->status, 'others see only their own');
});

test('T-18-2', 'The sixth contact message in an hour is refused politely; visitors read replies by link', function (): void {
    $app = dbApp(null, PILOT);
    $browser = new Browser(PILOT);
    $browser->get('/fr/contact');
    $form = ['email' => 'visitor@example.com', 'subject' => 'Bonjour', 'category' => 'privacy', 'message' => 'Une question'];
    for ($i = 0; $i < 5; $i++) {
        same(200, $browser->post('/fr/contact', $form)->status);
    }
    $page = $browser->post('/fr/contact', $form);
    same(429, $page->status);
    contains('Vous avez envoyé plusieurs messages', $page->body);
    $app->tickets()->create(null, null, 'x@example.com', 'Older', 'question', 'x', '2027-01-01 00:00:00');
    $admin = adminBrowser($app);
    $queue = $admin->get('/ops/support')->body;
    ok(strpos($queue, 'Bonjour') < strpos($queue, 'Older'), 'privacy comes first');
    $id = (int) $app->db()->value('SELECT MIN(id) FROM support_tickets');
    $admin->post('/ops/support/' . $id, ['message' => 'Voici']);
    $message = $app->messages()->build(queued($app, 'ticket_reply')[0]);
    contains('Nous avons répondu', $message['text']);
    preg_match('~https://slotnorth\.example(/contact/\S+)~', $message['text'], $found);
    contains('Voici', (new Browser(PILOT))->get($found[1])->body);
    same(404, (new Browser(PILOT))->get(str_replace("/contact/{$id}", '/contact/' . ($id + 1), $found[1]))->status);
});

test('T-20-1', 'No admin page holds a test patient\'s name, contact details or answers', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    book($app, $clinic, '2027-03-17 09:00', ['first_name' => 'Zebulonia', 'last_name' => 'Quixwright', 'email' => 'zq@example.com', 'phone' => '6135550177']);
    $admin = adminBrowser($app);
    $pages = ['/ops/clinics', '/ops/clinics?q=maple', '/ops/clinics/' . $clinic['id'], '/ops/support', '/ops/content', '/ops/content?page=privacy', '/ops/system'];
    foreach ($pages as $path) {
        $response = $admin->get($path);
        same(200, $response->status, $path);
        foreach (['Zebulonia', 'Quixwright', 'zq@example.com', '555-0177', '5550177'] as $value) {
            lacks($value, $response->body);
        }
    }
    foreach (['/app', '/app/patients', '/app/patients/1'] as $path) {
        same('/login', $admin->get($path)->headers['Location'] ?? null, 'an admin has no clinic');
    }
});

test('PERM-03', 'Every admin address was covered by the search for patient names', function (): void {
    $known = ['/ops/clinics', '/ops/clinics/{id}', '/ops/support', '/ops/support/{id}', '/ops/content', '/ops/system'];
    foreach (routes() as $route) {
        ok(!str_starts_with($route->pattern, '/ops') || ($route->ops && in_array($route->pattern, $known, true)), $route->pattern);
    }
    $source = (string) file_get_contents(ROOT . '/src/Controllers/Ops/OpsController.php');
    foreach (['first_name', 'last_name', 'patients()', 'answers', 'appointments()'] as $word) {
        lacks($word, $source);
    }
});

test('T-20-2', 'Admin pages give 404 from another address, to clinic owners, and in demo mode', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $paths = ['/ops/clinics', '/ops/support', '/ops/content', '/ops/system', '/ops/clinics/' . $clinic['id']];
    $outside = adminBrowser($app, '198.51.100.9');
    $owner = signedIn($clinic['id'], $clinic['owner'], array_replace_recursive(PILOT, ['ops' => ['allowed_ips' => ['203.0.113.77']]]));
    $demo = new Browser(['ops' => ['allowed_ips' => ['203.0.113.77']]]);
    foreach ($paths as $path) {
        same(404, $outside->get($path)->status);
        same(404, $owner->get($path)->status);
        same(404, $demo->get($path)->status);
    }
});

test('T-20', 'Suspending pauses booking, tells the owner why, and leaves staff work and export open', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $admin = adminBrowser($app);
    same(422, $admin->post('/ops/clinics/' . $clinic['id'], ['reason' => ''])->status);
    $admin->post('/ops/clinics/' . $clinic['id'], ['reason' => 'Unpaid invoice.']);
    contains('Clinic suspended', $admin->get('/ops/clinics/' . $clinic['id'])->body);
    contains('Reason: Unpaid invoice. You can still sign in and export.', $app->messages()->build(queued($app, 'clinic_suspended')[0])['text']);
    same(404, (new Browser(PILOT))->get("/c/maple/times?service={$clinic['service']}")->status);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    same(303, $owner->post('/app/services/new', ['name_en' => 'New', 'duration_min' => '30', 'buffer_min' => '0', 'tax_note' => 'no_tax'])->status, 'staff can work');
    same(200, $owner->get('/app/privacy')->status);
    $app->exports()->request($clinic['id'], null, $clinic['owner'], $app->clock()->sql());
    same(true, $app->exporter()->buildNext());
    $admin->post('/ops/clinics/' . $clinic['id'], ['action' => 'restore']);
    same('live', $app->clinics()->find($clinic['id'])['status']);
});

test('T-21-1', 'A page with English only cannot be published', function (): void {
    $app = dbApp(null, PILOT);
    $admin = adminBrowser($app);
    $admin->get('/ops/content');
    $admin->post('/ops/content', ['slug' => 'help-new', 'version' => '1.0', 'title_en' => 'New', 'body_en' => 'Text']);
    $admin->post('/ops/content', ['action' => 'publish', 'slug' => 'help-new', 'version' => '1.0']);
    contains('French version is missing.', $admin->get('/ops/content?page=help-new')->body);
    lacks('help-new', (new Browser(PILOT))->get('/help')->body);
    $admin->post('/ops/content', ['slug' => 'help-new', 'version' => '1.0', 'title_en' => 'New', 'body_en' => 'Text', 'title_fr' => 'Nouveau', 'body_fr' => 'Texte']);
    $admin->post('/ops/content', ['action' => 'publish', 'slug' => 'help-new', 'version' => '1.0']);
    contains('Nouveau', (new Browser(PILOT))->get('/fr/help')->body);
});

test('T-21-2', 'Script tags and other HTML in a page do not run', function (): void {
    foreach (SCRIPTS as $text) {
        $html = (string) Markdown::html("## Title {$text}\n\nText {$text}\n\n- item {$text}");
        $page = new \DOMDocument();
        $page->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR);
        foreach ($page->getElementsByTagName('*') as $element) {
            ok(in_array($element->nodeName, ['html', 'body', 'h2', 'p', 'ul', 'li', 'em', 'strong', 'code', 'a'], true), $element->nodeName);
            foreach ($element->attributes as $attribute) {
                ok(in_array($attribute->nodeName, ['id', 'href', 'rel'], true), $attribute->nodeName);
            }
        }
    }
    $html = (string) Markdown::html('[a](javascript:alert(1)) [b](https://example.com/?a=1&b="x) [c](//evil.example) **bold** *it*');
    lacks('href="javascript', $html);
    lacks('href="//', $html);
    contains('<a href="https://example.com/?a=1&amp;b=&quot;x" rel="noopener">b</a>', $html);
    contains('<strong>bold</strong> <em>it</em>', $html);
    $app = dbApp(null, PILOT);
    $admin = adminBrowser($app);
    $admin->get('/ops/content');
    foreach (['en', 'fr'] as $locale) {
        $form["title_{$locale}"] = '<script>alert(1)</script>';
        $form["body_{$locale}"] = '<script>alert(1)</script> <b onclick="x()">Hello</b>';
    }
    $admin->post('/ops/content', ['slug' => 'security', 'version' => '9'] + $form);
    $admin->post('/ops/content', ['action' => 'publish', 'slug' => 'security', 'version' => '9']);
    $page = (new Browser(PILOT))->get('/legal/security')->body;
    contains('Hello', $page);
    lacks('<script>', $page);
    lacks('onclick', $page);
});

test('T-21', 'A new agreement emails owners, asks them to accept, and earlier versions stay readable', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = liveClinic($app);
    $owner = signedIn($clinic['id'], $clinic['owner'], PILOT);
    same(200, $owner->get('/app')->status);
    $admin = adminBrowser($app);
    $admin->get('/ops/content');
    $app->clock()->advance('+1 day');
    $admin->clock->advance('+20 minutes');
    $admin->post('/ops/content', ['slug' => 'agreement', 'version' => '2027-04', 'title_en' => 'Agreement', 'body_en' => 'New words', 'title_fr' => 'Entente', 'body_fr' => 'Nouveaux mots']);
    $admin->post('/ops/content', ['action' => 'publish', 'slug' => 'agreement', 'version' => '2027-04']);
    same(1, count(queued($app, 'terms_updated')));
    same('/app/agreement', $owner->get('/app')->headers['Location']);
    contains('New words', $owner->get('/app/agreement')->body);
    $owner->post('/app/agreement');
    same(200, $owner->get('/app')->status);
    same('2027-04', $app->clinics()->find($clinic['id'])['agreement_version']);
    contains('custodian', (new Browser(PILOT))->get('/legal/agreement?version=draft-1')->body);
    $admin->post('/ops/content', ['slug' => 'agreement', 'version' => '2027-04', 'title_en' => 'Changed', 'body_en' => 'x', 'title_fr' => 'x', 'body_fr' => 'x']);
    contains('This version is already published.', $admin->get('/ops/content')->body);
});

test('P8-HEALTH', '/health says ok only while the database answers and messages were sent in the last 15 minutes', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $browser = new Browser();
    $browser->clock = $clock;
    same(503, $browser->get('/health')->status);
    $app->cronRuns()->start('messages:send', $clock->sql());
    same([200, 'ok'], [$browser->get('/health')->status, $browser->get('/health')->body]);
    $clock->advance('+16 minutes');
    same([503, ''], [$browser->get('/health')->status, $browser->get('/health')->body]);
    $broken = new Browser(['db' => ['password' => 'wrong']]);
    same([503, ''], [$broken->get('/health')->status, $broken->get('/health')->body]);
});

test('T-23', 'Public pages open in both languages with titles, language links and safe structured data', function (): void {
    dbApp(null, PILOT);
    $browser = new Browser(PILOT);
    foreach (['/', '/pricing', '/help', '/contact', '/legal/privacy', '/legal/terms', '/legal/security', '/legal/accessibility', '/legal/agreement'] as $path) {
        foreach (['' => 'en-CA', '/fr' => 'fr-CA'] as $prefix => $locale) {
            $response = $browser->get($prefix . ($path === '/' && $prefix !== '' ? '' : $path));
            same(200, $response->status, $prefix . $path);
            contains('<html lang="' . $locale . '">', $response->body);
            contains('hreflang="fr-CA"', $response->body);
            ok(!isset($response->headers['X-Robots-Tag']), $path);
        }
    }
    preg_match('~<script type="application/ld\+json">(.*?)</script>~', $browser->get('/pricing')->body, $found);
    same('29.00', json_decode($found[1], true)['offers'][0]['price']);
    contains('Start your free 30-day trial', $browser->get('/')->body);
    same(404, $browser->get('/legal/other')->status);
});
