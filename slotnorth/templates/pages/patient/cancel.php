<h1><?= $this->t('manage.sure') ?></h1>
<?= $this->partial('visit', ['starts_at' => $appointment['starts_at'], 'practitioner' => $appointment['practitioner_name'], 'clinic' => $clinic]) ?>
<?php if ($late): ?>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('book.policy'), 'text' => $this->t('manage.late', ['hours' => $hours, 'policy' => (string) $this->both($clinic, 'cancellation_policy') === '' ? '–' : $this->both($clinic, 'cancellation_policy')])]) ?>
<?php endif ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('cancel') ?> action="<?= str_replace('?', '/cancel?', (string) $link) ?>" novalidate>
<?= $this->formFields() ?>
<?= $this->field('reason', ['required' => false, 'help' => 'help.reason']) ?>
<p class="actions"><button class="button button--danger" type="submit"><?= $this->t('manage.cancel') ?></button> <a class="button button--outline" href="<?= $link ?>"><?= $this->t('manage.keep') ?></a></p>
</form>
