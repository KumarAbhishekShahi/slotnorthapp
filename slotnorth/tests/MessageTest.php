<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Integrations\Mail\Mailer;
use SlotNorth\Integrations\Mail\MailMessage;
use SlotNorth\Integrations\SendException;
use SlotNorth\Integrations\Sms\Segments;
use SlotNorth\Integrations\Sms\SmsSender;
use SlotNorth\Integrations\Sms\TwilioSender;
use SlotNorth\Jobs\JobRunner;
use SlotNorth\Jobs\QueueReminders;
use SlotNorth\Jobs\SendMessages;

/** Runs both message jobs at the app's present time. */
function deliver(App $app): void
{
    (new JobRunner($app))->run(new QueueReminders($app));
    (new JobRunner($app))->run(new SendMessages($app));
}

/** @return list<string> templates sent, in order */
function sent(App $app): array
{
    return array_column($app->db()->all("SELECT template FROM notifications WHERE status IN ('sent', 'delivered') ORDER BY sent_at, id"), 'template');
}

final class BrokenMailer implements Mailer
{
    public int $tries = 0;

    public function send(MailMessage $message): string
    {
        $this->tries++;
        throw new SendException('smtp_failed');
    }

    public function isSimulated(): bool
    {
        return false;
    }
}

test('T-06', 'Email 48 hours before and text 24 hours before, in the patient\'s language', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $browser = new Browser();
    $browser->get('/fr/c/maple');
    $browser->post('/fr/c/maple/book', bookingForm($clinic, at('2027-03-12 14:30'), ['sms' => '1']));
    deliver($app);
    same(['booking_confirmed'], sent($app));
    $clock->advance('2027-03-10 19:30:00');
    deliver($app);
    same(['booking_confirmed', 'reminder_email'], sent($app));
    $clock->advance('2027-03-11 19:30:00');
    deliver($app);
    same(['booking_confirmed', 'reminder_email', 'reminder_sms'], sent($app));
    $email = $app->messages()->build(queued($app, 'reminder_email', 'sent')[0]);
    contains('Rappel : le vendredi 12 mars 2027 à 14 h 30, Maple Lane Physio', $email['subject']);
    contains('Modifier mes choix: https://', $email['text']);
    $text = $app->messages()->build(queued($app, 'reminder_sms', 'sent')[0])['text'];
    contains('Maple Lane Physio : rendez-vous', $text);
    contains('ARRET pour cesser.', $text);
    same(200, (new Browser())->get(linkIn($app, queued($app, 'reminder_email', 'sent')[0]))->status);
});

test('T-06-1', 'After a move, nothing is sent for the old time', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-12 09:00');
    $clock->advance('2027-03-10 13:59:00');
    (new JobRunner($app))->run(new QueueReminders($app));
    $clock->advance('+1 minute');
    (new JobRunner($app))->run(new QueueReminders($app));
    same(1, count(queued($app, 'reminder_email')));
    $row = $app->clinics()->find($clinic['id']);
    $app->booking()->moveByStaff($row, $visit, $clinic['prac'], at('2027-03-19 09:00'), $clinic['owner'], true);
    deliver($app);
    same(['booking_changed'], sent($app));
    $clock->advance('2027-03-12 14:00:00');
    deliver($app);
    same(['booking_changed'], sent($app), 'old time');
    $clock->advance('2027-03-17 13:00:00');
    deliver($app);
    same(['booking_changed', 'reminder_email'], sent($app), 'new time');
});

test('T-06-2', 'STOP, ARRET and ARRÊT end texts at once; email goes on', function (): void {
    foreach (['STOP', ' arret ', 'ARRÊT', "Arre\u{302}t."] as $word) {
        $clock = new FakeClock();
        $app = dbApp($clock);
        $clinic = liveClinic($app);
        book($app, $clinic, '2027-03-12 09:00', ['sms' => '1']);
        $fields = ['From' => '+16135550101', 'Body' => $word, 'MessageSid' => 'SM1'];
        ksort($fields);
        $signed = 'https://slotnorth.example/hooks/twilio/inbound' . implode('', array_map(static fn ($name, $value) => $name . $value, array_keys($fields), $fields));
        $twilio = new Browser(PILOT);
        same(403, $twilio->send('POST', '/hooks/twilio/inbound', $fields)->status, 'no signature');
        $twilio->headers = ['x-twilio-signature' => base64_encode(hash_hmac('sha1', $signed . 'x', 'token', true))];
        same(403, $twilio->send('POST', '/hooks/twilio/inbound', $fields)->status, 'wrong signature');
        same(1, (int) $app->db()->value('SELECT sms_opt_in FROM patients'));
        $twilio->headers = ['x-twilio-signature' => base64_encode(hash_hmac('sha1', $signed, 'token', true))];
        same(200, $twilio->send('POST', '/hooks/twilio/inbound', $fields)->status);
        $clock->advance('2027-03-11 14:00:00');
        deliver($app);
        same(['booking_confirmed', 'reminder_email'], sent($app), $word);
        same('withdrawn', $app->consents()->latest($clinic['id'], (int) $app->db()->value('SELECT id FROM patients'), 'sms_reminders'));
    }
});

test('T-06-3', 'Four runs at the same moment send one message', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    book($app, $clinic, '2027-03-12 09:00');
    $clock->advance('2027-03-10 14:00:00');
    for ($i = 0; $i < 4; $i++) {
        deliver($app);
    }
    same(['booking_confirmed', 'reminder_email'], sent($app));
    // Two workers that ask for work together never get the same row.
    $app->notifier()->toUser($clinic['owner'], 'welcome', 'en-CA', 'x1', ['link' => '/app']);
    $first = $app->notifications()->claim(50, $clock->sql(), '2027-03-10 14:10:00');
    $second = $app->notifications()->claim(50, $clock->sql(), '2027-03-10 14:10:00');
    same([1, 0], [count($first), count($second)]);
});

test('T-06', 'A failed email is tried after 5, 30 and 120 minutes, then staff see "Message failed"', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-19 09:00');
    $mailer = new BrokenMailer();
    $app->replace(Mailer::class, $mailer);
    $send = static fn () => (new JobRunner($app))->run(new SendMessages($app));
    foreach (['+0 minutes' => 1, '+4 minutes' => 1, '+1 minute' => 2, '+29 minutes' => 2, '+2 minutes' => 3, '+119 minutes' => 3, '+3 minutes' => 4, '+300 minutes' => 4] as $wait => $tries) {
        $clock->advance($wait);
        $send();
        same($tries, $mailer->tries, $wait);
    }
    $desk = signedIn($clinic['id'], $clinic['owner'], [], $clock);
    contains('These patients did not get a message.', $desk->get('/app')->body);
    $page = $desk->get('/app/appointments/' . $visit['id'])->body;
    contains('Message failed', $page);
    contains('Resend', $page);
    $desk->post("/app/appointments/{$visit['id']}/resend", ['message' => 'booking_confirmed']);
    same(1, count(queued($app, 'booking_confirmed')));
});

test('T-06', 'Texts stop at the plan limit, email continues, and owners are warned once at 80% and 100%', function (): void {
    $clock = new FakeClock();
    $app = dbApp($clock);
    $clinic = liveClinic($app);
    $app->subscriptions()->create($clinic['id'], ['plan' => 'solo', 'status' => 'active', 'updated_at' => $clock->sql()]);
    $visit = book($app, $clinic, '2027-03-19 09:00', ['sms' => '1']);
    $use = static fn (int $segments) => $app->db()->insert('notifications', ['clinic_id' => $clinic['id'], 'channel' => 'sms', 'template' => 'reminder_sms', 'locale' => 'en-CA', 'dedupe_key' => 'used' . $segments . random_int(1, 99999), 'status' => 'sent', 'segments' => $segments, 'send_after' => $clock->sql(), 'sent_at' => $clock->sql(), 'created_at' => $clock->sql()]);
    $text = static function () use ($app, $clinic, $visit): string {
        $app->notifier()->toPatient($clinic['id'], $visit['patient_id'], $visit['id'], 'sms', 'reminder_sms', 'en-CA', 'try' . random_int(1, 999999));
        (new JobRunner($app))->run(new SendMessages($app));

        return (string) $app->db()->value("SELECT CONCAT(status, ' ', COALESCE(last_error, '')) FROM notifications WHERE dedupe_key LIKE 'try%' ORDER BY id DESC LIMIT 1");
    };
    $use(79);
    same('sent ', $text());
    same([80], array_map(static fn ($row) => $row['params']['percent'], [...queued($app, 'sms_limit_warning'), ...queued($app, 'sms_limit_warning', 'sent')]));
    $use(20);
    same('skipped sms_limit', $text());
    same('skipped sms_limit', $text());
    $levels = array_map(static fn ($row) => $row['params']['percent'], [...queued($app, 'sms_limit_warning'), ...queued($app, 'sms_limit_warning', 'sent')]);
    sort($levels);
    same([80, 100], $levels);
    $clock->advance('2027-04-01 04:00:00');
    same('sent ', $text(), 'a new month');
});

test('T-06', 'Message parts: 160 plain characters, 70 with ê or ç, and longer texts', function (): void {
    same(1, Segments::count(str_repeat('a', 160)));
    same(2, Segments::count(str_repeat('a', 161)));
    same(2, Segments::count(str_repeat('a', 306)));
    same(3, Segments::count(str_repeat('a', 307)));
    same(1, Segments::count(str_repeat('é', 160)), 'é is in the plain alphabet');
    same(1, Segments::count(str_repeat('a', 69) . 'ê'));
    same(2, Segments::count(str_repeat('a', 70) . 'ç'));
    same(2, Segments::count(str_repeat('€', 81)));
    same(1, Segments::count(str_repeat('ਅ', 70)));
    same(2, Segments::count(str_repeat('a', 69) . '😀'));
});

test('T-06', 'Twilio delivery reports and the preferences page', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $visit = book($app, $clinic, '2027-03-19 09:00', ['sms' => '1']);
    $app->notifier()->toPatient($clinic['id'], $visit['patient_id'], $visit['id'], 'sms', 'reminder_sms', 'en-CA', 'one');
    $app->replace(SmsSender::class, new class () implements SmsSender {
        public function send(string $to, string $text): string
        {
            return 'SM123';
        }

        public function isSimulated(): bool
        {
            return false;
        }
    });
    (new JobRunner($app))->run(new SendMessages($app));
    same(null, $app->db()->value("SELECT params_enc FROM notifications WHERE provider_id = 'SM123'"), 'contents forgotten once sent');
    $report = static function (string $status): void {
        $fields = ['ErrorCode' => $status === 'undelivered' ? '30003' : '', 'MessageSid' => 'SM123', 'MessageStatus' => $status];
        $twilio = new Browser(PILOT);
        $signed = 'https://slotnorth.example/hooks/twilio/status' . 'ErrorCode' . $fields['ErrorCode'] . 'MessageSidSM123MessageStatus' . $status;
        $twilio->headers = ['x-twilio-signature' => base64_encode(hash_hmac('sha1', $signed, 'token', true))];
        same(200, $twilio->send('POST', '/hooks/twilio/status', $fields)->status);
    };
    $report('undelivered');
    same('failed', $app->notifications()->findByProvider('SM123')['status']);
    $report('delivered');
    $report('undelivered');
    same('delivered', $app->notifications()->findByProvider('SM123')['status']);
    ok(!TwilioSender::validSignature('token', 'https://x', ['a' => 'b'], ''), 'empty signature');

    $link = '/prefs/' . $app->links()->make('prefs', $clinic['id'] . '-' . $visit['patient_id'], 1, $app->clock()->timestamp() + 100);
    $browser = new Browser();
    contains('Choose the reminders you want from Maple Lane Physio.', $browser->get($link)->body);
    same(404, $browser->get(str_replace("-{$visit['patient_id']}", '-' . ($visit['patient_id'] + 1), $link))->status);
    $browser->get($link);
    $browser->post($link, []);
    $patient = $app->patients()->find($clinic['id'], $visit['patient_id']);
    same([1, 0], [$patient['email_opt_out'], $patient['sms_opt_in']]);
    $browser->post($link, ['email_reminders' => '1', 'sms' => '1']);
    $patient = $app->patients()->find($clinic['id'], $visit['patient_id']);
    same([0, 1], [$patient['email_opt_out'], $patient['sms_opt_in']]);
});
