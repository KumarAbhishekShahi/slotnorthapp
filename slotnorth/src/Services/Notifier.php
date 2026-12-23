<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\Clock;
use SlotNorth\Repositories\NotificationRepository;
use SlotNorth\Security\Crypto;

/**
 * Writes messages to the queue. Nothing is sent during a request; the messages:send job does that.
 * The dedupe key means the same message is never queued twice.
 */
final class Notifier
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly Crypto $crypto,
        private readonly Clock $clock,
    ) {
    }

    /** @param array<string, string|int> $params values for the {placeholders} in the message */
    public function toUser(int $userId, string $template, string $locale, string $dedupeKey, array $params, ?int $clinicId = null, ?int $appointmentId = null): bool
    {
        return $this->add(['user_id' => $userId, 'clinic_id' => $clinicId, 'appointment_id' => $appointmentId], 'email', $template, $locale, $dedupeKey, $params);
    }

    /** For someone without an account yet. The address is in the encrypted values. */
    public function toAddress(?int $clinicId, string $template, string $locale, string $dedupeKey, array $params): bool
    {
        return $this->add(['clinic_id' => $clinicId], 'email', $template, $locale, $dedupeKey, $params);
    }

    /** Links to a booking, form or offer are not stored. They are made when the message is sent. */
    public function toPatient(int $clinicId, int $patientId, ?int $appointmentId, string $channel, string $template, string $locale, string $dedupeKey, array $params = [], ?string $sendAfter = null): bool
    {
        return $this->add(['clinic_id' => $clinicId, 'patient_id' => $patientId, 'appointment_id' => $appointmentId], $channel, $template, $locale, $dedupeKey, $params, $sendAfter);
    }

    /** @param array<string, int|null> $who */
    private function add(array $who, string $channel, string $template, string $locale, string $dedupeKey, array $params, ?string $sendAfter = null): bool
    {
        $now = $this->clock->sql();

        return $this->notifications->queue($who + [
            'channel' => $channel,
            'template' => $template,
            'locale' => $locale,
            'dedupe_key' => strlen($dedupeKey) > 120 ? hash('sha256', $dedupeKey) : $dedupeKey,
            'params_enc' => $this->crypto->encrypt(json_encode($params, JSON_THROW_ON_ERROR)),
            'send_after' => $sendAfter ?? $now,
            'created_at' => $now,
        ]);
    }
}
