<p><a href="/app/patients/<?= $patient_id ?>"><?= $patient ?></a></p>
<h1><?= $title ?></h1>
<dl class="facts"><dt><?= $this->t('f.patient') ?></dt><dd><?= $patient ?>, <?= $this->day($dob) ?></dd>
<dt><?= $this->t('response.version') ?></dt><dd><?= $version ?></dd><dt><?= $this->t('f.language') ?></dt><dd><?= $language ?></dd>
<dt><?= $this->t('response.submitted') ?></dt><dd><?= $this->when($submitted_at) ?></dd>
<?php if ($reviewed_at !== null): ?><dt><?= $this->t('form_status.reviewed') ?></dt><dd><?= $this->when($reviewed_at) ?>, <?= $reviewed_by ?></dd><?php endif ?></dl>
<div class="actions"><?php if ($reviewed_at === null): ?><?= $this->postButton('/app/responses/' . $id, 'response.mark', [], '') ?><?php endif ?><a class="button button--outline" href="/app/responses/<?= $id ?>.pdf"><?= $this->t('response.print') ?></a></div>
<?php $own_words = false; ?>
<?php foreach ($steps as $step): ?>
<section class="card"><h2><?= $step['name'] ?></h2><dl class="answers"><?php foreach ($step['rows'] as $row): $own_words = $own_words || $row['translate']; ?><dt><?= $row['question'] ?></dt><dd class="keep-lines"><?= $row['answer'] ?><?php if ($row['long'] && $may_translate): ?><?= $this->partial('translate', ['id' => $id, 'question' => $row['key'], 'result' => $translated !== null && $translated['question']->is($row['key']->unescaped()) ? $translated : null]) ?><?php endif ?></dd><?php endforeach ?></dl></section>
<?php endforeach ?>
<?php if ($own_words && !$may_translate): ?><p><?= $this->t('response.interpreter') ?></p><?php endif ?>
<section class="card"><h2><?= $this->t('response.signature') ?></h2><p><?= $agreement ?></p><p><strong><?= $signed_name ?></strong>, <?= $this->when($submitted_at) ?></p></section>
