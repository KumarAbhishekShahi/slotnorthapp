<div class="narrow">
<h1><?= $this->t('reset.new') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('new-password') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('password', ['type' => 'password', 'label' => $this->t('f.new_password'), 'help' => 'help.password', 'autocomplete' => 'new-password']) ?>
<?= $this->submit() ?>
</form>
</div>
