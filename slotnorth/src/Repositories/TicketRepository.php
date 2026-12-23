<?php

declare(strict_types=1);

namespace SlotNorth\Repositories;

use SlotNorth\Core\Db;

final class TicketRepository
{
    public function __construct(private readonly Db $db)
    {
    }

    public function create(?int $clinicId, ?int $userId, string $email, string $subject, string $category, string $body, string $now): int
    {
        return $this->db->transaction(function () use ($clinicId, $userId, $email, $subject, $category, $body, $now): int {
            $id = $this->db->insert('support_tickets', ['clinic_id' => $clinicId, 'user_id' => $userId, 'email' => $email, 'subject' => $subject, 'category' => $category, 'created_at' => $now, 'updated_at' => $now]);
            $this->addMessage($id, 'customer', $body, 'open', $now);

            return $id;
        });
    }

    public function addMessage(int $ticketId, string $author, string $body, string $status, string $now): int
    {
        $id = $this->db->insert('support_messages', ['ticket_id' => $ticketId, 'author' => $author, 'body' => $body, 'created_at' => $now]);
        $this->setStatus($ticketId, $status, $now);

        return $id;
    }

    public function setStatus(int $ticketId, string $status, string $now): void
    {
        $this->db->run('UPDATE support_tickets SET status = :status, updated_at = :now WHERE id = :id', ['status' => $status, 'now' => $now, 'id' => $ticketId]);
    }

    /** @param int|null $userId limits the list to one person's own requests @return list<array<string, mixed>> */
    public function ofClinic(int $clinicId, ?int $userId): array
    {
        return $this->db->all(
            'SELECT k.*, u.full_name FROM support_tickets k LEFT JOIN users u ON u.id = k.user_id WHERE k.clinic_id = :clinic' . ($userId === null ? '' : ' AND k.user_id = :user') . ' ORDER BY k.updated_at DESC, k.id DESC LIMIT 100',
            ['clinic' => $clinicId] + ($userId === null ? [] : ['user' => $userId]),
        );
    }

    /** @return array<string, mixed>|null */
    public function find(int $id, ?int $clinicId = null, ?int $userId = null): ?array
    {
        return $this->db->row(
            'SELECT k.*, c.name AS clinic_name, u.locale FROM support_tickets k LEFT JOIN clinics c ON c.id = k.clinic_id LEFT JOIN users u ON u.id = k.user_id WHERE k.id = :id'
            . ($clinicId === null ? '' : ' AND k.clinic_id = :clinic') . ($userId === null ? '' : ' AND k.user_id = :user'),
            ['id' => $id] + ($clinicId === null ? [] : ['clinic' => $clinicId]) + ($userId === null ? [] : ['user' => $userId]),
        );
    }

    /** @return list<array<string, mixed>> */
    public function messages(int $ticketId): array
    {
        return $this->db->all('SELECT * FROM support_messages WHERE ticket_id = :id ORDER BY id', ['id' => $ticketId]);
    }

    /** For the operator: privacy first, then the longest wait. @return list<array<string, mixed>> */
    public function queue(): array
    {
        return $this->db->all(
            "SELECT k.*, c.name AS clinic_name FROM support_tickets k LEFT JOIN clinics c ON c.id = k.clinic_id
              ORDER BY FIELD(k.status, 'open', 'waiting', 'closed'), k.category = 'privacy' DESC, IF(k.status = 'closed', 0, 1) DESC, k.updated_at LIMIT 200",
        );
    }
}
