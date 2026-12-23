<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\SendMessages;
use SlotNorth\Security\Password;
use SlotNorth\Security\Policy;
use SlotNorth\Security\Totp;

const GOOD_PASSWORD = 'maple river seventeen';

function signupForm(array $changes = []): array
{
    return $changes + [
        'full_name' => 'Dana Testowner', 'email' => 'dana@example.com', 'password' => GOOD_PASSWORD, 'clinic_name' => 'Clinique Érable & Co',
        'province' => 'ON', 'postal_code' => 'k1a0b1', 'agree' => '1',
    ];
}

/** A person with a known password and two-step secret. @return array{0: int, 1: string} */
function person(App $app, string $email, string $secret = ''): array
{
    $secret = $secret ?: Totp::secret();
    $id = $app->users()->create($email, Password::hash(GOOD_PASSWORD), 'Test Person', 'en-CA', $app->clock()->sql(), true);
    $app->users()->setTotp($id, $app->crypto()->encrypt($secret), []);

    return [$id, $secret];
}

test('T-07', 'Sign up, confirm email, set up two-step sign-in, and land in the clinic', function (): void {
    $app = dbApp(null, PILOT);
    $browser = new Browser(PILOT);
    $browser->get('/signup');
    $page = $browser->post('/signup', signupForm(['password' => 'short', 'postal_code' => 'D1A 0B1', 'full_name' => 'Dana 9', 'province' => 'QC', 'agree' => '']));
    same(422, $page->status);
    foreach (['Use 12 to 128 characters.', 'Enter a postal code, like K1A 0B1.', 'Use letters, spaces, hyphens and apostrophes only.', 'Choose province.', 'Please accept the agreement'] as $message) {
        contains($message, $page->body);
    }
    contains('value="dana@example.com"', $page->body);
    lacks('value="short"', $page->body);
    contains('This password is too easy to guess', $browser->post('/signup', signupForm(['password' => 'Password123456']))->body);

    contains('Check your email', $browser->post('/signup', signupForm())->body);
    $clinic = $app->db()->row('SELECT * FROM clinics');
    same('clinique-erable-co', $clinic['slug']);
    same('K1A 0B1', $clinic['postal_code']);
    same('setup', $clinic['status']);
    same('draft-1', $clinic['agreement_version']);
    same(['clinic_agreement', 'privacy_notice'], array_column($app->db()->all('SELECT kind FROM consents ORDER BY id'), 'kind'), 'no marketing consent without the tick');
    same('2027-04-08 15:00:00', $app->subscriptions()->find($clinic['id'])['trial_ends_at']);

    $link = queued($app, 'verify_email')[0]['params']['link'];
    $browser->get($link);
    same(null, $app->users()->findByEmail('dana@example.com')['email_verified_at'], 'opening a link changes nothing');
    same('/login/setup', $browser->post($link)->headers['Location']);
    $browser->get('/login/setup');
    ok($app->users()->findByEmail('dana@example.com')['email_verified_at'] !== null, 'verified');
    same(410, $browser->post($link)->status, 'link used');
    same(1, count(queued($app, 'welcome')));

    $page = $browser->get('/login/setup')->body;
    contains('<svg', $page);
    preg_match('~<code>([A-Z2-7 ]+)</code>~', $page, $found);
    $secret = str_replace(' ', '', $found[1]);
    same(422, $browser->post('/login/setup', ['code' => '000000'])->status);
    $page = $browser->post('/login/setup', ['code' => Totp::code($secret, $browser->clock->timestamp())]);
    same(10, preg_match_all('~<li><code>[0-9a-z]{5}-[0-9a-z]{5}</code>~', $page->body));
    same(200, $browser->get('/app/team')->status);
    lacks($secret, (string) $app->users()->findByEmail('dana@example.com')['totp_secret_enc']);
});

test('T-07-2', 'An address with an account sees the same page and gets an email offering sign-in', function (): void {
    $app = dbApp(null, PILOT);
    $first = new Browser(PILOT);
    $first->get('/signup');
    $new = $first->post('/signup', signupForm())->body;
    $second = new Browser(PILOT);
    $second->get('/signup');
    $again = $second->post('/signup', signupForm(['clinic_name' => 'Other', 'full_name' => 'Someone Else']))->body;
    $clean = static fn (string $page) => preg_replace('/value="[^"]+"/', '', $page);
    same($clean($new), $clean($again));
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM clinics'));
    same(1, count(queued($app, 'signup_existing')));
    same(1, count(queued($app, 'verify_email')));
});

test('T-07', 'Web address already taken gets a number; registration is closed in demo mode', function (): void {
    $app = dbApp(null, PILOT);
    foreach (['a@example.com', 'b@example.com'] as $email) {
        $browser = new Browser(PILOT);
        $browser->get('/signup');
        $browser->post('/signup', signupForm(['email' => $email]));
    }
    same(['clinique-erable-co', 'clinique-erable-co-2'], array_column($app->db()->all('SELECT slug FROM clinics ORDER BY id'), 'slug'));
    $demo = new Browser();
    same('/demo', $demo->get('/signup')->headers['Location']);
    $demo->get('/');
    same(404, $demo->post('/signup', signupForm())->status);
});

test('T-08', 'Sign-in needs both steps; a code works 30 seconds out, once; errors never say which part was wrong', function (): void {
    $app = dbApp(null, PILOT);
    [$id, $secret] = person($app, 'marcus@example.com');
    $clinic = makeClinic($app->db(), 'one');
    $app->memberships()->add($clinic, $id, 'reception', $app->clock()->sql());
    $browser = new Browser(PILOT);
    $browser->get('/login');
    foreach ([['marcus@example.com', 'wrong password!'], ['nobody@example.com', GOOD_PASSWORD]] as [$email, $password]) {
        $page = $browser->post('/login', ['email' => $email, 'password' => $password]);
        same(422, $page->status);
        contains('Email or password is not right.', $page->body);
    }
    same('/login/code', $browser->post('/login', ['email' => 'Marcus@Example.com', 'password' => GOOD_PASSWORD])->headers['Location']);
    same('/login', $browser->get('/app/profile')->headers['Location'], 'password alone is not enough');

    $browser->get('/login');
    $browser->post('/login', ['email' => 'marcus@example.com', 'password' => GOOD_PASSWORD]);
    $browser->get('/login/code');
    $now = $browser->clock->timestamp();
    same(422, $browser->post('/login/code', ['code' => Totp::code($secret, $now - 90)])->status, '90 seconds late');
    $late = Totp::code($secret, $now - 30);
    same('/app', $browser->post('/login/code', ['code' => substr($late, 0, 3) . ' ' . substr($late, 3)])->headers['Location']);
    same(200, $browser->get('/app/profile')->status);

    $other = new Browser(PILOT);
    $other->get('/login');
    $other->post('/login', ['email' => 'marcus@example.com', 'password' => GOOD_PASSWORD]);
    $other->get('/login/code');
    same(422, $other->post('/login/code', ['code' => $late])->status, 'code used twice');
    same('/app', $other->post('/login/code', ['code' => Totp::code($secret, $now)])->headers['Location']);
    same(1, count(queued($app, 'new_device_signin')), 'second device');
});

test('T-08', 'A recovery code works once', function (): void {
    $app = dbApp(null, PILOT);
    [$id] = person($app, 'marcus@example.com');
    $app->memberships()->add(makeClinic($app->db(), 'one'), $id, 'reception', $app->clock()->sql());
    $code = $app->accounts()->newRecoveryCodes($id)[4];
    foreach ([303, 422] as $status) {
        $browser = new Browser(PILOT);
        $browser->get('/login');
        $browser->post('/login', ['email' => 'marcus@example.com', 'password' => GOOD_PASSWORD]);
        $browser->get('/login/code');
        same($status, $browser->post('/login/code', ['code' => strtoupper($code)])->status);
    }
    same(9, count(json_decode($app->users()->find($id)['recovery_codes_json'], true)));
});

test('T-08', 'Five wrong passwords pause the account for 15 minutes, even with the right one', function (): void {
    $app = dbApp(null, PILOT);
    [$id] = person($app, 'marcus@example.com');
    $app->memberships()->add(makeClinic($app->db(), 'one'), $id, 'reception', $app->clock()->sql());
    $browser = new Browser(PILOT);
    $browser->get('/login');
    for ($i = 0; $i < 5; $i++) {
        same(422, $browser->post('/login', ['email' => 'marcus@example.com', 'password' => 'wrong'])->status);
    }
    same(429, $browser->post('/login', ['email' => 'marcus@example.com', 'password' => GOOD_PASSWORD])->status);
    $browser->clock->advance('+15 minutes');
    same(303, $browser->post('/login', ['email' => 'marcus@example.com', 'password' => GOOD_PASSWORD])->status);
});

test('T-08-1', 'Asking for a reset gives the same page in the same time for known and unknown emails', function (): void {
    $app = dbApp(null, PILOT);
    person($app, 'marcus@example.com');
    $pages = [];
    foreach (['marcus@example.com', 'nobody@example.com'] as $email) {
        $browser = new Browser(PILOT);
        $browser->get('/reset');
        $started = microtime(true);
        $pages[] = preg_replace('/value="[^"]+"/', '', $browser->post('/reset', ['email' => $email])->body);
        $times[] = microtime(true) - $started;
    }
    same($pages[0], $pages[1]);
    ok(abs($times[0] - $times[1]) < 0.05, 'times ' . implode(' and ', $times));
    same(1, count(queued($app, 'reset_password')));
});

test('T-08-2', 'A reset link works once and for 60 minutes', function (): void {
    $app = dbApp(null, PILOT);
    person($app, 'marcus@example.com');
    $browser = new Browser(PILOT);
    $browser->get('/reset');
    $browser->post('/reset', ['email' => 'marcus@example.com']);
    $link = queued($app, 'reset_password')[0]['params']['link'];
    same(200, $browser->get($link)->status);
    same(422, $browser->post($link, ['password' => 'marcus@example.com'])->status);
    same('/login', $browser->post($link, ['password' => 'an entirely new phrase'])->headers['Location']);
    same(410, $browser->get($link)->status);
    same(410, $browser->post($link, ['password' => 'yet another new phrase'])->status);
    same(1, count(queued($app, 'password_changed')));
    ok($app->accounts()->checkPassword('marcus@example.com', 'an entirely new phrase') !== null, 'new password');

    $browser->post('/reset', ['email' => 'marcus@example.com']);
    $link = queued($app, 'reset_password')[0]['params']['link'];
    $browser->clock->advance('+60 minutes');
    same(410, $browser->get($link)->status, 'after 60 minutes');
});

test('T-08-3', 'A password change signs out every other device; so does "Sign out everywhere"', function (): void {
    $app = dbApp(null, PILOT);
    [$id] = person($app, 'marcus@example.com');
    $clinic = makeClinic($app->db(), 'one');
    $app->memberships()->add($clinic, $id, 'reception', $app->clock()->sql());
    $phone = signedIn($clinic, $id, PILOT);
    $desk = signedIn($clinic, $id, PILOT);
    same(422, $desk->post('/app/profile', ['action' => 'password', 'current_password' => 'wrong', 'new_password' => 'an entirely new phrase'])->status);
    same(303, $desk->post('/app/profile', ['action' => 'password', 'current_password' => GOOD_PASSWORD, 'new_password' => 'an entirely new phrase'])->status);
    same('/login', $phone->get('/app/profile')->headers['Location']);
    same(200, $desk->get('/app/profile')->status);
    same('/login', $desk->post('/app/profile/signout-all')->headers['Location']);
    same('/login', $desk->get('/app/profile')->headers['Location']);
});

test('T-09', 'Every row of the permission table for every role', function (): void {
    $table = [
        'team' => 'YNNN', 'plan' => 'YNNN', 'export' => 'YNNN', 'agreement' => 'YNNN',
        'services' => 'YYNN', 'settings' => 'YYNN', 'templates' => 'YYNN', 'hours' => 'YYNO',
        'appointments' => 'YYYO', 'waitlist' => 'YYYN', 'patients' => 'YYYO', 'form_answers' => 'YYSO', 'reports' => 'YYNN', 'audit' => 'YYNN',
    ];
    foreach ($table as $action => $row) {
        foreach (['owner', 'manager', 'reception', 'practitioner'] as $column => $role) {
            $want = $row[$column];
            same(in_array($want, ['Y', 'O'], true), Policy::allows($role, $action), "$role $action");
            same($want !== 'N', Policy::allows($role, $action, true), "$role $action with the switch on");
            same($want === 'O', Policy::ownOnly($role, $action), "$role $action own only");
        }
    }
    same(false, Policy::allows('owner', 'unknown'));
    same(false, Policy::allows('admin', 'team'));
});

test('T-09', 'Invite, join, and link a practitioner; the plan limit holds', function (): void {
    $app = dbApp(null, PILOT);
    $clinic = makeClinic($app->db(), 'one');
    $owner = signedIn($clinic, makeMember($app->db(), $clinic, 'owner'), PILOT);
    contains('Only you so far.', $owner->get('/app/team')->body);
    same(303, $owner->post('/app/team', ['email' => 'new@example.com', 'role' => 'reception'])->status);
    contains('Invitation sent to new@example.com', $owner->get('/app/team')->body);
    $link = queued($app, 'team_invite')[0]['params']['link'];
    $guest = new Browser(PILOT);
    contains('Join one', $guest->get($link)->body);
    same(422, $guest->post($link, ['full_name' => 'New Person', 'password' => 'short'])->status);
    same('/login/setup', $guest->post($link, ['full_name' => 'New Person', 'password' => GOOD_PASSWORD])->headers['Location']);
    same(410, $guest->get($link)->status);
    same('reception', $app->memberships()->people($clinic)[0]['role']);

    $owner->post('/app/team', ['email' => 'late@example.com', 'role' => 'manager']);
    $link = queued($app, 'team_invite')[0]['params']['link'];
    $guest->clock->advance('+7 days');
    same(410, $guest->get($link)->status, 'after 7 days');

    $app->subscriptions()->create($clinic, ['plan' => 'solo', 'status' => 'active', 'updated_at' => $app->clock()->sql()]);
    $form = ['action' => 'practitioner', 'practitioner_id' => '0', 'display_name' => 'Dana', 'title_en' => 'Physiotherapist', 'user_id' => '0', 'active' => '1', 'accepts_online' => '1'];
    $owner->post('/app/team', $form);
    $owner->post('/app/team', ['display_name' => 'Second'] + $form);
    contains('Your plan allows 1 active practitioners.', $owner->get('/app/team')->body);
    same(1, count($app->practitioners()->all($clinic, false)));
});

test('T-09-2', 'The last owner cannot leave or change role', function (): void {
    $app = dbApp();
    $clinic = makeClinic($app->db(), 'one');
    $user = makeMember($app->db(), $clinic, 'owner');
    $browser = signedIn($clinic, $user);
    $membership = $app->memberships()->people($clinic)[0]['id'];
    foreach ([['action' => 'remove'], ['role' => 'manager']] as $post) {
        $browser->post('/app/team/' . $membership, $post);
        contains('This clinic needs at least one owner.', $browser->get('/app/team')->body);
    }
    makeMember($app->db(), $clinic, 'owner');
    $browser->post('/app/team/' . $membership, ['role' => 'manager']);
    same(404, $browser->get('/app/team')->status);
});

test('T-09-3', 'A removed person is signed out on their next page, and their history stays', function (): void {
    $app = dbApp();
    $clinic = makeClinic($app->db(), 'one');
    $owner = signedIn($clinic, makeMember($app->db(), $clinic, 'owner'));
    $user = makeMember($app->db(), $clinic, 'reception');
    $browser = signedIn($clinic, $user);
    same(200, $browser->get('/app/profile')->status);
    $membership = (int) $app->db()->value('SELECT id FROM memberships WHERE user_id = :id', ['id' => $user]);
    $owner->post('/app/team/' . $membership, ['action' => 'remove']);
    same('/login', $browser->get('/app/profile')->headers['Location']);
    ok($app->users()->find($user) !== null, 'account kept');

    $other = makeClinic($app->db(), 'two');
    $stranger = signedIn($other, makeMember($app->db(), $other, 'owner'));
    $target = (int) $app->db()->value("SELECT id FROM memberships WHERE clinic_id = :id AND role = 'owner'", ['id' => $clinic]);
    same(404, $stranger->post('/app/team/' . $target, ['role' => 'reception'])->status, 'another clinic');
});

test('PERM-01', 'A role changed during a session applies on the next page', function (): void {
    $app = dbApp();
    $clinic = makeClinic($app->db(), 'one');
    makeMember($app->db(), $clinic, 'owner');
    $user = makeMember($app->db(), $clinic, 'reception');
    $browser = signedIn($clinic, $user);
    same(404, $browser->get('/app/team')->status);
    $app->db()->run("UPDATE memberships SET role = 'owner' WHERE user_id = :id", ['id' => $user]);
    same(200, $browser->get('/app/team')->status);
});

test('P1-QUEUE', 'Messages go to the demo outbox once, with nothing sent outside', function (): void {
    $app = dbApp();
    [$id] = person($app, 'marcus@example.com');
    $app->accounts()->requestReset('marcus@example.com');
    $runner = new JobRunner($app);
    same(1, $runner->run(new SendMessages($app))->items);
    same(0, $runner->run(new SendMessages($app))->items);
    $row = queued($app, 'reset_password', 'sent')[0];
    same(1, $row['is_simulated']);
    ok(str_starts_with($row['provider_id'], 'demo-'), 'demo ID');
    $message = $app->messages()->build($row);
    same('Reset your password', $message['subject']);
    contains('https://slotnorth.example/reset/', $message['text']);
    contains('<a href="https://slotnorth.example/reset/', $message['html']);
});
