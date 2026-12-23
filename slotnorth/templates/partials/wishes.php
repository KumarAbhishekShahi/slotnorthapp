<?php $names = []; foreach ($services as $one) { $names[$one['id']] = $this->both($one, 'name'); } ?>
<?= $this->field('service', ['type' => 'select', 'options' => $names, 'value' => (string) $service]) ?>
<?php $people = ['' => $this->t('book.any')]; foreach ($practitioners as $one) { $people[$one['id']] = $one['display_name']; } ?>
<?= $this->field('practitioner', ['type' => 'select', 'required' => false, 'options' => $people]) ?>
<?= $this->field('date_from', ['type' => 'date', 'value' => $today, 'min' => $today]) ?>
<?= $this->field('date_to', ['type' => 'date', 'value' => $last, 'min' => $today]) ?>
<fieldset class="field"><legend><?= $this->t('f.weekdays') ?></legend>
<?php for ($day = 1; $day <= 7; $day++): ?><div class="choice choice--inline"><input type="checkbox" id="weekdays<?= $day === 1 ? '' : $day ?>" name="weekdays[]" value="<?= $day ?>"<?= ($this->page()->old === [] ? $day <= 5 : $this->oldHas('weekdays', (string) $day)) ? ' checked' : '' ?>><label for="weekdays<?= $day === 1 ? '' : $day ?>"><?= $this->t('day.' . $day) ?></label></div><?php endfor ?>
<?= $this->error('weekdays') ?></fieldset>
<?= $this->field('day_part', ['type' => 'select', 'options' => ['any' => $this->t('part.any'), 'morning' => $this->t('part.morning'), 'afternoon' => $this->t('part.afternoon'), 'evening' => $this->t('part.evening')]]) ?>
