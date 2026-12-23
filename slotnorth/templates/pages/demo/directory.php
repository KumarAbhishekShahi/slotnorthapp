<div class="band band--sky"><div><h1><?= $this->t('directory.title') ?></h1><p class="lead"><?= $this->t('directory.lead') ?></p></div><img class="band__art" src="<?= $this->asset('img/map.svg') ?>" alt="" width="640" height="360"></div>
<form method="get" action="/clinics" class="filters">
<?php $list = ['' => $this->t('directory.any')]; foreach ($services as $one) { $list[$one->unescaped()] = $this->t('kind.' . $one->unescaped()); } ?>
<?= $this->field('service', ['type' => 'select', 'label' => $this->t('directory.service'), 'value' => $service, 'options' => $list, 'id' => 'kind']) ?>
<?= $this->field('language', ['type' => 'select', 'label' => $this->t('directory.language'), 'value' => $language, 'options' => ['' => $this->t('directory.any')] + array_map('strval', iterator_to_array($languages)), 'id' => 'speaks']) ?>
<p class="field"><button class="button button--outline" type="submit"><?= $this->t('patients.search') ?></button></p></form>
<?php if ($clinics === []): ?><p><?= $this->t('directory.none') ?></p><?php endif ?>
<ul class="tiles"><?php foreach ($clinics as $one): ?><li class="tile tile--<?= $one['colour'] ?>"><?= $this->pic($one['picture']->unescaped(), 88) ?><h2><?= $one['name'] ?></h2><p><?= $one['city'] ?>, <?= $one['province'] ?></p>
<p class="small"><?php foreach ($one['services'] as $kind): ?><span class="tag"><?= $this->t('kind.' . $kind->unescaped()) ?></span> <?php endforeach ?></p><p class="small"><?php foreach ($one['languages'] as $index => $speaks): ?><?= $index > 0 ? ', ' : '' ?><?= $speaks ?><?php endforeach ?></p>
<?php if ($one['slug'] !== null): ?><p class="actions"><a class="button" href="<?= $this->path('/c/' . $one['slug']->unescaped()) ?>"><?= $this->t('directory.book') ?></a></p><?php else: ?><p class="small"><?= $this->t('directory.sample') ?></p><?php endif ?></li><?php endforeach ?></ul>
