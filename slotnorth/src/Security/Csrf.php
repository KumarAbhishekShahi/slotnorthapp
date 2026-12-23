<?php

declare(strict_types=1);

namespace SlotNorth\Security;

use SlotNorth\Core\Request;

final class Csrf
{
    public function __construct(private readonly string $origin)
    {
    }

    /**
     * False when a browser says the form came from another site.
     *
     * Browsers send "Origin: null" from pages with "Referrer-Policy: no-referrer", which section 9
     * requires on link pages. Those are accepted only when Sec-Fetch-Site does not contradict them,
     * and the token is still checked afterwards.
     */
    public function sameOrigin(Request $request): bool
    {
        $fetchSite = strtolower($request->header('sec-fetch-site'));
        if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true)) {
            return false;
        }
        $origin = strtolower($request->header('origin'));

        return $origin === '' || $origin === 'null' || $origin === $this->origin;
    }

    public function validToken(Request $request, Session $session): bool
    {
        return hash_equals($session->csrfToken(), $request->input('_csrf'));
    }
}
