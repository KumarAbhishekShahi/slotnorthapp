<h1><?= $this->t('ops.content') ?></h1>
<ul class="tabs"><?php foreach ($slugs as $one): ?><li><a href="/ops/content?page=<?= $one ?>"<?php if ($slug->is($one->unescaped())): ?> aria-current="page"<?php endif ?>><?= $one ?></a></li><?php endforeach ?></ul>
<?php if ($versions !== []): ?><p><?php foreach ($versions as $one): ?><a href="/ops/content?page=<?= $slug ?>&amp;version=<?= $one['version'] ?>"><?= $one['version'] ?></a> (<?= $one['published_at'] === null ? $this->t('forms.draft') : $this->when($one['published_at'], 'date') ?>) <?php endforeach ?></p><?php endif ?>
<?php if ($published): ?><p><?= $this->t('content.is_published') ?></p><?php endif ?>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('content-form') ?> action="/ops/content" novalidate><?= $this->formFields() ?>
<?= $this->field('slug', ['label' => $this->t('content.page'), 'value' => $slug, 'help' => 'content.slug_help']) ?><?= $this->field('version', ['label' => $this->t('content.version_label'), 'value' => $version, 'maxlength' => 20]) ?>
<?= $this->field('title_en', ['label' => $this->t('content.title_en'), 'required' => false, 'value' => $english['title'] ?? '', 'maxlength' => 140]) ?><?= $this->field('body_en', ['type' => 'textarea', 'rows' => 14, 'label' => $this->t('content.body_en'), 'required' => false, 'value' => $english['body_md'] ?? '', 'help' => 'content.markdown']) ?>
<?= $this->field('title_fr', ['label' => $this->t('content.title_fr'), 'required' => false, 'value' => $french['title'] ?? '', 'maxlength' => 140]) ?><?= $this->field('body_fr', ['type' => 'textarea', 'rows' => 14, 'label' => $this->t('content.body_fr'), 'required' => false, 'value' => $french['body_md'] ?? '']) ?>
<?= $this->submit('content.save') ?></form>
<?php if ($slug->unescaped() !== '' && !$published): ?><p><?= $this->t('content.publish_text') ?></p><?= $this->postButton('/ops/content', 'forms.publish', ['action' => 'publish', 'slug' => $slug, 'version' => $version], '') ?><?php endif ?>
<?php foreach ($preview as $locale => $one): ?><section class="card prose" lang="<?= $locale ?>"><h2><?= $this->t('forms.preview') ?>: <?= $one['title'] ?></h2><?= $one['body'] ?></section><?php endforeach ?>
