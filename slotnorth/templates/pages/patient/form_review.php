<div lang="<?= $form_locale ?>">
<p class="progress"><?= $this->t('form.step', ['step' => $total, 'total' => $total]) ?></p>
<h1><?= $this->t('form.review') ?></h1>
<p><?= $this->t('form.review_text') ?></p>
<?php foreach ($steps as $step): ?>
<section class="card"><div class="title-row"><h2><?= $step['name'] ?></h2><a href="<?= $step['link'] ?>"><?= $this->t('form.change') ?><span class="hidden-label"> <?= $step['name'] ?></span></a></div>
<dl class="answers"><?php foreach ($step['rows'] as $row): ?><dt><?= $row['text'] ?></dt><dd class="keep-lines"><?= $row['answer'] ?></dd><?php endforeach ?></dl></section>
<?php endforeach ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('sign') ?> action="<?= $action ?>" novalidate>
<?= $this->formFields() ?>
<p><strong><?= $agreement ?></strong></p>
<?= $this->field('signature', ['help' => 'form.sign', 'autocomplete' => 'name']) ?>
<p class="actions"><button class="button" type="submit" data-busy="<?= $this->t('state.saving') ?>"><?= $this->t('form.submit') ?></button> <a class="button button--outline" href="<?= $previous ?>"><?= $this->t('form.back') ?></a></p>
</form>
</div>
