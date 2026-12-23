<div lang="<?= $form_locale ?>">
<p class="progress"><?= $this->t('form.step', ['step' => $number, 'total' => $total]) ?></p>
<progress max="<?= $total ?>" value="<?= $number ?>" aria-hidden="true"></progress>
<h1><?= $heading ?></h1>
<p class="small"><?= $this->t('form.nocard') ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('step') ?> action="<?= $action ?>" novalidate data-save data-error="<?= $this->t('form.save_error') ?>" data-saved="<?= $this->t('form.saved') ?>">
<?= $this->formFields() ?>
<?php foreach ($questions as $question): ?><?= $this->partial('question', ['question' => $question]) ?><?php endforeach ?>
<p class="actions"><button class="button" type="submit" data-busy="<?= $this->t('state.saving') ?>"><?= $this->t('form.next') ?></button>
<?php if ($previous !== null): ?><a class="button button--outline" href="<?= $previous ?>"><?= $this->t('form.back') ?></a><?php endif ?></p>
</form>
</div>
