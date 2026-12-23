<h1><?= $this->t('price.title') ?></h1>
<ul class="plans">
<?php foreach (['solo', 'clinic'] as $plan): ?><li class="card card--<?= $plan === 'solo' ? 'mint' : 'sun' ?>"><?= $this->pic($plan === 'solo' ? 'leaf' : 'hospital', 72) ?><h2><?= $this->t('plan.' . $plan) ?></h2><p><?= $this->t('price.' . $plan) ?></p><?php if (!$this->isDemo()): ?><p class="actions"><a class="button" href="/signup"><?= $this->t('nav.trial') ?></a></p><?php endif ?></li><?php endforeach ?>
</ul>
<p><?= $this->t('price.tax') ?> <?= $this->t('price.cancel') ?></p>
<p><?= $this->t('price.texts') ?></p>
<h2><?= $this->t('price.compare') ?></h2>
<table class="table"><thead><tr><th scope="col"><?= $this->t('price.included') ?></th><th scope="col"><?= $this->t('plan.solo') ?></th><th scope="col"><?= $this->t('plan.clinic') ?></th></tr></thead><tbody>
<?php foreach (['practitioners' => ['1', '5'], 'texts' => ['100', '300'], 'reception' => null, 'booking' => null, 'waitlist' => null, 'forms' => null, 'reports' => null, 'export' => null] as $row => $values): ?>
<tr><th scope="row"><?= $this->t('price.row_' . $row) ?></th><?php foreach ([0, 1] as $column): ?><td data-label="<?= $this->t($column === 0 ? 'plan.solo' : 'plan.clinic') ?>"><?= $values === null ? $this->t('state.yes') : $values[$column] ?></td><?php endforeach ?></tr>
<?php endforeach ?></tbody></table>
<p><?= $this->t('price.other') ?></p>
<p><?= $this->t('price.refund') ?></p>
