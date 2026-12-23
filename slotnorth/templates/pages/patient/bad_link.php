<h1><?= $this->t('err.title') ?></h1>
<p><?= $this->t('link.bad', ['clinic' => $clinic['name'], 'phone' => $phone]) ?></p>
<p class="actions"><a class="button" href="<?= $this->path('/c/' . $clinic['slug']->unescaped()) ?>"><?= $this->t('book.title', ['clinic' => $clinic['name']]) ?></a></p>
