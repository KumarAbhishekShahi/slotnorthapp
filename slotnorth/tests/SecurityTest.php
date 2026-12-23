<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\LangCheck;

const INJECTION = ["' OR '1'='1", "'; DROP TABLE users; -- ", '" OR 1=1 #', '1 UNION SELECT password_hash FROM users', "\\' OR 1=1 -- ", '%27%20OR%201=1'];
const SCRIPTS = ['<script>alert(1)</script>', '"><img src=x onerror=alert(1)>', "' onmouseover='alert(1)", '</title><script>alert(1)</script>'];

test('SEC-01', 'SQL injection strings in every field that exists so far are plain text', function (): void {
    $app = dbApp();
    $db = $app->db();
    $clinic = makeClinic($db, 'one');
    makeMember($db, $clinic, 'owner');
    foreach (INJECTION as $text) {
        same(null, $app->users()->findByEmail($text));
        ok($app->limiter()->hit($text, $text, 5, 60), 'rate limiter');
        $id = $db->insert('clinics', ['slug' => bin2hex(random_bytes(8)), 'name' => $text, 'email' => 'x@example.com', 'created_at' => $app->clock()->sql(), 'updated_at' => $app->clock()->sql()]);
        same($text, $db->value('SELECT name FROM clinics WHERE id = :id', ['id' => $id]));

        $browser = new Browser();
        $browser->get('/');
        $browser->cookies['__Host-locale'] = $text;
        $browser->headers = ['accept-language' => $text];
        same(404, $browser->get('/' . rawurlencode($text))->status);
        same(404, $browser->post('/language', ['locale' => $text, 'return' => $text])->status);
        same(303, $browser->post('/language', ['locale' => 'fr-CA', 'return' => $text, 'x' => $text])->status);
        same(403, $browser->send('POST', '/language', ['_csrf' => $text, 'locale' => 'fr-CA'])->status);
    }
    throws(\LogicException::class, fn () => $db->insert('users; DROP TABLE users', ['email' => 'x']));
    throws(\LogicException::class, fn () => $db->insert('users', ['email) VALUES (1) -- ' => 'x']));
    same(1, (int) $db->value('SELECT COUNT(*) FROM users'));
    same(false, $db->pdo()->getAttribute(\PDO::ATTR_EMULATE_PREPARES) === true || $db->pdo()->getAttribute(\PDO::ATTR_EMULATE_PREPARES) === 1);
});

test('SEC-02', 'Script tags in page text, form values and addresses are shown as text', function (): void {
    foreach (SCRIPTS as $text) {
        $browser = new Browser();
        $browser->get('/test/form');
        $browser->post('/language', ['locale' => 'en-CA', 'return' => '/test/form', 'first_name' => $text]);
        $pages = [
            $browser->get('/test/form')->body,
            $browser->get('/test/text/' . rawurlencode(str_replace('/', '', $text)))->body,
            $browser->get('/' . rawurlencode($text) . '?q=' . rawurlencode($text))->body,
            $browser->get('/fr/' . rawurlencode($text))->body,
        ];
        contains(htmlspecialchars($text, ENT_QUOTES | ENT_HTML5), $pages[0]);
        foreach ($pages as $page) {
            lacks('<script>', $page);
            lacks('<img src=x', $page);
            ok(preg_match('/<[^>]*\sonmouseover=/', preg_replace('/"[^"]*"/', '""', $page)) === 0, 'no event attribute');
        }
    }
});

test('SEC-02', 'Templates have no inline script or style, and code uses no undefined language key', function (): void {
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ROOT . '/templates', \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $source = (string) file_get_contents($file->getPathname());
        if (preg_match('~/(emails|pdf)/~', $file->getPathname()) === 1) {
            continue; // Mail programs and the PDF library need styles inside the document.
        }
        same(0, preg_match('/<script(?![^>]*\s(?:src=|type="application\/ld\+json"))|<style|\sstyle=|\son[a-z]+=/i', $source), $file->getFilename());
        same(0, preg_match('/<\?=(?=[^?]*unescaped)(?!\s*(?:\$this->\w+|rawurlencode|http_build_query|str_replace)\()/', $source), 'raw output in ' . $file->getFilename());
    }
    same([], LangCheck::unknownKeys((new \SlotNorth\Core\Lang(ROOT . '/lang'))->all('en-CA'), [ROOT . '/templates', ROOT . '/src']));
});

test('SEC-03', 'POST without a token is refused with 403 on every route', function (): void {
    dbApp();
    $tried = 0;
    foreach (routes() as $route) {
        if ($route->method !== 'POST' || !$route->csrf) {
            continue;
        }
        $target = preg_replace('/\{[a-z_]+\}/', '1', $route->pattern);
        foreach ([[], ['_csrf' => ''], ['_csrf' => 'wrong'], ['_csrf' => ['array']]] as $post) {
            $browser = new Browser();
            for ($visit = 0; $visit < 2; $visit++) {
                $response = $browser->send('POST', $target, $post);
                // Staff pages first ask a signed-out visitor to sign in.
                ok($response->status === 403 || ($response->headers['Location'] ?? '') === '/login', $target . ' gave ' . $response->status);
                $browser->get('/');
            }
        }
        $tried++;
    }
    ok($tried >= 3, 'routes were tried');
    foreach (require ROOT . '/config/routes.php' as $route) {
        ok($route->csrf || str_starts_with($route->pattern, '/hooks/'), 'only webhooks skip the token');
    }
    same(0, FixtureController::$saved);
    same(200, (new Browser())->send('POST', '/hooks/test')->status);
    FixtureController::$saved = 0;
});

test('SEC-03', 'A form from another site is refused even with a good token; link pages with "Origin: null" work', function (): void {
    $try = static function (array $headers): int {
        $browser = new Browser();
        $browser->get('/test/form');
        $browser->headers = $headers;

        return $browser->post('/test/form', ['first_name' => 'x'])->status;
    };
    same(200, $try([]));
    same(200, $try(['origin' => 'https://slotnorth.example', 'sec-fetch-site' => 'same-origin']));
    same(200, $try(['origin' => 'null', 'sec-fetch-site' => 'same-origin']));
    same(403, $try(['origin' => 'https://evil.example']));
    same(403, $try(['origin' => 'http://slotnorth.example']));
    same(403, $try(['origin' => 'https://slotnorth.example.evil.example']));
    same(403, $try(['origin' => 'null', 'sec-fetch-site' => 'cross-site']));
    same(403, $try(['sec-fetch-site' => 'same-site']));
});

test('SEC-03', 'An expired page comes back with values kept and an explanation, then can be sent', function (): void {
    $browser = new Browser();
    $browser->get('/fr/test/form');
    $old = $browser->store->data['csrf'];
    $browser->clock->advance('+45 minutes');
    $saved = FixtureController::$saved;
    $response = $browser->send('POST', '/fr/test/form', ['_csrf' => $old, 'first_name' => 'Émile', 'password' => 'do-not-keep']);
    same(403, $response->status);
    same($saved, FixtureController::$saved);
    contains('Cette page est restée ouverte', $response->body);
    contains('value="Émile"', $response->body);
    lacks('do-not-keep', $response->body);
    contains($browser->store->data['csrf'], $response->body);
    same(200, $browser->post('/fr/test/form', ['first_name' => 'Émile'])->status);
    // A POST-only address shows the page that the form came from.
    $response = $browser->send('POST', '/language', ['_csrf' => 'old', 'locale' => 'en-CA', 'return' => '/fr']);
    same(403, $response->status);
    contains('Comblez les annulations.', $response->body);
});

test('SEC-04', 'Private files are outside the web folder', function (): void {
    $public = realpath(ROOT . '/../public_html');
    ok($public !== false, 'public_html sits beside slotnorth');
    $allowed = ['index.php', '.htaccess', 'robots.txt', 'sw.js', 'app.webmanifest', 'assets/offline.html', 'assets/fonts/OFL.txt', 'assets/img/LICENSE.txt'];
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($public, \FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $name = substr($file->getPathname(), strlen($public) + 1);
        ok(in_array($name, $allowed, true) || preg_match('~^assets/[a-z0-9/-]+\.(css|js|svg|png|jpg|webp|woff2)$~', $name) === 1, $name);
    }
    foreach (['/config.php', '/config/config.php', '/storage/', '/vendor/autoload.php', '/.env', '/slotnorth/bootstrap.php', '/../slotnorth/bootstrap.php'] as $target) {
        same(404, (new Browser())->get($target)->status, $target);
    }
});

/** @return array{status: int, headers: string, body: string} */
function fetch(string $target, bool $follow = false, array $options = []): array
{
    $base = getenv('TEST_BASE_URL') ?: '';
    if ($base === '') {
        throw new NotRun('TEST_BASE_URL is not set.');
    }
    $curl = curl_init(str_starts_with($target, 'http') ? $target : $base . $target);
    curl_setopt_array($curl, $options + [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => $follow, CURLOPT_PATH_AS_IS => true, CURLOPT_PROXY => '',
        CURLOPT_SSL_VERIFYPEER => getenv('TEST_INSECURE') !== '1', CURLOPT_SSL_VERIFYHOST => getenv('TEST_INSECURE') === '1' ? 0 : 2, CURLOPT_TIMEOUT => 15,
    ]);
    $answer = curl_exec($curl);
    if ($answer === false) {
        throw new Failure('No answer from ' . $base . ': ' . curl_error($curl));
    }
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);

    return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => strtolower(substr($answer, 0, $size)), 'body' => substr($answer, $size)];
}

test('SEC-04', 'On the real web server: config.php, storage/, vendor/ and .env answer 403 or 404', function (): void {
    foreach ([
        '/config.php', '/config/config.php', '/slotnorth/config/config.php', '/storage/', '/storage/logs/', '/slotnorth/storage/logs/', '/vendor/', '/vendor/autoload.php',
        '/.env', '/.htaccess', '/.git/config', '/composer.json', '/schema.sql', '/database/schema.sql', '/assets/', '/assets/.htaccess', '/../slotnorth/bootstrap.php',
        '/%2e%2e/slotnorth/config/config.php', '/assets/..%2f..%2fslotnorth/config/config.php', '/cron/cli.php',
    ] as $target) {
        $answer = fetch($target);
        ok(in_array($answer['status'], [400, 403, 404], true), $target . ' gave ' . $answer['status']);
        lacks('<?php', $answer['body']);
        lacks('db.password', $answer['body']);
    }
});

test('P0-HEAD', 'On the real web server: section 9 headers, a safe session cookie and both home pages', function (): void {
    foreach (['/' => 200, '/fr' => 200, '/no-such-page' => 404] as $target => $status) {
        $answer = fetch($target);
        same($status, $answer['status'], $target);
        foreach ([
            'strict-transport-security: max-age=31536000', "script-src 'self'", "frame-ancestors 'none'", 'x-content-type-options: nosniff', 'cache-control: no-store', 'referrer-policy:',
        ] as $header) {
            contains($header, $answer['headers']);
        }
        lacks('unsafe-inline', $answer['headers']);
        lacks('x-powered-by', $answer['headers']);
        same(1, preg_match('/set-cookie: __host-slotnorth=[^;]+; path=\/; secure; httponly; samesite=lax/', $answer['headers']), 'session cookie');
    }
    contains('x-content-type-options: nosniff', fetch('/assets/app.css')['headers']);
    same('', fetch('/', options: [CURLOPT_NOBODY => true])['body']);
    $plain = preg_replace('~^https~', 'http', (string) getenv('TEST_BASE_URL'));
    if (parse_url($plain, PHP_URL_PORT) === null) {
        $answer = fetch($plain . '/fr?x=1');
        same(301, $answer['status'], 'plain HTTP');
        contains('location: https://', $answer['headers']);
    }
});

test('SEC-03', 'On the real web server: the language button works end to end, and a missing token gives 403', function (): void {
    $jar = storage() . '/cache/cookies.txt';
    $jarOptions = [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar];
    $page = fetch('/', options: $jarOptions)['body'];
    preg_match('/name="_csrf" value="([^"]+)"/', $page, $found);
    $answer = fetch('/language', options: $jarOptions + [CURLOPT_POSTFIELDS => http_build_query(['_csrf' => $found[1], 'return' => '/', 'locale' => 'fr-CA'])]);
    same(303, $answer['status']);
    contains('location: /fr', $answer['headers']);
    contains('set-cookie: __host-locale=fr-ca', $answer['headers']);
    same(403, fetch('/language', options: $jarOptions + [CURLOPT_POSTFIELDS => 'locale=fr-CA'])['status']);
});
