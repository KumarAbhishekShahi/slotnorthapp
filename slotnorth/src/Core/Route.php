<?php

declare(strict_types=1);

namespace SlotNorth\Core;

final class Route
{
    /** @var array<string, string> filled in by the router */
    public array $params = [];

    /**
     * @param array{0: class-string, 1: string} $handler
     * @param bool $localized the page also exists under /fr, and the address decides the language
     * @param list<string> $roles clinic roles allowed; empty means no sign-in needed
     * @param bool $csrf false only for webhooks, which check a signature instead
     * @param bool $linkPage opened from a signed link: no referrer is ever sent
     * @param bool $index search engines may list it
     * @param bool $ops platform admin page: allow-listed address and admin sign-in
     * @param bool $whenReadOnly this POST still works when the clinic is read-only or closed
     * @param bool $demoOnly the page exists only in demo mode
     */
    public function __construct(
        public readonly string $method,
        public readonly string $pattern,
        public readonly array $handler,
        public readonly bool $localized = false,
        public readonly array $roles = [],
        public readonly bool $csrf = true,
        public readonly bool $linkPage = false,
        public readonly bool $index = false,
        public readonly bool $ops = false,
        public readonly bool $whenReadOnly = false,
        public readonly bool $demoOnly = false,
    ) {
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        $route = clone $this;
        $route->params = $params;

        return $route;
    }
}
