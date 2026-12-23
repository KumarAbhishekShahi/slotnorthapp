<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Mail;

use SlotNorth\Core\Ids;

/** Sends nothing. The message stays in the notifications table, where the demo outbox shows it. */
final class DemoMailer implements Mailer
{
    public function send(MailMessage $message): string
    {
        return 'demo-' . Ids::publicId();
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
