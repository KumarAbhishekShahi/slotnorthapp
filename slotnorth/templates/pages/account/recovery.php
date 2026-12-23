<div class="narrow">
<h1><?= $this->t('recovery.title') ?></h1>
<p><?= $this->t('recovery.text') ?></p>
<ul class="codes">
<?php foreach ($codes as $code): ?>
<li><code><?= $code ?></code></li>
<?php endforeach ?>
</ul>
<p class="actions"><a class="button" href="<?= $next ?>"><?= $this->t('recovery.saved') ?></a></p>
</div>
