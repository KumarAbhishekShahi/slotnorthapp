<?php $v = $service ?? $example ?? []; ?>
<p><a href="/app/services"><?= $this->t('nav.services') ?></a></p>
<h1><?= $service === null ? $this->t('services.add') : $this->both($service, 'name') ?></h1>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('service') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('name_en', ['value' => $v['name_en'] ?? '']) ?>
<?= $this->field('name_fr', ['value' => $v['name_fr'] ?? '', 'required' => false]) ?>
<?= $this->field('description_en', ['type' => 'textarea', 'rows' => 2, 'value' => $v['description_en'] ?? '', 'required' => false]) ?>
<?= $this->field('description_fr', ['type' => 'textarea', 'rows' => 2, 'value' => $v['description_fr'] ?? '', 'required' => false]) ?>
<?= $this->field('duration_min', ['type' => 'number', 'min' => 10, 'max' => 240, 'step' => 5, 'value' => $v['duration_min'] ?? 45]) ?>
<?= $this->field('buffer_min', ['type' => 'number', 'min' => 0, 'max' => 60, 'step' => 5, 'value' => $v['buffer_min'] ?? 0, 'help' => 'help.buffer']) ?>
<?= $this->field('price', ['inputmode' => 'decimal', 'required' => false, 'value' => isset($v['price_cents']) ? number_format($v['price_cents'] / 100, 2, '.', '') : '', 'help' => 'help.price']) ?>
<?= $this->field('tax_note', ['type' => 'select', 'value' => $v['tax_note'] ?? 'not_shown', 'options' => ['not_shown' => $this->t('tax.not_shown'), 'plus_tax' => $this->t('tax.plus_tax'), 'no_tax' => $this->t('tax.no_tax')]]) ?>
<?php if ($practitioners !== []): ?>
<fieldset class="field" id="practitioners"><legend><?= $this->t('services.who') ?></legend>
<?php foreach ($practitioners as $one): ?>
<div class="choice"><input type="checkbox" id="p<?= $one['id'] ?>" name="practitioners[]" value="<?= $one['id'] ?>"<?= ($this->page()->old !== [] ? $this->oldHas('practitioners', (string) $one['id']) : in_array($one['id'], $chosen, true)) ? ' checked' : '' ?>><label for="p<?= $one['id'] ?>"><?= $one['display_name'] ?></label></div>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<?php if ($templates !== []): ?>
<fieldset class="field"><legend><?= $this->t('services.forms') ?></legend>
<?php foreach ($templates as $one): ?>
<div class="choice"><input type="checkbox" id="t<?= $one['id'] ?>" name="forms[]" value="<?= $one['id'] ?>"<?= ($this->page()->old !== [] ? $this->oldHas('forms', (string) $one['id']) : isset($forms[$one['id']])) ? ' checked' : '' ?>><label for="t<?= $one['id'] ?>"><?= $one['name'] ?></label>
<label class="hidden-label" for="a<?= $one['id'] ?>"><?= $this->t('services.applies') ?> <?= $one['name'] ?></label>
<select id="a<?= $one['id'] ?>" name="applies_<?= $one['id'] ?>"><option value="new_patients"><?= $this->t('services.new_patients') ?></option><option value="every_visit"<?= isset($forms[$one['id']]) && $forms[$one['id']]->is('every_visit') ? ' selected' : '' ?>><?= $this->t('services.every_visit') ?></option></select></div>
<?php endforeach ?>
</fieldset>
<?php endif ?>
<?= $this->field('bookable_online', ['type' => 'checkbox', 'required' => false, 'value' => ($v['bookable_online'] ?? 1) === 1]) ?>
<?= $this->field('active', ['type' => 'checkbox', 'required' => false, 'value' => ($v['active'] ?? 1) === 1, 'help' => 'help.hide_service']) ?>
<?= $this->submit() ?>
</form>
