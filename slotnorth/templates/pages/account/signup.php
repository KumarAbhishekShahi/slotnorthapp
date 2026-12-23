<div class="narrow">
<h1><?= $this->t('signup.title') ?></h1>
<p><?= $this->t('signup.lead') ?> <?= $this->t('home.nocard') ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('signup') ?> novalidate>
<?= $this->formFields() ?>
<h2><?= $this->t('signup.you') ?></h2>
<?= $this->field('full_name', ['autocomplete' => 'name']) ?>
<?= $this->field('email', ['type' => 'email', 'label' => $this->t('f.work_email'), 'autocomplete' => 'email']) ?>
<?= $this->field('password', ['type' => 'password', 'help' => 'help.password', 'autocomplete' => 'new-password']) ?>
<h2><?= $this->t('signup.clinic') ?></h2>
<?= $this->field('clinic_name', ['autocomplete' => 'organization']) ?>
<?= $this->field('province', ['type' => 'select', 'options' => $provinces, 'help' => 'signup.province']) ?>
<?= $this->field('postal_code', ['autocomplete' => 'postal-code']) ?>
<h2><?= $this->t('signup.agree') ?></h2>
<p><a href="<?= $this->path('/legal/agreement') ?>"><?= $this->t('nav.agreement') ?></a> · <a href="<?= $this->path('/legal/privacy') ?>"><?= $this->t('nav.privacy') ?></a> · <a href="<?= $this->path('/legal/terms') ?>"><?= $this->t('nav.terms') ?></a></p>
<?= $this->field('agree', ['type' => 'checkbox']) ?>
<?= $this->field('news', ['type' => 'checkbox', 'required' => false]) ?>
<?= $this->submit('signup.button') ?>
</form>
</div>
