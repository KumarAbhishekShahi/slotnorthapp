<h1><?= $this->t('book.review_title') ?></h1>
<?= $this->partial('visit', ['starts_at' => $starts_at, 'practitioner' => $practitioner['display_name'], 'service' => $this->both($service, 'name'), 'clinic' => $clinic]) ?>
<dl class="facts">
<dt><?= $this->t('f.name') ?></dt><dd><?= $data['first_name'] ?> <?= $data['last_name'] ?><?php if ((string) $data['preferred_name'] !== ''): ?> (<?= $data['preferred_name'] ?>)<?php endif ?></dd>
<dt><?= $this->t('book.dob') ?></dt><dd><?= $this->day($data['dob']) ?></dd>
<dt><?= $this->t('f.email') ?></dt><dd><?= $data['email'] ?></dd>
<dt><?= $this->t('f.phone') ?></dt><dd><?= $this->phone($data['phone']) ?></dd>
<?php if ((string) $data['contact_name'] !== ''): ?><dt><?= $this->t('f.contact_name') ?></dt><dd><?= $data['contact_name'] ?>, <?= $this->t('relation.' . $data['contact_relationship']->unescaped()) ?></dd><?php endif ?>
<dt><?= $this->t('book.texts') ?></dt><dd><?= $this->t($data['sms'] ? 'state.yes' : 'state.no') ?></dd>
</dl>
<?php $hidden = ['service' => $service['id'], 'practitioner' => $practitioner['id'], 'start' => $start, 'submission_key' => $submission_key] + $typed; $action = (string) $this->path('/c/' . $clinic['slug']->unescaped() . '/book'); ?>
<div class="actions">
<form <?= $this->mainForm('confirm') ?> action="<?= $action ?>">
<?= $this->formFields() ?>
<?php foreach ($hidden as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= $value ?>"><?php endforeach ?>
<input type="hidden" name="step" value="confirm">
<button class="button" type="submit" data-busy="<?= $this->t('book.booking') ?>"><?= $this->t('book.confirm') ?></button>
</form>
<?= $this->postButton($action, 'state.edit', $hidden + ['step' => 'edit']) ?>
</div>
