<p><a href="/app/forms"><?= $this->t('nav.forms') ?></a></p>
<div class="title-row"><h1><?= $template['name'] ?></h1><span class="tag"><?= $this->t($version['published'] ? 'forms.version' : 'forms.draft_version', ['version' => $version['number']]) ?></span></div>
<p class="phone-only"><?= $this->t('forms.phone') ?></p>
<p class="actions"><?php foreach ($languages as $locale => $one): ?><?php if ($one['started']): ?><a class="button button--outline" href="/app/forms/<?= $template['id'] ?>?preview=<?= $locale ?>"><?= $this->t('forms.preview') ?>: <span lang="<?= $locale ?>"><?= $one['name'] ?></span></a><?php endif ?><?php endforeach ?></p>
<?= $this->errorSummary() ?>
<?php if ($edit === null && !$adding): ?>
<?php foreach ($steps as $step): ?>
<section class="card"><h2><?= $step['name'] ?></h2>
<ol class="questions"><?php foreach ($step['questions'] as $question): ?>
<li id="<?= $question['key'] ?>"><div><strong><?= $question['text_en'] ?></strong><br><span lang="fr-CA"><?= (string) $question['text_fr'] === '' ? $this->t('forms.no_french') : $question['text_fr'] ?></span><br>
<span class="small"><?= $this->t('type.' . $question['type']->unescaped()) ?><?php if ($question['required']): ?> · <?= $this->t('forms.required') ?><?php endif ?><?php if ((string) $question['condition'] !== ''): ?> · <?= $this->t('forms.shown_if') ?> <?= $question['condition'] ?><?php endif ?></span></div>
<div class="actions desk-only"><a class="button button--outline" href="/app/forms/<?= $template['id'] ?>?question=<?= $question['key'] ?>#question"><?= $this->t('state.edit') ?><span class="hidden-label"> <?= $question['text_en'] ?></span></a>
<?php if (!$question['type']->is('signature')): ?><?= $this->postButton('/app/forms/' . $template['id'], 'forms.up', ['action' => 'up', 'question' => $question['key']]) ?><?= $this->postButton('/app/forms/' . $template['id'], 'forms.down', ['action' => 'down', 'question' => $question['key']]) ?><?= $this->postButton('/app/forms/' . $template['id'], 'team.remove', ['action' => 'remove', 'question' => $question['key']], 'danger') ?><?php endif ?></div></li>
<?php endforeach ?></ol></section>
<?php endforeach ?>
<p class="desk-only actions"><a class="button" href="/app/forms/<?= $template['id'] ?>?question=new#question"><?= $this->t('forms.add_question') ?></a></p>
<p class="small"><?= $this->t('forms.count', ['count' => $total, 'most' => $most]) ?></p>
<details class="card desk-only"<?= isset($this->page()->errors['step_en']) ? ' open' : '' ?>><summary><?= $this->t('forms.add_step') ?></summary><form method="post" action="/app/forms/<?= $template['id'] ?>" novalidate><?= $this->formFields() ?><input type="hidden" name="action" value="step"><?= $this->field('step_en') ?><?= $this->field('step_fr', ['required' => false]) ?><?= $this->submit('forms.add_step') ?></form></details>
<section class="card"><h2><?= $this->t('forms.languages') ?></h2>
<ul class="rows"><?php foreach ($languages as $locale => $one): ?><li><span><span lang="<?= $locale ?>"><?= $one['name'] ?></span> · <?= !$one['started'] ? $this->t('forms.not_started') : ($one['missing'] > 0 ? $this->t('forms.still_missing', ['count' => $one['missing']]) : ((string) $one['approved_by'] === '' ? $this->t('forms.complete') : $this->t('forms.approved', ['name' => $one['approved_by']]))) ?></span><?php if ($locale !== 'en-CA'): ?> <a href="/app/forms/<?= $template['id'] ?>?language=<?= $locale ?>"><?= $this->t('forms.translate') ?><span class="hidden-label"> <?= $one['name'] ?></span></a><?php endif ?></li><?php endforeach ?></ul></section>
<?php if (!$version['published']): ?>
<section class="card" id="publish"><h2><?= $this->t('forms.publish') ?></h2><p><?= $this->t('forms.publish_text') ?></p>
<form method="post" action="/app/forms/<?= $template['id'] ?>/publish" novalidate><?= $this->formFields() ?>
<?php foreach ($languages as $locale => $one): ?><?php if ($one['started']): ?><?= $this->field('approver_' . str_replace('-', '_', $locale), ['label' => $this->t('forms.approver', ['language' => $one['name']]), 'required' => in_array($locale, ['en-CA', 'fr-CA'], true), 'value' => $one['approved_by']]) ?><?php endif ?><?php endforeach ?>
<?= $this->submit('forms.publish') ?></form></section>
<?php endif ?>
<?= $this->postButton('/app/forms/' . $template['id'], 'forms.archive', ['action' => 'archive'], 'danger') ?>
<?php else: ?>
<section id="question"><h2><?= $edit === null ? $this->t('forms.add_question') : $this->t('forms.edit_question') ?></h2>
<?php $signature = $edit !== null && $edit['type']->is('signature'); ?>
<form <?= $this->mainForm('question-form') ?> action="/app/forms/<?= $template['id'] ?>" novalidate>
<?= $this->formFields() ?><input type="hidden" name="action" value="question"><input type="hidden" name="question" value="<?= $edit['key'] ?? '' ?>">
<?= $this->field('text_en', ['value' => $edit['text_en'] ?? '', 'help' => 'forms.never_ask']) ?>
<?= $this->field('text_fr', ['value' => $edit['text_fr'] ?? '', 'required' => false]) ?>
<?= $this->field('help_en', ['value' => $edit['help_en'] ?? '', 'required' => false]) ?>
<?= $this->field('help_fr', ['value' => $edit['help_fr'] ?? '', 'required' => false]) ?>
<?php if (!$signature): ?>
<?php $list = []; foreach ($types as $one) { $list[$one->unescaped()] = $this->t('type.' . $one->unescaped()); } ?>
<?= $this->field('type', ['type' => 'select', 'options' => $list, 'value' => $edit['type'] ?? 'short_text']) ?>
<?= $this->field('options_en', ['type' => 'textarea', 'required' => false, 'value' => $edit['options_en'] ?? '', 'help' => 'forms.options_help']) ?>
<?= $this->field('options_fr', ['type' => 'textarea', 'required' => false, 'value' => $edit['options_fr'] ?? '', 'help' => 'forms.options_order']) ?>
<?php $places = []; foreach ($steps as $one) { $places[$one['key']->unescaped()] = $one['name']; } ?>
<?= $this->field('step', ['type' => 'select', 'options' => $places, 'value' => $edit['step'] ?? '']) ?>
<?= $this->field('required', ['type' => 'checkbox', 'required' => false, 'value' => $edit['required'] ?? false]) ?>
<?= $this->field('show_if', ['type' => 'select', 'required' => false, 'options' => ['' => $this->t('forms.always')] + $conditions, 'value' => $edit['rule'] ?? '']) ?>
<?php endif ?>
<p class="actions"><button class="button" type="submit" data-busy="<?= $this->t('state.saving') ?>"><?= $this->t('state.save') ?></button> <a class="button button--outline" href="/app/forms/<?= $template['id'] ?>"><?= $this->t('err.back') ?></a></p>
</form></section>
<?php endif ?>
