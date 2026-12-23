<div class="title-row"><h1 class="with-icon"><?= $this->portrait($patient['first_name'], $patient['last_name'], 72) ?><?= $patient['first_name'] ?> <?= $patient['last_name'] ?></h1><?php if ($this->can('appointments')): ?><a class="button" href="/app/appointments?patient=<?= $patient['id'] ?>"><?= $this->t('today.book') ?></a><?php endif ?></div>
<?php if ($this->has('/app/care/1') || $this->has('/app/inbox')): ?><p class="actions"><?php if ($this->can('care')): ?><a class="button button--outline" href="/app/care/<?= $patient['id'] ?>"><?= $this->pic('memo', 24) ?><?= $this->t('care.title') ?></a><?php endif ?><?php if ($this->can('inbox')): ?><a class="button button--outline" href="/app/inbox/<?= $patient['id'] ?>"><?= $this->pic('chat', 24) ?><?= $this->t('my.messages') ?></a><?php endif ?></p><?php endif ?>
<?php if ($patient['possible_duplicate_of'] !== null): ?>
<div class="alert alert--warning"><?= $this->icon('warning') ?><p><strong><?= $this->t('patients.duplicate') ?></strong> <?php if ($this->can('merge')): ?><a href="/app/patients/<?= $patient['possible_duplicate_of'] ?>?merge=<?= $patient['id'] ?>"><?= $this->t('patients.compare') ?></a><?php endif ?></p></div>
<?php endif ?>
<?= $this->errorSummary() ?>
<section><h2><?= $this->t('patient.visits') ?></h2>
<?php if ($visits === []): ?><p><?= $this->t('patient.no_visits') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($visits as $visit): ?><li><a href="/app/appointments/<?= $visit['id'] ?>"><?= $this->when($visit['starts_at']) ?></a> <span><?= $this->both($visit, 'service') ?>, <?= $visit['practitioner_name'] ?> · <?= $this->t('status.' . $visit['status']->unescaped()) ?></span></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('nav.forms') ?></h2>
<?php if ($forms === []): ?><p><?= $this->t('visit.no_forms') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($forms as $form): ?><li><span><?php if ($this->can('form_answers') && ($form['status']->is('submitted') || $form['status']->is('reviewed'))): ?><a href="/app/responses/<?= $form['id'] ?>"><?= $form['template_name'] ?></a><?php else: ?><?= $form['template_name'] ?><?php endif ?></span> <span><?= $this->t('form_status.' . $form['status']->unescaped()) ?></span></li><?php endforeach ?></ul></section>
<details class="card"<?= $this->page()->errors !== [] ? ' open' : '' ?>><summary><?= $this->t('patient.edit') ?></summary>
<form <?= $this->mainForm('patient') ?> action="/app/patients/<?= $patient['id'] ?>" novalidate>
<?= $this->formFields() ?>
<?= $this->partial('person', ['staff' => true, 'v' => $patient]) ?>
<?= $this->field('language', ['type' => 'select', 'value' => $patient['locale'], 'options' => ['en-CA' => $this->t('lang.en-CA'), 'fr-CA' => $this->t('lang.fr-CA')]]) ?>
<?= $this->field('note', ['type' => 'textarea', 'required' => false, 'value' => $patient['note'], 'help' => 'patient.note']) ?>
<?php if ($patient['possible_duplicate_of'] !== null): ?><?= $this->field('not_duplicate', ['type' => 'checkbox', 'required' => false]) ?><?php endif ?>
<?= $this->submit() ?>
</form></details>
<section><h2><?= $this->t('patient.contact') ?></h2>
<dl class="facts"><dt><?= $this->t('book.dob') ?></dt><dd><?= $this->day($patient['dob']) ?></dd>
<dt><?= $this->t('f.email') ?></dt><dd><?= $patient['email'] ?? '–' ?></dd><dt><?= $this->t('f.phone') ?></dt><dd><?= $patient['phone'] === null ? '–' : $this->phone($patient['phone']) ?></dd>
<?php if ($patient['contact_name'] !== null): ?><dt><?= $this->t('patient.contact_person') ?></dt><dd><?= $patient['contact_name'] ?><?php if ($patient['contact_relationship'] !== null): ?>, <?= $this->t('relation.' . $patient['contact_relationship']->unescaped()) ?><?php endif ?></dd><?php endif ?>
<?php if ((string) $patient['note'] !== ''): ?><dt><?= $this->t('f.note') ?></dt><dd class="keep-lines"><?= $patient['note'] ?></dd><?php endif ?></dl></section>
<details class="card"><summary><?= $this->t('visit.messages') ?></summary>
<?php if ($messages === []): ?><p><?= $this->t('visit.no_messages') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($messages as $message): ?><li><span><?= $this->t('message.' . $message['template']->unescaped()) ?> · <?= $this->t('channel.' . $message['channel']->unescaped()) ?></span> <span class="small"><?= $this->t('message_status.' . $message['status']->unescaped()) ?> <?= $message['sent_at'] === null ? '' : $this->when($message['sent_at']) ?></span></li><?php endforeach ?></ul></details>
<details class="card"><summary><?= $this->t('patient.consents') ?></summary>
<p><?= $this->t('patient.texts') ?>: <?= $this->t($patient['sms_opt_in'] === 1 ? 'state.yes' : 'state.no') ?> · <?= $this->t('patient.emails') ?>: <?= $this->t($patient['email_opt_out'] === 1 ? 'state.no' : 'state.yes') ?></p>
<ul class="rows"><?php foreach ($consents as $consent): ?><li><span><?= $this->t('consent.' . $consent['kind']->unescaped()) ?>: <?= $this->t('consent.' . $consent['action']->unescaped()) ?></span> <span class="small"><?= $this->when($consent['created_at']) ?> · <?= $consent['wording_version'] ?></span></li><?php endforeach ?></ul></details>
<?php if ($this->can('export_patient') && $this->has('/app/privacy')): ?><p><a href="/app/privacy?patient=<?= $patient['id'] ?>"><?= $this->t('patient.export') ?></a></p><?php endif ?>
