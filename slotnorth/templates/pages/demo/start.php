<div class="band band--sun"><div><h1><?= $this->t('nav.demo') ?></h1><p class="lead"><?= $this->t('demo.lead') ?></p><p class="small"><?= $this->t('demo.nightly') ?></p></div><?= $this->pic('rocket', 144) ?></div>
<?php if (!$ready): ?><p><?= $this->t('demo.not_ready') ?></p><?php else: ?>
<h2><?= $this->t('demo.clinic_side') ?></h2>
<ul class="tiles">
<li class="tile tile--mint"><?= $this->portrait('Dana Fictif', '', 104) ?><h3><?= $this->t('demo.owner') ?></h3><p><?= $this->t('demo.owner_text') ?></p><?= $this->postButton('/demo/enter', 'demo.enter_owner', ['role' => 'owner'], '') ?></li>
<li class="tile tile--sky"><?= $this->portrait('Sam Modelo', '', 104) ?><h3><?= $this->t('demo.practitioner') ?></h3><p><?= $this->t('demo.practitioner_text') ?></p><?= $this->postButton('/demo/enter', 'demo.enter_practitioner', ['role' => 'practitioner'], '') ?></li>
<li class="tile tile--coral"><?= $this->portrait('Marcus Pretend', '', 104) ?><h3><?= $this->t('demo.reception') ?></h3><p><?= $this->t('demo.reception_text') ?></p><?= $this->postButton('/demo/enter', 'demo.enter_reception', ['role' => 'reception'], '') ?></li>
</ul>
<h2><?= $this->t('demo.patient_side') ?></h2>
<ul class="tiles">
<li class="tile tile--lilac"><?= $this->portrait('Avery Testwood', '', 104) ?><h3><?= $this->t('demo.patient') ?></h3><p><?= $this->t('demo.portal_text') ?></p><?= $this->postButton('/demo/enter', 'demo.enter_patient', ['role' => 'patient'], '') ?></li>
<li class="tile tile--sun"><?= $this->pic('calendar', 104) ?><h3><?= $this->t('demo.visitor') ?></h3><p><?= $this->t('demo.patient_text') ?></p><?= $this->postButton('/demo/enter', 'demo.enter_visitor', ['role' => 'visitor'], '') ?></li>
<li class="tile tile--sky"><?= $this->pic('robot', 104) ?><h3><?= $this->t('demo.agent') ?></h3><p><?= $this->t('demo.agent_text') ?></p><p class="actions"><a class="button" href="/call"><?= $this->t('home.agent_try') ?></a></p></li>
</ul>
<p><?= $this->t('demo.outbox_text') ?> <a href="/demo/outbox"><?= $this->t('demo.outbox') ?></a></p>
<?php endif ?>
