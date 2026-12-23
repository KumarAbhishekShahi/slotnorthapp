<?php
// One question of an intake form. Works without JavaScript: a question that depends on another in the same step is
// then always visible, and the server ignores it when it does not apply.
$q = $question; $name = 'q_' . $q['key']; $id = $name; $value = $q['answer'];
$bad = isset($this->page()->errors[$name]);
$posted = $this->page()->old !== [];
$type = $q['type']->unescaped();
$required = $q['required'];
$group = in_array($type, ['yes_no', 'single', 'multiple', 'body_areas'], true);
$many = in_array($type, ['multiple', 'body_areas'], true);
$options = $type === 'yes_no' ? [['value' => new \SlotNorth\Core\Safe('yes'), 'text' => $this->t('state.yes')], ['value' => new \SlotNorth\Core\Safe('no'), 'text' => $this->t('state.no')]] : $q['options'];
$chosen = static fn (string $option) => $value === null ? false : (is_array($value) ? in_array($option, array_map('strval', array_map(static fn ($item) => $item->unescaped(), $value)), true) : $value->is($option));
$about = trim(((string) $q['help'] !== '' ? $id . '-help ' : '') . ($bad ? $id . '-error' : ''));
$attributes = ($about === '' ? '' : ' aria-describedby="' . $about . '"') . ($bad ? ' aria-invalid="true"' : '');
$optional = $required ? '' : ' <span class="optional">' . $this->t('f.optional') . '</span>';
$show = $q['show_if'] === null ? '' : ' data-show-if="' . $q['show_if'] . '"';
?>
<?php if ($group): ?>
<fieldset class="field"<?= new \SlotNorth\Core\Markup($show . $attributes) ?>><legend><?= $q['text'] ?><?= new \SlotNorth\Core\Markup($optional) ?></legend>
<p class="field__help"<?= new \SlotNorth\Core\Markup((string) $q['help'] === '' ? '' : ' id="' . $id . '-help"') ?>><?= (string) $q['help'] === '' ? $this->t($many ? 'form.choose_many' : 'form.choose_one') : $q['help'] ?></p>
<?php foreach ($options as $index => $option): ?>
<?php $checked = $posted ? $this->oldHas($name, $option['value']->unescaped()) : $chosen($option['value']->unescaped()); ?>
<div class="choice"><input type="<?= $many ? 'checkbox' : 'radio' ?>" id="<?= $id ?><?= $index === 0 ? '' : '-' . $index ?>" name="<?= $name ?><?= $many ? '[]' : '' ?>" value="<?= $option['value'] ?>"<?= $checked ? ' checked' : '' ?>><label for="<?= $id ?><?= $index === 0 ? '' : '-' . $index ?>"><?= $option['text'] ?></label></div>
<?php endforeach ?>
<?= $this->error($name) ?>
</fieldset>
<?php else: ?>
<div class="field"<?= new \SlotNorth\Core\Markup($show) ?>><label for="<?= $id ?>"><?= $q['text'] ?><?= new \SlotNorth\Core\Markup($optional) ?></label>
<?php if ((string) $q['help'] !== ''): ?><p class="field__help" id="<?= $id ?>-help"><?= $q['help'] ?></p><?php endif ?>
<?php if ($type === 'long_text'): ?>
<textarea id="<?= $id ?>" name="<?= $name ?>" rows="4" maxlength="2000"<?= new \SlotNorth\Core\Markup($attributes) ?>><?= $posted ? $this->old($name) : $value ?></textarea>
<?php elseif ($type === 'number'): ?>
<div class="parts"><input class="w8" type="text" inputmode="decimal" id="<?= $id ?>" name="<?= $name ?>" value="<?= $posted ? $this->old($name) : ($value['value'] ?? '') ?>"<?= new \SlotNorth\Core\Markup($attributes) ?>>
<select name="<?= $name ?>_unit" aria-label="<?= $q['text'] ?>"><?php foreach ($options as $option): $selected = isset($value['unit']) && $value['unit']->is($option['value']->unescaped()); ?><option value="<?= $option['value'] ?>"<?= $selected ? ' selected' : '' ?>><?= $option['text'] ?></option><?php endforeach ?></select></div>
<?php else: ?>
<input type="<?= $type === 'date' ? 'date' : 'text' ?>" id="<?= $id ?>" name="<?= $name ?>" maxlength="200" value="<?= $posted ? $this->old($name) : $value ?>"<?= new \SlotNorth\Core\Markup($attributes) ?>>
<?php endif ?>
<?= $this->error($name) ?>
</div>
<?php endif ?>
