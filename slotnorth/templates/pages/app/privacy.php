<h1><?= $this->t('nav.privacy_export') ?></h1>
<?= $this->errorSummary() ?>
<?php if ($closes_at !== null): ?><?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('close.date', ['date' => $this->when($closes_at, 'date')]), 'text' => '']) ?><?php endif ?>
<section><h2><?= $this->t('privacy.requests') ?></h2>
<?php if ($requests === []): ?><p><?= $this->t('privacy.none') ?></p><?php endif ?>
<?php foreach ($requests as $item): ?>
<article class="card"><h3><?= $this->t('privacy.kind_' . $item['kind']->unescaped()) ?>: <a href="/app/patients/<?= $item['patient_id'] ?>"><?= $item['first_name'] ?> <?= $item['last_name'] ?></a></h3>
<p><?= $this->t('privacy.status_' . $item['status']->unescaped()) ?> · <?= $this->t('privacy.due', ['date' => $this->when($item['due_at'], 'date')]) ?><?php if ($item['kind']->is('deletion')): ?> · <?= $item['retain_until'] === null ? $this->t('privacy.no_date') : $this->t('privacy.retain', ['date' => $this->day($item['retain_until'])]) ?><?php endif ?></p>
<?php if ((string) $item['details'] !== ''): ?><p class="keep-lines"><?= $item['details'] ?></p><?php endif ?>
<?php if ($item['decision_note'] !== null): ?><p><?= $item['decision_note'] ?></p><?php endif ?>
<?php if ($item['status']->is('open') && $this->can('privacy_decide')): ?>
<details<?= $this->page()->errors !== [] && $this->oldHas('id', (string) $item['id']) ? ' open' : '' ?>><summary><?= $this->t('privacy.decide') ?></summary><form method="post" action="/app/privacy" novalidate><?= $this->formFields() ?><input type="hidden" name="action" value="decide"><input type="hidden" name="id" value="<?= $item['id'] ?>">
<?= $this->field('decision', ['type' => 'select', 'options' => ['completed' => $this->t($item['kind']->is('deletion') ? 'privacy.do_delete' : 'privacy.do_complete'), 'refused' => $this->t('privacy.do_refuse')]]) ?>
<?= $this->field('decision_reason') ?>
<?php if ($item['kind']->is('deletion')): ?><p><strong><?= $this->t('privacy.delete_warning') ?></strong></p><?php if ($needs_password): ?><?= $this->field('decide_password', ['type' => 'password', 'label' => $this->t('f.current_password'), 'autocomplete' => 'current-password', 'required' => false]) ?><?php endif ?><?php endif ?>
<?= $this->submit('privacy.decide') ?></form></details>
<?php endif ?></article>
<?php endforeach ?>
<?php if ($patient === null): ?>
<form method="get" action="/app/privacy" role="search"><?= $this->field('q', ['label' => $this->t('privacy.add'), 'value' => $search, 'help' => 'patients.search_help', 'autocomplete' => 'off']) ?><p class="actions"><button class="button button--outline" type="submit"><?= $this->t('patients.search') ?></button></p></form>
<ul class="rows"><?php foreach ($found as $one): ?><li><a href="/app/privacy?patient=<?= $one['id'] ?>"><?= $one['name'] ?></a></li><?php endforeach ?></ul>
<?php else: ?>
<div class="card"><h3><?= $this->t('privacy.add') ?>: <?= $patient['name'] ?></h3>
<form <?= $this->mainForm('log') ?> action="/app/privacy" novalidate><?= $this->formFields() ?><input type="hidden" name="patient" value="<?= $patient['id'] ?>">
<?= $this->field('request_kind', ['type' => 'select', 'options' => ['access' => $this->t('privacy.kind_access'), 'correction' => $this->t('privacy.kind_correction'), 'deletion' => $this->t('privacy.kind_deletion')]]) ?>
<?= $this->field('details', ['type' => 'textarea', 'required' => false]) ?><?= $this->submit('privacy.add') ?></form></div>
<?php endif ?>
</section>
<?php if ($this->can('export_patient')): ?>
<section id="exports"><h2><?= $this->t('export.title') ?></h2>
<?php if ($exports === []): ?><p><?= $this->t('export.none') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($exports as $one): ?><li><span><?= $this->t($one['patient_id'] === null ? 'export.full' : 'export.one') ?> · <?= $this->when($one['created_at']) ?> · <?= $this->t('export.status_' . $one['status']->unescaped()) ?><?php if ($one['status']->is('ready')): ?> · <?= $this->t('export.size', ['size' => (int) ceil($one['size_bytes'] / 1024)]) ?> · <?= $this->t('team.until', ['date' => $this->when($one['expires_at'], 'date')]) ?><?php endif ?></span><?php if ($one['status']->is('ready')): ?> <a class="button button--outline" href="/app/exports/<?= $one['id'] ?>"><?= $this->t('export.download') ?></a><?php endif ?></li><?php endforeach ?></ul>
<?php if ($patient !== null || $this->can('export')): ?>
<form method="post" action="/app/exports" class="card" novalidate><?= $this->formFields() ?>
<h3><?= $patient === null ? $this->t('export.full') : $this->t('export.for', ['name' => $patient['name']]) ?></h3><p><?= $this->t('export.contents') ?></p>
<input type="hidden" name="scope" value="<?= $patient === null ? 'clinic' : 'patient' ?>"><input type="hidden" name="patient" value="<?= $patient['id'] ?? '' ?>">
<?php if ($needs_password): ?><?= $this->field('export_password', ['type' => 'password', 'label' => $this->t('f.current_password'), 'autocomplete' => 'current-password']) ?><?= $this->field('export_code', ['label' => $this->t('f.code'), 'help' => 'login.code_help', 'autocomplete' => 'one-time-code']) ?><?php endif ?>
<?= $this->submit('export.request') ?></form>
<?php endif ?></section>
<?php endif ?>
<?php if ($this->can('privacy_decide')): ?>
<section><h2><?= $this->t('privacy.past') ?></h2><p><?= $this->t('privacy.past_text', ['years' => $years]) ?></p>
<?php if ($past === []): ?><p><?= $this->t('privacy.past_none') ?></p><?php else: ?>
<form method="post" action="/app/privacy" novalidate><?= $this->formFields() ?><input type="hidden" name="action" value="delete">
<fieldset class="field"><legend><?= $this->t('f.records') ?></legend><?php foreach ($past as $index => $one): ?><div class="choice"><input type="checkbox" id="records<?= $index === 0 ? '' : $index ?>" name="records[]" value="<?= $one['id'] ?>"><label for="records<?= $index === 0 ? '' : $index ?>"><?= $one['first_name'] ?> <?= $one['last_name'] ?>, <?= $this->t('privacy.retain', ['date' => $this->day($one['retain_until'])]) ?></label></div><?php endforeach ?><?= $this->error('records') ?></fieldset>
<p><strong><?= $this->t('privacy.delete_warning') ?></strong></p>
<?php if ($needs_password): ?><?= $this->field('delete_password', ['type' => 'password', 'label' => $this->t('f.current_password'), 'autocomplete' => 'current-password']) ?><?php endif ?>
<p class="actions"><button class="button button--danger" type="submit"><?= $this->t('privacy.approve') ?></button></p></form><?php endif ?></section>
<?php if ($closes_at === null): ?>
<details class="card"<?= isset($this->page()->errors['have_export']) || isset($this->page()->errors['close_password']) ? ' open' : '' ?>><summary><?= $this->t('close.title') ?></summary><p><?= $this->t('close.text', ['days' => $days]) ?></p>
<form method="post" action="/app/close-account" novalidate><?= $this->formFields() ?><?= $this->field('have_export', ['type' => 'checkbox']) ?>
<?php if ($needs_password): ?><?= $this->field('close_password', ['type' => 'password', 'label' => $this->t('f.current_password'), 'autocomplete' => 'current-password']) ?><?php endif ?>
<p class="actions"><button class="button button--danger" type="submit"><?= $this->t('close.title') ?></button></p></form></details>
<?php endif ?><?php endif ?>
