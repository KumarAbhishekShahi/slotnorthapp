<section class="card error-page">
  <h1><?= $this->t('err.title') ?></h1>
  <p><?= $this->t($message->unescaped(), ['ref' => $reference]) ?></p>
  <p class="actions">
    <a class="button" href="<?= $this->path('/') ?>" data-back="<?= $this->t('err.back') ?>"><?= $this->t('err.home') ?></a>
<?php if ($this->has('/contact')): ?>
    <a class="button button--outline" href="<?= $this->path('/contact') ?>"><?= $this->t('err.contact') ?></a>
<?php endif ?>
  </p>
</section>
