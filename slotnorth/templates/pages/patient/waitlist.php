<h1><?= $this->t('wait.join') ?></h1>
<p><?= $this->t('wait.lead') ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('waitlist') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->partial('wishes', get_defined_vars()) ?>
<h2><?= $this->t('book.details') ?></h2>
<?= $this->partial('person') ?>
<section class="notice"><h2><?= $this->t('book.privacy_title') ?></h2><p><?= $this->t('book.privacy', ['clinic' => $clinic['name']]) ?></p></section>
<?= $this->field('sms', ['type' => 'checkbox', 'required' => false, 'label' => $this->t('book.sms')]) ?>
<?= $this->field('agree_offers', ['type' => 'checkbox', 'label' => $this->t('wait.agree')]) ?>
<?= $this->submit('wait.join') ?>
</form>
