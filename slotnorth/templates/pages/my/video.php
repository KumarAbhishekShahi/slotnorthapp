<p class="no-print"><a href="<?= $back ?>"><?= $this->t('form.back') ?></a></p>
<h1><?= $this->t('video.title', ['name' => $person]) ?></h1>
<p><span class="tag tag--demo"><?= $this->t('translate.label') ?></span> <?= $this->t('video.lead') ?></p>
<div class="stage" data-video data-on="<?= $this->t('video.camera_on') ?>" data-off="<?= $this->t('video.camera_off') ?>" data-refused="<?= $this->t('video.refused') ?>"><img class="stage__room" src="<?= $this->asset('img/room.svg') ?>" alt=""><div class="stage__person"><?= $this->portrait($person, '', 240) ?></div><p class="stage__name"><?= $person ?></p>
<div class="stage__self"><video data-self muted playsinline hidden aria-label="<?= $this->t('video.you') ?>"></video><span data-self-off><?= $this->pic('camera', 56) ?></span></div>
<p class="stage__tools"><button class="button" type="button" data-camera hidden><?= $this->icon('video') ?><span><?= $this->t('video.camera_on') ?></span></button><a class="button button--hang" href="<?= $back ?>"><?= $this->t('video.leave') ?></a></p></div>
<p class="small" data-video-note role="status"><?= $this->t('video.private') ?></p>
<p><strong><?= $this->when($visit['starts_at']) ?></strong>, <?= $this->both($visit, 'service') ?></p>
