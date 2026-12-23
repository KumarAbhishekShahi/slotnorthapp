<h1><?= $this->t('nav.clinic') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('settings') ?> enctype="multipart/form-data" novalidate>
<?= $this->formFields() ?>
<h2><?= $this->t('settings.details') ?></h2>
<?= $this->field('clinic_name', ['value' => $clinic['name']]) ?>
<?php if ($clinic['status']->is('setup')): ?>
<?= $this->field('slug', ['value' => $clinic['slug'], 'help' => $this->t('help.slug', ['url' => $url->unescaped() . '/c/'])]) ?>
<?php else: ?>
<p><?= $this->t('f.slug') ?>: <a href="/c/<?= $clinic['slug'] ?>"><?= $url ?>/c/<?= $clinic['slug'] ?></a></p>
<?php endif ?>
<?= $this->field('address_line', ['value' => $clinic['address_line'] ?? '']) ?>
<?= $this->field('city', ['value' => $clinic['city'] ?? '']) ?>
<?= $this->field('postal_code', ['value' => $clinic['postal_code'] ?? '']) ?>
<?= $this->field('phone', ['type' => 'tel', 'value' => $this->phone($clinic['phone'])]) ?>
<?= $this->field('email', ['type' => 'email', 'value' => $clinic['email']]) ?>
<?php $list = []; foreach ($zones as $zone) { $list[$zone->unescaped()] = $this->t('zone.' . str_replace('/', '_', $zone->unescaped())); } ?>
<?= $this->field('timezone', ['type' => 'select', 'options' => $list, 'value' => $clinic['timezone']]) ?>
<?= $this->field('language', ['type' => 'select', 'label' => $this->t('f.default_language'), 'value' => $clinic['default_locale'], 'options' => ['en-CA' => $this->t('lang.en-CA'), 'fr-CA' => $this->t('lang.fr-CA')]]) ?>
<h2><?= $this->t('settings.logo') ?></h2>
<?php if ($clinic['logo_path'] !== null): ?>
<p><img src="/c/<?= $clinic['slug'] ?>/logo" alt="<?= $this->t('settings.logo') ?>" height="64"></p>
<?= $this->field('remove_logo', ['type' => 'checkbox', 'required' => false]) ?>
<?php endif ?>
<?= $this->field('logo', ['type' => 'file', 'required' => false, 'help' => 'help.logo']) ?>
<h2><?= $this->t('settings.booking') ?></h2>
<?= $this->field('policy_en', ['type' => 'textarea', 'required' => false, 'value' => $clinic['cancellation_policy_en'] ?? '']) ?>
<?= $this->field('policy_fr', ['type' => 'textarea', 'required' => false, 'value' => $clinic['cancellation_policy_fr'] ?? '']) ?>
<?= $this->field('min_notice_hours', ['type' => 'number', 'min' => 0, 'max' => 168, 'value' => intdiv($clinic['min_notice_minutes'], 60)]) ?>
<?= $this->field('max_days_ahead', ['type' => 'number', 'min' => 1, 'max' => 365, 'value' => $clinic['max_days_ahead']]) ?>
<?= $this->field('cancel_cutoff_hours', ['type' => 'number', 'min' => 0, 'max' => 168, 'value' => intdiv($clinic['cancel_cutoff_minutes'], 60)]) ?>
<?= $this->field('search_indexing', ['type' => 'checkbox', 'required' => false, 'value' => $clinic['search_indexing'] === 1]) ?>
<h2><?= $this->t('settings.reminders') ?></h2>
<?= $this->field('reminder_email_hours', ['type' => 'number', 'min' => 2, 'max' => 168, 'value' => $clinic['reminder_email_hours']]) ?>
<?= $this->field('reminder_sms_hours', ['type' => 'number', 'min' => 2, 'max' => 168, 'value' => $clinic['reminder_sms_hours']]) ?>
<h2><?= $this->t('settings.staff') ?></h2>
<?= $this->field('notify_booking', ['type' => 'checkbox', 'required' => false, 'value' => $clinic['notify_new_booking'] === 1]) ?>
<?= $this->field('notify_form', ['type' => 'checkbox', 'required' => false, 'value' => $clinic['notify_form_submitted'] === 1]) ?>
<?php if ($this->can('team')): ?>
<?= $this->field('reception_forms', ['type' => 'checkbox', 'required' => false, 'value' => $clinic['reception_can_view_forms'] === 1]) ?>
<?php endif ?>
<h2><?= $this->t('settings.privacy') ?></h2>
<?= $this->field('privacy_name', ['value' => $clinic['privacy_contact_name'] ?? '']) ?>
<?= $this->field('privacy_email', ['type' => 'email', 'value' => $clinic['privacy_contact_email'] ?? '']) ?>
<?= $this->submit() ?>
</form>
