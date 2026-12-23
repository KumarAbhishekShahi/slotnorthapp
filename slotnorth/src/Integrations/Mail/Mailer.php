<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Mail;

use SlotNorth\Integrations\SendException;

interface Mailer
{
    /**
     * @return string the message ID
     * @throws SendException
     */
    public function send(MailMessage $message): string;

    /** True when nothing leaves this server. */
    public function isSimulated(): bool;
}
