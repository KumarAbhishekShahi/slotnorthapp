<!DOCTYPE html>
<html lang="<?= $this->locale() ?>"><head><title><?= $this->t('ops.title') ?></title><?= $this->partial('head') ?></head>
<body data-loading="<?= $this->t('state.loading') ?>" data-slow="<?= $this->t('state.slow') ?>" data-retry="<?= $this->t('state.retry') ?>">
<a class="skip" href="#content"><?= $this->t('nav.skip') ?></a>
<header class="site-header"><div class="wrap wrap--wide site-header__row"><a class="brand" href="/ops/clinics"><?= $this->t('ops.title') ?></a><div class="site-header__tools"><?= $this->partial('language_switch') ?><?= $this->postButton('/logout', 'nav.logout', [], 'quiet') ?></div></div>
<nav class="wrap wrap--wide menu" aria-label="<?= $this->t('nav.main') ?>"><ul><?php foreach (['clinics', 'support', 'content', 'system'] as $item): ?><li><a href="/ops/<?= $item ?>"<?= str_starts_with($this->page()->path, '/ops/' . $item) ? ' aria-current="page"' : '' ?>><?= $this->t('ops.' . $item) ?></a></li><?php endforeach ?></ul></nav></header>
<main id="content" class="wrap wrap--wide" tabindex="-1"><?php if ($this->page()->notice !== null): ?><?= $this->partial('notice') ?><?php endif ?><?= $content ?></main>
</body></html>
