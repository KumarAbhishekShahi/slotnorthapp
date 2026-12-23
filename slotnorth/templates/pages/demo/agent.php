<div class="agent agent--<?= $channel ?>">
<section class="agent__intro">
<h1><?= $this->t($channel->is('chat') ? 'agent.chat_title' : 'agent.call_title') ?></h1>
<p class="lead"><?= $this->t('agent.lead') ?></p>
<ul class="ticks ticks--pics">
<li><?= $this->pic('calendar', 40) ?><span><?= $this->t('agent.can_book') ?></span></li>
<li><?= $this->pic('globe', 40) ?><span><?= $this->t('agent.can_speak') ?></span></li>
<li><?= $this->pic('shield', 40) ?><span><?= $this->t('agent.can_not') ?></span></li>
</ul>
<h2><?= $this->t('agent.try') ?></h2>
<ul class="says"><?php for ($i = 1; $i <= 4; $i++): ?><li><button type="button" data-say><?= $this->t('agent.try' . $i) ?></button></li><?php endfor ?></ul>
<p class="small"><?= $this->t('agent.rules') ?></p>
<p><a href="<?= $channel->is('chat') ? '/call' : '/chat' ?>"><?= $this->t($channel->is('chat') ? 'agent.to_call' : 'agent.to_chat') ?></a></p>
</section>
<section class="handset" id="talk" aria-label="<?= $clinic['name'] ?>">
<div class="handset__top"><?= $this->pic('robot', 64) ?><div><strong><?= $clinic['name'] ?></strong><br><span class="handset__state" data-state><?= $talk === null ? $this->phone($clinic['phone']) : $this->t($talk['ended'] ? 'agent.ended' : 'agent.connected') ?></span></div>
<svg class="wave" viewBox="0 0 120 32" aria-hidden="true"><?php foreach ([8, 18, 28, 14, 24, 32, 12, 26, 16, 22, 10] as $index => $height): ?><rect class="wave__bar" x="<?= 4 + $index * 11 ?>" y="<?= 16 - $height / 2 ?>" width="5" height="<?= $height ?>" rx="2.5"/><?php endforeach ?></svg></div>
<?php if ($talk === null): ?>
<form method="post" action="/call/start" class="handset__start"><?= $this->formFields() ?><input type="hidden" name="channel" value="<?= $channel ?>">
<fieldset class="callers"><legend><?= $this->t('agent.who') ?></legend>
<?php foreach ($callers as $index => $one): ?><label class="caller"><input type="radio" name="caller" value="<?= $one['id'] ?>"<?= $index === 0 ? ' checked' : '' ?>><?= $this->portrait($one['first_name'], $one['last_name'], 48) ?><span><?= $one['first_name'] ?></span></label><?php endforeach ?>
<label class="caller"><input type="radio" name="caller" value="new"><?= $this->pic('wave', 48) ?><span><?= $this->t('agent.new_caller') ?></span></label></fieldset>
<p class="actions"><button class="button button--call" type="submit"><?= $this->icon($channel->is('chat') ? 'chat' : 'phone') ?><?= $this->t($channel->is('chat') ? 'agent.start_chat' : 'agent.start_call') ?></button></p></form>
<?php else: ?>
<div class="talk" data-talk aria-live="polite" tabindex="0" role="log" aria-label="<?= $this->t('agent.log') ?>">
<?php foreach ($talk['lines'] as $line): ?><p class="bubble bubble--<?= $line['who'] ?>"><span class="hidden-label"><?= $this->t('agent.by_' . $line['who']->unescaped()) ?>: </span><?= $line['text'] ?></p><?php endforeach ?>
</div>
<form method="post" action="/call/say" class="handset__say" data-agent data-voice="<?= $this->locale() ?>" data-phone="<?= $channel->is('phone') ? '1' : '' ?>" data-ended="<?= $this->t('agent.ended') ?>" data-agent-name="<?= $this->t('agent.by_agent') ?>" data-caller-name="<?= $this->t('agent.by_caller') ?>" data-listening="<?= $this->t('agent.listening') ?>" data-error="<?= $this->t('agent.error') ?>"<?= $talk['ended'] ? ' hidden' : '' ?>><?= $this->formFields() ?>
<?php /* The Send button comes first, so that Enter sends the typed words. Without JavaScript a pressed choice comes after the empty box, and the last value counts. */ ?>
<div class="say"><label class="hidden-label" for="say"><?= $this->t('agent.your_words') ?></label><input id="say" name="text" maxlength="300" autocomplete="off" placeholder="<?= $this->t('agent.your_words') ?>"><button class="button" type="submit" aria-label="<?= $this->t('support.send') ?>"><?= $this->icon('send') ?></button></div>
<div class="picks" data-picks><?php foreach ($talk['choices'] as $index => $choice): ?><button type="submit" name="text" value="<?= $index + 1 ?>"><?php if ($channel->is('phone')): ?><kbd><?= $index + 1 ?></kbd> <?php endif ?><?= $choice['text'] ?></button><?php endforeach ?></div>
<?php if ($channel->is('phone')): ?>
<p class="tools"><button class="button button--outline" type="button" data-sound aria-pressed="true" hidden><?= $this->t('agent.sound') ?></button><button class="button button--outline" type="button" data-mic hidden><?= $this->icon('mic') ?><?= $this->t('agent.talk') ?></button></p>
<p class="small" data-mic-note hidden><?= $this->t('agent.mic_note') ?></p>
<?php endif ?>
</form>
<form method="post" action="/call/end" class="handset__end"><?= $this->formFields() ?><button class="button button--hang" type="submit"><?= $this->icon('phone') ?><?= $this->t($talk['ended'] ? 'agent.again' : ($channel->is('chat') ? 'agent.close_chat' : 'agent.hang_up')) ?></button></form>
<?php endif ?>
</section></div>
