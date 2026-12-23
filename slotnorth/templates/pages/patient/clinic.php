<div class="cover"><img src="<?= $this->asset('img/room.svg') ?>" alt="" width="960" height="300"></div>
<h1><?= $this->t('book.title', ['clinic' => $clinic['name']]) ?></h1>
<p><?php if ($clinic['address_line'] !== null): ?><?= $clinic['address_line'] ?>, <?= $clinic['city'] ?> <?= $clinic['postal_code'] ?><br><?php endif ?>
<?php if ($clinic['phone'] !== null): ?><a href="tel:<?= $clinic['phone'] ?>"><?= $this->phone($clinic['phone']) ?></a><?php endif ?></p>
<?php if (!$open): ?>
<?= $this->partial('alert', ['kind' => 'info', 'title' => $this->t('book.closed'), 'text' => $clinic['phone'] === null ? '' : $this->t('book.call', ['phone' => $this->phone($clinic['phone'])])]) ?>
<?php else: ?>
<?php if ($preview): ?>
<?= $this->partial('alert', ['kind' => 'info', 'title' => $this->t('book.preview'), 'text' => $this->t('book.preview_text')]) ?>
<?php endif ?>
<p class="small"><?= $this->t('book.emergency') ?></p>
<?php if ($this->has('/chat')): ?><p class="helper"><?= $this->pic('robot', 40) ?><a href="/chat"><?= $this->t('agent.ask') ?></a> · <a href="/call"><?= $this->t('agent.or_call') ?></a></p><?php endif ?>
<?php if ($services === []): ?>
<p><?= $this->t('book.no_services') ?></p>
<?php else: ?>
<form method="get" action="<?= $this->path('/c/' . $clinic['slug']->unescaped()) ?>#times" data-auto>
<fieldset class="field"><legend><?= $this->t('book.service') ?></legend>
<?php foreach ($services as $one): ?>
<div class="choice choice--tile"><input type="radio" id="s<?= $one['id'] ?>" name="service" value="<?= $one['id'] ?>" required<?= $service !== null && $service['id'] === $one['id'] ? ' checked' : '' ?>>
<label for="s<?= $one['id'] ?>"><strong><?= $this->both($one, 'name') ?></strong> · <?= $this->t('book.minutes', ['minutes' => $one['duration_min']]) ?><?php if ($one['price_cents'] !== null): ?> · <?= $this->money($one['price_cents']) ?><?php if ($one['tax_note']->is('plus_tax')): ?> <?= $this->t('book.plus_tax') ?><?php endif ?><?php endif ?>
<?php if ((string) $this->both($one, 'description') !== ''): ?><br><span class="small"><?= $this->both($one, 'description') ?></span><?php endif ?></label></div>
<?php endforeach ?>
</fieldset>
<?php if (count($practitioners) > 1): ?>
<fieldset class="field"><legend><?= $this->t('book.practitioner') ?></legend>
<div class="choice"><input type="radio" id="p0" name="practitioner" value=""<?= $practitioner === null ? ' checked' : '' ?>><label for="p0"><?= $this->t('book.any') ?></label></div>
<?php foreach ($practitioners as $one): ?>
<div class="choice choice--tile choice--person"><input type="radio" id="p<?= $one['id'] ?>" name="practitioner" value="<?= $one['id'] ?>"<?= $practitioner === $one['id'] ? ' checked' : '' ?>><label for="p<?= $one['id'] ?>"><?= $this->portrait($one['display_name'], '', 56) ?><span><strong><?= $one['display_name'] ?></strong>, <?= $this->both($one, 'title') ?><?php if ($one['languages'] !== null): ?> · <span class="small"><?= $one['languages'] ?></span><?php endif ?></span></label></div>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<p class="actions"><button class="button<?= $service === null ? '' : ' button--outline' ?>" type="submit"><?= $this->t('book.show') ?></button></p>
</form>
<?php if ($service !== null): ?>
<section id="times" aria-labelledby="times-title">
<h2 id="times-title"><?= $this->t('book.time') ?></h2>
<p class="small"><?= $clinic['timezone']->is('America/Toronto') ? $this->t('book.zone') : $this->t('book.zone_other', ['zone' => $this->t('zone.' . str_replace('/', '_', $clinic['timezone']->unescaped()))]) ?></p>
<div data-times="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/times') ?>" data-error="<?= $this->t('book.load_error', ['phone' => $this->phone($clinic['phone'])]) ?>" aria-live="polite">
<?= $this->partial('times', get_defined_vars()) ?>
</div>
<?php if ($this->has('/c/x/waitlist')): ?>
<p class="actions"><a class="button button--outline" href="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/waitlist') ?>?service=<?= $service['id'] ?>"><?= $this->t('wait.join') ?></a></p>
<?php endif ?>
</section>
<?php endif ?>
<?php endif ?>
<?php if ((string) $this->both($clinic, 'cancellation_policy') !== ''): ?>
<section><h2><?= $this->t('book.policy') ?></h2><p class="keep-lines"><?= $this->both($clinic, 'cancellation_policy') ?></p></section>
<?php endif ?>
<?php endif ?>
