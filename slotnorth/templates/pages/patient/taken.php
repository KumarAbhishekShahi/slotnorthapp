<h1><?= $this->t('book.time') ?></h1>
<?= $this->partial('alert', ['kind' => 'warning', 'title' => $this->t('book.taken'), 'text' => $typed === [] ? '' : $this->t('book.kept')]) ?>
<?php if ($closest === []): ?><p><?= $this->t('book.none_at_all') ?></p><?php endif ?>
<ul class="times times--big">
<?php foreach ($closest as $time => $person): ?>
<li><?php if ($typed === []): ?><a href="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/book') ?>?service=<?= $service['id'] ?>&amp;practitioner=<?= $person ?>&amp;start=<?= $time ?>"><?= $this->when(gmdate('Y-m-d H:i:s', $time)) ?></a>
<?php else: ?><form method="post" action="<?= $this->path('/c/' . $clinic['slug']->unescaped() . '/book') ?>"><?= $this->formFields() ?>
<?php foreach (['service' => $service['id'], 'practitioner' => $person, 'start' => $time, 'step' => 'review'] + $typed as $name => $value): ?><input type="hidden" name="<?= $name ?>" value="<?= $value ?>"><?php endforeach ?>
<button class="button button--outline" type="submit"><?= $this->when(gmdate('Y-m-d H:i:s', $time)) ?></button></form><?php endif ?></li>
<?php endforeach ?>
</ul>
<p><a href="<?= $again ?>"><?= $this->t('book.all_times') ?></a></p>
