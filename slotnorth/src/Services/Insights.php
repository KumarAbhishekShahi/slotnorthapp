<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/** Numbers behind the insights page. Counts only, no names. */
final class Insights
{
    private const GROUPS = ['completed', 'booked', 'cancelled', 'no_show'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array<string, mixed> */
    public function data(array $clinic): array
    {
        $db = $this->app->db();
        $id = $clinic['id'];
        $zone = new DateTimeZone($clinic['timezone']);
        $today = $this->app->clock()->now()->setTimezone($zone)->setTime(0, 0);
        $utc = new DateTimeZone('UTC');
        $from = $today->modify('-6 days');
        $until = $today->modify('+8 days');
        $days = [];
        for ($day = $from; $day < $until; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = array_fill_keys(self::GROUPS, 0);
        }
        $heat = [];
        for ($hour = 8; $hour <= 18; $hour++) {
            $heat[$hour] = array_fill(1, 7, 0);
        }
        $sources = ['online' => 0, 'staff' => 0, 'waitlist' => 0];
        foreach ($db->all('SELECT starts_at, status, source FROM appointments WHERE clinic_id = :clinic AND starts_at >= :from AND starts_at < :until', ['clinic' => $id, 'from' => $from->setTimezone($utc)->format(Clock::SQL), 'until' => $until->setTimezone($utc)->format(Clock::SQL)]) as $row) {
            $local = (new DateTimeImmutable($row['starts_at'], $utc))->setTimezone($zone);
            $days[$local->format('Y-m-d')][$row['status'] === 'arrived' ? 'booked' : $row['status']]++;
            $sources[$row['source']]++;
            if ($row['status'] !== 'cancelled' && isset($heat[(int) $local->format('G')])) {
                $heat[(int) $local->format('G')][(int) $local->format('N')]++;
            }
        }
        $money = $db->row("SELECT COALESCE(SUM(IF(status = 'paid', total_cents, 0)), 0) AS paid, COALESCE(SUM(IF(status = 'open', total_cents - covered_cents, 0)), 0) AS due, COALESCE(SUM(IF(status = 'open', 1, 0)), 0) AS unpaid FROM invoices WHERE clinic_id = :clinic", ['clinic' => $id]);
        $services = $db->all("SELECT s.name_en, s.name_fr, COUNT(*) AS total FROM appointments a JOIN services s ON s.id = a.service_id AND s.clinic_id = a.clinic_id WHERE a.clinic_id = :clinic AND a.status <> 'cancelled' GROUP BY s.id, s.name_en, s.name_fr ORDER BY total DESC LIMIT 6", ['clinic' => $id]);
        $stars = $db->row('SELECT AVG(stars) AS average, COUNT(*) AS total FROM visit_feedback WHERE clinic_id = :clinic', ['clinic' => $id]);

        return [
            'days' => $days,
            'groups' => self::GROUPS,
            'heat' => $heat,
            'sources' => $sources,
            'paid' => (int) $money['paid'],
            'due' => (int) $money['due'],
            'unpaid' => (int) $money['unpaid'],
            'services' => $services,
            'stars' => $stars['average'] === null ? null : round((float) $stars['average'], 1),
            'ratings' => (int) $stars['total'],
            'calls' => (int) $db->value('SELECT COUNT(*) FROM agent_calls WHERE clinic_id = :clinic', ['clinic' => $id]),
            'handled' => (int) $db->value("SELECT COUNT(*) FROM agent_calls WHERE clinic_id = :clinic AND outcome IN ('booked', 'moved', 'cancelled', 'waitlist', 'answered')", ['clinic' => $id]),
            'comments' => array_map(fn (array $row) => ['stars' => $row['stars'], 'text' => $row['comment_enc'] === null ? '' : (string) $this->app->crypto()->decrypt($row['comment_enc'])], $this->app->care()->feedback($id)),
        ];
    }
}
