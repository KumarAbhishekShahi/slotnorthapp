<p><a href="/app/forms/<?= $template['id'] ?>"><?= $template['name'] ?></a></p>
<?= $this->partial('alert', ['kind' => 'info', 'title' => $this->t('forms.preview'), 'text' => $this->t('forms.preview_text')]) ?>
<div lang="<?= $language ?>"><h1><?= $title ?></h1>
<?php foreach ($steps as $step): ?><section class="card"><h2><?= $step['name'] ?></h2><?php foreach ($step['questions'] as $question): ?><?= $this->partial('question', ['question' => $question]) ?><?php endforeach ?></section><?php endforeach ?>
<p><strong><?= $agreement ?></strong></p></div>
