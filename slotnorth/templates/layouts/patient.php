<!DOCTYPE html>
<html lang="<?= $this->locale() ?>">
<head>
<title><?= isset($title) ? $title : $clinic['name'] ?></title>
<?php if ($this->page()->localized): ?>
<link rel="canonical" href="<?= $this->absolute($this->page()->path, $this->page()->locale) ?>">
<link rel="alternate" hreflang="en-CA" href="<?= $this->absolute($this->page()->path, 'en-CA') ?>">
<link rel="alternate" hreflang="fr-CA" href="<?= $this->absolute($this->page()->path, 'fr-CA') ?>">
<link rel="alternate" hreflang="x-default" href="<?= $this->absolute($this->page()->path, 'en-CA') ?>">
<?php endif ?>
<?= $this->partial('head') ?>
</head>
<body data-loading="<?= $this->t('state.loading') ?>" data-slow="<?= $this->t('state.slow') ?>" data-retry="<?= $this->t('state.retry') ?>">
<a class="skip" href="#content"><?= $this->t('nav.skip') ?></a>
<?= $this->partial('demo_bar') ?>
<header class="site-header">
  <div class="wrap wrap--text site-header__row">
    <p class="brand"><?php if ($clinic['logo_path'] !== null): ?><img src="/c/<?= $clinic['slug'] ?>/logo" alt="" height="40"> <?php endif ?><?= $clinic['name'] ?></p>
    <?= $this->partial('language_switch') ?>
  </div>
</header>
<main id="content" class="wrap wrap--text" tabindex="-1">
<?php if ($this->page()->notice !== null): ?>
<?= $this->partial('notice') ?>
<?php endif ?>
<?= $content ?>
</main>
<footer class="site-footer">
  <div class="wrap wrap--text">
    <p><?= $clinic['name'] ?><?php if ($clinic['address_line'] !== null): ?>, <?= $clinic['address_line'] ?>, <?= $clinic['city'] ?><?php endif ?><?php if ($clinic['phone'] !== null): ?> · <a href="tel:<?= $clinic['phone'] ?>"><?= $this->phone($clinic['phone']) ?></a><?php endif ?></p>
    <p><?= $this->t('patient.footer') ?><?php if ($this->has('/legal/privacy')): ?> <a href="<?= $this->path('/legal/privacy') ?>"><?= $this->t('nav.privacy') ?></a> · <a href="<?= $this->path('/legal/accessibility') ?>"><?= $this->t('nav.accessibility') ?></a><?php endif ?></p>
  </div>
</footer>
</body>
</html>
