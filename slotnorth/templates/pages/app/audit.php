<?php $query = http_build_query(array_filter(array_map(static fn ($value) => $value->unescaped(), $values)), '', '&amp;'); ?>
<div class="title-row"><h1><?= $this->t('nav.audit') ?></h1><a class="button button--outline" href="/app/audit.csv?<?= $query ?>"><?= $this->t('reports.download') ?></a></div>
<p><?= $this->t('audit.lead') ?></p>
<form method="get" action="/app/audit" class="filters">
<?php $names = ['' => $this->t('audit.everyone')]; foreach ($people as $one) { $names[$one['user_id']] = $one['full_name']; } ?>
<?= $this->field('user', ['type' => 'select', 'required' => false, 'label' => $this->t('audit.person'), 'options' => $names, 'value' => $values['user']]) ?>
<?php $list = ['' => $this->t('audit.everything')]; foreach ($actions as $one) { $list[$one->unescaped()] = $this->t('audit.' . $one->unescaped()); } ?>
<?= $this->field('action', ['type' => 'select', 'required' => false, 'label' => $this->t('audit.action'), 'options' => $list, 'value' => $values['action']]) ?>
<?= $this->field('patient', ['required' => false, 'value' => $values['patient']]) ?>
<?= $this->field('from', ['type' => 'date', 'required' => false, 'label' => $this->t('f.date_from'), 'value' => $values['from']]) ?>
<?= $this->field('to', ['type' => 'date', 'required' => false, 'label' => $this->t('f.date_to'), 'value' => $values['to']]) ?>
<p class="actions"><button class="button button--outline" type="submit"><?= $this->t('reports.show') ?></button></p></form>
<?php if ($rows === []): ?><p><?= $this->t('audit.none') ?></p><?php else: ?>
<table class="table"><thead><tr><th scope="col"><?= $this->t('visit.when') ?></th><th scope="col"><?= $this->t('audit.person') ?></th><th scope="col"><?= $this->t('audit.action') ?></th><th scope="col"><?= $this->t('audit.record') ?></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td data-label="<?= $this->t('visit.when') ?>"><?= $this->when($row['created_at']) ?></td><td data-label="<?= $this->t('audit.person') ?>"><?= $row['full_name'] ?? $this->t('audit.actor_' . $row['actor']->unescaped()) ?></td><td data-label="<?= $this->t('audit.action') ?>"><?= $this->t('audit.' . $row['action']->unescaped()) ?><?php if ($row['detail'] !== null): ?><br><span class="small"><?= $row['detail'] ?></span><?php endif ?></td>
<td data-label="<?= $this->t('audit.record') ?>"><?php if ($row['first_name'] !== null): ?><a href="/app/patients/<?= $row['subject_id'] ?>"><?= $row['first_name'] ?> <?= $row['last_name'] ?></a><?php elseif ($row['subject_type'] !== null && $row['subject_type']->is('appointment')): ?><a href="/app/appointments/<?= $row['subject_id'] ?>">#<?= $row['subject_id'] ?></a><?php elseif ($row['subject_id'] !== null): ?>#<?= $row['subject_id'] ?><?php endif ?></td></tr><?php endforeach ?>
</tbody></table>
<nav class="week-nav" aria-label="<?= $this->t('table.pages') ?>"><?php if ($page_number > 1): ?><a class="button button--outline" href="/app/audit?<?= $query ?>&amp;page=<?= $page_number - 1 ?>"><?= $this->t('table.previous') ?></a><?php else: ?><span></span><?php endif ?><?php if ($more): ?><a class="button button--outline" href="/app/audit?<?= $query ?>&amp;page=<?= $page_number + 1 ?>"><?= $this->t('table.next') ?></a><?php endif ?></nav>
<?php endif ?>
