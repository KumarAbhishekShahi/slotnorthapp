<h1><?= $this->t('wait.leave') ?></h1>
<p><?= $this->both($entry, 'service') ?></p>
<form <?= $this->mainForm('leave') ?>><?= $this->formFields() ?><p class="actions"><button class="button button--danger" type="submit"><?= $this->t('wait.leave') ?></button></p></form>
