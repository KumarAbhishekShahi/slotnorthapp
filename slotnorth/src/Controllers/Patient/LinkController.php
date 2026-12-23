<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Patient;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Format;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;

/** Shared by pages that open from a signed link. */
abstract class LinkController extends Controller
{
    protected function signed(Request $request, string $purpose, string $publicId, int $version): bool
    {
        return $this->app->links()->verify($purpose, $publicId, $version, $request->queryText('e'), $request->queryText('s'));
    }

    /** @param array<string, mixed> $data */
    protected function patientPage(Request $request, array $clinic, string $template, array $data = [], ?Input $input = null, int $status = 200, array $wording = []): Response
    {
        return $this->app->page($request, 'pages/patient/' . $template, $data + ['clinic' => $clinic], $status, $input, 'layouts/patient', $clinic['timezone'], $wording);
    }

    /** With a clinic, its name and phone are shown. Without one, nothing about the link is revealed. */
    protected function badLink(Request $request, ?array $clinic = null): Response
    {
        if ($clinic === null) {
            return $this->app->page($request, 'pages/patient/bad_link_plain', [], 404);
        }

        return $this->patientPage($request, $clinic, 'bad_link', ['phone' => Format::phone($clinic['phone'])], null, 410);
    }

    protected function bookedLink(array $appointment, string $locale): string
    {
        return $this->app->messages()->link('/booked/', 'booked', $appointment['public_id'], $appointment['link_version'], Availability::unix($appointment['ends_at']), $locale);
    }

    /** The part after the domain, for redirects. */
    protected function local(string $url): string
    {
        return substr($url, strlen($this->app->config->string('app.url')));
    }

    protected function manageLink(array $appointment, string $locale): string
    {
        return $this->app->messages()->link('/m/', 'manage', $appointment['public_id'], $appointment['link_version'], Availability::unix($appointment['ends_at']), $locale);
    }
}
