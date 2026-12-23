<h1><?= $this->t('manage.title') ?></h1>
<?= $this->partial('visit', ['starts_at' => $appointment['starts_at'], 'practitioner' => $appointment['practitioner_name'], 'clinic' => $clinic]) ?>
<?php if ($late): ?>
<p class="keep-lines"><?= $this->t('manage.late', ['hours' => $hours, 'policy' => (string) $this->both($clinic, 'cancellation_policy') === '' ? '–' : $this->both($clinic, 'cancellation_policy')]) ?></p>
<?php endif ?>
<p class="actions">
<?php if (!$late): ?><a class="button" href="<?= $link ?>&amp;step=change"><?= $this->t('manage.change') ?></a><?php endif ?>
<a class="button button--danger" href="<?= $link ?>&amp;step=cancel"><?= $this->t('manage.cancel') ?></a>
</p>
