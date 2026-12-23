<div class="band band--sky"><div><h1><?= $this->t('demo.outbox') ?></h1><p><?= $this->t('demo.outbox_lead') ?></p>
<p class="actions"><a class="button" href="/demo/outbox"><?= $this->t('demo.refresh') ?></a><a class="button button--outline" href="/demo"><?= $this->t('nav.demo') ?></a></p></div><?= $this->pic('mail', 128) ?></div>
<?php if ($messages === []): ?><p><?= $this->t('demo.outbox_empty') ?></p><?php endif ?>
<div class="outbox"><?php foreach ($messages as $message): ?>
<article class="letter letter--<?= $message['channel'] ?>"><p class="letter__head"><?= $this->pic($message['channel']->is('sms') ? 'mobile' : 'mail', 40) ?><span><strong><?= $this->t('channel.' . $message['channel']->unescaped()) ?></strong><?php if ($message['subject'] !== null): ?> → <?= $message['to'] ?? $this->t('demo.typed_address') ?><?php endif ?><br><span class="small"><?= $this->when($message['time']) ?> · <?= $this->t('message_status.' . $message['status']->unescaped()) ?></span></span></p>
<?php if ($message['subject'] === null): ?><p><?= $this->t('demo.outdated') ?></p><?php else: ?><p class="keep-lines letter__body"><?php foreach ($message['parts'] as $part): ?><?php if (str_starts_with($part->unescaped(), 'http')): ?><a href="<?= $part ?>"><?= $part ?></a><?php else: ?><?= $part ?><?php endif ?><?php endforeach ?></p><?php endif ?></article>
<?php endforeach ?></div>
