<?php
$menu = [
    ['/app', 'nav.today', $this->can('appointments'), 'calendar'],
    ['/app/patients', $this->page()->actor->role === 'practitioner' ? 'nav.my_patients' : 'nav.patients', $this->can('patients'), 'id'],
    ['/app/waitlist', 'nav.waitlist', $this->can('waitlist'), 'hourglass'],
    ['/app/inbox', 'nav.inbox', $this->can('inbox'), 'chat'],
    ['/app/calls', 'nav.calls', $this->can('calls'), 'headphones'],
    ['/app/billing', 'nav.billing', $this->can('billing'), 'card'],
    ['/app/forms', 'nav.forms', $this->can('templates'), 'clipboard'],
    ['/app/insights', 'nav.insights', $this->can('insights'), 'chart'],
    ['/app/reports', 'nav.reports', $this->can('reports'), 'up'],
    ['/app/phrases', 'nav.phrases', $this->can('phrases'), 'globe'],
    ['/app/locations', 'nav.locations', true, 'pin'],
    ['/app/hours', 'nav.my_hours', $this->page()->actor->role === 'practitioner', 'clock'],
    ['/app/settings', 'nav.settings', $this->can('settings'), 'gear'],
    ['/app/support', 'nav.help', true, 'bulb'],
];
$settings = [
    ['/app/services', 'nav.services', 'services'], ['/app/hours', 'nav.hours', 'settings'], ['/app/team', 'nav.team', 'team'], ['/app/settings', 'nav.clinic', 'settings'],
    ['/app/connections', 'nav.connections', 'connections'], ['/app/plan', 'nav.plan', 'plan'], ['/app/privacy', 'nav.privacy_export', 'settings'], ['/app/audit', 'nav.audit', 'audit'],
];
$here = $this->page()->path;
$inSettings = array_filter($settings, fn ($item) => $here === $item[0] || str_starts_with($here, $item[0] . '/')) !== [] && $this->can('settings');
?>
<!DOCTYPE html>
<html lang="<?= $this->locale() ?>">
<head>
<title><?= isset($title) ? $title : $this->t('app.name') ?></title>
<?= $this->partial('head') ?>
</head>
<body class="staff" data-loading="<?= $this->t('state.loading') ?>" data-slow="<?= $this->t('state.slow') ?>" data-retry="<?= $this->t('state.retry') ?>">
<a class="skip" href="#content"><?= $this->t('nav.skip') ?></a>
<?= $this->partial('demo_bar') ?>
<div class="shell">
<header class="side">
  <a class="brand" href="/app"><img src="<?= $this->asset('img/mark.svg') ?>" alt="" width="32" height="32"> <span><?= $this->page()->actor->clinic['name'] === '' ? $this->t('app.name') : new \SlotNorth\Core\Safe($this->page()->actor->clinic['name']) ?></span></a>
  <nav class="side__menu" aria-label="<?= $this->t('nav.main') ?>">
    <ul>
<?php foreach ($menu as [$path, $label, $show, $picture]): ?>
<?php if ($show && $this->has($path)): ?>
      <li><a href="<?= $path ?>"<?= $here === $path || ($path !== '/app' && str_starts_with($here, $path . '/')) || ($path === '/app/settings' && $inSettings) ? ' aria-current="page"' : '' ?>><?= $this->pic($picture, 28) ?><span><?= $this->t($label) ?></span></a></li>
<?php endif ?>
<?php endforeach ?>
    </ul>
  </nav>
</header>
<div class="shell__main">
<div class="topbar">
  <?= $this->partial('language_switch') ?>
  <nav class="topbar__me" aria-label="<?= $this->t('nav.account') ?>"><a class="me" href="/app/profile"><?= $this->portrait(new \SlotNorth\Core\Safe($this->page()->actor->name), '', 40) ?><span><?= new \SlotNorth\Core\Safe($this->page()->actor->name) ?></span></a>
  <?= $this->postButton('/logout', 'nav.logout', [], 'quiet') ?></nav>
</div>
<main id="content" class="wrap wrap--wide" tabindex="-1">
<?php if ($inSettings): ?>
<nav class="submenu" aria-label="<?= $this->t('nav.settings') ?>"><ul>
<?php foreach ($settings as [$path, $label, $action]): ?>
<?php if ($this->can($action) && $this->has($path)): ?>
<li><a href="<?= $path ?>"<?= $here === $path || str_starts_with($here, $path . '/') ? ' aria-current="page"' : '' ?>><?= $this->t($label) ?></a></li>
<?php endif ?>
<?php endforeach ?>
</ul></nav>
<?php endif ?>
<?php if ($this->page()->actor->isReadOnly()): ?>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t($this->page()->actor->clinic['status'] === 'closed' ? 'state.closed' : 'trial.end'), 'text' => '']) ?>
<?php elseif ($this->page()->actor->clinic['status'] === 'suspended'): ?>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('state.suspended'), 'text' => '']) ?>
<?php endif ?>
<?php if ($this->page()->notice !== null): ?>
<?= $this->partial('notice') ?>
<?php endif ?>
<?= $content ?>
</main>
</div>
</div>
</body>
</html>
