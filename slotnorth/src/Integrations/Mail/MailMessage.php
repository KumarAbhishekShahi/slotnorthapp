<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Mail;

final class MailMessage
{
    public function __construct(
        public readonly string $to,
        public readonly string $fromName,
        public readonly string $subject,
        public readonly string $text,
        public readonly string $html,
    ) {
    }
}
