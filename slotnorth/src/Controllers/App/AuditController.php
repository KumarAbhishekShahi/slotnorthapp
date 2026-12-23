<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Actor;
use SlotNorth\Core\Csv;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Availability;

/** Page C17. */
final class AuditController extends Controller
{
    private const PER_PAGE = 50;
    private const MOST_IN_CSV = 20000;

    public function show(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'audit');
        $page = max(1, min(100000, (int) $request->queryText('page')));
        $rows = $this->app->auditRows()->search($actor->clinicId, $this->filters($request, $actor), self::PER_PAGE + 1, ($page - 1) * self::PER_PAGE);

        return $this->page($request, 'app/audit', [
            'rows' => array_slice($rows, 0, self::PER_PAGE),
            'more' => count($rows) > self::PER_PAGE,
            'page_number' => $page,
            'people' => $this->app->memberships()->people($actor->clinicId),
            'actions' => $this->app->auditRows()->actions($actor->clinicId),
            'values' => ['user' => $request->queryText('user'), 'action' => $request->queryText('action'), 'patient' => $request->queryText('patient'), 'from' => $request->queryText('from'), 'to' => $request->queryText('to')],
        ]);
    }

    public function csv(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'audit');
        $rows = [['time_utc', 'person', 'actor', 'action', 'subject', 'subject_id', 'fields', 'address']];
        foreach ($this->app->auditRows()->search($actor->clinicId, $this->filters($request, $actor), self::MOST_IN_CSV, 0) as $row) {
            $rows[] = [$row['created_at'], $row['full_name'], $row['actor'], $row['action'], $row['subject_type'], $row['subject_id'], $row['detail'], $row['ip_truncated']];
        }
        $this->audit($request, 'audit.downloaded', 'clinic', $actor->clinicId);

        return Csv::response($rows, 'audit-log.csv');
    }

    /** @return array{user: int, action: string, from: string, to: string, patients: list<int>|null} */
    private function filters(Request $request, Actor $actor): array
    {
        $zone = $actor->clinic['timezone'];
        $from = $request->queryText('from');
        $to = $request->queryText('to');
        $patient = $request->queryText('patient');
        $patients = null;
        if ($patient !== '') {
            $patients = ctype_digit($patient) && strlen($patient) < 10 && $this->app->patients()->find($actor->clinicId, (int) $patient) !== null
                ? [(int) $patient]
                : array_column($this->app->patients()->search($actor->clinicId, $patient, 1), 'id');
        }

        return [
            'user' => (int) $request->queryText('user'),
            'action' => $request->queryText('action'),
            'from' => Input::isDate($from) ? Availability::toUtc($from . ' 00:00', $zone) : '',
            'to' => Input::isDate($to) ? Availability::toUtc($to . ' +1 day 00:00', $zone) : '',
            'patients' => $patients,
        ];
    }
}
