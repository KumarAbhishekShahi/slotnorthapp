<!DOCTYPE html>
<html lang="<?= $this->locale() ?>">
<head>
<title><?= $this->t('my.title') ?></title>
<?= $this->partial('head') ?>
</head>
<body data-loading="<?= $this->t('state.loading') ?>" data-slow="<?= $this->t('state.slow') ?>" data-retry="<?= $this->t('state.retry') ?>">
<a class="skip" href="#content"><?= $this->t('nav.skip') ?></a>
<?= $this->partial('demo_bar') ?>
<header class="site-header"><div class="wrap site-header__row">
  <a class="brand" href="/my"><img src="<?= $this->asset('img/mark.svg') ?>" alt="" width="32" height="32"> <span><?= $clinic['name'] ?></span></a>
  <div class="site-header__tools"><?= $this->partial('language_switch') ?><?= $this->postButton('/logout', 'nav.logout', [], 'quiet') ?></div>
</div></header>
<main id="content" class="wrap" tabindex="-1">
<?php if ($this->page()->notice !== null): ?><?= $this->partial('notice') ?><?php endif ?>
<?= $content ?>
</main>
<footer class="site-footer"><div class="wrap"><p><?= $clinic['name'] ?>, <?= $clinic['address_line'] ?>, <?= $clinic['city'] ?> · <?= $this->phone($clinic['phone']) ?></p></div></footer>
</body>
</html>
