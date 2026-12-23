<?php

declare(strict_types=1);

namespace SlotNorth\Integrations\Sms;

use SlotNorth\Core\Config;
use SlotNorth\Integrations\SendException;

final class TwilioSender implements SmsSender
{
    /** @param string $endpoint tests point this at a local server */
    public function __construct(private readonly Config $config, private readonly string $endpoint = 'https://api.twilio.com')
    {
    }

    public function send(string $to, string $text): string
    {
        $account = $this->config->string('twilio.account_sid');
        $curl = curl_init($this->endpoint . '/2010-04-01/Accounts/' . rawurlencode($account) . '/Messages.json');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERPWD => $this->config->string('twilio.api_key') . ':' . $this->config->string('twilio.api_secret'),
            CURLOPT_POSTFIELDS => http_build_query([
                'To' => $to,
                'From' => $this->config->string('twilio.from_number'),
                'Body' => $text,
                'StatusCallback' => $this->config->string('app.url') . '/hooks/twilio/status',
            ]),
        ]);
        $answer = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $body = is_string($answer) ? json_decode($answer, true) : null;
        if ($status === 201 && is_string($body['sid'] ?? null)) {
            return $body['sid'];
        }
        // 21610: the person replied STOP to Twilio. 21211 and 21614: not a mobile number.
        $code = is_int($body['code'] ?? null) ? $body['code'] : 0;
        throw new SendException('twilio_' . ($code ?: $status), !in_array($code, [21610, 21211, 21614], true));
    }

    public function isSimulated(): bool
    {
        return false;
    }

    /** Twilio signs the full address followed by the sorted fields. @param array<string, mixed> $fields */
    public static function validSignature(string $authToken, string $url, array $fields, string $signature): bool
    {
        ksort($fields);
        foreach ($fields as $name => $value) {
            $url .= $name . (is_string($value) ? $value : '');
        }

        return hash_equals(base64_encode(hash_hmac('sha1', $url, $authToken, true)), $signature);
    }
}
