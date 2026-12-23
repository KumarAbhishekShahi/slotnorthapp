<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** The signed-in person and the clinic they are working in. Loaded again on every request. */
final class Actor
{
    /** @param array<string, mixed> $clinic the clinic's row */
    public function __construct(
        public readonly int $userId,
        public readonly int $clinicId,
        public readonly string $role,
        public readonly ?int $practitionerId,
        public readonly array $clinic,
        public readonly string $name,
    ) {
    }

    /** Practitioners see only their own work. Null means no limit; 0 matches nothing. */
    public function onlyPractitioner(): ?int
    {
        return $this->role === 'practitioner' ? ($this->practitionerId ?? 0) : null;
    }

    public function isReadOnly(): bool
    {
        return in_array($this->clinic['status'], ['read_only', 'closed'], true);
    }
}
