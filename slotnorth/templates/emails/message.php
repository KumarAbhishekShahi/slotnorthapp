<h1 style="margin:0 0 12px;font-size:19px;line-height:1.25"><?= $lead ?></h1>
<?php foreach ($parts as $part): ?>
<?php if (preg_match('~^https?://~', $part->unescaped()) === 1): ?>
<p style="margin:0 0 16px"><a href="<?= $part ?>" style="color:#0F6B5C;word-break:break-all"><?= $part ?></a></p>
<?php else: ?>
<p style="margin:0 0 16px"><?= $part ?></p>
<?php endif ?>
<?php endforeach ?>
<p style="margin:24px 0 0;padding-top:16px;border-top:1px solid #70827D;color:#4F615C;font-size:15px"><?= $footer ?><?php if ($prefs !== null): ?> <a href="<?= $prefs ?>" style="color:#0F6B5C"><?= $choices ?></a><?php endif ?></p>
