<div class="narrow">
<h1><?= $this->t('invite.title', ['clinic' => $clinic]) ?></h1>
<p><?= $this->t('f.role') ?>: <?= $this->t('role.' . $role->unescaped()) ?><br><?= $email ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('invite') ?> novalidate>
<?= $this->formFields() ?>
<?php if ($known): ?>
<p><?= $this->t('invite.known') ?></p>
<?= $this->field('password', ['type' => 'password', 'autocomplete' => 'current-password']) ?>
<?php else: ?>
<?= $this->field('full_name', ['autocomplete' => 'name']) ?>
<?= $this->field('password', ['type' => 'password', 'help' => 'help.password', 'autocomplete' => 'new-password']) ?>
<?php endif ?>
<?= $this->submit('invite.button') ?>
</form>
</div>
