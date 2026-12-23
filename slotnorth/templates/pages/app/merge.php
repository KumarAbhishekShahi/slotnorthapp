<h1><?= $this->t('merge.title') ?></h1>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('merge.warning'), 'text' => $this->t('merge.text')]) ?>
<form <?= $this->mainForm('merge') ?> action="/app/patients/<?= $keep['id'] ?>/merge">
<?= $this->formFields() ?><input type="hidden" name="other" value="<?= $other['id'] ?>">
<table class="table"><thead><tr><th scope="col"><?= $this->t('merge.field') ?></th><th scope="col"><?= $this->t('merge.keep') ?></th><th scope="col"><?= $this->t('merge.other') ?></th></tr></thead><tbody>
<?php foreach (['first_name', 'last_name', 'preferred_name', 'dob', 'email', 'phone', 'locale', 'contact_name', 'contact_relationship'] as $field): ?>
<tr><th scope="row"><?= $this->t($field === 'dob' ? 'book.dob' : ($field === 'locale' ? 'f.language' : 'f.' . $field)) ?></th>
<?php foreach (['keep' => $keep, 'other' => $other] as $side => $record): ?>
<td data-label="<?= $this->t('merge.' . $side) ?>"><input type="radio" id="<?= $field ?>-<?= $side ?>" name="take_<?= $field ?>" value="<?= $side ?>"<?= $side === ($keep[$field] === null && $other[$field] !== null ? 'other' : 'keep') ? ' checked' : '' ?>> <label for="<?= $field ?>-<?= $side ?>"><?= $record[$field] ?? '–' ?></label></td>
<?php endforeach ?></tr>
<?php endforeach ?>
</tbody></table>
<p><?= $this->t('merge.consent') ?></p>
<p class="actions"><button class="button button--danger" type="submit"><?= $this->t('merge.button') ?></button> <a class="button button--outline" href="/app/patients/<?= $keep['id'] ?>"><?= $this->t('manage.keep_both') ?></a></p>
</form>
