<div class="narrow">
<h1><?= $this->t('twostep.title') ?></h1>
<p><?= $this->t('twostep.why') ?></p>
<?= $this->errorSummary() ?>
<ol class="steps">
<li><?= $this->t('twostep.app') ?></li>
<li><?= $this->t('twostep.scan') ?>
<div class="two-step"><div class="qr"><?= $qr ?></div><p class="secret"><?= $this->t('twostep.key') ?> <code><?= $secret ?></code></p></div></li>
<li><?= $this->t('twostep.enter') ?></li>
</ol>
<form <?= $this->mainForm('code-form') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('code', ['inputmode' => 'numeric', 'autocomplete' => 'one-time-code']) ?>
<?= $this->submit('state.confirm') ?>
</form>
</div>
