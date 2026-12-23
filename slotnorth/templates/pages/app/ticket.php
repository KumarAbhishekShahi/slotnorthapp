<p><a href="/app/support"><?= $this->t('nav.help') ?></a></p>
<h1>#<?= $ticket['id'] ?> <?= $ticket['subject'] ?></h1><p><span class="tag"><?= $this->t('ticket.' . $ticket['status']->unescaped()) ?></span></p>
<?= $this->partial('ticket_thread', ['messages' => $messages]) ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('reply') ?> novalidate><?= $this->formFields() ?><?= $this->field('message', ['type' => 'textarea', 'rows' => 5, 'help' => 'support.no_names']) ?><?= $this->submit('support.send') ?></form>
