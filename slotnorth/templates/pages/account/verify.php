<div class="narrow">
<h1><?= $this->t('verify.title') ?></h1>
<p><?= $email ?></p>
<form <?= $this->mainForm('verify') ?>>
<?= $this->formFields() ?>
<?= $this->submit('verify.button') ?>
</form>
</div>
