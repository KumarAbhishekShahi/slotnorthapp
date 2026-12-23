<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use DateTimeImmutable;
use DateTimeZone;
use SlotNorth\Core\App;
use SlotNorth\Core\Lang;
use SlotNorth\Core\Page;

/** Turns a queued row into the text that is sent. Links and appointment details are read at that moment. */
final class Messages
{
    private const TO_MANAGE = ['booking_confirmed', 'booking_changed', 'waitlist_booked', 'reminder_email', 'reminder_sms', 'clinic_closure'];
    private const NEEDS_BOOKING = ['booking_confirmed', 'booking_changed', 'reminder_email', 'reminder_sms', 'clinic_closure', 'new_booking', 'form_request', 'form_reminder', 'waitlist_booked'];

    public function __construct(private readonly App $app)
    {
    }

    /**
     * @param array<string, mixed> $note a row of notifications
     * @return array{to: string, from: string, subject: string, text: string, html: string}|string the message, or why it must not be sent
     */
    public function build(array $note): array|string
    {
        $locale = in_array($note['locale'], Lang::ALL, true) ? $note['locale'] : Lang::EN;
        $params = json_decode((string) $this->app->crypto()->decrypt((string) $note['params_enc']), true) ?: [];
        $clinic = $note['clinic_id'] === null ? null : $this->app->clinics()->find($note['clinic_id']);
        $sms = $note['channel'] === 'sms';
        $to = $params['to'] ?? null;
        $prefs = null;
        $appointment = $note['appointment_id'] === null ? null : $this->app->appointments()->find($note['clinic_id'], $note['appointment_id']);

        if ($note['patient_id'] !== null) {
            $patient = $this->app->patients()->find($note['clinic_id'], $note['patient_id']);
            if ($patient === null) {
                return 'patient_gone';
            }
            if ($sms && $patient['sms_opt_in'] !== 1) {
                return 'no_sms_consent';
            }
            if ($note['template'] === 'reminder_email' && $patient['email_opt_out'] === 1) {
                return 'email_reminders_off';
            }
            $to = $sms ? $patient['phone'] : $patient['email'];
            $prefs = $this->link('/prefs/', 'prefs', $note['clinic_id'] . '-' . $note['patient_id'], 1, $this->app->clock()->timestamp() + 31536000, $locale);
        } elseif ($note['user_id'] !== null) {
            $user = $this->app->users()->find($note['user_id']);
            $to = $user !== null && $user['status'] === 'active' ? $user['email'] : null;
        }
        if ($to === null || $to === '') {
            return 'no_address';
        }
        if (in_array($note['template'], self::NEEDS_BOOKING, true)) {
            if ($appointment === null || $appointment['status'] === 'cancelled') {
                return 'booking_gone';
            }
            if (isset($params['start']) && $params['start'] !== $appointment['starts_at']) {
                return 'booking_moved';
            }
        }

        $values = $this->values($note, $params, $clinic, $appointment, $locale, $sms);
        if ($values === null) {
            return 'link_ended';
        }
        $text = $this->app->lang()->get($locale, $note['template'], $values);
        if (in_array($note['template'], ['booking_changed', 'waitlist_booked'], true)) {
            // The guide's wording has no link, and the patient still needs a way to change the visit.
            $text .= ' ' . $this->app->lang()->get($locale, 'booked.manage') . ($locale === Lang::FR ? ' : ' : ': ') . $values['link'];
        }
        $from = $clinic['name'] ?? $this->app->lang()->get($locale, 'app.name');
        if ($sms) {
            return ['to' => $to, 'from' => $from, 'subject' => '', 'text' => str_replace('**', '', $text), 'html' => ''];
        }
        [, $lead, $rest] = array_pad(explode('**', $text, 3), 3, '');

        return [
            'to' => $to,
            'from' => $from,
            'subject' => rtrim($lead, '.'),
        ] + $this->layout($locale, $lead, trim($rest), $clinic, $prefs);
    }

    /** @return array{text: string, html: string} */
    private function layout(string $locale, string $lead, string $rest, ?array $clinic, ?string $prefs): array
    {
        $footer = $clinic === null
            ? $this->app->lang()->get($locale, 'app.name')
            : $this->app->lang()->get($locale, 'email.footer', ['clinic' => $clinic['name'], 'address' => self::address($clinic)]);
        $choices = $this->app->lang()->get($locale, 'email.choices');
        $text = $lead . "\n\n" . $rest . "\n\n--\n" . $footer . ($prefs === null ? '' : "\n" . $choices . ': ' . $prefs) . "\n";
        // Our own https links are the only ones, and they hold no spaces.
        $parts = preg_split('~(https?://\S+)~', $rest, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $html = $this->app->view()->render(
            new Page($locale, '/', '/', false),
            'emails/message',
            ['lead' => $lead, 'parts' => array_values(array_filter($parts, static fn (string $part) => trim($part) !== '')), 'footer' => $footer, 'choices' => $choices, 'prefs' => $prefs],
            'emails/layout',
        );

        return ['text' => $text, 'html' => $html];
    }

    /** @return array<string, string|int>|null */
    private function values(array $note, array $params, ?array $clinic, ?array $appointment, string $locale, bool $sms): ?array
    {
        $zone = $clinic['timezone'] ?? 'America/Toronto';
        $format = $this->app->format();
        $values = ['clinic' => $clinic['name'] ?? ''];
        if ($appointment !== null) {
            $values += [
                'date' => $format->when($appointment['starts_at'], $sms ? 'short_date' : 'date', $locale, $zone),
                'time' => $format->when($appointment['starts_at'], 'time', $locale, $zone),
                'practitioner' => $appointment['practitioner_name'],
            ];
        }
        foreach (['date_utc' => ['date', $sms ? 'short_date' : 'date'], 'time_utc' => ['time', 'time'], 'expiry_utc' => ['expiry', 'time']] as $from => [$name, $style]) {
            if (isset($params[$from])) {
                $values[$name] = $format->when($params[$from], $style, $locale, $zone);
            }
        }
        foreach ($params as $name => $value) {
            if (!str_ends_with($name, '_utc') && !in_array($name, ['to', 'start'], true)) {
                $values[$name] = $value;
            }
        }
        $url = $this->app->config->string('app.url');
        if (in_array($note['template'], self::TO_MANAGE, true)) {
            $values['link'] = $this->link('/m/', 'manage', $appointment['public_id'], $appointment['link_version'], self::time($appointment['ends_at']), $sms ? null : $locale);
        } elseif ($note['template'] === 'booking_cancelled') {
            $values['link'] = $url . ($locale === Lang::FR ? '/fr' : '') . '/c/' . $clinic['slug'];
        } elseif ($note['template'] === 'form_request' || $note['template'] === 'form_reminder') {
            $form = $this->app->forms()->assignment($note['clinic_id'], (int) $params['form_id']);
            if ($form === null || !in_array($form['status'], ['sent', 'in_progress'], true)) {
                return null;
            }
            $values['link'] = $this->link('/f/', 'form', $form['public_id'], $form['link_version'], self::time($form['expires_at']), $locale);
        } elseif ($note['template'] === 'waitlist_joined') {
            $entry = $this->app->waitlistEntries()->entry($note['clinic_id'], (int) $params['entry_id']);
            if ($entry === null || $entry['status'] !== 'active') {
                return null;
            }
            $values['link'] = $this->link('/w/', 'waitlist', $entry['public_id'], 1, self::time($entry['date_to'] . ' 23:59:59') + 86400, $locale, '/leave');
        } elseif ($note['template'] === 'waitlist_offer') {
            $offer = $this->app->waitlistEntries()->offer($note['clinic_id'], (int) $params['offer_id']);
            if ($offer === null || $offer['status'] !== 'open' || self::time($offer['expires_at']) <= $this->app->clock()->timestamp()) {
                return null;
            }
            // The page stays open for a day so that a late visitor reads what happened.
            $values['link'] = $this->link('/o/', 'offer', $offer['public_id'], 1, self::time($offer['expires_at']) + 86400, $sms ? null : $locale);
        } elseif (isset($values['link'])) {
            $values['link'] = $url . $values['link'];
        }

        return $values;
    }

    public function link(string $path, string $purpose, string $id, int $version, int $expires, ?string $locale, string $after = ''): string
    {
        $signed = $this->app->links()->make($purpose, $id, $version, $expires);
        if ($after !== '') {
            $signed = str_replace('?', $after . '?', $signed);
        }

        return $this->app->config->string('app.url') . $path . $signed . ($locale === null ? '' : '&lang=' . $locale);
    }

    /** @param array<string, mixed> $clinic */
    public static function address(array $clinic): string
    {
        return implode(', ', array_filter([$clinic['address_line'], $clinic['city'], trim($clinic['province'] . ' ' . $clinic['postal_code'])]));
    }

    private static function time(string $utc): int
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->getTimestamp();
    }
}
