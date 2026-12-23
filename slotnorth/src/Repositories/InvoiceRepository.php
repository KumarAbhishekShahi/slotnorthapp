<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

/** Invoices for visits. Demo mode only: no money moves. */
final class InvoiceRepository
{
    private const FULL = 'SELECT i.*, t.first_name, t.last_name, a.starts_at, s.name_en AS service_en, s.name_fr AS service_fr, p.display_name AS practitioner_name,
            c.insurer, c.status AS claim_status, c.covered_cents AS claim_covered, c.sent_at AS claim_sent_at
       FROM invoices i
       JOIN patients t ON t.id = i.patient_id AND t.clinic_id = i.clinic_id
       JOIN appointments a ON a.id = i.appointment_id AND a.clinic_id = i.clinic_id
       JOIN services s ON s.id = a.service_id AND s.clinic_id = i.clinic_id
       JOIN practitioners p ON p.id = a.practitioner_id AND p.clinic_id = i.clinic_id
       LEFT JOIN claims c ON c.invoice_id = i.id';

    public function __construct(private readonly Db $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(int $clinicId, int $id, ?int $patientId = null): ?array
    {
        return $this->db->row(self::FULL . ' WHERE i.clinic_id = :clinic AND i.id = :id' . ($patientId === null ? '' : ' AND i.patient_id = :patient'), ['clinic' => $clinicId, 'id' => $id] + ($patientId === null ? [] : ['patient' => $patientId]));
    }

    /** @return list<array<string, mixed>> */
    public function all(int $clinicId, ?string $status = null): array
    {
        return $this->db->all(self::FULL . ' WHERE i.clinic_id = :clinic' . ($status === null ? '' : ' AND i.status = :status') . ' ORDER BY i.issued_at DESC, i.id DESC LIMIT 100', ['clinic' => $clinicId] + ($status === null ? [] : ['status' => $status]));
    }

    /** @return list<array<string, mixed>> */
    public function ofPatient(int $clinicId, int $patientId): array
    {
        return $this->db->all(self::FULL . ' WHERE i.clinic_id = :clinic AND i.patient_id = :patient ORDER BY i.issued_at DESC, i.id DESC', ['clinic' => $clinicId, 'patient' => $patientId]);
    }

    public function ofVisit(int $clinicId, int $appointmentId): ?int
    {
        return $this->db->value('SELECT id FROM invoices WHERE clinic_id = :clinic AND appointment_id = :appointment', ['clinic' => $clinicId, 'appointment' => $appointmentId]);
    }

    /** @param array<string, mixed> $values */
    public function create(int $clinicId, array $values): int
    {
        return $this->db->insert('invoices', ['clinic_id' => $clinicId] + $values);
    }

    /** @return array<string, mixed>|null the row, locked until the transaction ends */
    public function lock(int $clinicId, int $id): ?array
    {
        return $this->db->row('SELECT * FROM invoices WHERE clinic_id = :clinic AND id = :id FOR UPDATE', ['clinic' => $clinicId, 'id' => $id]);
    }

    public function setStatus(int $clinicId, int $id, string $status, ?string $paidAt, int $covered): void
    {
        $this->db->run('UPDATE invoices SET status = :status, paid_at = :paid, covered_cents = :covered WHERE clinic_id = :clinic AND id = :id', ['status' => $status, 'paid' => $paidAt, 'covered' => $covered, 'clinic' => $clinicId, 'id' => $id]);
    }

    public function addPayment(int $invoiceId, int $cents, string $method, string $outcome, string $now): void
    {
        $this->db->insert('payments', ['invoice_id' => $invoiceId, 'amount_cents' => $cents, 'method' => $method, 'outcome' => $outcome, 'created_at' => $now]);
    }

    /** @return list<array<string, mixed>> */
    public function payments(int $clinicId, int $invoiceId): array
    {
        return $this->db->all('SELECT y.* FROM payments y JOIN invoices i ON i.id = y.invoice_id WHERE i.clinic_id = :clinic AND y.invoice_id = :id ORDER BY y.id', ['clinic' => $clinicId, 'id' => $invoiceId]);
    }

    public function sendClaim(int $invoiceId, string $insurer, string $now): void
    {
        $this->db->insert('claims', ['invoice_id' => $invoiceId, 'insurer' => $insurer, 'sent_at' => $now]);
    }

    public function decideClaim(int $invoiceId, string $status, int $covered, string $now): void
    {
        $this->db->run('UPDATE claims SET status = :status, covered_cents = :covered, decided_at = :now WHERE invoice_id = :id', ['status' => $status, 'covered' => $covered, 'now' => $now, 'id' => $invoiceId]);
    }
}
