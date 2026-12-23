<h1><?= $this->t('nav.forms') ?></h1>
<section><h2><?= $this->t('forms.waiting') ?></h2>
<?php if ($waiting === []): ?><p><?= $this->t('forms.none_waiting') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($waiting as $form): ?><li><a href="/app/responses/<?= $form['id'] ?>"><?= $form['first_name'] ?> <?= $form['last_name'] ?>, <?= $form['template_name'] ?></a> <span class="small"><?= $this->when($form['submitted_at']) ?></span></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('forms.yours') ?></h2>
<?php if ($templates === []): ?><p><?= $this->t('forms.none') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($templates as $one): ?><li><a href="/app/forms/<?= $one['id'] ?>"><?= $one['name'] ?></a> <span class="small"><?= $one['published_version'] === null ? $this->t('forms.draft') : $this->t('forms.version', ['version' => $one['published_version']]) ?></span></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('forms.starters') ?></h2>
<?= $this->partial('alert', ['kind' => 'info', 'title' => $this->t('forms.starters_warning'), 'text' => $this->t('forms.starters_text')]) ?>
<ul class="rows"><?php foreach ($starters as $one): ?><li><span><?= $this->t('forms.starter_' . strtolower(str_replace(' ', '_', $one['name']->unescaped()))) ?></span> <?= $this->postButton('/app/forms', 'forms.copy', ['starter' => $one['id']]) ?></li><?php endforeach ?></ul>
<form method="post" action="/app/forms" novalidate><?= $this->formFields() ?><?= $this->field('form_name') ?><?= $this->submit('forms.new') ?></form></section>
