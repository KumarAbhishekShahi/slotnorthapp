<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;

/** Ends after 30 minutes without use, or 12 hours in total. */
final class Session
{
    public const IDLE_SECONDS = 1800;
    public const ABSOLUTE_SECONDS = 43200;

    private const INPUT_SECONDS = 600;
    private const INPUT_MAX_BYTES = 200_000;

    /** @var array<string, mixed>|null */
    private ?array $data = null;

    public function __construct(
        private readonly SessionStore $store,
        private readonly Clock $clock,
        private readonly Crypto $crypto,
    ) {
    }

    public function start(): void
    {
        if ($this->data !== null) {
            return;
        }
        $this->data = $this->store->open();
        $now = $this->clock->timestamp();
        $created = $this->data['created'] ?? null;
        $seen = $this->data['seen'] ?? null;
        if (!is_int($created) || !is_int($seen)) {
            $this->reset();
        } elseif ($now - $seen > self::IDLE_SECONDS || $now - $created > self::ABSOLUTE_SECONDS) {
            $this->store->regenerate();
            $this->reset();
        }
        $this->data['seen'] = $now;
    }

    public function isStarted(): bool
    {
        return $this->data !== null;
    }

    public function close(): void
    {
        if ($this->data !== null) {
            $this->store->close($this->data);
            $this->data = null;
        }
    }

    public function get(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    public function set(string $name, mixed $value): void
    {
        $this->data[$name] = $value;
    }

    public function csrfToken(): string
    {
        return $this->data['csrf'] ??= Ids::token();
    }

    /** At sign-in and role change: new ID, new form token, new 12-hour limit. */
    public function signIn(int $userId, ?int $clinicId, int $sessionVersion): void
    {
        $this->store->regenerate();
        $this->reset();
        $this->data = ['user_id' => $userId, 'clinic_id' => $clinicId, 'session_version' => $sessionVersion] + $this->data;
    }

    public function signOut(): void
    {
        $this->store->regenerate();
        $this->reset();
    }

    /**
     * Shown once, on the next page. $key is a language key and $kind an alert style.
     *
     * @param array<string, string|int> $params
     */
    public function setNotice(string $key, string $kind = 'warning', array $params = []): void
    {
        $this->set('notice', [$key, $kind, $params]);
    }

    /** @return array{0: string, 1: string, 2: array<string, string|int>}|null */
    public function takeNotice(): ?array
    {
        $notice = $this->get('notice');
        unset($this->data['notice']);

        return is_array($notice) ? $notice : null;
    }

    public function remove(string $name): void
    {
        unset($this->data[$name]);
    }

    /**
     * Keeps a half-completed form for the next time $path is shown. It may hold patient details,
     * so it is encrypted, used once, and never includes passwords or codes.
     *
     * @param array<string, mixed> $post
     */
    public function keepInput(string $path, array $post): void
    {
        $keep = [];
        foreach ($post as $name => $value) {
            if (in_array($name, ['_csrf', 'return', 'locale'], true) || preg_match('/password|(^|_)code$|token|secret/i', (string) $name) === 1) {
                continue;
            }
            if (is_string($value) && mb_check_encoding($value, 'UTF-8')) {
                $keep[$name] = $value;
            } elseif (is_array($value)) {
                $keep[$name] = array_values(array_filter($value, static fn ($item) => is_string($item) && mb_check_encoding($item, 'UTF-8')));
            }
        }
        $json = json_encode(['path' => $path, 'until' => $this->clock->timestamp() + self::INPUT_SECONDS, 'values' => $keep], JSON_THROW_ON_ERROR);
        if ($keep !== [] && strlen($json) <= self::INPUT_MAX_BYTES) {
            $this->set('input', base64_encode($this->crypto->encrypt($json)));
        }
    }

    /** @return array<string, mixed> */
    public function takeInput(string $path): array
    {
        $stored = $this->get('input');
        unset($this->data['input']);
        if (!is_string($stored)) {
            return [];
        }
        $json = $this->crypto->decrypt((string) base64_decode($stored, true));
        $input = $json === null ? null : json_decode($json, true);
        if (!is_array($input) || $input['path'] !== $path || $input['until'] < $this->clock->timestamp()) {
            return [];
        }

        return $input['values'];
    }

    private function reset(): void
    {
        $now = $this->clock->timestamp();
        $this->data = ['created' => $now, 'seen' => $now];
    }
}
