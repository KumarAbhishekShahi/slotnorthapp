<p><a href="/app?date=<?= $local_date ?>"><?= $this->t('nav.today') ?></a></p>
<h1><?= $this->when($appointment['starts_at']) ?></h1>
<?= $this->errorSummary() ?>
<dl class="facts">
<dt><?= $this->t('f.patient') ?></dt><dd><a href="/app/patients/<?= $appointment['patient_id'] ?>"><?= $appointment['first_name'] ?> <?= $appointment['last_name'] ?></a><?php if ($appointment['patient_phone'] !== null): ?> · <?= $this->phone($appointment['patient_phone']) ?><?php endif ?></dd>
<dt><?= $this->t('visit.service') ?></dt><dd><?= $this->both($appointment, 'service') ?></dd>
<dt><?= $this->t('visit.with') ?></dt><dd><?= $appointment['practitioner_name'] ?></dd>
<dt><?= $this->t('visit.status') ?></dt><dd><?= $this->t('status.' . $appointment['status']->unescaped()) ?><?php if ($appointment['late_cancel'] === 1): ?> (<?= $this->t('visit.late') ?>)<?php endif ?><?php if ($appointment['cancel_reason'] !== null): ?> · <?= $appointment['cancel_reason'] ?><?php endif ?></dd>
</dl>
<?php if ($this->has('/app/billing') && !$appointment['status']->is('cancelled')): ?><div class="actions"><?php if ($this->can('billing') && ($appointment['status']->is('completed') || $appointment['status']->is('arrived'))): ?><?= $this->postButton('/app/billing', 'money.make', ['appointment' => $appointment['id']]) ?><?php endif ?><a class="button button--outline" href="/app/video/<?= $appointment['id'] ?>"><?= $this->icon('video') ?><?= $this->t('my.join') ?></a></div><?php endif ?>
<?php if ($statuses !== []): ?>
<div class="actions"><?php foreach ($statuses as $status): ?><?= $this->postButton('/app/appointments/' . $appointment['id'], 'visit.mark_' . $status->unescaped(), ['status' => $status]) ?><?php endforeach ?></div>
<?php endif ?>
<?php if ($upcoming): ?>
<details class="card"<?= $warn || isset($this->page()->errors['time']) || isset($this->page()->errors['date']) ? ' open' : '' ?>><summary><?= $this->t('visit.move') ?></summary>
<form method="post" action="/app/appointments/<?= $appointment['id'] ?>/move" novalidate>
<?= $this->formFields() ?>
<?php if ($warn): ?><?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('today.outside'), 'text' => $this->t('today.outside_text')]) ?><input type="hidden" name="warned" value="1"><?php endif ?>
<?php $people = []; foreach ($practitioners as $one) { $people[$one['id']] = $one['display_name']; } ?>
<?= $this->field('practitioner', ['type' => 'select', 'options' => $people, 'value' => (string) $appointment['practitioner_id']]) ?>
<?= $this->field('date', ['type' => 'date', 'value' => $local_date]) ?>
<?= $this->field('time', ['type' => 'time', 'step' => 300, 'value' => $local_time]) ?>
<?= $this->field('confirm', ['id' => 'move-confirm', 'type' => 'checkbox', 'required' => false, 'value' => true]) ?>
<?= $this->submit($warn ? 'today.book_anyway' : 'visit.move') ?>
</form></details>
<details class="card"<?= isset($this->page()->errors['reason']) ? ' open' : '' ?>><summary><?= $this->t('visit.cancel') ?></summary>
<form method="post" action="/app/appointments/<?= $appointment['id'] ?>/cancel" novalidate>
<?= $this->formFields() ?>
<?= $this->field('by', ['type' => 'select', 'options' => ['patient' => $this->t('visit.by_patient'), 'clinic' => $this->t('visit.by_clinic')]]) ?>
<?= $this->field('reason', ['required' => false, 'help' => 'help.reason_staff']) ?>
<?= $this->field('confirm', ['id' => 'cancel-confirm', 'type' => 'checkbox', 'required' => false, 'value' => true]) ?>
<p class="actions"><button class="button button--danger" type="submit"><?= $this->t('visit.cancel') ?></button></p>
</form></details>
<?php endif ?>
<section><h2><?= $this->t('nav.forms') ?></h2>
<?php if ($forms === []): ?><p><?= $this->t('visit.no_forms') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($forms as $form): ?><li><span><?php if ($this->can('form_answers') && ($form['status']->is('submitted') || $form['status']->is('reviewed'))): ?><a href="/app/responses/<?= $form['id'] ?>"><?= $form['template_name'] ?></a><?php else: ?><?= $form['template_name'] ?><?php endif ?> · <?= $this->t($form['dob_attempts'] >= $attempts ? 'form_status.locked' : 'form_status.' . $form['status']->unescaped()) ?></span>
<?php if ($upcoming && ($form['status']->is('sent') || $form['status']->is('in_progress'))): ?><?= $this->postButton('/app/appointments/' . $appointment['id'] . '/resend', 'visit.resend_form', ['message' => 'form', 'form' => $form['id']]) ?><?php endif ?></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('visit.messages') ?></h2>
<?php if ($messages === []): ?><p><?= $this->t('visit.no_messages') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($messages as $message): ?><li><span><?= $this->t('message.' . $message['template']->unescaped()) ?> · <?= $this->t('channel.' . $message['channel']->unescaped()) ?> · <?php if ($message['status']->is('failed')): ?><strong class="bad"><?= $this->t('visit.failed') ?></strong><?php elseif ($message['sent_at'] !== null): ?><?= $this->t('visit.sent_at', ['date' => $this->when($message['sent_at'])]) ?><?php else: ?><?= $this->t('message_status.' . $message['status']->unescaped()) ?><?php endif ?></span>
<?php if ($upcoming && $message['status']->is('failed') && in_array($message['template']->unescaped(), ['booking_confirmed', 'reminder_email', 'reminder_sms'], true)): ?><?= $this->postButton('/app/appointments/' . $appointment['id'] . '/resend', 'visit.resend', ['message' => $message['template']]) ?><?php endif ?></li><?php endforeach ?></ul>
<?php if ($upcoming): ?><?= $this->postButton('/app/appointments/' . $appointment['id'] . '/resend', 'visit.resend_confirmation', ['message' => 'booking_confirmed']) ?><?php endif ?></section>
<section><h2><?= $this->t('visit.history') ?></h2>
<ul class="rows"><?php foreach ($events as $event): ?><li><span><?= $this->t('event.' . $event['event']->unescaped()) ?><?php if ($event['event']->is('status_changed')): ?>: <?= $this->t('status.' . $event['to_value']->unescaped()) ?><?php endif ?> · <?= $event['full_name'] ?? $this->t('actor.' . $event['actor']->unescaped()) ?></span> <span class="small"><?= $this->when($event['created_at']) ?></span></li><?php endforeach ?></ul></section>
