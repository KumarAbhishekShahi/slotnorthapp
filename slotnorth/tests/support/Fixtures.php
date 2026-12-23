<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Core\Config;
use SlotNorth\Core\Db;
use SlotNorth\Core\Kernel;
use SlotNorth\Core\Migrator;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Core\Route;
use SlotNorth\Security\SessionStore;

final class FakeClock extends Clock
{
    private DateTimeImmutable $time;

    public function __construct(string $time = '2027-03-09 15:00:00')
    {
        $this->time = new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->time;
    }

    public function advance(string $by): void
    {
        $this->time = $this->time->modify($by);
    }
}

final class MemorySessionStore implements SessionStore
{
    /** @var array<string, mixed> */
    public array $data = [];
    public int $regenerated = 0;

    public function open(): array
    {
        return $this->data;
    }

    public function close(array $data): void
    {
        $this->data = $data;
    }

    public function regenerate(): void
    {
        $this->regenerated++;
    }
}

/** Pages that exist only in tests, standing in for forms and staff pages of later phases. */
final class FixtureController
{
    public static int $saved = 0;

    public function __construct(private readonly App $app)
    {
    }

    public function form(Request $request, array $params): Response
    {
        return $this->app->page($request, 'pages/test_form');
    }

    public function save(Request $request, array $params): Response
    {
        self::$saved++;

        return Response::html('saved');
    }

    public function text(Request $request, array $params): Response
    {
        return $this->app->page($request, 'pages/test_text', ['text' => $params['text'] ?? 'staff page']);
    }

    public function crash(Request $request, array $params): Response
    {
        throw new \RuntimeException('Secret detail: Avery Testwood avery@example.com');
    }
}

/** A browser that keeps its session and cookies between requests. */
final class Browser
{
    public MemorySessionStore $store;
    public FakeClock $clock;
    /** @var array<string, string> */
    public array $cookies = [];
    /** @var array<string, string> */
    public array $headers = [];
    /** @var array<string, array<string, mixed>> */
    public array $files = [];
    public App $app;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config = [], private readonly string $ip = '203.0.113.77')
    {
        $this->store = new MemorySessionStore();
        $this->clock = new FakeClock();
    }

    /** @param array<string, mixed> $post */
    public function send(string $method, string $target, array $post = []): Response
    {
        $this->app = app($this->config, $this->clock, $this->store);
        $request = (new Request($method, '/', [], $post, $this->cookies, $this->headers, $this->ip))->asGet($target);
        $request = new Request($method, $request->path, $request->query, $post, $this->cookies, $this->headers, $this->ip, files: $this->files);
        $response = (new Kernel($this->app))->handle($request);
        foreach ($response->cookies as $cookie) {
            $this->cookies[$cookie['name']] = $cookie['value'];
        }

        return $response;
    }

    public function get(string $target): Response
    {
        return $this->send('GET', $target);
    }

    /** Posts with the token from the current session. */
    public function post(string $target, array $post = []): Response
    {
        $post = array_map(static fn ($value) => is_int($value) ? (string) $value : $value, $post);

        return $this->send('POST', $target, $post + ['_csrf' => $this->store->data['csrf'] ?? '']);
    }
}

const ROOT = __DIR__ . '/../..';

/** @return list<Route> the real routes plus the test pages */
function routes(): array
{
    $page = FixtureController::class;

    return [
        ...require ROOT . '/config/routes.php',
        new Route('GET', '/test/form', [$page, 'form'], localized: true),
        new Route('POST', '/test/form', [$page, 'save'], localized: true),
        new Route('GET', '/test/private-form', [$page, 'form'], linkPage: true),
        new Route('POST', '/test/only-post', [$page, 'save']),
        new Route('POST', '/hooks/test', [$page, 'save'], csrf: false),
        new Route('GET', '/test/text/{text}', [$page, 'text']),
        new Route('GET', '/test/crash', [$page, 'crash']),
        new Route('GET', '/test/audit', [$page, 'text'], roles: ['owner', 'manager']),
        new Route('GET', '/test/staff', [$page, 'text'], roles: ['owner', 'manager', 'reception', 'practitioner']),
    ];
}

/** @return array<string, mixed> */
function config(array $changes = []): array
{
    return array_replace_recursive([
        'app' => [
            'env' => 'demo',
            'url' => 'https://slotnorth.example',
            'key' => base64_encode(str_repeat('a', 32)),
            'link_key' => base64_encode(str_repeat('b', 32)),
            'hash_key' => base64_encode(str_repeat('c', 32)),
        ],
        'db' => [
            'host' => getenv('TEST_DB_HOST') ?: 'localhost',
            'name' => getenv('TEST_DB_NAME') ?: 'none_test',
            'user' => getenv('TEST_DB_USER') ?: 'none',
            'password' => getenv('TEST_DB_PASSWORD') ?: 'none',
        ],
        'mail' => ['host' => 'mail.example.com', 'port' => 587, 'user' => 'u', 'password' => 'p', 'from' => 'clinic@example.com'],
        'ops' => ['allowed_ips' => []],
    ], $changes);
}

function storage(): string
{
    static $directory = null;
    if ($directory === null) {
        $directory = sys_get_temp_dir() . '/slotnorth-test-' . bin2hex(random_bytes(6));
        foreach (['', '/logs', '/cache', '/sessions', '/logos', '/exports', '/backups'] as $part) {
            mkdir($directory . $part, 0700);
        }
        register_shutdown_function(static function () use ($directory): void {
            $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($directory);
        });
    }

    return $directory;
}

function app(array $config = [], ?Clock $clock = null, ?SessionStore $store = null): App
{
    return new App(
        Config::fromArray(config($config)),
        ROOT,
        $clock ?? new FakeClock(),
        $store ?? new MemorySessionStore(),
        routes(),
        [__DIR__ . '/templates'],
        storage(),
    );
}

/** An app on a freshly made test database. */
function dbApp(?Clock $clock = null, array $config = []): App
{
    static $ready = false;
    $name = getenv('TEST_DB_NAME') ?: '';
    if ($name === '') {
        throw new NotRun('TEST_DB_NAME is not set.');
    }
    if (!str_ends_with($name, '_test')) {
        throw new NotRun('TEST_DB_NAME must end in _test, because the database is wiped.');
    }
    $app = app($config, $clock);
    $db = $app->db();
    if (!$ready) {
        dropAll($db);
        (new Migrator($db, new Clock(), ROOT . '/database'))->run();
        $ready = true;
    }
    $db->run('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->all('SHOW TABLES') as $row) {
        if (reset($row) !== 'schema_migrations') {
            $db->run('DELETE FROM `' . reset($row) . '`');
        }
    }
    $db->run('SET FOREIGN_KEY_CHECKS = 1');
    @unlink($app->storage('cache/audit_head.json'));
    array_map('unlink', glob($app->storage('exports/*.zip')) ?: []);

    return $app;
}

function dropAll(Db $db): void
{
    $db->run('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->all('SHOW TABLES') as $row) {
        $db->run('DROP TABLE `' . reset($row) . '`');
    }
    $db->run('SET FOREIGN_KEY_CHECKS = 1');
}

function makeClinic(Db $db, string $slug, string $locale = 'en-CA'): int
{
    return $db->insert('clinics', [
        'slug' => $slug, 'name' => $slug, 'email' => $slug . '@example.com', 'default_locale' => $locale,
        'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00',
    ]);
}

function makeMember(Db $db, int $clinicId, string $role): int
{
    static $number = 0;
    $number++;
    $userId = $db->insert('users', [
        'email' => $role . $number . '@example.com', 'password_hash' => 'x', 'full_name' => 'Test ' . $role,
        'created_at' => '2027-01-01 00:00:00', 'updated_at' => '2027-01-01 00:00:00',
    ]);
    $db->insert('memberships', ['clinic_id' => $clinicId, 'user_id' => $userId, 'role' => $role, 'created_at' => '2027-01-01 00:00:00']);

    return $userId;
}

/** Settings for tests of what demo mode switches off. */
const PILOT = [
    'app' => ['env' => 'pilot'],
    'twilio' => ['account_sid' => 'AC1', 'api_key' => 'SK1', 'api_secret' => 'secret', 'auth_token' => 'token', 'from_number' => '+16135550100'],
    'stripe' => ['secret_key' => 'sk_test_x', 'webhook_secret' => 'whsec_test'],
];

/** A browser already signed in to a clinic. */
function signedIn(int $clinicId, int $userId, array $config = [], ?FakeClock $clock = null): Browser
{
    $browser = new Browser($config);
    if ($clock !== null) {
        $browser->clock = $clock;
    }
    $browser->get('/test/form');
    $browser->store->data = ['user_id' => $userId, 'clinic_id' => $clinicId, 'session_version' => 1] + $browser->store->data;

    return $browser;
}

/** Messages waiting for a template, newest first, with their values readable. @return list<array<string, mixed>> */
function queued(App $app, string $template, string $status = 'queued'): array
{
    $rows = $app->db()->all('SELECT * FROM notifications WHERE template = :template AND status = :status ORDER BY id DESC', ['template' => $template, 'status' => $status]);
    foreach ($rows as &$row) {
        $row['params'] = $row['params_enc'] === null ? [] : json_decode((string) $app->crypto()->decrypt($row['params_enc']), true);
    }

    return $rows;
}

/**
 * A live clinic with one practitioner who works Monday to Friday, 9 to 5, and one 45-minute service with a 15-minute gap.
 * The test clock says Tuesday, March 9, 2027, 10:00 in Toronto.
 *
 * @param array<string, mixed> $changes to the clinic
 * @return array{id: int, slug: string, prac: int, service: int, owner: int}
 */
function liveClinic(App $app, string $slug = 'maple', array $changes = []): array
{
    $db = $app->db();
    $id = makeClinic($db, $slug);
    $app->clinics()->update($id, $changes + [
        'status' => 'live', 'name' => 'Maple Lane Physio', 'address_line' => '10 Maple Lane', 'city' => 'Ottawa', 'postal_code' => 'K1A 0B1', 'phone' => '+16135550123',
        'cancellation_policy_en' => 'Please give us 24 hours.', 'cancellation_policy_fr' => 'Merci de nous aviser 24 heures à l\'avance.',
        'agreement_version' => $app->content()->version('agreement'),
    ], $app->clock()->sql());
    $prac = $app->practitioners()->create($id, ['display_name' => 'Dana Testowner', 'title_en' => 'Physiotherapist', 'title_fr' => 'Physiothérapeute', 'created_at' => $app->clock()->sql()]);
    $rules = [];
    for ($day = 1; $day <= 5; $day++) {
        $rules[] = ['weekday' => $day, 'start' => '09:00', 'end' => '17:00'];
    }
    $app->hours()->replaceRules($id, $prac, $rules);
    $service = $app->services()->create($id, ['name_en' => 'Knee assessment', 'name_fr' => 'Évaluation du genou', 'duration_min' => 45, 'buffer_min' => 15, 'price_cents' => 9500, 'created_at' => $app->clock()->sql()]);
    $app->services()->setPractitioners($id, $service, [$prac]);
    $owner = makeMember($db, $id, 'owner');

    return ['id' => $id, 'slug' => $slug, 'prac' => $prac, 'service' => $service, 'owner' => $owner];
}

/** A local Toronto time as a timestamp. */
function at(string $local, string $zone = 'America/Toronto'): int
{
    return (new DateTimeImmutable($local, new DateTimeZone($zone)))->getTimestamp();
}

/** The F02 form. @return array<string, string> */
function bookingForm(array $clinic, int $start, array $changes = []): array
{
    return $changes + [
        'service' => (string) $clinic['service'], 'practitioner' => (string) $clinic['prac'], 'start' => (string) $start, 'step' => 'confirm',
        'submission_key' => \SlotNorth\Core\Ids::publicId(),
        'first_name' => 'Avery', 'last_name' => 'Testwood', 'dob_y' => '1984', 'dob_m' => '2', 'dob_d' => '29', 'email' => 'avery@example.com', 'phone' => '(613) 555-0101',
    ];
}

/** Books through the real pages and returns the appointment. @return array<string, mixed> */
function book(App $app, array $clinic, string $local, array $changes = [], ?FakeClock $clock = null): array
{
    $browser = new Browser([], '198.51.100.' . random_int(1, 250));
    $browser->clock = $clock ?? $browser->clock;
    $browser->get('/c/' . $clinic['slug']);
    $response = $browser->post('/c/' . $clinic['slug'] . '/book', bookingForm($clinic, at($local), $changes));
    if ($response->status !== 303) {
        throw new Failure('Booking gave ' . $response->status . ': ' . trim(mb_substr((string) preg_replace('/\s+/', ' ', strip_tags($response->body)), 0, 600)));
    }

    return $app->appointments()->find($clinic['id'], (int) $app->db()->value('SELECT MAX(id) FROM appointments'));
}

/** The address in a message, without the domain. */
function linkIn(App $app, array $note): string
{
    $message = $app->messages()->build($note);
    if (is_string($message) || preg_match('~https://slotnorth\.example(/(?:m|f|o|w|c|fr)/\S+)~', $message['text'], $found) !== 1) {
        throw new Failure('No link: ' . json_encode($message));
    }

    return $found[1];
}

/** Uploads need a real file. */
function upload(Browser $browser, string $target, array $post, string $field, string $contents): Response
{
    $file = storage() . '/cache/upload-' . bin2hex(random_bytes(4));
    file_put_contents($file, $contents);
    $browser->files = [$field => ['name' => 'x', 'type' => 'x', 'tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => strlen($contents)]];
    $response = $browser->post($target, $post);
    $browser->files = [];

    return $response;
}
