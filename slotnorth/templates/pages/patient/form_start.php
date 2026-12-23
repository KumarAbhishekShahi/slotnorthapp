<h1><?= $this->t('nav.forms_one') ?></h1>
<p><?= $this->t('form.start') ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('unlock') ?> action="<?= $action ?>" novalidate>
<?= $this->formFields() ?>
<?= $this->field('language', ['type' => 'select', 'options' => $languages, 'value' => $language]) ?>
<?= $this->birthDate('dob', '') ?>
<?= $this->submit('form.open') ?>
</form>
<p class="small"><?= $this->t('book.emergency') ?></p>
