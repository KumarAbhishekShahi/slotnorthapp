<?php
// Two lines on one 0 to 10 scale: ability is stored from 0 to 100.
$count = count($scores);
$x = static fn (int $index): float => $count < 2 ? 330 : 50 + $index * (560 / ($count - 1));
$y = static fn (float $value): float => 190 - $value * 16;
$line = static fn (string $key, int $divide): string => implode(' ', array_map(static fn (int $index) => round($x($index), 1) . ',' . round($y((int) $scores[$index][$key] / $divide), 1), array_keys(iterator_to_array(new ArrayIterator(is_array($scores) ? $scores : [])))));
?>
<figure class="chart"><svg viewBox="0 0 640 240" role="img" aria-label="<?= $this->t('care.chart_label', ['pain' => $scores[$count - 1]['pain'], 'function' => $scores[$count - 1]['function_score']]) ?>">
<?php foreach ([0, 5, 10] as $mark): ?><path class="chart__grid" d="M40 <?= $y($mark) ?>H620"/><text class="chart__text" x="30" y="<?= $y($mark) + 5 ?>" text-anchor="end"><?= $mark ?></text><?php endforeach ?>
<polyline class="chart__line chart__line--pain" points="<?= $line('pain', 1) ?>"/><polyline class="chart__line chart__line--able" points="<?= $line('function_score', 10) ?>"/>
<?php for ($i = 0; $i < $count; $i++): ?><circle class="chart__dot chart__dot--pain" cx="<?= $x($i) ?>" cy="<?= $y((int) $scores[$i]['pain']) ?>" r="5"/><circle class="chart__dot chart__dot--able" cx="<?= $x($i) ?>" cy="<?= $y((int) $scores[$i]['function_score'] / 10) ?>" r="5"/><?php endfor ?>
<text class="chart__text" x="50" y="224"><?= $this->day($scores[0]['measured_on'], 'short_date') ?></text><text class="chart__text" x="610" y="224" text-anchor="end"><?= $this->day($scores[$count - 1]['measured_on'], 'short_date') ?></text>
</svg><figcaption class="legend"><span class="key key--pain"><?= $this->t('care.pain') ?>: <?= $scores[$count - 1]['pain'] ?>/10</span> <span class="key key--able"><?= $this->t('care.function') ?>: <?= $scores[$count - 1]['function_score'] ?>/100</span></figcaption></figure>
