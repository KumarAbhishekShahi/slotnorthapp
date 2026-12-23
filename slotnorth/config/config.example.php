<?php

declare(strict_types=1);

// Copy this file to config.php, fill in every value and set its permission to 600.
// The app stops with a clear message in storage/logs if a value is missing.

return [
    'app' => [
        'env' => 'demo', // demo, pilot or live
        'url' => 'https://slotnorth.example', // no final slash
        // Run "php cron/cli.php key:make" three times. Keep copies in a password manager.
        // If app.key is lost, form answers cannot be recovered.
        'key' => '',
        // To change app.key later, move the present key to the end of this list first and keep the order.
        // Backups made before the change can only be restored with the key of that time.
        'old_keys' => [],
        'link_key' => '',
        'hash_key' => '',
    ],
    'db' => [
        'host' => 'localhost',
        'name' => '',
        'user' => '',
        'password' => '',
    ],
    'mail' => [
        'host' => '',
        'port' => 587,
        'user' => '',
        'password' => '',
        'from' => '',
    ],
    // Not used while app.env is demo.
    'twilio' => [
        'account_sid' => '',
        'api_key' => '',
        'api_secret' => '',
        'auth_token' => '', // checks the signature on incoming webhooks
        'from_number' => '', // like +16135550123
    ],
    // Not used while app.env is demo.
    'stripe' => [
        'secret_key' => '',
        'webhook_secret' => '',
    ],
    'ops' => [
        'allowed_ips' => [], // addresses that may open the platform admin pages
    ],
];
