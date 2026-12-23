<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use IntlDateFormatter;
use SlotNorth\Core\Lang;
use SlotNorth\Core\LangCheck;

test('T-23-1', 'Changing language on a half-completed page keeps typed values, but never a password', function (): void {
    $browser = new Browser();
    contains('formaction="/language"', $browser->get('/test/form')->body);
    $typed = ['first_name' => 'Béatrice "B" 我', 'password' => 'do-not-keep', 'days' => ['mon'], 'return' => '/test/form', 'locale' => 'fr-CA'];
    $response = $browser->post('/language', $typed);
    same(303, $response->status);
    same('/fr/test/form', $response->headers['Location']);
    lacks('Béatrice', serialize($browser->store->data));
    $page = $browser->get('/fr/test/form')->body;
    contains('lang="fr-CA"', $page);
    contains('value="Béatrice &quot;B&quot; 我"', $page);
    contains(' checked', $page);
    lacks('do-not-keep', $page);
    lacks('Béatrice', $browser->get('/fr/test/form')->body);
});

test('T-23-1', 'It also works on a page with a single address, and keeps the signed part of the link', function (): void {
    $browser = new Browser();
    $browser->get('/test/private-form?e=1&s=abc');
    $response = $browser->post('/language', ['first_name' => 'Harjit', 'return' => '/test/private-form?e=1&s=abc', 'locale' => 'fr-CA']);
    same('/test/private-form?e=1&s=abc', $response->headers['Location']);
    $page = $browser->get('/test/private-form?e=1&s=abc')->body;
    contains('lang="fr-CA"', $page);
    contains('value="Harjit"', $page);
});

test('T-23-2', 'The string check fails and names the key when French is missing', function (): void {
    $lang = new Lang(ROOT . '/lang');
    $english = $lang->all('en-CA');
    $french = $lang->all('fr-CA');
    same([], LangCheck::compare($english, $french));
    foreach (array_keys($english) as $key) {
        $broken = $french;
        unset($broken[$key]);
        same(["French is missing: {$key}"], LangCheck::compare($english, $broken));
    }
    same(['English is missing: extra'], LangCheck::compare($english, $french + ['extra' => 'x']));
    same(['Placeholders differ: err.server'], LangCheck::compare($english, ['err.server' => 'Référence'] + $french));
    same(['Empty text: book.any'], LangCheck::compare($english, ['book.any' => ' '] + $french));
});

test('T-23', 'cli.php lang:check passes on the real files', function (): void {
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOT . '/cron/cli.php') . ' lang:check 2>&1', $output, $code);
    same(0, $code, implode("\n", $output));
});

test('T-23', 'Order: address, saved choice, browser, clinic default', function (): void {
    $locale = static function (string $target, string $saved = '', string $header = ''): string {
        $browser = new Browser();
        $browser->cookies = $saved === '' ? [] : ['__Host-locale' => $saved];
        $browser->headers = ['accept-language' => $header];
        preg_match('/<html lang="([^"]+)"/', $browser->get($target)->body, $found);

        return $found[1];
    };
    same('en-CA', $locale('/', 'fr-CA', 'fr'), 'address decides');
    same('fr-CA', $locale('/fr', 'en-CA', 'en'), 'address decides');
    same('fr-CA', $locale('/test/private-form', 'fr-CA', 'en'), 'saved choice');
    same('fr-CA', $locale('/test/private-form', '', 'de, fr-FR;q=0.8, en;q=0.5'), 'browser');
    same('en-CA', $locale('/test/private-form', 'xx', 'de'), 'fallback');
    same('fr-CA', $locale('/fr/no-such-page', '', 'en'), 'French 404');
    // The clinic default is checked in P0-CLINIC.
});

test('T-23', 'Home page opens in both languages, with matching links for search engines', function (): void {
    foreach (['/' => ['en-CA', 'Fill cancelled slots.'], '/fr' => ['fr-CA', 'Comblez les annulations.']] as $target => [$locale, $title]) {
        $response = (new Browser())->get($target);
        same(200, $response->status);
        contains('<html lang="' . $locale . '">', $response->body);
        contains($title, $response->body);
        contains('hreflang="fr-CA" href="https://slotnorth.example/fr"', $response->body);
        contains('hreflang="en-CA" href="https://slotnorth.example/"', $response->body);
        contains('hreflang="x-default"', $response->body);
        contains('class="demo-bar"', $response->body);
        ok(!isset($response->headers['X-Robots-Tag']), 'may be indexed');
        lacks('{', strip_tags((string) preg_replace('~<script type="application/ld\+json">.*?</script>~s', '', $response->body)));
    }
    lacks('demo-bar', (new Browser(['app' => ['env' => 'pilot'], 'twilio' => ['account_sid' => 'x', 'api_key' => 'x', 'api_secret' => 'x', 'auth_token' => 'x', 'from_number' => 'x'], 'stripe' => ['secret_key' => 'x', 'webhook_secret' => 'x']]))->get('/')->body);
});

test('T-23', 'Dates and times match section 3 in both languages', function (): void {
    $formats = (require ROOT . '/config/countries/ca.php')['formats'];
    $time = new \DateTimeImmutable('2027-03-09 14:30', new \DateTimeZone('America/Toronto'));
    $expected = ['en-CA' => 'Tuesday, March 9, 2027, 2:30 p.m.', 'fr-CA' => 'mardi 9 mars 2027, 14 h 30'];
    foreach ($expected as $locale => $text) {
        $formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'America/Toronto', null, $formats[$locale]['date_time']);
        same($text, preg_replace('/[\x{a0}\x{202f}]/u', ' ', $formatter->format($time)));
    }
});
