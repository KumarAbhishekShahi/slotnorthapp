<div class="title-row"><h1><?= $this->t($this->page()->actor->role === 'practitioner' ? 'nav.my_patients' : 'nav.patients') ?></h1><?php if ($this->page()->actor->role !== 'practitioner'): ?><a class="button button--outline" href="/app/patients/new"><?= $this->t('patients.add') ?></a><?php endif ?></div>
<form method="get" action="/app/patients" role="search">
<?= $this->field('q', ['label' => $this->t('patients.find'), 'value' => $search, 'help' => 'patients.search_help', 'autocomplete' => 'off']) ?>
<p class="actions"><button class="button" type="submit" data-busy="<?= $this->t('patients.searching') ?>"><?= $this->t('patients.search') ?></button></p>
</form>
<?php if (mb_strlen($search->unescaped()) >= 2): ?>
<?php if ($people === []): ?><p role="status"><?= $this->t('patients.none', ['text' => $search]) ?></p><?php else: ?>
<table class="table"><thead><tr><th scope="col"><?= $this->t('f.name') ?></th><th scope="col"><?= $this->t('patients.born') ?></th><th scope="col"><?= $this->t('patients.last_visit') ?></th></tr></thead><tbody>
<?php foreach ($people as $one): ?><tr><td data-label="<?= $this->t('f.name') ?>"><a href="/app/patients/<?= $one['id'] ?>"><?= $one['last_name'] ?>, <?= $one['first_name'] ?><?php if ($one['preferred_name'] !== null): ?> (<?= $one['preferred_name'] ?>)<?php endif ?></a><?php if ($one['duplicate']): ?> <span class="tag"><?= $this->t('patients.duplicate') ?></span><?php endif ?></td><td data-label="<?= $this->t('patients.born') ?>"><?= $one['born'] ?></td><td data-label="<?= $this->t('patients.last_visit') ?>"><?= $this->when($one['last_visit_at'], 'date') ?></td></tr><?php endforeach ?>
</tbody></table>
<nav class="week-nav" aria-label="<?= $this->t('table.pages') ?>"><?php if ($page_number > 1): ?><a class="button button--outline" href="/app/patients?q=<?= rawurlencode($search->unescaped()) ?>&amp;page=<?= $page_number - 1 ?>"><?= $this->t('table.previous') ?></a><?php else: ?><span></span><?php endif ?><?php if ($more): ?><a class="button button--outline" href="/app/patients?q=<?= rawurlencode($search->unescaped()) ?>&amp;page=<?= $page_number + 1 ?>"><?= $this->t('table.next') ?></a><?php endif ?></nav>
<?php endif ?>
<?php elseif ($search->unescaped() !== ''): ?><p><?= $this->t('patients.search_help') ?></p><?php endif ?>
<?php if ($duplicates !== []): ?>
<section><h2><?= $this->t('patients.duplicates') ?></h2><ul class="rows"><?php foreach ($duplicates as $one): ?><li><span><?= $one['first_name'] ?> <?= $one['last_name'] ?> / <?= $one['other_first'] ?> <?= $one['other_last'] ?></span> <a href="/app/patients/<?= $one['other_id'] ?>?merge=<?= $one['id'] ?>"><?= $this->t('patients.compare') ?></a></li><?php endforeach ?></ul></section>
<?php endif ?>
