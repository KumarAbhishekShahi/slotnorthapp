<div class="alert alert--<?= $kind ?>" role="<?= $kind->is('error') || $kind->is('warning') ? 'alert' : 'status' ?>">
  <?= $this->icon($kind->unescaped()) ?>
  <p><strong><?= $title ?></strong> <?= $text ?></p>
</div>
