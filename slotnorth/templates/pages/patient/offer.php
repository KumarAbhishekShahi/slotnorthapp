<h1><?= $this->t('wait.offer', ['time' => $this->when($offer['expires_at'], 'time')]) ?></h1>
<?= $this->partial('visit', ['starts_at' => $offer['starts_at'], 'practitioner' => $practitioner, 'clinic' => $clinic]) ?>
<p><?= $this->t('wait.minutes', ['minutes' => $minutes]) ?></p>
<form <?= $this->mainForm('accept') ?> action="<?= $accept ?>">
<?= $this->formFields() ?>
<?php if ($later !== null): ?>
<fieldset class="field"><legend><?= $this->t('wait.later', ['date' => $this->when($later['starts_at'])]) ?></legend>
<div class="choice"><input type="radio" id="replace" name="replace" value="yes" required><label for="replace"><?= $this->t('wait.replace_yes') ?></label></div>
<div class="choice"><input type="radio" id="replace-no" name="replace" value="no"><label for="replace-no"><?= $this->t('wait.replace_no') ?></label></div></fieldset>
<?php endif ?>
<p class="actions"><button class="button button--big" type="submit" data-busy="<?= $this->t('book.booking') ?>"><?= $this->t('wait.take') ?></button></p>
</form>
<form method="post" action="<?= $decline ?>"><?= $this->formFields() ?><p class="actions"><button class="button button--outline button--big" type="submit"><?= $this->t('wait.no') ?></button></p></form>
