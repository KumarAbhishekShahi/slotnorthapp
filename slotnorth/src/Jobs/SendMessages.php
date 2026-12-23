<?php

declare(strict_types=1);

namespace SlotNorth\Jobs;

use SlotNorth\Core\App;
use SlotNorth\Core\Clock;
use SlotNorth\Integrations\Mail\MailMessage;
use SlotNorth\Integrations\SendException;
use SlotNorth\Integrations\Sms\Segments;
use SlotNorth\Services\ErrorAlerts;

/** Sends up to 50 queued messages. Failures are tried again after 5, 30 and 120 minutes. */
final class SendMessages implements Job
{
    private const BATCH = 50;
    private const RETRY_MINUTES = [5, 30, 120];
    private const STOP_AFTER_FAILURES = 5;

    public function __construct(private readonly App $app)
    {
    }

    public function name(): string
    {
        return 'messages:send';
    }

    public function run(): JobResult
    {
        (new ErrorAlerts($this->app))->queue();
        $now = $this->app->clock()->now();
        $rows = $this->app->notifications()->claim(self::BATCH, $now->format(Clock::SQL), $now->modify('+10 minutes')->format(Clock::SQL));
        $sent = 0;
        $failed = 0;
        foreach ($rows as $row) {
            if ($failed >= self::STOP_AFTER_FAILURES) {
                // The supplier is probably down. Leave the rest for the next run without using up an attempt.
                $this->app->notifications()->update($row['id'], ['status' => 'queued', 'locked_until' => null, 'attempts' => $row['attempts']]);
                continue;
            }
            $this->sendOne($row, $now) ? $sent++ : $failed++;
        }

        return new JobResult($failed === 0, $sent, $failed === 0 ? null : "{$failed} failed and will be tried again.");
    }

    /** @param array<string, mixed> $row */
    private function sendOne(array $row, \DateTimeImmutable $now): bool
    {
        $message = $this->app->messages()->build($row);
        if (is_string($message)) {
            $this->finish($row, ['status' => 'skipped', 'last_error' => $message, 'params_enc' => null]);

            return true;
        }
        $segments = 0;
        try {
            if ($row['channel'] === 'sms') {
                $segments = Segments::count($message['text']);
                if ($row['clinic_id'] !== null && !$this->app->reminders()->mayText($row['clinic_id'], $segments)) {
                    $this->finish($row, ['status' => 'skipped', 'last_error' => 'sms_limit', 'params_enc' => null]);

                    return true;
                }
                $provider = $this->app->smsSender()->send($message['to'], $message['text']);
                $simulated = $this->app->smsSender()->isSimulated();
            } else {
                $provider = $this->app->mailer()->send(new MailMessage($message['to'], $message['from'], $message['subject'], $message['text'], $message['html']));
                $simulated = $this->app->mailer()->isSimulated();
            }
        } catch (SendException $error) {
            $attempt = $row['attempts'];
            $retry = $error->mayRetry && isset(self::RETRY_MINUTES[$attempt]);
            $this->finish($row, $retry
                ? ['status' => 'queued', 'last_error' => $error->reason, 'send_after' => $now->modify('+' . self::RETRY_MINUTES[$attempt] . ' minutes')->format(Clock::SQL)]
                : ['status' => 'failed', 'last_error' => $error->reason]);
            if ($error->reason === 'twilio_21610' && $row['patient_id'] !== null) {
                $this->app->reminders()->stopTexts($row['clinic_id'], $row['patient_id'], $row['locale'], '');
            }

            return false;
        }
        $this->finish($row, [
            'status' => 'sent',
            'provider_id' => $provider,
            'segments' => min(255, $segments),
            'is_simulated' => $simulated ? 1 : 0,
            'sent_at' => $this->app->clock()->sql(),
            'last_error' => null,
            // The demo outbox needs the values to show the message. Demo data is wiped nightly.
            'params_enc' => $simulated ? $row['params_enc'] : null,
        ]);
        if ($row['channel'] === 'sms' && $row['clinic_id'] !== null) {
            $this->app->reminders()->warnAboutTexts($row['clinic_id']);
        }

        return true;
    }

    /** @param array<string, mixed> $row */
    private function finish(array $row, array $values): void
    {
        $this->app->notifications()->update($row['id'], $values + ['locked_until' => null]);
    }
}
