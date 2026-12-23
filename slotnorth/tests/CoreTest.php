<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\Config;
use SlotNorth\Core\ConfigException;
use SlotNorth\Core\Ids;
use SlotNorth\Core\LocalePath;
use SlotNorth\Core\Migrator;
use SlotNorth\Core\Request;
use SlotNorth\Security\Crypto;
use SlotNorth\Security\Password;
use SlotNorth\Services\PlatformAdmins;

test('P0-CONF', 'Startup stops when a setting is missing, and the message never shows a value', function (): void {
    Config::fromArray(config());
    foreach (['app.key', 'app.url', 'db.host', 'mail.from', 'ops.allowed_ips'] as $key) {
        [$group, $name] = explode('.', $key);
        $values = config();
        unset($values[$group][$name]);
        try {
            Config::fromArray($values);
            throw new Failure('Accepted a missing ' . $key);
        } catch (ConfigException $error) {
            contains($key, $error->getMessage());
        }
    }
    throws(ConfigException::class, fn () => Config::fromArray(config(['app' => ['key' => base64_encode('short')]])));
    throws(ConfigException::class, fn () => Config::fromArray(config(['app' => ['link_key' => base64_encode(str_repeat('a', 32))]])));
    throws(ConfigException::class, fn () => Config::fromArray(config(['app' => ['url' => 'https://slotnorth.example/']])));
    throws(ConfigException::class, fn () => Config::fromArray(config(['app' => ['url' => 'http://slotnorth.example']])));
    throws(ConfigException::class, fn () => Config::fromArray(config(['app' => ['env' => 'test']])));
    try {
        Config::fromArray(config(['app' => ['env' => 'pilot', 'key' => 'SECRETVALUE']]));
        throw new Failure('Pilot started without Stripe and Twilio settings');
    } catch (ConfigException $error) {
        contains('stripe.secret_key', $error->getMessage());
        contains('twilio.auth_token', $error->getMessage());
        lacks('SECRETVALUE', $error->getMessage());
    }
});

test('P0-CONF', 'Startup names a missing PHP extension or an old PHP version', function (): void {
    Config::requireServer('8.4.0', Config::EXTENSIONS);
    try {
        Config::requireServer('8.4.0', array_diff(Config::EXTENSIONS, ['sodium', 'intl']));
        throw new Failure('Started without sodium');
    } catch (ConfigException $error) {
        contains('missing: sodium, intl', $error->getMessage());
    }
    throws(ConfigException::class, fn () => Config::requireServer('8.2.30', Config::EXTENSIONS));
});

test('P0-CRYPT', 'Encryption: new nonce each time, altered values refused, old key versions still open', function (): void {
    $old = new Crypto([1 => str_repeat('a', 32)]);
    $new = new Crypto([1 => str_repeat('a', 32), 2 => str_repeat('b', 32)]);
    $secret = 'Émile 我的脖子 ਮੇਰੇ';
    $stored = $old->encrypt($secret);
    ok($stored !== $old->encrypt($secret), 'two encryptions differ');
    same(1, ord($stored[0]));
    same($secret, $old->decrypt($stored));
    same($secret, $new->decrypt($stored));
    same(2, ord($new->encrypt($secret)[0]));
    same(null, $old->decrypt($new->encrypt($secret)));
    foreach ([0, 5, strlen($stored) - 1] as $position) {
        $altered = $stored;
        $altered[$position] = chr(ord($altered[$position]) ^ 1);
        same(null, $old->decrypt($altered));
    }
    same(null, $old->decrypt(''));
});

test('P0-LINK', 'Signed links: any altered part, wrong purpose, new version or late use is refused', function (): void {
    $clock = new FakeClock();
    $links = app([], $clock)->links();
    $id = Ids::publicId();
    $expires = $clock->timestamp() + 3600;
    parse_str(explode('?', $links->make('manage', $id, 1, $expires))[1], $query);
    ok($links->verify('manage', $id, 1, $query['e'], $query['s']), 'genuine link');
    ok(!$links->verify('form', $id, 1, $query['e'], $query['s']), 'other purpose');
    ok(!$links->verify('manage', $id, 2, $query['e'], $query['s']), 'raised link version');
    ok(!$links->verify('manage', $id, 1, (string) ($expires + 1), $query['s']), 'later expiry');
    ok(!$links->verify('manage', Ids::publicId(), 1, $query['e'], $query['s']), 'other ID');
    for ($i = 0; $i < strlen($query['s']); $i++) {
        $altered = $query['s'];
        $altered[$i] = $altered[$i] === 'A' ? 'B' : 'A';
        ok(!$links->verify('manage', $id, 1, $query['e'], $altered), 'altered signature');
    }
    $clock->advance('+1 hour');
    ok(!$links->verify('manage', $id, 1, $query['e'], $query['s']), 'expired');
});

test('P0-IDS', 'Public IDs fit CHAR(26) and do not repeat; addresses lose their last part', function (): void {
    $ids = [];
    for ($i = 0; $i < 5000; $i++) {
        $ids[] = Ids::publicId();
    }
    same(5000, count(array_unique($ids)));
    same(1, preg_match('/^[0-9a-z]{26}$/', $ids[0]));
    same('203.0.113.0', Request::truncateIp('203.0.113.77'));
    same('2001:db8:85a3::', Request::truncateIp('2001:db8:85a3:8d3:1319:8a2e:370:7348'));
    same('203.0.113.0', Request::truncateIp('::ffff:203.0.113.77'));
    same('', Request::truncateIp('nonsense'));
});

test('P0-PASS', 'Passwords use Argon2id where the server has it, otherwise bcrypt', function (): void {
    $hash = Password::hash('correct horse battery');
    contains(defined('PASSWORD_ARGON2ID') ? '$argon2id$' : '$2y$', $hash);
    ok(Password::verify('correct horse battery', $hash), 'right password');
    ok(!Password::verify('wrong', $hash), 'wrong password');
    ok(Password::needsRehash('$2y$04$' . str_repeat('a', 53)), 'old hash is renewed');
});

test('P0-SESS', 'Sessions end after 30 minutes idle or 12 hours, and get a new ID at sign-in', function (): void {
    $browser = new Browser();
    $browser->get('/test/form');
    $first = $browser->store->data['csrf'];
    $browser->clock->advance('+30 minutes');
    $browser->get('/test/form');
    same($first, $browser->store->data['csrf'], '30 minutes');
    $browser->clock->advance('+31 minutes');
    $browser->get('/test/form');
    ok($first !== $browser->store->data['csrf'], 'idle session replaced');
    same(1, $browser->store->regenerated);
    $second = $browser->store->data['csrf'];
    for ($minutes = 0; $minutes <= 725; $minutes += 25) {
        $browser->clock->advance('+25 minutes');
        $browser->get('/test/form');
    }
    ok($second !== $browser->store->data['csrf'], '12-hour session replaced');

    $session = $browser->app->session();
    $session->start();
    $before = $browser->store->regenerated;
    $token = $session->csrfToken();
    $session->signIn(5, 7, 1);
    same($before + 1, $browser->store->regenerated);
    ok($token !== $session->csrfToken(), 'new form token');
    same(5, $session->get('user_id'));
});

test('P0-RATE', 'Rate limiter counts, blocks, starts again, and stores no address', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    for ($i = 1; $i <= 5; $i++) {
        ok($app->limiter()->hit('contact', '203.0.113.77', 5, 3600), 'hit ' . $i);
    }
    ok(!$app->limiter()->hit('contact', '203.0.113.77', 5, 3600), 'sixth refused');
    ok($app->limiter()->isBlocked('contact', '203.0.113.77', 5), 'blocked');
    ok($app->limiter()->hit('contact', '203.0.113.78', 5, 3600), 'another address');
    ok($app->limiter()->hit('login', '203.0.113.77', 5, 3600), 'another action');
    lacks('203.0.113', json_encode($app->db()->all('SELECT * FROM rate_limits')));
    $clock->advance('+1 hour');
    ok(!$app->limiter()->isBlocked('contact', '203.0.113.77', 5), 'window over');
    ok($app->limiter()->hit('contact', '203.0.113.77', 5, 3600), 'counts from one again');
    $app->limiter()->clear('contact', '203.0.113.77');
    ok(!$app->limiter()->isBlocked('contact', '203.0.113.77', 1), 'cleared');
});

test('P0-SCHEMA', 'migrate makes 45 tables and 66 relationships (34 and 52 in schema.sql), runs twice safely, and keeps clinics apart', function (): void {
    $app = dbApp();
    $db = $app->db();
    same(45, count($db->all('SHOW TABLES')));
    same(66, (int) $db->value('SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = :name', ['name' => $db->databaseName()]));
    same([], (new Migrator($db, $app->clock(), ROOT . '/database'))->run());
    same(["INSERT INTO t VALUES ('a;b', 'it''s')", 'SELECT 5 - 3'], Migrator::split("-- note; here\nINSERT INTO t VALUES ('a;b', 'it''s');\nSELECT 5 - 3;\n"));

    $one = makeClinic($db, 'one');
    $two = makeClinic($db, 'two');
    $practitioner = $db->insert('practitioners', ['clinic_id' => $one, 'display_name' => 'A', 'title_en' => 'B', 'created_at' => '2027-01-01 00:00:00']);
    throws(\PDOException::class, fn () => $db->insert('availability_rules', [
        'clinic_id' => $two, 'practitioner_id' => $practitioner, 'weekday' => 1, 'start_local' => '09:00', 'end_local' => '17:00',
    ]));
});

test('P0-ADMIN', 'admin:create queues one encrypted link, replaces it when run again, and refuses clinic accounts', function (): void {
    $app = dbApp();
    $db = $app->db();
    $admins = new PlatformAdmins($app);
    same(true, $admins->create(' Ops@Example.com '));
    same(false, $admins->create('ops@example.com'));
    same(1, (int) $db->value('SELECT COUNT(*) FROM users WHERE is_platform_admin = 1'));
    same(1, (int) $db->value("SELECT COUNT(*) FROM auth_tokens WHERE used_at IS NULL AND purpose = 'reset_password'"));
    $queued = $db->all("SELECT * FROM notifications WHERE status = 'queued'");
    same(1, count($queued));
    lacks('/reset/', $queued[0]['params_enc']);
    $params = json_decode((string) $app->crypto()->decrypt($queued[0]['params_enc']), true);
    $token = basename($params['link']);
    same(Ids::tokenHash($token), $db->value('SELECT token_hash FROM auth_tokens WHERE used_at IS NULL'));
    same('2027-03-09 16:00:00', $db->value('SELECT expires_at FROM auth_tokens WHERE used_at IS NULL'));
    makeMember($db, makeClinic($db, 'one'), 'owner');
    throws(\InvalidArgumentException::class, fn () => $admins->create((string) $db->value('SELECT email FROM users WHERE is_platform_admin = 0')));
    throws(\InvalidArgumentException::class, fn () => $admins->create('not an email'));
    same(true, $app->audit()->verify()['ok']);
});

test('P0-RETURN', 'The language switch cannot send anyone to another site', function (): void {
    foreach (['//evil.example', 'https://evil.example', '/\\evil.example', "/a\r\nX: y", 'javascript:alert(1)', '', '/a//b', '/%0'] as $target) {
        $safe = LocalePath::safeReturn($target);
        ok($safe === '/' || $safe === '/%0', $target);
    }
    same('/c/maple?x=1', LocalePath::safeReturn('/c/maple?x=1'));
});

test('P0-LOG', 'A crash shows page E1 with a reference, and neither page nor log holds details', function (): void {
    $browser = new Browser();
    $browser->headers['accept-language'] = 'fr';
    $response = $browser->get('/test/crash');
    same(500, $response->status);
    contains('Une erreur est survenue', $response->body);
    same(1, preg_match('/Référence : ([0-9A-Z]{8})/u', $response->body, $found));
    lacks('Avery', $response->body);
    lacks('.php', $response->body);
    $log = (string) file_get_contents(storage() . '/logs/app-2027-03-09.log');
    contains($found[1], $log);
    contains('/test/crash', $log);
    lacks('Avery', $log);
    lacks('avery@example.com', $log);
});
