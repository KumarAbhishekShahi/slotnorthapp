<h1><?= $this->t('nav.help') ?></h1>
<form method="get" action="<?= $this->path('/help') ?>" role="search"><?= $this->field('q', ['type' => 'search', 'label' => $this->t('help.search'), 'required' => false, 'value' => $search]) ?><p class="actions"><button class="button button--outline" type="submit"><?= $this->t('patients.search') ?></button></p></form>
<?php if ($open !== null): ?><article class="card prose"><h2><?= $open['title'] ?></h2><?= $open['body'] ?></article><?php endif ?>
<h2><?= $this->t('help.topics') ?></h2>
<?php if ($articles === []): ?><p><?= $this->t('help.none') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($articles as $one): ?><li><a href="<?= $this->path('/help') ?>?article=<?= $one['slug'] ?>"><?= $one['title'] ?></a></li><?php endforeach ?></ul>
<p><a href="<?= $this->path('/contact') ?>"><?= $this->t('err.contact') ?></a></p>
