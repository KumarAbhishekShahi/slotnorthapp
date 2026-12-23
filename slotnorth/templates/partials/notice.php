<?php [$key, $kind, $params] = $this->page()->notice; ?>
<?php if ($kind === 'success' || $kind === 'info'): ?>
<?= $this->partial('alert', ['kind' => $kind, 'title' => $this->t($key, $params), 'text' => '']) ?>
<?php else: ?>
<?= $this->partial('alert', ['kind' => $kind, 'title' => $this->t('err.title'), 'text' => $this->t($key, $params)]) ?>
<?php endif ?>
