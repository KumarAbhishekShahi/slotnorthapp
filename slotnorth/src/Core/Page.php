<?php

declare(strict_types=1);

namespace SlotNorth\Core;

/** What every template may need to know about the current page. */
final class Page
{
    /** @param array<string, mixed> $old values to put back into a form */
    public function __construct(
        public readonly string $locale,
        public readonly string $target,
        public readonly string $path,
        public readonly bool $localized,
        public readonly string $csrfToken = '',
        /** @var array{0: string, 1: string, 2: array<string, string|int>}|null key, kind and values */
        public readonly ?array $notice = null,
        public readonly array $old = [],
        /** @var array<string, array{0: string, 1: array<string, string|int>}> */
        public readonly array $errors = [],
        public readonly string $timezone = 'America/Toronto',
        public readonly ?Actor $actor = null,
        /** @var array<string, string> page wording for a form in a language that the app itself does not have */
        public readonly array $wording = [],
    ) {
    }
}
