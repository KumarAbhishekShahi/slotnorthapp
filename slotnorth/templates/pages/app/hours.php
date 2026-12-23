<h1><?= $this->t('nav.hours') ?></h1>
<?= $this->errorSummary() ?>
<?php if (count($practitioners) > 1): ?>
<ul class="tabs">
<?php foreach ($practitioners as $one): ?>
<li><a href="/app/hours?practitioner=<?= $one['id'] ?>"<?= $one['id'] === $practitioner['id'] ? ' aria-current="page"' : '' ?>><?= $one['display_name'] ?></a></li>
<?php endforeach ?>
</ul>
<?php endif ?>
<?php foreach ([['affected', $affected, $closure !== null], ['conflicts', $conflicts, $conflicts !== []]] as [$name, $list, $show]): ?>
<?php if ($show): ?>
<section id="<?= $name ?>" class="card">
<h2><?= $this->t('hours.' . $name, ['count' => count($list)]) ?></h2>
<p><?= $this->t($list === [] ? 'hours.nobody' : 'hours.still_booked') ?></p>
<ul class="rows">
<?php foreach ($list as $row): ?>
<li><a href="/app/appointments/<?= $row['id'] ?>"><?= $this->when($row['starts_at']) ?></a> <span><?= $row['first_name'] ?> <?= $row['last_name'] ?>, <?= $row['practitioner_name'] ?></span></li>
<?php endforeach ?>
</ul>
<?php if ($name === 'affected' && $list !== []): ?>
<?= $this->postButton('/app/hours', 'hours.message', ['action' => 'message', 'id' => $closure['id'], 'practitioner' => $practitioner['id']], '') ?>
<?php endif ?>
</section>
<?php endif ?>
<?php endforeach ?>
<section>
<h2><?= $this->t('hours.weekly') ?>: <?= $practitioner['display_name'] ?></h2>
<form <?= $this->mainForm('weekly') ?> novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="practitioner" value="<?= $practitioner['id'] ?>">
<?php for ($day = 1; $day <= 7; $day++): ?>
<fieldset class="day-hours"><legend><?= $this->t('day.' . $day) ?></legend>
<?php for ($n = 1; $n <= $periods; $n++): ?>
<?php $field = "h_{$day}_{$n}"; $value = $weekly[$day][$n - 1] ?? ['', '']; ?>
<span class="period"><?php foreach (['start' => 0, 'end' => 1] as $edge => $at): ?><label class="hidden-label" for="<?= $field ?>_<?= $edge ?>"><?= $this->t('day.' . $day) ?>, <?= $this->t('hours.period') ?> <?= $n ?>, <?= $this->t('hours.' . $edge) ?></label><input type="time" id="<?= $field ?>_<?= $edge ?>" name="<?= $field ?>_<?= $edge ?>" value="<?= $this->page()->old !== [] ? $this->old($field . '_' . $edge) : $value[$at] ?>"<?= isset($this->page()->errors[$field . '_start']) ? ' aria-invalid="true"' : '' ?>><?= $edge === 'start' ? ' – ' : '' ?><?php endforeach ?></span>
<?= $this->error($field . '_start') ?><?= $this->error($field . '_end') ?>
<?php endfor ?>
</fieldset>
<?php endfor ?>
<?= $this->submit() ?>
</form>
</section>
<section>
<h2><?= $this->t('hours.exceptions') ?></h2>
<?php if ($exceptions === []): ?><p><?= $this->t('hours.no_exceptions') ?></p><?php endif ?>
<ul class="rows">
<?php foreach ($exceptions as $row): ?>
<li><span><strong><?= $this->t('hours.kind_' . $row['kind']->unescaped()) ?></strong> <?= $this->when($row['starts_at']) ?> – <?= $this->when($row['ends_at']) ?><?php if ($row['practitioner_id'] === null): ?> · <?= $this->t('hours.whole_clinic') ?><?php endif ?><?php if ($row['label'] !== null): ?> · <?= $row['label'] ?><?php endif ?></span>
<?php if (!$own || $row['practitioner_id'] !== null): ?><?= $this->postButton('/app/hours', 'team.remove', ['action' => 'remove', 'id' => $row['id'], 'practitioner' => $practitioner['id']], 'danger') ?><?php endif ?></li>
<?php endforeach ?>
</ul>
<h3><?= $this->t('hours.add') ?></h3>
<form method="post" action="/app/hours" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="action" value="exception">
<input type="hidden" name="practitioner" value="<?= $practitioner['id'] ?>">
<?= $this->field('kind', ['type' => 'select', 'options' => ['closed' => $this->t('hours.kind_closed'), 'extra' => $this->t('hours.kind_extra')]]) ?>
<?php if (!$own): ?>
<?= $this->field('scope', ['type' => 'select', 'options' => ['one' => $practitioner['display_name'], 'clinic' => $this->t('hours.whole_clinic')]]) ?>
<?php endif ?>
<?= $this->field('from_date', ['type' => 'date']) ?>
<?= $this->field('from_time', ['type' => 'time', 'required' => false, 'help' => 'help.whole_day']) ?>
<?= $this->field('to_date', ['type' => 'date', 'required' => false]) ?>
<?= $this->field('to_time', ['type' => 'time', 'required' => false]) ?>
<?= $this->field('label', ['required' => false, 'help' => 'help.label']) ?>
<?= $this->submit('hours.add') ?>
</form>
</section>
<section>
<h2><?= $this->t('hours.import') ?></h2>
<p><?= $this->t('hours.import_text') ?></p>
<form method="post" action="/app/hours/import" enctype="multipart/form-data" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="practitioner" value="<?= $practitioner['id'] ?>">
<?= $this->field('calendar', ['type' => 'file', 'help' => 'help.calendar']) ?>
<?= $this->submit('hours.import') ?>
</form>
</section>
