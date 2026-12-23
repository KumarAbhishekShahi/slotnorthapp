<?php

declare(strict_types=1);

namespace SlotNorth\Security;

interface SessionStore
{
    /** @return array<string, mixed> */
    public function open(): array;

    /** @param array<string, mixed> $data */
    public function close(array $data): void;

    /** Gives the session a new ID and deletes the old one. */
    public function regenerate(): void;
}
