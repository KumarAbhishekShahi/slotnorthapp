<?php
// When the page has a main form, the button sends that form, so typed values travel with it.
// This works without JavaScript. Field names "locale" and "return" are reserved for it.
$other = $this->locale()->is('fr-CA') ? 'en-CA' : 'fr-CA';
$name = $other === 'fr-CA' ? $this->t('lang.fr-CA') : $this->t('lang.en-CA');
$form = $this->mainFormId();
?>
<?php if ($form !== null): ?>
<button class="button button--quiet" type="submit" form="<?= $form ?>" formaction="/language" formmethod="post" formnovalidate name="locale" value="<?= $other ?>" lang="<?= $other ?>"><?= $this->icon('globe') ?><?= $name ?></button>
<?php else: ?>
<form method="post" action="/language" aria-label="<?= $this->t('nav.language') ?>">
  <?= $this->formFields() ?>
  <button class="button button--quiet" type="submit" name="locale" value="<?= $other ?>" lang="<?= $other ?>"><?= $this->icon('globe') ?><?= $name ?></button>
</form>
<?php endif ?>
