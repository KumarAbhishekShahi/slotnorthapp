<section class="hero">
<div>
  <h1><?= $this->t('home.title') ?></h1>
  <p class="lead"><?= $this->t('home.lead') ?></p>
  <p class="actions">
<?php if (!$this->isDemo()): ?>
    <a class="button" href="/signup"><?= $this->t('home.cta') ?></a>
<?php endif ?>
<?php if ($this->has('/demo')): ?>
    <a class="button<?= $this->isDemo() ? '' : ' button--outline' ?>" href="/demo"><?= $this->t('home.cta2') ?></a>
<?php endif ?>
  </p>
  <p class="small"><?= $this->t('home.nocard') ?></p>
</div>
<img class="hero__art" src="<?= $this->asset('img/hero.svg') ?>" alt="" width="640" height="520">
</section>

<section aria-labelledby="benefits">
  <h2 id="benefits"><?= $this->t('home.benefits') ?></h2>
  <ul class="tiles">
    <li class="tile tile--coral"><?= $this->pic('hourglass', 88) ?><p><?= $this->t('home.b1') ?></p></li>
    <li class="tile tile--sun"><?= $this->pic('clipboard', 88) ?><p><?= $this->t('home.b2') ?></p></li>
    <li class="tile tile--mint"><?= $this->pic('maple', 88) ?><p><?= $this->t('home.b3') ?></p></li>
  </ul>
</section>

<section id="how" aria-labelledby="how-title">
  <h2 id="how-title"><?= $this->t('nav.how') ?></h2>
  <ol class="how"><?php for ($i = 1; $i <= 4; $i++): ?><li><?= $this->pic(['link', 'calendar', 'memo', 'bell'][$i - 1], 64) ?><strong><?= $this->t('home.how' . $i) ?></strong><br><?= $this->t('home.how' . $i . '_text') ?></li><?php endfor ?></ol>
</section>

<?php if ($this->has('/call')): ?><section class="band band--lilac"><div><h2><?= $this->t('home.agent') ?></h2><p class="lead"><?= $this->t('home.agent_text') ?></p><p class="actions"><a class="button" href="/call"><?= $this->icon('phone') ?><?= $this->t('home.agent_try') ?></a><a class="button button--outline" href="/chat"><?= $this->icon('chat') ?><?= $this->t('agent.to_chat') ?></a></p></div><?= $this->pic('robot', 176) ?></section>
<section><h2><?= $this->t('home.more') ?></h2><p><?= $this->t('home.more_text') ?></p><ul class="chips"><?php foreach (['card' => 'nav.billing', 'video' => 'home.more_video', 'memo' => 'care.title', 'muscle' => 'my.exercises', 'globe' => 'nav.phrases', 'chart' => 'nav.insights', 'pin' => 'nav.locations', 'plug' => 'nav.connections'] as $picture => $label): ?><li><?= $this->pic($picture, 32) ?><?= $this->t($label) ?></li><?php endforeach ?></ul></section><?php endif ?>
<section class="notice"><p><strong><?= $this->t('home.not') ?></strong></p><p><?= $this->t('home.not_more') ?></p></section>

<section aria-labelledby="price">
  <h2 id="price"><?= $this->t('price.title') ?></h2>
  <ul class="plans"><li class="card card--mint"><?= $this->t('price.solo') ?></li><li class="card card--sun"><?= $this->t('price.clinic') ?></li></ul>
  <p class="small"><?= $this->t('price.tax') ?> <?= $this->t('price.cancel') ?></p>
  <p><a href="<?= $this->path('/pricing') ?>"><?= $this->t('home.compare') ?></a></p>
</section>

<section aria-labelledby="questions">
  <h2 id="questions"><?= $this->t('home.questions') ?></h2>
<?php for ($i = 1; $i <= 4; $i++): ?><details class="card"><summary><?= $this->t('home.q' . $i) ?></summary><p><?= $this->t('home.a' . $i) ?></p></details><?php endfor ?>
</section>
<?php if (!$this->isDemo()): ?><p class="sticky-cta"><a class="button" href="/signup"><?= $this->t('home.cta') ?></a></p><?php endif ?>
