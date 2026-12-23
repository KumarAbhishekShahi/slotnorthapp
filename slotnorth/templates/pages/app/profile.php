<h1><?= $this->t('nav.profile') ?></h1>
<?= $this->errorSummary() ?>
<section>
<form <?= $this->mainForm('profile') ?> novalidate>
<?= $this->formFields() ?>
<p><?= $this->t('f.email') ?>: <?= $user['email'] ?></p>
<?= $this->field('full_name', ['value' => $user['full_name'], 'autocomplete' => 'name']) ?>
<?= $this->field('language', ['type' => 'select', 'value' => $user['locale'], 'options' => ['en-CA' => $this->t('lang.en-CA'), 'fr-CA' => $this->t('lang.fr-CA')]]) ?>
<?= $this->submit() ?>
</form>
</section>
<section>
<h2><?= $this->t('profile.password') ?></h2>
<form method="post" action="/app/profile" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="action" value="password">
<?= $this->field('current_password', ['type' => 'password', 'autocomplete' => 'current-password']) ?>
<?= $this->field('new_password', ['type' => 'password', 'help' => 'help.password', 'autocomplete' => 'new-password']) ?>
<?= $this->submit() ?>
</form>
</section>
<section>
<h2><?= $this->t('recovery.title') ?></h2>
<form method="post" action="/app/profile" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="action" value="recovery">
<?= $this->field('confirm_password', ['type' => 'password', 'label' => $this->t('f.current_password'), 'autocomplete' => 'current-password']) ?>
<?= $this->submit('recovery.renew') ?>
</form>
</section>
<?php if (count($clinics) > 1): ?>
<section>
<h2><?= $this->t('profile.clinics') ?></h2>
<ul class="rows">
<?php foreach ($clinics as $clinic): ?>
<li><span><?= $clinic['name'] ?></span> <?php if ($clinic['clinic_id'] !== $current): ?><?= $this->postButton('/app/profile', 'profile.open_clinic', ['action' => 'clinic', 'clinic_id' => $clinic['clinic_id']]) ?><?php endif ?></li>
<?php endforeach ?>
</ul>
</section>
<?php endif ?>
<section>
<h2><?= $this->t('profile.sessions') ?></h2>
<?= $this->postButton('/app/profile/signout-all', 'profile.signout_all', [], 'danger') ?>
</section>
