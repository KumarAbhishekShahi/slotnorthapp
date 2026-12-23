<h1><?= $this->t('setup.title') ?></h1>
<?php if ($missing !== []): ?>
<div class="alert alert--error" role="alert" tabindex="-1" data-focus><?= $this->icon('error') ?><div><strong><?= $this->t('setup.missing') ?></strong><ul>
<?php foreach ($missing as $step): ?>
<li><a href="<?= $step->is('verify') ? '#verify' : $links[$step->unescaped()] ?>"><?= $this->t('setup.step_' . $step->unescaped()) ?></a></li>
<?php endforeach ?>
</ul></div></div>
<?php endif ?>
<?php if ($live): ?>
<section class="card"><h2><?= $this->t('setup.live') ?></h2>
<p><a id="booking-link" href="<?= $address ?>"><?= $address ?></a></p>
<p class="actions"><button class="button" type="button" data-copy="#booking-link" data-copied="<?= $this->t('setup.copied') ?>" hidden><?= $this->t('setup.copy') ?></button></p></section>
<?php endif ?>
<?php if (!$verified): ?>
<section id="verify"><?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('setup.step_verify'), 'text' => $this->t('setup.verify_text')]) ?>
<?= $this->postButton('/app/setup', 'setup.resend', ['action' => 'resend']) ?></section>
<?php endif ?>
<p><?= $this->t('setup.progress', ['done' => $done]) ?></p>
<ol class="checklist">
<?php foreach ($steps as $step => $ready): ?>
<li><?= $this->icon($ready ? 'success' : 'info') ?><span><a href="<?= $links[$step] ?>"><?= $this->t('setup.step_' . $step) ?></a><br><span class="small"><?= $this->t($ready ? 'setup.ready' : 'setup.todo_' . $step) ?></span></span></li>
<?php endforeach ?>
</ol>
<?php if (!$live): ?>
<?= $this->postButton('/app/setup', 'setup.publish', ['action' => 'publish'], '') ?>
<?php endif ?>
