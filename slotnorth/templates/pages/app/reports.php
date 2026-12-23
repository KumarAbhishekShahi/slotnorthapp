<div class="title-row"><h1><?= $this->t('nav.reports') ?></h1><a class="button button--outline" href="/app/reports.csv?from=<?= $from ?>&amp;to=<?= $to ?>"><?= $this->t('reports.download') ?></a></div>
<ul class="tabs"><?php foreach ($presets as $days => $first): ?><li><a href="/app/reports?from=<?= $first ?>&amp;to=<?= $today ?>"<?= $from->is((string) $first) && $to->is((string) $today) ? ' aria-current="page"' : '' ?>><?= $this->t('reports.days', ['days' => $days]) ?></a></li><?php endforeach ?></ul>
<form method="get" action="/app/reports" class="filters"><?= $this->field('from', ['type' => 'date', 'value' => $from, 'label' => $this->t('f.date_from')]) ?><?= $this->field('to', ['type' => 'date', 'value' => $to, 'label' => $this->t('f.date_to')]) ?><p class="actions"><button class="button button--outline" type="submit"><?= $this->t('reports.show') ?></button></p></form>
<?php if ($problem): ?><?= $this->partial('alert', ['kind' => 'info', 'title' => $this->t('reports.shortened'), 'text' => '']) ?><?php endif ?>
<p><?= $this->day($from) ?> – <?= $this->day($to) ?></p>
<?php if ($figures['people'] === [] && $figures['offered'] === 0): ?><p><?= $this->t('reports.empty') ?></p><?php endif ?>
<dl class="figures">
<div><dt><?= $this->t('reports.completed') ?></dt><dd><?= $figures['completed'] ?></dd></div>
<div><dt><?= $this->t('reports.missed_rate') ?></dt><dd><?= $this->percent($figures['missed_rate']) ?></dd><dd class="small"><?= $this->t('reports.of', ['part' => $figures['missed'], 'whole' => $figures['completed'] + $figures['missed']]) ?></dd></div>
<div><dt><?= $this->t('reports.refill_rate') ?></dt><dd><?= $this->percent($figures['refill_rate']) ?></dd><dd class="small"><?= $this->t('reports.of', ['part' => $figures['refilled'], 'whole' => $figures['offered']]) ?></dd></div>
<div><dt><?= $this->t('reports.form_rate') ?></dt><dd><?= $this->percent($figures['form_rate']) ?></dd><dd class="small"><?= $this->t('reports.of', ['part' => $figures['forms_submitted'], 'whole' => $figures['forms_sent']]) ?></dd></div>
</dl>
<?php if ($figures['people'] !== []): ?>
<table class="table"><thead><tr><th scope="col"><?= $this->t('f.practitioner') ?></th><?php foreach (['completed', 'missed', 'cancelled', 'late', 'online'] as $column): ?><th scope="col" class="number"><?= $this->t('reports.' . $column) ?></th><?php endforeach ?></tr></thead><tbody>
<?php foreach ($figures['people'] as $row): ?><tr><td data-label="<?= $this->t('f.practitioner') ?>"><?= $row['name'] ?></td><?php foreach (['completed', 'missed', 'cancelled', 'late', 'online'] as $column): ?><td class="number" data-label="<?= $this->t('reports.' . $column) ?>"><?= $row[$column] ?></td><?php endforeach ?></tr><?php endforeach ?>
</tbody></table>
<?php endif ?>
<section><h2><?= $this->t('reports.definitions') ?></h2><ul><li><?= $this->t('reports.define_missed') ?></li><li><?= $this->t('reports.define_refill') ?></li><li><?= $this->t('reports.define_forms') ?></li><li><?= $this->t('reports.define_period') ?></li></ul></section>
