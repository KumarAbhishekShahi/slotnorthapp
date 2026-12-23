<p><a href="/ops/support"><?= $this->t('ops.support') ?></a></p><h1>#<?= $ticket['id'] ?> <?= $ticket['subject'] ?></h1>
<p><?= $ticket['clinic_name'] ?? '–' ?>, <?= $ticket['email'] ?> · <?= $this->t('category.' . $ticket['category']->unescaped()) ?> · <?= $this->t('ticket.' . $ticket['status']->unescaped()) ?></p>
<?= $this->partial('ticket_thread', ['messages' => $messages]) ?><?= $this->errorSummary() ?>
<form <?= $this->mainForm('reply') ?> novalidate><?= $this->formFields() ?><?= $this->field('message', ['type' => 'textarea', 'rows' => 6, 'label' => $this->t('ops.reply')]) ?><?= $this->submit('ops.reply') ?></form>
<?php if (!$ticket['status']->is('closed')): ?><?= $this->postButton('/ops/support/' . $ticket['id'], 'ops.close', ['action' => 'close']) ?><?php endif ?>
