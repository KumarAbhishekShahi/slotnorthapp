<h1><?= $this->t('nav.team') ?></h1>
<?= $this->errorSummary() ?>
<section>
<h2><?= $this->t('team.people') ?></h2>
<?php if (count($people) === 1): ?>
<p><?= $this->t('team.only_you') ?></p>
<?php endif ?>
<table class="table">
<thead><tr><th scope="col"><?= $this->t('f.name') ?></th><th scope="col"><?= $this->t('f.email') ?></th><th scope="col"><?= $this->t('f.role') ?></th><th scope="col"><?= $this->t('table.actions') ?></th></tr></thead>
<tbody>
<?php foreach ($people as $person): ?>
<tr>
<td data-label="<?= $this->t('f.name') ?>"><?= $person['full_name'] ?></td>
<td data-label="<?= $this->t('f.email') ?>"><?= $person['email'] ?></td>
<td data-label="<?= $this->t('f.role') ?>">
<form method="post" action="/app/team/<?= $person['id'] ?>" class="inline"><?= $this->formFields() ?>
<label class="hidden-label" for="role-<?= $person['id'] ?>"><?= $this->t('f.role') ?>, <?= $person['full_name'] ?></label>
<select id="role-<?= $person['id'] ?>" name="role">
<?php foreach (['owner', 'manager', 'reception', 'practitioner'] as $role): ?>
<option value="<?= $role ?>"<?= $person['role']->is($role) ? ' selected' : '' ?>><?= $this->t('role.' . $role) ?></option>
<?php endforeach ?>
</select>
<button class="button button--outline" type="submit"><?= $this->t('state.save') ?></button></form>
</td>
<td data-label="<?= $this->t('table.actions') ?>"><?= $this->postButton('/app/team/' . $person['id'], 'team.remove', ['action' => 'remove'], 'danger') ?></td>
</tr>
<?php endforeach ?>
</tbody>
</table>
</section>
<section>
<h2><?= $this->t('team.invite') ?></h2>
<form <?= $this->mainForm('invite') ?> novalidate>
<?= $this->formFields() ?>
<?= $this->field('email', ['type' => 'email', 'autocomplete' => 'off', 'value' => '']) ?>
<?= $this->field('role', ['type' => 'select', 'options' => ['reception' => $this->t('role.reception'), 'practitioner' => $this->t('role.practitioner'), 'manager' => $this->t('role.manager'), 'owner' => $this->t('role.owner')]]) ?>
<?= $this->submit('team.invite_button') ?>
</form>
<?php if ($invites !== []): ?>
<h3><?= $this->t('team.open_invites') ?></h3>
<ul>
<?php foreach ($invites as $invite): ?>
<li><?= $invite['email'] ?>, <?= $this->t('role.' . $invite['role']->unescaped()) ?>, <?= $this->t('team.until', ['date' => $this->when($invite['expires_at'], 'date')]) ?></li>
<?php endforeach ?>
</ul>
<?php endif ?>
</section>
<section id="practitioners">
<h2><?= $this->t('team.practitioners') ?></h2>
<p><?= $this->t('team.plan_limit', ['limit' => $limit]) ?></p>
<ul class="rows">
<?php foreach ($practitioners as $practitioner): ?>
<li><span><strong><?= $practitioner['display_name'] ?></strong>, <?= $this->both($practitioner, 'title') ?><?php if ($practitioner['active'] === 0): ?> (<?= $this->t('state.hidden') ?>)<?php endif ?></span> <a href="/app/team?edit=<?= $practitioner['id'] ?>#edit"><?= $this->t('state.edit') ?><span class="hidden-label"> <?= $practitioner['display_name'] ?></span></a></li>
<?php endforeach ?>
</ul>
<h3 id="edit"><?= $edit === null ? $this->t('team.add_practitioner') : $edit['display_name'] ?></h3>
<form method="post" action="/app/team" novalidate>
<?= $this->formFields() ?>
<input type="hidden" name="action" value="practitioner">
<input type="hidden" name="practitioner_id" value="<?= $edit['id'] ?? 0 ?>">
<?= $this->field('display_name', ['value' => $edit['display_name'] ?? '']) ?>
<?= $this->field('title_en', ['value' => $edit['title_en'] ?? '', 'help' => 'help.title']) ?>
<?= $this->field('title_fr', ['value' => $edit['title_fr'] ?? '', 'required' => false]) ?>
<?= $this->field('languages', ['value' => $edit['languages'] ?? '', 'required' => false]) ?>
<?php $logins = ['0' => $this->t('team.no_login')]; foreach ($people as $person) { $logins[$person['user_id']] = $person['full_name']; } ?>
<?= $this->field('user_id', ['type' => 'select', 'options' => $logins, 'value' => (string) ($edit['user_id'] ?? 0)]) ?>
<?= $this->field('accepts_online', ['type' => 'checkbox', 'required' => false, 'value' => ($edit['accepts_online'] ?? 1) === 1]) ?>
<?= $this->field('active', ['type' => 'checkbox', 'required' => false, 'value' => ($edit['active'] ?? 1) === 1]) ?>
<?= $this->submit() ?>
</form>
</section>
