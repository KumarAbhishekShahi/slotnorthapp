<div class="narrow">
<h1><?= $this->t('nav.login') ?></h1>
<?php if ($this->has('/demo')): ?><p><a href="/demo"><?= $this->t('home.cta2') ?></a></p><?php endif ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('login') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('email', ['type' => 'email', 'autocomplete' => 'username']) ?>
<?= $this->field('password', ['type' => 'password', 'autocomplete' => 'current-password']) ?>
<?= $this->submit('nav.login') ?>
</form>
<p><a href="/reset"><?= $this->t('login.forgot') ?></a></p>
</div>
