<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use DateTimeImmutable;
use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Csv;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Reports;

/** Page C14. */
final class ReportsController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'reports');
        [$from, $to, $problem] = $this->period($request, $actor->clinic);
        $today = new DateTimeImmutable($this->app->availability()->today($actor->clinic));
        $presets = [];
        foreach ([7, 30, 90] as $days) {
            $presets[$days] = $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        }

        return $this->page($request, 'app/reports', ['from' => $from, 'to' => $to, 'today' => $today->format('Y-m-d'), 'presets' => $presets, 'figures' => $this->app->reports()->figures($actor->clinic, $from, $to), 'problem' => $problem]);
    }

    public function csv(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'reports');
        [$from, $to] = $this->period($request, $actor->clinic);
        $figures = $this->app->reports()->figures($actor->clinic, $from, $to);
        $t = fn (string $key) => $this->t($request, $key);
        $percent = static fn (?float $rate) => $rate === null ? '' : round($rate * 100, 1);
        $rows = [
            [$t('reports.from'), $from], [$t('reports.to'), $to], [],
            [$t('reports.completed'), $figures['completed']], [$t('reports.missed'), $figures['missed']],
            [$t('reports.missed_rate') . ' %', $percent($figures['missed_rate'])],
            [$t('reports.offered'), $figures['offered']], [$t('reports.refilled'), $figures['refilled']], [$t('reports.refill_rate') . ' %', $percent($figures['refill_rate'])],
            [$t('reports.forms_sent'), $figures['forms_sent']], [$t('reports.forms_submitted'), $figures['forms_submitted']], [$t('reports.form_rate') . ' %', $percent($figures['form_rate'])],
            [], [$t('f.practitioner'), $t('reports.completed'), $t('reports.missed'), $t('reports.cancelled'), $t('reports.late'), $t('reports.online')],
        ];
        foreach ($figures['people'] as $row) {
            $rows[] = array_values($row);
        }
        $this->audit($request, 'report.downloaded', 'clinic', $actor->clinicId);

        return Csv::response($rows, "report-{$from}-{$to}.csv");
    }

    /** @return array{0: string, 1: string, 2: bool} */
    private function period(Request $request, array $clinic): array
    {
        $today = $this->app->availability()->today($clinic);
        $to = Input::isDate($request->queryText('to')) ? $request->queryText('to') : $today;
        $from = Input::isDate($request->queryText('from')) ? $request->queryText('from') : (new DateTimeImmutable($to))->modify('-29 days')->format('Y-m-d');
        $first = (new DateTimeImmutable($to))->modify('-' . (Reports::MAX_DAYS - 1) . ' days')->format('Y-m-d');
        if ($from > $to || $from < $first) {
            return [$from > $to ? $to : $first, $to, true];
        }

        return [$from, $to, false];
    }
}
