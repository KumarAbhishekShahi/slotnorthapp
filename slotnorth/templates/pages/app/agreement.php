<h1><?= $this->t('agreement.title') ?></h1><p><?= $this->t('agreement.lead') ?></p>
<?php foreach ($pages as $one): ?><details class="card prose"><summary><?= $one['title'] ?>, <?= $one['version'] ?></summary><?= $one['body'] ?></details><?php endforeach ?>
<?= $this->postButton('/app/agreement', 'agreement.accept', [], '') ?>
