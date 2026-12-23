<div class="title-row">
<h1><?= $week ? $this->t('today.week_of', ['date' => $this->day($first, 'day')]) : $this->day($date, 'day') ?></h1>
<a class="button" href="/app/appointments?date=<?= $date ?>"><?= $this->t('today.book') ?></a>
</div>
<?php $keep = $week ? '&amp;view=week&amp;practitioner=' . $chosen : ''; ?>
<nav class="date-bar" aria-label="<?= $this->t('today.dates') ?>">
<a class="button button--outline" href="/app?date=<?= $previous ?><?= $keep ?>" aria-label="<?= $this->t('book.earlier') ?>">‹</a>
<a class="button button--outline" href="/app?date=<?= $today ?><?= $keep ?>"><?= $this->t('nav.today') ?></a>
<a class="button button--outline" href="/app?date=<?= $following ?><?= $keep ?>" aria-label="<?= $this->t('book.later') ?>">›</a>
<form method="get" action="/app"><label class="hidden-label" for="date"><?= $this->t('f.date') ?></label><input type="date" id="date" name="date" value="<?= $date ?>"><?php if ($week): ?><input type="hidden" name="view" value="week"><input type="hidden" name="practitioner" value="<?= $chosen ?>"><?php endif ?><button class="button button--outline" type="submit"><?= $this->t('today.go') ?></button></form>
<a class="button button--outline" href="/app?date=<?= $date ?><?= $week ? '' : '&amp;view=week' ?>"><?= $this->t($week ? 'today.day' : 'today.week') ?></a>
</nav>
<?php if ($week && count($people) > 1): ?>
<ul class="tabs"><?php foreach ($people as $one): ?><li><a href="/app?date=<?= $date ?>&amp;view=week&amp;practitioner=<?= $one['id'] ?>"<?= $one['id'] === $chosen ? ' aria-current="page"' : '' ?>><?= $one['display_name'] ?></a></li><?php endforeach ?></ul>
<?php endif ?>
<?php if ($alerts !== []): ?>
<div class="alert alert--warning"><?= $this->icon('warning') ?><div><strong><?= $this->t('today.failed') ?></strong><ul><?php foreach ($alerts as $one): ?><li><a href="/app/appointments/<?= $one['id'] ?>"><?= $one['first_name'] ?> <?= $one['last_name'] ?>, <?= $this->when($one['starts_at']) ?></a></li><?php endforeach ?></ul></div></div>
<?php endif ?>
<?php $total = 0; foreach ($columns as $column) { foreach ($column['items'] as $item) { $total += $item['appointment'] === null ? 0 : 1; } } ?>
<?php if ($total === 0 && !$week): ?><p><?= $date->is((string) $today) ? $this->t('today.empty') : $this->t('today.empty_day') ?></p><?php endif ?>
<?php if ($people === []): ?><p><?= $this->t('hours.no_one') ?></p><?php endif ?>
<div class="board<?= $week ? ' board--week' : '' ?>" data-refresh="60" data-one="names" data-previous="<?= $this->t('table.previous') ?>" data-next="<?= $this->t('table.next') ?>">
<?php foreach ($columns as $column): ?>
<section class="column" aria-label="<?= $column['person']['display_name'] ?>, <?= $this->day($column['date'], 'day') ?>">
<h2><?php if (!$week): ?><?= $this->portrait($column['person']['display_name'], '', 40) ?><?php endif ?><?= $week ? $this->day($column['date'], 'short_date') : $column['person']['display_name'] ?></h2>
<?php if ($column['items'] === []): ?><p class="small"><?= $this->t('today.closed') ?></p><?php endif ?>
<ul>
<?php foreach ($column['items'] as $item): ?>
<?php $row = $item['appointment']; ?>
<?php if ($row === null): ?>
<?php $at = (new DateTimeImmutable('@' . $item['at']))->setTimezone(new DateTimeZone($this->page()->timezone))->format('H:i'); ?>
<li class="open"><a href="/app/appointments?date=<?= $column['date'] ?>&amp;time=<?= $at ?>&amp;practitioner=<?= $column['person']['id'] ?>"><?= $this->t('today.open', ['from' => $this->when(gmdate('Y-m-d H:i:s', $item['at']), 'time'), 'to' => $this->when($item['until'], 'time')]) ?></a></li>
<?php else: ?>
<li id="a<?= $row['id'] ?>" class="visit visit--<?= $row['status'] ?><?= $highlight === $row['id'] ? ' visit--new' : '' ?>">
<a href="/app/appointments/<?= $row['id'] ?>"><?php if (!$week): ?><?= $this->portrait($row['first_name'], $row['last_name'], 36) ?><?php endif ?><span><strong><?= $this->when($row['starts_at'], 'time') ?></strong> <?= $row['preferred_name'] ?? $row['first_name'] ?> <?= $row['last_name'] ?></span></a>
<span class="small"><?= $this->both($row, 'service') ?> · <?= $this->t('status.' . $row['status']->unescaped()) ?></span>
<?php if ($row['status']->is('booked') && $column['date']->is((string) $today)): ?><?= $this->postButton('/app/appointments/' . $row['id'], 'visit.mark_arrived', ['status' => 'arrived', 'back' => 'today']) ?><?php endif ?>
</li>
<?php endif ?>
<?php endforeach ?>
</ul>
</section>
<?php endforeach ?>
</div>
