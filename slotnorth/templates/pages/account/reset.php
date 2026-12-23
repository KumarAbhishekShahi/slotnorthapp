<div class="narrow">
<h1><?= $this->t('reset.title') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('reset') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('email', ['type' => 'email', 'autocomplete' => 'username']) ?>
<?= $this->submit('reset.button') ?>
</form>
</div>
