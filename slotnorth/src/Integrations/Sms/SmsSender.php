<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Sms;

use SlotNorth\Integrations\SendException;

interface SmsSender
{
    /**
     * @return string the supplier's message ID
     * @throws SendException
     */
    public function send(string $to, string $text): string;

    public function isSimulated(): bool;
}
