<div class="narrow">
<h1><?= $this->t('login.code_title') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('code-form') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('code', ['help' => 'login.code_help', 'inputmode' => 'text', 'autocomplete' => 'one-time-code']) ?>
<?= $this->submit('nav.login') ?>
</form>
</div>
