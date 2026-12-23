<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use SlotNorth\Core\Input;

/** The F05 fields, shared by the public page and staff. */
final class WaitlistWishes
{
    public const MAX_DAYS = 90;
    public const PARTS = ['any', 'morning', 'afternoon', 'evening'];

    /**
     * @param list<int> $practitionerIds who offers the service
     * @return array{date_from: string, date_to: string, weekdays: list<string>, day_part: string, practitioner_id: int|null}
     */
    public static function read(Input $in, string $today, array $practitionerIds): array
    {
        $from = $in->date('date_from');
        $to = $in->date('date_to');
        if ($from !== '' && $to !== '') {
            if ($from < $today) {
                $from = $today;
            }
            if ($to < $from) {
                $in->fail('date_to', 'err.hours_order');
            } elseif ($to > (new DateTimeImmutable($from))->modify('+' . self::MAX_DAYS . ' days')->format('Y-m-d')) {
                $in->fail('date_to', 'wait.too_long', ['days' => self::MAX_DAYS]);
            }
        }
        $practitioner = $in->raw('practitioner');
        if ($practitioner !== '' && !in_array((int) $practitioner, $practitionerIds, true)) {
            $in->fail('practitioner', 'wait.not_offered');
        }

        return [
            'date_from' => $from, 'date_to' => $to,
            'weekdays' => $in->choices('weekdays', ['1', '2', '3', '4', '5', '6', '7'], true),
            'day_part' => $in->choice('day_part', self::PARTS),
            'practitioner_id' => $practitioner === '' ? null : (int) $practitioner,
        ];
    }
}
