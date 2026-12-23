<h1 class="with-icon"><?= $this->pic('party', 72) ?><?= $this->t('book.done') ?></h1>
<?= $this->partial('visit', ['starts_at' => $appointment['starts_at'], 'practitioner' => $appointment['practitioner_name'], 'clinic' => $clinic]) ?>
<p class="actions">
<?php foreach ($forms as $form): ?><a class="button" href="<?= $form ?>"><?= $this->t('booked.form') ?></a><?php endforeach ?>
<a class="button button--outline" href="<?= $calendar ?>"><?= $this->t('booked.calendar') ?></a>
<a class="button button--outline" href="<?= $manage ?>"><?= $this->t('booked.manage') ?></a>
</p>
<?php if ($forms !== []): ?><p><?= $this->t('booked.form_text') ?></p><?php endif ?>
<p><?= $this->t('booked.email') ?></p>
<?php if ((string) $this->both($clinic, 'cancellation_policy') !== ''): ?>
<section><h2><?= $this->t('book.policy') ?></h2><p class="keep-lines"><?= $this->both($clinic, 'cancellation_policy') ?></p></section>
<?php endif ?>
