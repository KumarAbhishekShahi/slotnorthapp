<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\Public;

use DateTimeImmutable;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Input;
use SlotNorth\Core\LocalePath;
use SlotNorth\Core\Markup;
use SlotNorth\Core\Page;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;

/** Page B1: services and open times. */
final class ClinicController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $clinic = $this->clinic($params['slug']);
        $data = $this->choices($request, $clinic);
        if ($data['open'] && $data['service'] !== null) {
            $data += $this->week($request, $clinic, $data);
        }
        $response = $this->app->page($request, 'pages/patient/clinic', $data + [
            'clinic' => $clinic,
            'title' => $this->t($request, 'seo.clinic.title', ['clinic' => $clinic['name'], 'city' => (string) $clinic['city']]),
        ], layout: 'layouts/patient', timezone: $clinic['timezone']);
        if ($clinic['status'] !== 'live' || $clinic['search_indexing'] !== 1 || $request->query !== []) {
            $response->headers['X-Robots-Tag'] = 'noindex';
        }

        return $response;
    }

    /** The same week as JSON, with ready-made HTML for the page. */
    public function times(Request $request, array $params): Response
    {
        $this->limit($request, 'times', 120, 60);
        $clinic = $this->clinic($params['slug']);
        $data = $this->choices($request, $clinic);
        if (!$data['open'] || $data['service'] === null) {
            throw HttpException::notFound();
        }
        $week = $this->week($request, $clinic, $data);
        $french = LocalePath::split($request->path)[0];
        $page = new Page($request->attributes['locale'], '/', '/c/' . $clinic['slug'], $french, timezone: $clinic['timezone']);
        $response = new Response(200, json_encode([
            'zone' => $clinic['timezone'],
            'days' => array_map(static fn (array $times) => array_map(static fn (int $time) => gmdate('Y-m-d\TH:i:s\Z', $time), array_keys($times)), $week['days']),
            'next' => $week['next'],
            'html' => $this->app->view()->fragment($page, 'times', $data + $week + ['clinic' => $clinic]),
        ], JSON_THROW_ON_ERROR));
        $response->headers['Content-Type'] = 'application/json; charset=utf-8';

        return $response;
    }

    public function logo(Request $request, array $params): Response
    {
        $clinic = $this->clinic($params['slug']);
        $file = $this->app->storage('logos/' . basename((string) $clinic['logo_path']));
        if ($clinic['logo_path'] === null || !is_file($file)) {
            throw HttpException::notFound();
        }
        $response = new Response(200, (string) file_get_contents($file));
        $response->headers['Content-Type'] = 'image/png';
        $response->headers['Cache-Control'] = 'public, max-age=86400';

        return $response;
    }

    /** @return array<string, mixed> */
    private function clinic(string $slug): array
    {
        $clinic = $this->found($this->app->clinics()->findBySlug($slug));
        if ($clinic['status'] === 'closed') {
            throw HttpException::notFound();
        }

        return $clinic;
    }

    /** @return array<string, mixed> what the visitor has chosen so far */
    private function choices(Request $request, array $clinic): array
    {
        $services = $this->app->services()->online($clinic['id']);
        $service = null;
        foreach ($services as $one) {
            if ((string) $one['id'] === $request->queryText('service') || count($services) === 1) {
                $service = $one;
            }
        }
        $practitioners = $service === null ? [] : $this->app->practitioners()->forService($clinic['id'], $service['id'], true);
        $chosen = null;
        foreach ($practitioners as $one) {
            if ((string) $one['id'] === $request->queryText('practitioner')) {
                $chosen = $one['id'];
            }
        }
        // Before publishing, the clinic's own staff can see the page and make a test booking.
        $preview = $clinic['status'] === 'setup' && $this->app->session()->get('clinic_id') === $clinic['id'];

        return [
            'open' => $clinic['status'] === 'live' || $preview,
            'preview' => $preview,
            'services' => $services,
            'service' => $service,
            'practitioners' => $practitioners,
            'practitioner' => $chosen,
        ];
    }

    /** @return array<string, mixed> */
    private function week(Request $request, array $clinic, array $data): array
    {
        $availability = $this->app->availability();
        $today = $availability->today($clinic);
        $last = (new DateTimeImmutable($today))->modify('+' . $clinic['max_days_ahead'] . ' days')->format('Y-m-d');
        $from = $request->queryText('from');
        if (!Input::isDate($from) || $from < $today || $from > $last) {
            $from = $today;
        }
        $ids = $data['practitioner'] === null ? array_column($data['practitioners'], 'id') : [$data['practitioner']];
        $days = $availability->openTimes($clinic, $data['service'], $ids, $from, 7);
        $empty = array_filter($days) === [];
        $later = (new DateTimeImmutable($from))->modify('+7 days')->format('Y-m-d');
        $earlier = max($today, (new DateTimeImmutable($from))->modify('-7 days')->format('Y-m-d'));
        $next = $empty ? $availability->next($clinic, $data['service'], $ids, $later) : null;

        return [
            'days' => $days,
            'empty' => $empty,
            'from' => $from,
            'next' => $next === null ? null : Availability::sql($next),
            'next_date' => $next === null ? null : (new DateTimeImmutable('@' . $next))->setTimezone(new \DateTimeZone($clinic['timezone']))->format('Y-m-d'),
            'earlier' => $from > $today ? $earlier : null,
            'later' => $later <= $last ? $later : null,
        ];
    }
}
