<h1><?= $title ?></h1>
<p class="small"><?= $this->t('legal.version', ['version' => $version, 'date' => $this->when($date, 'date')]) ?></p>
<?php if (count($headings) > 1): ?><details class="card" open><summary><?= $this->t('legal.contents') ?></summary><ul><?php foreach ($headings as $heading): ?><li><a href="#<?= $heading['id'] ?>"><?= $heading['text'] ?></a></li><?php endforeach ?></ul></details><?php endif ?>
<div class="prose"><?= $body ?></div>
<p class="actions"><button class="button button--outline" type="button" data-print hidden><?= $this->t('response.print_now') ?></button></p>
<?php if ($older !== []): ?><p><?= $this->t('legal.older') ?><?php foreach ($older as $one): ?> <a href="?version=<?= $one ?>"><?= $one ?></a><?php endforeach ?></p><?php endif ?>
