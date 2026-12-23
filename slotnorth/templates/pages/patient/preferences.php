<h1><?= $this->t('prefs.title') ?></h1>
<p><?= $this->t('prefs.lead', ['clinic' => $clinic['name']]) ?></p>
<form <?= $this->mainForm('prefs') ?>>
<?= $this->formFields() ?>
<?= $this->field('email_reminders', ['type' => 'checkbox', 'required' => false, 'value' => $email_on]) ?>
<?php if ($has_phone): ?>
<?= $this->field('sms', ['type' => 'checkbox', 'required' => false, 'value' => $texts_on, 'label' => $this->t('book.sms')]) ?>
<?php endif ?>
<?= $this->submit() ?>
</form>
<p class="small"><?= $this->t('prefs.always') ?></p>
