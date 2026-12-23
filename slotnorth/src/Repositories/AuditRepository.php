<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Reads the log for page C17. Only AuditLog writes to it. */
final class AuditRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    /**
     * @param array{user: int, action: string, from: string, to: string, patients: list<int>|null} $filters times in UTC; null means every patient
     * @return list<array<string, mixed>> newest first
     */
    public function search(int $clinicId, array $filters, int $limit, int $skip): array
    {
        $where = 'x.clinic_id = :clinic';
        $params = ['clinic' => $clinicId];
        if ($filters['user'] !== 0) {
            $where .= ' AND x.user_id = :user';
            $params['user'] = $filters['user'];
        }
        if ($filters['action'] !== '') {
            $where .= ' AND x.action = :action';
            $params['action'] = $filters['action'];
        }
        foreach (['from' => '>=', 'to' => '<'] as $name => $compare) {
            if ($filters[$name] !== '') {
                $where .= " AND x.created_at {$compare} :{$name}";
                $params[$name] = $filters[$name];
            }
        }
        if ($filters['patients'] !== null) {
            $ids = implode(',', array_map('intval', $filters['patients'])) ?: '0';
            $where .= " AND ((x.subject_type = 'patient' AND x.subject_id IN ({$ids}))
                OR (x.subject_type = 'appointment' AND x.subject_id IN (SELECT id FROM appointments WHERE clinic_id = :clinic2 AND patient_id IN ({$ids})))
                OR (x.subject_type = 'form_assignment' AND x.subject_id IN (SELECT id FROM form_assignments WHERE clinic_id = :clinic3 AND patient_id IN ({$ids}))))";
            $params += ['clinic2' => $clinicId, 'clinic3' => $clinicId];
        }

        return $this->db->all(
            "SELECT x.id, x.created_at, x.actor, x.action, x.subject_type, x.subject_id, x.detail, x.ip_truncated, u.full_name, t.first_name, t.last_name
               FROM audit_log x LEFT JOIN users u ON u.id = x.user_id
               LEFT JOIN patients t ON x.subject_type = 'patient' AND t.id = x.subject_id AND t.clinic_id = x.clinic_id
              WHERE {$where} ORDER BY x.id DESC LIMIT {$limit} OFFSET {$skip}",
            $params,
        );
    }

    /** @return list<string> */
    public function actions(int $clinicId): array
    {
        return array_column($this->db->all('SELECT DISTINCT action FROM audit_log WHERE clinic_id = :clinic ORDER BY action', ['clinic' => $clinicId]), 'action');
    }
}
