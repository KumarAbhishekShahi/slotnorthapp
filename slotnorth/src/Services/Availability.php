<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Clock;

/**
 * Open times, as section 8 describes: weekly hours turned into UTC for each date, plus extra periods,
 * minus closures, appointments with their buffer, and open waitlist offers. Works in whole seconds.
 */
final class Availability
{
    public const STEP = 900;

    public function __construct(private readonly App $app)
    {
    }

    /**
     * @param array<string, mixed> $clinic
     * @param array<string, mixed> $service
     * @param list<int> $practitionerIds
     * @param string $from first local date, YYYY-MM-DD
     * @param bool $public applies the minimum notice and booking window
     * @return array<string, array<int, int>> local date => start (timestamp) => practitioner
     */
    public function openTimes(array $clinic, array $service, array $practitionerIds, string $from, int $days, bool $public = true, int $ignoreAppointment = 0, int $ignoreOffer = 0): array
    {
        $zone = new DateTimeZone($clinic['timezone']);
        $now = $this->app->clock()->now();
        $earliest = $public ? $now->getTimestamp() + $clinic['min_notice_minutes'] * 60 : $now->getTimestamp();
        $lastDate = $now->setTimezone($zone)->modify('+' . $clinic['max_days_ahead'] . ' days')->format('Y-m-d');
        $free = $this->freePeriods($clinic, $practitionerIds, $from, $days, $ignoreAppointment, $ignoreOffer);
        $length = $service['duration_min'] * 60 + $service['buffer_min'] * 60;
        $result = [];
        foreach (self::dates($from, $days) as $date) {
            $result[$date] = [];
        }
        foreach ($practitionerIds as $practitionerId) {
            foreach ($free[$practitionerId] ?? [] as [$start, $end]) {
                $time = (int) (ceil(max($start, $earliest) / self::STEP) * self::STEP);
                for (; $time + $length <= $end; $time += self::STEP) {
                    $date = (new DateTimeImmutable('@' . $time))->setTimezone($zone)->format('Y-m-d');
                    if (isset($result[$date]) && (!$public || $date <= $lastDate)) {
                        $result[$date][$time] ??= $practitionerId;
                    }
                }
            }
        }
        foreach ($result as &$times) {
            ksort($times);
        }

        return $result;
    }

    /** Is this exact start open for this person? */
    public function isOpen(array $clinic, array $service, int $practitionerId, int $start, bool $public = true, int $ignoreAppointment = 0, int $ignoreOffer = 0): bool
    {
        $date = (new DateTimeImmutable('@' . $start))->setTimezone(new DateTimeZone($clinic['timezone']))->format('Y-m-d');

        return isset($this->openTimes($clinic, $service, [$practitionerId], $date, 1, $public, $ignoreAppointment, $ignoreOffer)[$date][$start]);
    }

    /** @return int|null the first open start from a date on */
    public function next(array $clinic, array $service, array $practitionerIds, string $from): ?int
    {
        foreach ($this->openTimes($clinic, $service, $practitionerIds, $from, $clinic['max_days_ahead'] + 1) as $times) {
            if ($times !== []) {
                return array_key_first($times);
            }
        }

        return null;
    }

    /** @return array<int, int> up to $count starts nearest to a moment => practitioner */
    public function closest(array $clinic, array $service, array $practitionerIds, int $wanted, int $count): array
    {
        $zone = new DateTimeZone($clinic['timezone']);
        $day = (new DateTimeImmutable('@' . $wanted))->setTimezone($zone);
        $all = [];
        foreach ([[-7, 15], [-7, $clinic['max_days_ahead'] + 14]] as [$back, $days]) {
            $all = [];
            foreach ($this->openTimes($clinic, $service, $practitionerIds, $day->modify("{$back} days")->format('Y-m-d'), $days) as $times) {
                $all += $times;
            }
            if (count($all) >= $count) {
                break;
            }
        }
        uksort($all, static fn (int $a, int $b) => abs($a - $wanted) <=> abs($b - $wanted) ?: $a <=> $b);
        $all = array_slice($all, 0, $count, true);
        ksort($all);

        return $all;
    }

    /**
     * Free periods for each practitioner, without regard to any service.
     *
     * @param list<int> $practitionerIds
     * @return array<int, list<array{0: int, 1: int}>>
     */
    public function freePeriods(array $clinic, array $practitionerIds, string $from, int $days, int $ignoreAppointment = 0, int $ignoreOffer = 0): array
    {
        $clinicId = $clinic['id'];
        $zone = new DateTimeZone($clinic['timezone']);
        $dates = self::dates($from, $days);
        $first = (new DateTimeImmutable($from . ' 00:00', $zone))->getTimestamp();
        $last = (new DateTimeImmutable(end($dates) . ' 00:00', $zone))->modify('+1 day')->getTimestamp();
        [$sqlFrom, $sqlTo] = [self::sql($first), self::sql($last)];

        $rules = [];
        foreach ($this->app->hours()->rules($clinicId) as $rule) {
            $rules[$rule['practitioner_id']][$rule['weekday']][] = [$rule['start_local'], $rule['end_local']];
        }
        $extra = $busy = $closedForAll = [];
        foreach ($this->app->hours()->exceptions($clinicId, $sqlFrom, $sqlTo) as $row) {
            $period = [self::unix($row['starts_at']), self::unix($row['ends_at'])];
            if ($row['kind'] === 'closed') {
                $row['practitioner_id'] === null ? $closedForAll[] = $period : $busy[$row['practitioner_id']][] = $period;
            } else {
                foreach ($row['practitioner_id'] === null ? $practitionerIds : [$row['practitioner_id']] as $id) {
                    $extra[$id][] = [max($period[0], $first), min($period[1], $last)];
                }
            }
        }
        foreach ($this->app->appointments()->busy($clinicId, $sqlFrom, $sqlTo) as $row) {
            if ($row['id'] !== $ignoreAppointment) {
                $busy[$row['practitioner_id']][] = [self::unix($row['starts_at']), self::unix($row['blocks_until'])];
            }
        }
        foreach ($this->app->waitlistEntries()->openOffers($clinicId, $sqlFrom, $sqlTo, $this->app->clock()->sql()) as $row) {
            if ($row['id'] !== $ignoreOffer) {
                $busy[$row['practitioner_id']][] = [self::unix($row['starts_at']), self::unix($row['blocks_until'])];
            }
        }

        $free = [];
        foreach ($practitionerIds as $id) {
            $periods = $extra[$id] ?? [];
            foreach ($dates as $date) {
                $weekday = (int) (new DateTimeImmutable($date))->format('N');
                foreach ($rules[$id][$weekday] ?? [] as [$start, $end]) {
                    // The zone decides what a local time means on days when clocks change.
                    $periods[] = [(new DateTimeImmutable("$date $start", $zone))->getTimestamp(), (new DateTimeImmutable("$date $end", $zone))->getTimestamp()];
                }
            }
            $free[$id] = self::subtract(self::merge($periods), [...($busy[$id] ?? []), ...$closedForAll]);
        }

        return $free;
    }

    /** @param list<array{0: int, 1: int}> $periods @return list<array{0: int, 1: int}> */
    private static function merge(array $periods): array
    {
        sort($periods);
        $merged = [];
        foreach ($periods as [$start, $end]) {
            if ($end <= $start) {
                continue;
            }
            $previous = count($merged) - 1;
            if ($previous >= 0 && $start <= $merged[$previous][1]) {
                $merged[$previous][1] = max($merged[$previous][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    /**
     * @param list<array{0: int, 1: int}> $periods
     * @param list<array{0: int, 1: int}> $taken
     * @return list<array{0: int, 1: int}>
     */
    private static function subtract(array $periods, array $taken): array
    {
        $taken = self::merge($taken);
        $left = [];
        foreach ($periods as [$start, $end]) {
            foreach ($taken as [$from, $to]) {
                if ($to <= $start || $from >= $end) {
                    continue;
                }
                if ($from > $start) {
                    $left[] = [$start, $from];
                }
                $start = $to;
                if ($start >= $end) {
                    break;
                }
            }
            if ($start < $end) {
                $left[] = [$start, $end];
            }
        }

        return $left;
    }

    /** @return list<string> */
    public static function dates(string $from, int $days): array
    {
        $date = new DateTimeImmutable($from . ' 12:00', new DateTimeZone('UTC'));
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $date->modify("+{$i} days")->format('Y-m-d');
        }

        return $dates;
    }

    public static function unix(string $utc): int
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp();
    }

    public static function sql(int $time): string
    {
        return gmdate(Clock::SQL, $time);
    }

    /** A local date and time in a zone, as stored. */
    public static function toUtc(string $local, string $zone): string
    {
        return self::sql((new DateTimeImmutable($local, new DateTimeZone($zone)))->getTimestamp());
    }

    /** Today's date where the clinic is. */
    public function today(array $clinic): string
    {
        return $this->app->clock()->now()->setTimezone(new DateTimeZone($clinic['timezone']))->format('Y-m-d');
    }
}
