<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Sms;

use SlotNorth\Core\Ids;

/** Sends nothing. The demo outbox shows the text. */
final class DemoSmsSender implements SmsSender
{
    public function send(string $to, string $text): string
    {
        return 'demo-' . Ids::publicId();
    }

    public function isSimulated(): bool
    {
        return true;
    }
}
