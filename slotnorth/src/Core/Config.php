<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** Reads config.php and refuses to start when a value is missing or unusable. */
final class Config
{
    private const ALWAYS = [
        'app.env', 'app.url', 'app.key', 'app.link_key', 'app.hash_key',
        'db.host', 'db.name', 'db.user', 'db.password',
        'mail.host', 'mail.port', 'mail.user', 'mail.password', 'mail.from',
    ];

    /** Section 8: "Unused in demo". */
    private const OUTSIDE_DEMO = [
        'twilio.account_sid', 'twilio.api_key', 'twilio.api_secret', 'twilio.auth_token', 'twilio.from_number',
        'stripe.secret_key', 'stripe.webhook_secret',
    ];

    /** The list from section 8. */
    public const EXTENSIONS = ['pdo_mysql', 'sodium', 'mbstring', 'intl', 'openssl', 'curl', 'gd', 'zip', 'fileinfo'];

    private const KEYS = ['app.key', 'app.link_key', 'app.hash_key'];

    /** @param array<string, mixed> $values */
    private function __construct(private readonly array $values)
    {
    }

    public static function load(string $file): self
    {
        self::requireServer(PHP_VERSION, get_loaded_extensions());
        if (!is_file($file)) {
            throw new ConfigException('config/config.php was not found. Copy config/config.example.php to config/config.php and fill it in.');
        }
        $values = require $file;
        if (!is_array($values)) {
            throw new ConfigException('config/config.php must return an array.');
        }

        return self::fromArray($values);
    }

    /** @param list<string> $loaded */
    public static function requireServer(string $version, array $loaded): void
    {
        if (version_compare($version, '8.3.0', '<')) {
            throw new ConfigException("PHP 8.3 or newer is needed. This server runs {$version}.");
        }
        $missing = array_diff(self::EXTENSIONS, array_map('strtolower', $loaded));
        if ($missing !== []) {
            throw new ConfigException('PHP extensions are missing: ' . implode(', ', $missing) . '. Turn them on in cPanel, "Select PHP Version".');
        }
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        $config = new self($values);
        $problems = $config->problems();
        if ($problems !== []) {
            throw new ConfigException('Configuration is incomplete. ' . implode(' ', $problems));
        }

        return $config;
    }

    public function get(string $key): mixed
    {
        $value = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }

        return $value;
    }

    public function string(string $key): string
    {
        $value = $this->get($key);
        if (!is_string($value) && !is_int($value)) {
            throw new ConfigException("Setting {$key} is not text.");
        }

        return (string) $value;
    }

    public function isDemo(): bool
    {
        return $this->get('app.env') === 'demo';
    }

    /** The raw 32 bytes of one of the three app keys. */
    public function key(string $name): string
    {
        return (string) base64_decode($this->string($name), true);
    }

    /** Scheme, host and port of app.url, in the form browsers send as Origin. */
    public function origin(): string
    {
        $parts = parse_url($this->string('app.url'));
        $origin = strtolower($parts['scheme'] . '://' . $parts['host']);

        return isset($parts['port']) ? $origin . ':' . $parts['port'] : $origin;
    }

    /** @return list<string> */
    private function problems(): array
    {
        $problems = [];
        $env = $this->get('app.env');
        $required = $env === 'demo' ? self::ALWAYS : [...self::ALWAYS, ...self::OUTSIDE_DEMO];
        foreach ($required as $key) {
            $value = $this->get($key);
            if ((!is_string($value) && !is_int($value)) || trim((string) $value) === '') {
                $problems[$key] = "Missing: {$key}.";
            }
        }
        if (!isset($problems['app.env']) && !in_array($env, ['demo', 'pilot', 'live'], true)) {
            $problems['app.env'] = 'app.env must be demo, pilot or live.';
        }
        if (!isset($problems['app.url'])) {
            $url = $this->string('app.url');
            $local = preg_match('~^http://(localhost|127\.0\.0\.1)(:\d+)?$~', $url) === 1;
            if (!$local && preg_match('~^https://[a-z0-9.-]+(:\d+)?$~i', $url) !== 1) {
                $problems['app.url'] = 'app.url must look like https://example.ca, with no final slash.';
            }
        }
        $seen = [];
        foreach (self::KEYS as $key) {
            if (isset($problems[$key])) {
                continue;
            }
            $raw = base64_decode($this->string($key), true);
            if ($raw === false || strlen($raw) !== 32) {
                $problems[$key] = "{$key} must be a key made by cli.php key:make.";
            } elseif (in_array($raw, $seen, true)) {
                $problems[$key] = "{$key} must be different from the other keys.";
            } else {
                $seen[] = $raw;
            }
        }
        if (!is_array($this->get('ops.allowed_ips'))) {
            $problems['ops.allowed_ips'] = 'Missing: ops.allowed_ips (a list, which may be empty).';
        }

        return array_values($problems);
    }
}
