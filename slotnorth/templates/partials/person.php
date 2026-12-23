<?php /* The F02 fields, shared by the booking page and staff pages. $v holds current values. */ $v ??= []; $staff ??= false; ?>
<?= $this->field('first_name', ['autocomplete' => 'given-name', 'value' => $v['first_name'] ?? '']) ?>
<?= $this->field('last_name', ['autocomplete' => 'family-name', 'value' => $v['last_name'] ?? '']) ?>
<?= $this->field('preferred_name', ['required' => false, 'value' => $v['preferred_name'] ?? '']) ?>
<?= $this->birthDate('dob', $staff ? '' : 'book.dobhelp', $v['dob'] ?? '') ?>
<?= $this->field('email', ['type' => 'email', 'autocomplete' => 'email', 'required' => !$staff, 'value' => $v['email'] ?? '']) ?>
<?= $this->field('phone', ['type' => 'tel', 'autocomplete' => 'tel-national', 'inputmode' => 'tel', 'required' => !$staff, 'value' => $this->phone($v['phone'] ?? null)]) ?>
<?= $this->field('for_other', ['type' => 'checkbox', 'required' => false, 'label' => $this->t($staff ? 'f.for_other' : 'book.other'), 'value' => isset($v['contact_name'])]) ?>
<div class="indent" data-shown-by="for_other">
<?= $this->field('contact_name', ['label' => $this->t($staff ? 'f.contact_name_staff' : 'f.contact_name'), 'required' => false, 'help' => $staff ? 'help.contact_staff' : 'help.contact', 'value' => $v['contact_name'] ?? '']) ?>
<?= $this->field('contact_relationship', ['type' => 'select', 'required' => false, 'value' => $v['contact_relationship'] ?? '', 'options' => ['' => '', 'parent' => $this->t('relation.parent'), 'guardian' => $this->t('relation.guardian'), 'caregiver' => $this->t('relation.caregiver'), 'other' => $this->t('relation.other')]]) ?>
</div>
