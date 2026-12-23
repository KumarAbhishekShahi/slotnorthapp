<h1><?= $this->t('nav.waitlist') ?></h1>
<?= $this->errorSummary() ?>
<?php if ($patient !== null): ?>
<section class="card"><h2><?= $this->t('wait.add') ?>: <?= $patient['first_name'] ?> <?= $patient['last_name'] ?></h2>
<form <?= $this->mainForm('add') ?> action="/app/waitlist" novalidate><?= $this->formFields() ?><input type="hidden" name="patient" value="<?= $patient['id'] ?>">
<?= $this->partial('wishes', ['service' => 0] + get_defined_vars()) ?>
<?= $this->field('asked', ['type' => 'checkbox']) ?>
<?= $this->submit('wait.add') ?></form></section>
<?php else: ?>
<form method="get" action="/app/waitlist" role="search"><?= $this->field('q', ['label' => $this->t('wait.add'), 'value' => $search, 'help' => 'patients.search_help', 'autocomplete' => 'off']) ?><p class="actions"><button class="button button--outline" type="submit"><?= $this->t('patients.search') ?></button></p></form>
<?php if (mb_strlen($search->unescaped()) >= 2 && $found === []): ?><p><?= $this->t('patients.none', ['text' => $search]) ?></p><?php endif ?>
<ul class="rows"><?php foreach ($found as $one): ?><li><a href="/app/waitlist?patient=<?= $one['id'] ?>"><?= $one['name'] ?></a></li><?php endforeach ?></ul>
<?php endif ?>
<section><h2><?= $this->t('wait.open') ?></h2>
<?php if ($open === []): ?><p><?= $this->t('wait.none_open') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($open as $offer): ?><li><span><strong><?= $this->when($offer['starts_at']) ?></strong>, <?= $offer['practitioner_name'] ?><br><?= $offer['first_name'] ?> <?= $offer['last_name'] ?> · <?= $this->t('wait.until', ['time' => $this->when($offer['expires_at'], 'time')]) ?></span> <?= $this->postButton('/app/waitlist', 'wait.stop', ['action' => 'stop', 'id' => $offer['freed_appointment_id']], 'danger') ?></li><?php endforeach ?></ul></section>
<?php if ($freed !== []): ?>
<section><h2><?= $this->t('wait.freed') ?></h2><ul class="rows"><?php foreach ($freed as $one): ?><li><span><?= $this->when($one['starts_at']) ?>, <?= $one['practitioner_name'] ?></span> <?= $this->postButton('/app/waitlist', 'wait.stop', ['action' => 'stop', 'id' => $one['id']], 'danger') ?></li><?php endforeach ?></ul></section>
<?php endif ?>
<section><h2><?= $this->t('wait.waiting') ?></h2>
<?php if ($entries === []): ?><p><?= $this->t('wait.nobody') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($entries as $entry): ?><li><span><a href="/app/patients/<?= $entry['patient_id'] ?>"><?= $entry['first_name'] ?> <?= $entry['last_name'] ?></a> · <?= $this->both($entry, 'service') ?> · <?= $entry['practitioner_name'] ?? $this->t('book.any') ?><br><span class="small"><?= $this->day($entry['date_from']) ?> – <?= $this->day($entry['date_to']) ?> · <?= $this->t('part.' . $entry['day_part']->unescaped()) ?> · <?= $this->t('wait.offers', ['count' => $entry['offers_sent']]) ?></span></span> <?= $this->postButton('/app/waitlist', 'team.remove', ['action' => 'remove', 'id' => $entry['id']], 'danger') ?></li><?php endforeach ?></ul></section>
<section><h2><?= $this->t('wait.results') ?></h2>
<?php if ($results === []): ?><p><?= $this->t('wait.no_results') ?></p><?php endif ?>
<ul class="rows"><?php foreach ($results as $offer): ?><li><span><?= $this->when($offer['starts_at']) ?>, <?= $offer['first_name'] ?> <?= $offer['last_name'] ?></span> <span class="tag"><?= $this->t('offer.' . $offer['status']->unescaped()) ?></span></li><?php endforeach ?></ul></section>
