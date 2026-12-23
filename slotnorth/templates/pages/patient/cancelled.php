<h1><?= $this->t('manage.cancelled') ?></h1>
<p><?= $this->when($appointment['starts_at']) ?></p>
<p class="actions"><a class="button" href="<?= $this->path('/c/' . $clinic['slug']->unescaped()) ?>"><?= $this->t('manage.again') ?></a></p>
