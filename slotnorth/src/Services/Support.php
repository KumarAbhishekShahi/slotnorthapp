<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Input;

final class Support
{
    public const CATEGORIES = ['question', 'problem', 'billing', 'privacy', 'feedback'];

    public function __construct(private readonly App $app)
    {
    }

    /** @return array{subject: string, category: string, message: string} */
    public function read(Input $in): array
    {
        return ['subject' => $in->text('subject', 140), 'category' => $in->choice('category', self::CATEGORIES), 'message' => $in->text('message', 5000)];
    }

    /** @param array{subject: string, category: string, message: string} $form @return int the reference number */
    public function open(?int $clinicId, ?int $userId, string $email, array $form, string $locale): int
    {
        return $this->app->db()->transaction(function () use ($clinicId, $userId, $email, $form, $locale): int {
            $id = $this->app->tickets()->create($clinicId, $userId, $email, $form['subject'], $form['category'], $form['message'], $this->app->clock()->sql());
            if ($userId === null) {
                $this->app->notifier()->toAddress(null, 'ticket_received', $locale, 'ticket_received:' . $id, ['to' => $email, 'number' => $id]);
            } else {
                $this->app->notifier()->toUser($userId, 'ticket_received', $locale, 'ticket_received:' . $id, ['number' => $id], $clinicId);
            }

            return $id;
        });
    }

    /** The customer gets a link to the reply, never its text. */
    public function reply(array $ticket, string $body): void
    {
        $this->app->db()->transaction(function () use ($ticket, $body): void {
            $message = $this->app->tickets()->addMessage($ticket['id'], 'admin', $body, 'waiting', $this->app->clock()->sql());
            $params = ['number' => $ticket['id']];
            if ($ticket['user_id'] !== null) {
                $this->app->notifier()->toUser($ticket['user_id'], 'ticket_reply', $ticket['locale'], 'ticket_reply:' . $message, $params + ['link' => '/app/support/' . $ticket['id']], $ticket['clinic_id']);

                return;
            }
            $locale = (string) ($this->app->db()->value("SELECT locale FROM notifications WHERE dedupe_key = :key", ['key' => 'ticket_received:' . $ticket['id']]) ?? 'en-CA');
            $link = $this->app->links()->make('ticket', (string) $ticket['id'], 1, $this->app->clock()->timestamp() + 30 * 86400);
            $this->app->notifier()->toAddress(null, 'ticket_reply', $locale, 'ticket_reply:' . $message, $params + ['to' => $ticket['email'], 'link' => '/contact/' . $link . '&lang=' . $locale]);
        });
    }
}
