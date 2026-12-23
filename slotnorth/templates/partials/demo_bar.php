<?php if ($this->isDemo()): ?>
<aside class="demo-bar" aria-label="<?= $this->t('translate.label') ?>"><div class="wrap"><?= $this->t('demo.bar') ?><?php if ($this->has('/demo')): ?> <a href="/demo"><?= $this->t('nav.demo') ?></a> · <a href="/demo/outbox"><?= $this->t('demo.outbox') ?></a><?php endif ?></div></aside>
<?php endif ?>
