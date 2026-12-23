<!DOCTYPE html>
<html lang="<?= $this->locale() ?>">
<head>
<title><?= isset($title) ? $title : $this->t('app.name') ?></title>
<?php if (isset($description)): ?>
<meta name="description" content="<?= $description ?>">
<?php endif ?>
<?php if ($this->page()->localized): ?>
<link rel="canonical" href="<?= $this->absolute($this->page()->path, $this->page()->locale) ?>">
<link rel="alternate" hreflang="en-CA" href="<?= $this->absolute($this->page()->path, 'en-CA') ?>">
<link rel="alternate" hreflang="fr-CA" href="<?= $this->absolute($this->page()->path, 'fr-CA') ?>">
<link rel="alternate" hreflang="x-default" href="<?= $this->absolute($this->page()->path, 'en-CA') ?>">
<?php endif ?>
<?php if (isset($structured)): ?>
<script type="application/ld+json"><?= $structured ?></script>
<?php endif ?>
<?= $this->partial('head') ?>
</head>
<body data-loading="<?= $this->t('state.loading') ?>" data-slow="<?= $this->t('state.slow') ?>" data-retry="<?= $this->t('state.retry') ?>">
<a class="skip" href="#content"><?= $this->t('nav.skip') ?></a>
<?= $this->partial('demo_bar') ?>
<header class="site-header">
  <div class="wrap site-header__row">
    <a class="brand" href="<?= $this->path('/') ?>"><img src="<?= $this->asset('img/mark.svg') ?>" alt="" width="32" height="32"> <?= $this->t('app.name') ?></a>
    <?= $this->partial('language_switch') ?>
  </div>
<?php $menu = [['/#how', 'nav.how', $this->has('/pricing')], ['/pricing', 'nav.pricing', $this->has('/pricing')], ['/help', 'nav.help', $this->has('/help')], ['/contact', 'nav.contact', $this->has('/contact')], ['/clinics', 'nav.directory', $this->has('/clinics')], ['/call', 'nav.agent', $this->has('/call')], ['/demo', 'nav.demo', $this->has('/demo')], ['/login', 'nav.login', $this->has('/login') && !$this->isDemo()], ['/signup', 'nav.trial', $this->has('/signup') && !$this->isDemo()]]; ?>
<?php if (array_filter(array_column($menu, 2)) !== []): ?>
  <nav class="wrap menu" aria-label="<?= $this->t('nav.main') ?>"><ul>
<?php foreach ($menu as [$path, $label, $show]): ?>
<?php if ($show): ?>
    <li><a href="<?= $path === '/#how' ? $this->path('/') . '#how' : (in_array($path, ['/clinics', '/call', '/demo', '/login', '/signup'], true) ? $path : $this->path($path)) ?>"<?= $this->page()->path === $path ? ' aria-current="page"' : '' ?>><?= $this->t($label) ?></a></li>
<?php endif ?>
<?php endforeach ?>
  </ul></nav>
<?php endif ?>
</header>
<main id="content" class="wrap" tabindex="-1">
<?php if ($this->page()->notice !== null): ?>
<?= $this->partial('notice') ?>
<?php endif ?>
<?= $content ?>
</main>
<footer class="site-footer">
  <div class="wrap">
    <ul class="footer-links">
<?php foreach (['privacy', 'terms', 'accessibility', 'security'] as $page): ?>
<?php if ($this->has('/legal/' . $page)): ?>
      <li><a href="<?= $this->path('/legal/' . $page) ?>"><?= $this->t('nav.' . $page) ?></a></li>
<?php endif ?>
<?php endforeach ?>
    </ul>
    <p><?= $this->t('app.name') ?></p>
  </div>
</footer>
</body>
</html>
