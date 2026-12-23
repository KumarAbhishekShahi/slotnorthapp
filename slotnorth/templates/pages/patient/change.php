<h1><?= $this->t('manage.change') ?></h1>
<p><?= $this->t('manage.now', ['date' => $this->when($appointment['starts_at'])]) ?></p>
<?php if ($chosen !== null): ?>
<section class="card">
<h2><?= $this->t('manage.new_time') ?></h2>
<p><strong><?= $this->when(gmdate('Y-m-d H:i:s', $chosen)) ?></strong></p>
<form method="post" action="<?= str_replace('?', '/change?', (string) $link) ?>">
<?= $this->formFields() ?><input type="hidden" name="start" value="<?= $chosen ?>"><input type="hidden" name="from" value="<?= $from ?>">
<p class="actions"><button class="button" type="submit"><?= $this->t('manage.confirm_change') ?></button></p>
</form>
</section>
<?php endif ?>
<h2><?= $this->t('book.time') ?></h2>
<nav class="week-nav" aria-label="<?= $this->t('book.weeks') ?>">
<?php if ($earlier !== null): ?><a class="button button--outline" href="<?= $link ?>&amp;step=change&amp;from=<?= $earlier ?>"><?= $this->t('book.earlier') ?></a><?php else: ?><span></span><?php endif ?>
<?php if ($later !== null): ?><a class="button button--outline" href="<?= $link ?>&amp;step=change&amp;from=<?= $later ?>"><?= $this->t('book.later') ?></a><?php endif ?>
</nav>
<div class="week" data-one data-previous="<?= $this->t('book.previous_day') ?>" data-next="<?= $this->t('book.next_day') ?>">
<?php $any = false; foreach ($days as $date => $times): ?>
<?php if ($times !== []): $any = true; ?>
<section><h3><?= $this->day($date, 'day') ?></h3><ul class="times">
<?php foreach ($times as $time => $person): ?><li><a href="<?= $link ?>&amp;step=change&amp;from=<?= $from ?>&amp;start=<?= $time ?>"><?= $this->when(gmdate('Y-m-d H:i:s', $time), 'time') ?></a></li><?php endforeach ?>
</ul></section>
<?php endif ?>
<?php endforeach ?>
</div>
<?php if (!$any): ?><p><?= $this->t('book.none_week') ?></p><?php endif ?>
<p><a href="<?= $link ?>"><?= $this->t('err.back') ?></a></p>
