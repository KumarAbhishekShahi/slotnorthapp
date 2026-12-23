<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Lang;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\Logo;

/** Page C13. */
final class SettingsController extends Controller
{
    public function show(Request $request, array $params): Response
    {
        return $this->render($request);
    }

    public function save(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'settings');
        $clinic = $actor->clinic;
        $country = $this->app->country();
        $in = new Input($request);
        $values = [
            'name' => $in->text('clinic_name', 120, min: 2),
            'address_line' => $in->text('address_line', 160),
            'city' => $in->text('city', 80),
            'postal_code' => $in->postal('postal_code', $country['postal_pattern']),
            'phone' => $in->phone('phone'),
            'email' => $in->email('email'),
            'timezone' => $in->choice('timezone', $country['timezones']),
            'default_locale' => $in->choice('language', Lang::ALL),
            'cancellation_policy_en' => $in->text('policy_en', 1000, false) ?: null,
            'cancellation_policy_fr' => $in->text('policy_fr', 1000, false) ?: null,
            'privacy_contact_name' => $in->text('privacy_name', 120),
            'privacy_contact_email' => $in->email('privacy_email'),
            'min_notice_minutes' => $in->int('min_notice_hours', 0, 168) * 60,
            'max_days_ahead' => $in->int('max_days_ahead', 1, 365),
            'cancel_cutoff_minutes' => $in->int('cancel_cutoff_hours', 0, 168) * 60,
            'reminder_email_hours' => $in->int('reminder_email_hours', 2, 168),
            'reminder_sms_hours' => $in->int('reminder_sms_hours', 2, 168),
            'reception_can_view_forms' => $in->checked('reception_forms') ? 1 : 0,
            'notify_new_booking' => $in->checked('notify_booking') ? 1 : 0,
            'notify_form_submitted' => $in->checked('notify_form') ? 1 : 0,
            'search_indexing' => $in->checked('search_indexing') ? 1 : 0,
        ];
        // The web address is fixed once patients have it.
        if ($clinic['status'] === 'setup') {
            $slug = strtolower($in->raw('slug'));
            if (preg_match('/^[a-z0-9][a-z0-9-]{1,58}[a-z0-9]$/D', $slug) !== 1 || str_contains($slug, '--')) {
                $in->fail('slug', 'err.slug');
            } elseif ($this->app->clinics()->slugTaken($slug, $clinic['id'])) {
                $in->fail('slug', 'err.slug_taken');
            }
            $values['slug'] = $slug;
        }
        // Only the owner decides who may read form answers.
        if ($actor->role !== 'owner') {
            unset($values['reception_can_view_forms']);
        }
        $file = null;
        try {
            $file = $request->file('logo', Logo::MAX_BYTES);
        } catch (\SlotNorth\Core\HttpException $error) {
            $in->fail('logo', $error->key);
        }
        $logo = $clinic['logo_path'];
        if ($file !== null && $in->ok()) {
            $logo = Logo::store($file, $this->app->storage('logos'));
            if ($logo === null) {
                $in->fail('logo', 'err.logo');
            }
        } elseif ($in->checked('remove_logo')) {
            $logo = null;
        }
        if (!$in->ok()) {
            return $this->render($request, $in);
        }
        $changed = array_keys(array_filter($values, static fn ($value, $name) => $value !== $clinic[$name], ARRAY_FILTER_USE_BOTH));
        if ($logo !== $clinic['logo_path']) {
            $values['logo_path'] = $logo;
            $changed[] = 'logo_path';
        }
        $this->app->db()->transaction(function () use ($request, $actor, $values, $changed): void {
            $this->app->clinics()->update($actor->clinicId, $values, $this->app->clock()->sql());
            $this->audit($request, 'clinic.settings_changed', 'clinic', $actor->clinicId, array_slice($changed, 0, 15));
        });
        if ($logo !== $clinic['logo_path'] && $clinic['logo_path'] !== null) {
            @unlink($this->app->storage('logos/' . basename($clinic['logo_path'])));
        }

        return $this->done('/app/settings', 'state.saved');
    }

    private function render(Request $request, ?Input $in = null): Response
    {
        $actor = $this->require($request, 'settings');

        return $this->page($request, 'app/settings', ['clinic' => $actor->clinic, 'zones' => $this->app->country()['timezones'], 'url' => $this->app->config->string('app.url')], $in);
    }
}
