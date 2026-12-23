<h1><?= $this->t('nav.plan') ?></h1>
<?php if ($waiting): ?><div class="alert alert--info" role="status" data-wait="/app/plan?paid=1"><?= $this->icon('info') ?><p><strong><?= $this->t('plan.confirming') ?></strong> <a href="/app/plan?paid=1"><?= $this->t('plan.check') ?></a></p></div><?php endif ?>
<section class="card">
<?php if ($plan === null || $plan['status']->is('trialing')): ?>
<h2><?= $this->t('plan.trial') ?></h2><p><?= $left > 0 ? $this->t('plan.left', ['days' => $left]) : $this->t('trial.end') ?></p><p><?= $this->t('plan.proof', ['refilled' => $proof['refilled'], 'forms' => $proof['forms']]) ?></p>
<?php else: $quote = $quotes[$plan['plan']->unescaped()] ?? null; ?>
<h2><?= $this->t('plan.' . $plan['plan']->unescaped()) ?>: <?= $this->t('plan.status_' . $plan['status']->unescaped()) ?></h2>
<?php if ($plan['status']->is('past_due')): ?><p><?= $this->t('plan.past_due', ['date' => $this->when($grace, 'date')]) ?></p>
<?php elseif ($plan['cancel_at_period_end'] === 1 || $plan['status']->is('cancelled')): ?><p><?= $this->t('plan.ends', ['date' => $this->when($plan['current_period_end'], 'date')]) ?></p>
<?php elseif ($quote !== null && $plan['current_period_end'] !== null): ?><p><?= $this->t('plan.next', ['date' => $this->when($plan['current_period_end'], 'date'), 'total' => $this->money($quote['total'])]) ?></p><?php endif ?>
<?php endif ?>
<p><?= $this->t('plan.usage', ['active' => $active, 'practitioners' => $limits['practitioners'], 'used' => $used, 'texts' => $limits['sms_segments']]) ?></p>
<?php if ($paying): ?><?= $this->postButton('/app/plan/portal', 'plan.manage') ?><?php endif ?>
</section>
<ul class="plans"><?php foreach ($quotes as $name => $quote): ?><li class="card"><h2><?= $this->t('plan.' . $name) ?></h2><p><?= $this->t('price.' . $name) ?></p>
<dl class="facts"><dt><?= $this->t('plan.monthly') ?></dt><dd><?= $this->money($quote['price']) ?></dd><dt><?= $this->t('tax.' . $quote['label']->unescaped()) ?> <?= $quote['rate'] ?>%</dt><dd><?= $this->money($quote['tax']) ?></dd><dt><?= $this->t('plan.total') ?></dt><dd><strong><?= $this->money($quote['total']) ?></strong></dd></dl>
<?php if ($paying && $plan['plan']->is($name)): ?><p><strong><?= $this->t('plan.yours') ?></strong></p><?php else: ?><?= $this->postButton('/app/plan/checkout', $paying ? 'plan.switch' : 'plan.choose', ['plan' => $name], '') ?><?php endif ?></li><?php endforeach ?></ul>
<p class="small"><?= $this->t('price.cancel') ?> <?= $this->t('price.refund') ?></p>
<?php if ($demo): ?><p><?= $this->t('plan.demo_off') ?></p><?php endif ?>
