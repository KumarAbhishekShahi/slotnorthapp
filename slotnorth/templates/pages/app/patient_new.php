<h1><?= $this->t('patients.add') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('patient') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->partial('person', ['staff' => true]) ?>
<?= $this->submit() ?>
</form>
