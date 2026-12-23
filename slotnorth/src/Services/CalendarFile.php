<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/** Reads busy times from an .ics file. Titles and every other detail are ignored, never returned. */
final class CalendarFile
{
    private const DAYS = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
    private const MOST = 3000;

    /**
     * @return list<array{0: int, 1: int}>|null start and end timestamps between two moments, or null when it is not a calendar
     */
    public static function busy(string $text, string $clinicZone, int $from, int $until): ?array
    {
        $text = (string) preg_replace("/\r?\n[ \t]/", '', $text);
        if (!str_contains($text, 'BEGIN:VCALENDAR') || preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $text, $blocks) === false) {
            return null;
        }
        $zone = new DateTimeZone($clinicZone);
        $events = [];
        $moved = [];
        foreach ($blocks[1] as $block) {
            $event = self::event($block, $zone);
            if ($event === null) {
                continue;
            }
            if ($event['replaces'] !== null) {
                $moved[$event['uid']][] = $event['replaces'];
            }
            $events[] = $event;
        }
        $busy = [];
        foreach ($events as $event) {
            if (!$event['busy']) {
                continue;
            }
            $skip = [...$event['except'], ...($event['replaces'] === null ? $moved[$event['uid']] ?? [] : [])];
            foreach (self::repeat($event, $until) as $start) {
                $time = $start->getTimestamp();
                $end = $event['whole_days'] > 0 ? $start->modify('+' . $event['whole_days'] . ' days')->getTimestamp() : $time + $event['seconds'];
                if ($end > $from && $time < $until && $end > $time && !in_array($time, $skip, true)) {
                    $busy[] = [$time, $end];
                    if (count($busy) >= self::MOST) {
                        break 2;
                    }
                }
            }
        }
        sort($busy);

        return $busy;
    }

    /** @return array<string, mixed>|null */
    private static function event(string $block, DateTimeZone $zone): ?array
    {
        $fields = ['EXDATE' => []];
        foreach (preg_split('/\r?\n/', trim($block)) ?: [] as $line) {
            if (preg_match('/^([A-Z\-]+)((?:;[^:"]*(?:"[^"]*")?)*):(.*)$/', $line, $found) === 1) {
                if ($found[1] === 'EXDATE') {
                    $fields['EXDATE'][] = [$found[2], $found[3]];
                } else {
                    $fields[$found[1]] ??= [$found[2], $found[3]];
                }
            }
        }
        $start = isset($fields['DTSTART']) ? self::moment(...[...$fields['DTSTART'], $zone]) : null;
        if ($start === null) {
            return null;
        }
        $allDay = preg_match('/^\d{8}$/', trim($fields['DTSTART'][1])) === 1;
        $end = isset($fields['DTEND']) ? self::moment(...[...$fields['DTEND'], $zone]) : null;
        if ($end === null && isset($fields['DURATION'])) {
            try {
                $end = $start->add(new DateInterval(ltrim($fields['DURATION'][1], '+-')));
            } catch (Exception) {
                $end = null;
            }
        }
        $end ??= $allDay ? $start->modify('+1 day') : $start;
        $except = [];
        foreach ($fields['EXDATE'] as [$options, $list]) {
            foreach (explode(',', $list) as $value) {
                $except[] = self::moment($options, $value, $zone)?->getTimestamp();
            }
        }

        return [
            'uid' => $fields['UID'][1] ?? '',
            'start' => $start,
            'seconds' => $end->getTimestamp() - $start->getTimestamp(),
            'whole_days' => $allDay ? max(1, (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400)) : 0,
            'rule' => $fields['RRULE'][1] ?? null,
            'except' => array_filter($except),
            'replaces' => isset($fields['RECURRENCE-ID']) ? self::moment(...[...$fields['RECURRENCE-ID'], $zone])?->getTimestamp() : null,
            'busy' => ($fields['STATUS'][1] ?? '') !== 'CANCELLED' && ($fields['TRANSP'][1] ?? '') !== 'TRANSPARENT',
        ];
    }

    private static function moment(string $options, string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (preg_match('/^(\d{8})(?:T(\d{6})(Z)?)?$/', trim($value), $found) !== 1) {
            return null;
        }
        if (isset($found[3])) {
            $zone = new DateTimeZone('UTC');
        } elseif (preg_match('/TZID="?([^";:]+)"?/', $options, $named) === 1) {
            try {
                $zone = new DateTimeZone($named[1]);
            } catch (Exception) {
                // Outlook writes its own zone names. The clinic's zone is the best guess.
            }
        }
        $moment = DateTimeImmutable::createFromFormat('!YmdHis', $found[1] . (($found[2] ?? '') ?: '000000'), $zone);

        return $moment === false ? null : $moment;
    }

    /** @return iterable<DateTimeImmutable> */
    private static function repeat(array $event, int $until): iterable
    {
        if ($event['rule'] === null) {
            yield $event['start'];

            return;
        }
        parse_str(str_replace(';', '&', $event['rule']), $rule);
        $every = max(1, (int) ($rule['INTERVAL'] ?? 1));
        $count = isset($rule['COUNT']) ? (int) $rule['COUNT'] : self::MOST;
        $end = isset($rule['UNTIL']) ? min($until, self::moment('', (string) $rule['UNTIL'], $event['start']->getTimezone())?->modify(strlen((string) $rule['UNTIL']) === 8 ? '+1 day' : '+1 second')->getTimestamp() ?? $until) : $until;
        $unit = ['DAILY' => 'days', 'WEEKLY' => 'weeks', 'MONTHLY' => 'months', 'YEARLY' => 'years'][$rule['FREQ'] ?? ''] ?? null;
        if ($unit === null) {
            yield $event['start'];

            return;
        }
        $weekdays = [];
        foreach (explode(',', (string) ($rule['BYDAY'] ?? '')) as $day) {
            $weekdays[] = self::DAYS[$day] ?? null;
        }
        $weekdays = array_filter($weekdays);
        sort($weekdays);
        $start = $event['start'];
        $given = 0;
        for ($i = 0; $i < self::MOST && $given < $count; $i++) {
            $base = $start->modify('+' . ($i * $every) . ' ' . $unit);
            if (in_array($unit, ['months', 'years'], true) && $base->format('d') !== $start->format('d')) {
                continue; // February has no 31st.
            }
            $dates = [$base];
            if ($unit === 'weeks' && $weekdays !== []) {
                $monday = $base->modify('-' . ((int) $base->format('N') - 1) . ' days');
                $dates = array_map(static fn (int $day) => $monday->modify('+' . ($day - 1) . ' days'), $weekdays);
            } elseif ($unit === 'days' && $weekdays !== [] && !in_array((int) $base->format('N'), $weekdays, true)) {
                continue;
            }
            foreach ($dates as $date) {
                if ($date < $start) {
                    continue;
                }
                if ($date->getTimestamp() >= $end || $given >= $count) {
                    return;
                }
                $given++;
                yield $date;
            }
        }
    }
}
