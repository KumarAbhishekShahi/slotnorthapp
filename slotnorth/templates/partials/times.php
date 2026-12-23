<?php
$base = $this->path('/c/' . $clinic['slug']->unescaped());
$keep = '?service=' . $service['id'] . ($practitioner === null ? '' : '&amp;practitioner=' . $practitioner);
?>
<nav class="week-nav" aria-label="<?= $this->t('book.weeks') ?>">
<?php if ($earlier !== null): ?><a class="button button--outline" data-week href="<?= $base ?><?= $keep ?>&amp;from=<?= $earlier ?>#times"><?= $this->t('book.earlier') ?></a><?php else: ?><span></span><?php endif ?>
<?php if ($later !== null): ?><a class="button button--outline" data-week href="<?= $base ?><?= $keep ?>&amp;from=<?= $later ?>#times"><?= $this->t('book.later') ?></a><?php endif ?>
</nav>
<?php if ($empty): ?>
<p><?php if ($next === null): ?><?= $this->t('book.none_at_all') ?><?php else: ?><?= $this->t('book.none', ['date' => $this->when($next, 'date')]) ?><?php endif ?></p>
<?php if ($next !== null): ?>
<p><a class="button" data-week href="<?= $base ?><?= $keep ?>&amp;from=<?= $next_date ?>#times"><?= $this->t('book.next') ?></a></p>
<?php endif ?>
<?php else: ?>
<div class="week" data-one data-previous="<?= $this->t('book.previous_day') ?>" data-next="<?= $this->t('book.next_day') ?>">
<?php foreach ($days as $date => $times): ?>
<?php if ($times !== []): ?>
<section>
<h3><?= $this->day($date, 'day') ?></h3>
<ul class="times">
<?php foreach ($times as $time => $person): ?>
<li><a href="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/book') ?>?service=<?= $service['id'] ?>&amp;practitioner=<?= $person ?>&amp;start=<?= $time ?>"><?= $this->when(gmdate('Y-m-d H:i:s', $time), 'time') ?></a></li>
<?php endforeach ?>
</ul>
</section>
<?php endif ?>
<?php endforeach ?>
</div>
<?php endif ?>
