<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use InvalidArgumentException;

/** Stored form: key version (1 byte), nonce (24 bytes), ciphertext. */
final class Crypto
{
    /** @param array<int, string> $keys version => 32 raw bytes. New values use the highest version. */
    public function __construct(#[\SensitiveParameter] private readonly array $keys)
    {
        foreach ($keys as $version => $key) {
            if ($version < 1 || $version > 255 || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                throw new InvalidArgumentException('Bad encryption key.');
            }
        }
        if ($keys === []) {
            throw new InvalidArgumentException('No encryption key.');
        }
    }

    public function encrypt(#[\SensitiveParameter] string $plain): string
    {
        $version = max(array_keys($this->keys));
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return chr($version) . $nonce . sodium_crypto_secretbox($plain, $nonce, $this->keys[$version]);
    }

    /** Null when the value was altered or its key is not available. */
    public function decrypt(string $stored): ?string
    {
        if (strlen($stored) < 1 + SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $key = $this->keys[ord($stored[0])] ?? null;
        if ($key === null) {
            return null;
        }
        $nonce = substr($stored, 1, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($stored, 1 + SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $key);

        return $plain === false ? null : $plain;
    }
}
