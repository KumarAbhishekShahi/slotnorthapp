<dl class="facts">
<dt><?= $this->t('visit.when') ?></dt><dd><?= $this->when($starts_at) ?></dd>
<dt><?= $this->t('visit.with') ?></dt><dd><?= $practitioner ?></dd>
<?php if (isset($service)): ?><dt><?= $this->t('visit.service') ?></dt><dd><?= $service ?></dd><?php endif ?>
<?php if ($clinic['address_line'] !== null): ?><dt><?= $this->t('visit.where') ?></dt><dd><?= $clinic['name'] ?>, <?= $clinic['address_line'] ?>, <?= $clinic['city'] ?></dd><?php endif ?>
</dl>
