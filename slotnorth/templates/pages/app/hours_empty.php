<h1><?= $this->t('nav.hours') ?></h1>
<p><?= $this->t('hours.no_one') ?></p>
<?php if ($this->can('team')): ?><p class="actions"><a class="button" href="/app/team#practitioners"><?= $this->t('team.add_practitioner') ?></a></p><?php endif ?>
