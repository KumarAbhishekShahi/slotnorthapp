<h1><?= $title ?></h1>
<table class="facts">
<tr><th><?= $this->t('nav.clinic') ?></th><td><?= $clinic ?></td></tr>
<tr><th><?= $this->t('f.patient') ?></th><td><?= $patient ?>, <?= $this->day($dob) ?></td></tr>
<tr><th><?= $this->t('response.version') ?></th><td><?= $version ?></td></tr>
<tr><th><?= $this->t('f.language') ?></th><td><?= $language ?></td></tr>
<tr><th><?= $this->t('response.submitted') ?></th><td><?= $this->when($submitted_at) ?></td></tr>
</table>
<?php foreach ($steps as $step): ?>
<h2><?= $step['name'] ?></h2>
<?php foreach ($step['rows'] as $row): ?><div class="row"><p class="question"><?= $row['question'] ?></p><p class="answer"><?= new \SlotNorth\Core\Markup(nl2br((string) $row['answer'])) ?></p></div><?php endforeach ?>
<?php endforeach ?>
<h2><?= $this->t('response.signature') ?></h2>
<p><?= $agreement ?></p>
<p><strong><?= $signed_name ?></strong>, <?= $this->when($submitted_at) ?></p>
