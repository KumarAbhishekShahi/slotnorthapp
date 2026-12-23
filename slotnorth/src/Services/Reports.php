<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;

/** Counts only. No report holds a patient's name. */
final class Reports
{
    public const MAX_DAYS = 366;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * Figures for visits that start between two local dates, both included.
     *
     * @return array<string, mixed>
     */
    public function figures(array $clinic, string $from, string $to): array
    {
        $zone = $clinic['timezone'];
        $period = ['clinic' => $clinic['id'], 'from' => Availability::toUtc($from . ' 00:00', $zone), 'to' => Availability::toUtc($to . ' +1 day 00:00', $zone)];
        $people = $this->app->db()->all(
            "SELECT p.display_name AS name,
                    SUM(a.status = 'completed') AS completed, SUM(a.status = 'no_show') AS missed, SUM(a.status = 'cancelled') AS cancelled,
                    SUM(a.status = 'cancelled' AND a.late_cancel = 1) AS late, SUM(a.source = 'online') AS online
               FROM appointments a JOIN practitioners p ON p.id = a.practitioner_id AND p.clinic_id = a.clinic_id
              WHERE a.clinic_id = :clinic AND a.starts_at >= :from AND a.starts_at < :to GROUP BY p.id, p.display_name ORDER BY p.display_name",
            $period,
        );
        $people = array_map(static fn (array $row) => ['name' => $row['name']] + array_map('intval', array_diff_key($row, ['name' => 1])), $people);
        $sum = static fn (string $column) => array_sum(array_column($people, $column));
        $offers = $this->app->db()->row(
            "SELECT COUNT(DISTINCT freed_appointment_id) AS offered, COUNT(DISTINCT IF(status = 'accepted', freed_appointment_id, NULL)) AS refilled
               FROM waitlist_offers WHERE clinic_id = :clinic AND starts_at >= :from AND starts_at < :to",
            $period,
        );
        $forms = $this->app->db()->row(
            "SELECT COUNT(*) AS sent, COALESCE(SUM(f.submitted_at IS NOT NULL AND f.submitted_at <= a.starts_at), 0) AS submitted
               FROM form_assignments f JOIN appointments a ON a.id = f.appointment_id AND a.clinic_id = f.clinic_id
              WHERE f.clinic_id = :clinic AND f.status <> 'void' AND a.starts_at >= :from AND a.starts_at < :to",
            $period,
        );
        $rate = static fn (int $part, int $whole) => $whole === 0 ? null : $part / $whole;

        return [
            'people' => $people,
            'completed' => $sum('completed'),
            'missed' => $sum('missed'),
            'missed_rate' => $rate($sum('missed'), $sum('completed') + $sum('missed')),
            'offered' => (int) $offers['offered'],
            'refilled' => (int) $offers['refilled'],
            'refill_rate' => $rate((int) $offers['refilled'], (int) $offers['offered']),
            'forms_sent' => (int) $forms['sent'],
            'forms_submitted' => (int) $forms['submitted'],
            'form_rate' => $rate((int) $forms['submitted'], (int) $forms['sent']),
        ];
    }
}
