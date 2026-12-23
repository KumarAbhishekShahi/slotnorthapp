<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\Clock;
use SlotNorth\Core\Ids;

/** {public_id}?e={expiry}&s={signature}. Links are never stored; they are made again when a message is sent. */
final class SignedLink
{
    public function __construct(
        #[\SensitiveParameter] private readonly string $key,
        private readonly Clock $clock,
    ) {
    }

    /** @param string $purpose fixed word such as "manage" or "form", so one link cannot open another page */
    public function make(string $purpose, string $publicId, int $linkVersion, int $expires): string
    {
        return $publicId . '?e=' . $expires . '&s=' . $this->sign($purpose, $publicId, $linkVersion, $expires);
    }

    public function verify(string $purpose, string $publicId, int $linkVersion, string $expires, string $signature): bool
    {
        if (preg_match('/^\d{1,12}$/D', $expires) !== 1) {
            return false;
        }
        $genuine = hash_equals($this->sign($purpose, $publicId, $linkVersion, (int) $expires), $signature);

        return $genuine && (int) $expires > $this->clock->timestamp();
    }

    /** True for a link that we made, even if it has ended. */
    public function isGenuine(string $purpose, string $publicId, int $linkVersion, string $expires, string $signature): bool
    {
        return preg_match('/^\d{1,12}$/D', $expires) === 1 && hash_equals($this->sign($purpose, $publicId, $linkVersion, (int) $expires), $signature);
    }

    private function sign(string $purpose, string $publicId, int $linkVersion, int $expires): string
    {
        return Ids::base64Url(hash_hmac('sha256', implode('|', [$purpose, $publicId, $linkVersion, $expires]), $this->key, true));
    }
}
