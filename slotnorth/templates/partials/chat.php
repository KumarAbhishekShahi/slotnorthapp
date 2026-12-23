<?php if ($messages === []): ?><p><?= $this->t('my.no_messages') ?></p><?php endif ?>
<div class="talk talk--page" tabindex="0" role="region" aria-label="<?= $this->t('inbox.people') ?>"><?php foreach ($messages as $one): $own = $one['author']->is($side); ?><p class="bubble bubble--<?= $own ? 'caller' : 'agent' ?>"><strong class="small"><?= $one['author_name'] ?></strong><br><?= $one['text'] ?><br><span class="small"><?= $this->when($one['created_at']) ?></span></p><?php endforeach ?></div>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('message-form') ?> action="<?= $action ?>" novalidate><?= $this->formFields() ?><?= $this->field('message', ['type' => 'textarea', 'rows' => 3, 'help' => 'my.not_urgent']) ?><?= $this->submit('support.send') ?></form>
