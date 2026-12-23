<h1><?= $this->t('nav.help') ?></h1>
<section><form method="get" action="/app/support" role="search"><?= $this->field('q', ['type' => 'search', 'label' => $this->t('help.search'), 'required' => false, 'value' => $search]) ?><p class="actions"><button class="button button--outline" type="submit"><?= $this->t('patients.search') ?></button></p></form>
<?php if ($articles === []): ?><p><?= $this->t('help.none') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($articles as $one): ?><li><a href="<?= $this->path('/help') ?>?article=<?= $one['slug'] ?>"><?= $one['title'] ?></a></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('support.requests') ?></h2>
<?php if ($tickets === []): ?><p><?= $this->t('support.none') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($tickets as $one): ?><li><a href="/app/support/<?= $one['id'] ?>">#<?= $one['id'] ?> <?= $one['subject'] ?></a> <span class="tag"><?= $this->t('ticket.' . $one['status']->unescaped()) ?></span></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('support.new') ?></h2><p><?= $this->t('support.hours') ?></p><?= $this->errorSummary() ?>
<form <?= $this->mainForm('support') ?> novalidate><?= $this->formFields() ?><?= $this->partial('ticket_form', ['categories' => $categories]) ?></form></section>
