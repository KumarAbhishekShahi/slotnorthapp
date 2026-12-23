<h1><?= $this->t('book.details') ?></h1>
<?= $this->partial('visit', ['starts_at' => $starts_at, 'practitioner' => $practitioner['display_name'], 'service' => $this->both($service, 'name'), 'clinic' => $clinic]) ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('details') ?> action="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/book') ?>" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="service" value="<?= $service['id'] ?>"><input type="hidden" name="practitioner" value="<?= $practitioner['id'] ?>"><input type="hidden" name="start" value="<?= $start ?>"><input type="hidden" name="submission_key" value="<?= $submission_key ?>">
<?= $this->partial('person') ?>
<section class="notice"><h2><?= $this->t('book.privacy_title') ?></h2>
<p><?= $this->t('book.privacy', ['clinic' => $clinic['name']]) ?></p></section>
<?= $this->field('sms', ['type' => 'checkbox', 'required' => false, 'label' => $this->t('book.sms')]) ?>
<?= $this->submit('book.review') ?>
</form>
