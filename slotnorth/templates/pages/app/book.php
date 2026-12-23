<h1><?= $this->t('today.book') ?></h1>
<?= $this->errorSummary() ?>
<?php if ($patient === null && !$is_new): ?>
<form method="get" action="/app/appointments" role="search">
<?php foreach ($values as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= $value ?>"><?php endforeach ?>
<?= $this->field('q', ['label' => $this->t('patients.find'), 'value' => $search, 'help' => 'patients.search_help', 'autocomplete' => 'off']) ?>
<p class="actions"><button class="button" type="submit" data-busy="<?= $this->t('patients.searching') ?>"><?= $this->t('patients.search') ?></button>
<a class="button button--outline" href="/app/appointments?patient=new&amp;<?= http_build_query(array_map('strval', array_map(fn ($value) => $value->unescaped(), $values)), '', '&amp;') ?>"><?= $this->t('patients.add') ?></a></p>
</form>
<?php if (mb_strlen($search->unescaped()) >= 2): ?>
<?php if ($results === []): ?><p><?= $this->t('patients.none', ['text' => $search]) ?></p><?php endif ?>
<ul class="rows"><?php foreach ($results as $one): ?><li><a href="/app/appointments?patient=<?= $one['id'] ?>&amp;<?= http_build_query(array_map(fn ($value) => $value->unescaped(), $values), '', '&amp;') ?>"><?= $one['first_name'] ?> <?= $one['last_name'] ?></a> <span><?= $one['born'] ?></span></li><?php endforeach ?></ul>
<?php endif ?>
<?php else: ?>
<form <?= $this->mainForm('book') ?> action="/app/appointments" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="patient" value="<?= $is_new ? 'new' : $patient['id'] ?>">
<?php if ($warn): ?>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('today.outside'), 'text' => $this->t('today.outside_text')]) ?>
<input type="hidden" name="warned" value="1">
<?php endif ?>
<?php if ($patient !== null): ?><p><strong><?= $patient['first_name'] ?> <?= $patient['last_name'] ?></strong>, <?= $patient['born'] ?></p><?php endif ?>
<?php $names = []; foreach ($services as $one) { $names[$one['id']] = $this->t('today.service_option', ['name' => $this->both($one, 'name'), 'minutes' => $one['duration_min']]); } ?>
<?= $this->field('service', ['type' => 'select', 'options' => $names, 'value' => $values['service']]) ?>
<?php $people = []; foreach ($practitioners as $one) { $people[$one['id']] = $one['display_name']; } ?>
<?= $this->field('practitioner', ['type' => 'select', 'options' => $people, 'value' => $values['practitioner']]) ?>
<?= $this->field('date', ['type' => 'date', 'value' => $values['date']]) ?>
<?= $this->field('time', ['type' => 'time', 'step' => 300, 'value' => $values['time']]) ?>
<?php if ($is_new): ?><?= $this->partial('person', ['staff' => true]) ?><?php endif ?>
<?= $this->field('confirm', ['type' => 'checkbox', 'required' => false, 'value' => true]) ?>
<?= $this->submit($warn ? 'today.book_anyway' : 'today.book') ?>
</form>
<?php endif ?>
