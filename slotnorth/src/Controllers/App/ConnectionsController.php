<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\HttpException;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;

/** Sample connections, locations, the phrasebook, video visits and the calendar feed. Demo mode only. */
final class ConnectionsController extends Controller
{
    /** service => [picture, number of items a sample sync reports] */
    private const SERVICES = ['records' => ['hospital', 40], 'accounting' => ['bank', 18], 'insurers' => ['shield', 3], 'voice' => ['phone', 12], 'newsletter' => ['mail', 9]];

    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'connections');
        $feeds = [];
        foreach ($this->app->practitioners()->all($actor->clinicId) as $one) {
            $feeds[] = ['name' => $one['display_name'], 'address' => $this->app->config->string('app.url') . '/feed/' . $this->app->links()->make('feed', (string) $one['id'], 1, $this->app->clock()->timestamp() + 365 * 86400)];
        }

        return $this->page($request, 'app/connections', ['services' => self::SERVICES, 'connected' => $this->app->care()->connections($actor->clinicId), 'feeds' => $feeds]);
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'connections');
        $service = $request->input('service');
        if (!isset(self::SERVICES[$service])) {
            throw HttpException::notFound();
        }
        if ($request->input('action') === 'off') {
            $this->app->care()->disconnect($actor->clinicId, $service);

            return $this->done('/app/connections', 'connect.off_now');
        }
        $this->app->care()->connect($actor->clinicId, $service, self::SERVICES[$service][1], $this->app->clock()->sql());

        return $this->done('/app/connections', 'connect.synced_now');
    }

    public function locations(Request $request, array $params): Response
    {
        $actor = $this->actor($request);

        return $this->page($request, 'app/locations', ['locations' => array_map(fn (array $one, int $index) => $one + ['activity' => $this->app->demoExtras()->activity($index)], $rows = $this->app->care()->locations($actor->clinicId), array_keys($rows))]);
    }

    public function phrases(Request $request, array $params): Response
    {
        $this->require($request, 'phrases');
        $text = trim($request->queryText('text'));
        $found = null;
        if ($text !== '') {
            $result = $this->app->translator()->translate($text, '', 'en-CA');
            $found = $result->outcome === 'found' ? $result->text : null;
            foreach ($this->app->demoExtras()->phrases() as $row) {
                $found ??= in_array($text, $row, true) ? $row[0] : null;
            }
        }
        $samples = array_column($this->app->db()->all("SELECT source_text FROM demo_translations WHERE outcome = 'success' ORDER BY id"), 'source_text');

        return $this->page($request, 'app/phrases', ['phrases' => $this->app->demoExtras()->phrases(), 'text' => $text, 'found' => $found, 'samples' => $samples, 'languages' => ['en-CA' => 'English', 'fr-CA' => 'Français', 'es' => 'Español', 'pa' => 'ਪੰਜਾਬੀ', 'zh-Hans' => '简体中文', 'hi' => 'हिन्दी']]);
    }

    public function video(Request $request, array $params): Response
    {
        $actor = $this->actor($request);
        $visit = $this->found($this->app->appointments()->find($actor->clinicId, $this->id($params), $actor->onlyPractitioner()));
        $response = $this->page($request, 'my/video', ['visit' => $visit, 'person' => $visit['first_name'] . ' ' . $visit['last_name'], 'back' => '/app/appointments/' . $visit['id']]);
        $response->headers['Permissions-Policy'] = 'camera=(self), geolocation=(), microphone=(), payment=()';

        return $response;
    }

    /** A practitioner's visits for a phone or desktop calendar. Times only: no names and no services. */
    public function feed(Request $request, array $params): Response
    {
        $id = (int) $params['id'];
        $row = $this->app->links()->verify('feed', $params['id'], 1, $request->queryText('e'), $request->queryText('s')) ? $this->app->db()->row('SELECT clinic_id FROM practitioners WHERE id = :id', ['id' => $id]) : null;
        if ($row === null) {
            throw HttpException::notFound();
        }
        $now = $this->app->clock()->now();
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//SlotNorth//Demo//EN', 'X-WR-CALNAME:SlotNorth'];
        $stamp = static fn (string $time) => (new DateTimeImmutable($time, new DateTimeZone('UTC')))->format('Ymd\THis\Z');
        foreach ($this->app->appointments()->between($row['clinic_id'], $now->modify('-7 days')->format('Y-m-d H:i:s'), $now->modify('+60 days')->format('Y-m-d H:i:s'), $id) as $visit) {
            if ($visit['status'] !== 'cancelled') {
                array_push($lines, 'BEGIN:VEVENT', 'UID:' . $visit['public_id'] . '@slotnorth', 'DTSTAMP:' . $stamp($visit['updated_at']), 'DTSTART:' . $stamp($visit['starts_at']), 'DTEND:' . $stamp($visit['ends_at']), 'SUMMARY:' . $this->app->lang()->get('en-CA', 'connect.busy'), 'END:VEVENT');
            }
        }
        $lines[] = 'END:VCALENDAR';
        $response = new Response(200, implode("\r\n", $lines) . "\r\n");
        $response->headers['Content-Type'] = 'text/calendar; charset=utf-8';

        return $response;
    }
}
