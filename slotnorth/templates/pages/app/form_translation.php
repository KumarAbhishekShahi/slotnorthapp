<p><a href="/app/forms/<?= $template['id'] ?>"><?= $template['name'] ?></a></p>
<h1><?= $this->t('forms.translate') ?>: <span lang="<?= $language ?>"><?= $name ?></span></h1>
<p><?= $this->t($language->is('fr-CA') ? 'forms.translate_french' : 'forms.translate_text') ?></p>
<p><?= $this->t('forms.still_missing', ['count' => $missing]) ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('wording') ?> action="/app/forms/<?= $template['id'] ?>" novalidate>
<?= $this->formFields() ?><input type="hidden" name="action" value="wording"><input type="hidden" name="wording_language" value="<?= $language ?>">
<?php foreach ($rows as $index => $row): $lines = mb_strlen($row['source']->unescaped()) > 70 ? 3 : 1; ?>
<div class="field" lang="<?= $language ?>"><label for="w<?= $index ?>" lang="en-CA"><?= $row['source'] ?></label><textarea id="w<?= $index ?>" name="w<?= $index ?>" rows="<?= $lines ?>"><?= $this->page()->old !== [] ? $this->old('w' . $index) : $row['text'] ?></textarea><?= $this->error('w' . $index) ?></div>
<?php endforeach ?>
<?= $this->submit() ?>
</form>
