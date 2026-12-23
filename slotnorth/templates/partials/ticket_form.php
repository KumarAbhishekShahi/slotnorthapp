<?= $this->field('subject', ['maxlength' => 140]) ?>
<?php $list = []; foreach ($categories as $one) { $list[$one->unescaped()] = $this->t('category.' . $one->unescaped()); } ?>
<?= $this->field('category', ['type' => 'select', 'options' => $list]) ?>
<?= $this->field('message', ['type' => 'textarea', 'rows' => 7, 'help' => 'support.no_names']) ?>
<?= $this->submit('support.send') ?>
