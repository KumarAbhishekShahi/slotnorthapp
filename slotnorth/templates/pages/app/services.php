<div class="title-row"><h1><?= $this->t('nav.services') ?></h1><?php if ($services !== []): ?><a class="button" href="/app/services/new"><?= $this->t('services.add') ?></a><?php endif ?></div>
<?php if ($services === []): ?>
<p><?= $this->t('services.empty') ?></p>
<p class="actions">
<?php foreach (['first', 'followup', 'massage'] as $example): ?>
<a class="button button--outline" href="/app/services/new?example=<?= $example ?>"><?= $this->t('services.example_' . $example) ?></a>
<?php endforeach ?>
<a class="button" href="/app/services/new"><?= $this->t('services.add') ?></a></p>
<?php endif ?>
<ul class="rows">
<?php foreach ($services as $service): ?>
<li><span><strong><?= $this->both($service, 'name') ?></strong> · <?= $this->t('book.minutes', ['minutes' => $service['duration_min']]) ?><?php if ($service['price_cents'] !== null): ?> · <?= $this->money($service['price_cents']) ?><?php endif ?><?php if ($service['active'] === 0): ?> (<?= $this->t('state.hidden') ?>)<?php endif ?></span> <a href="/app/services/<?= $service['id'] ?>"><?= $this->t('state.edit') ?><span class="hidden-label"> <?= $this->both($service, 'name') ?></span></a></li>
<?php endforeach ?>
</ul>
