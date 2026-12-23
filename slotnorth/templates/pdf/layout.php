<!DOCTYPE html>
<html lang="<?= $this->locale() ?>"><head><meta charset="utf-8"><title><?= $title ?></title><style>
@font-face { font-family: "Form"; font-weight: normal; src: url("file://<?= $fonts ?>/<?= $chinese ? 'NotoSansSC-Regular' : 'NotoSans-Regular' ?>.ttf") format("truetype"); }
@font-face { font-family: "Form"; font-weight: bold; src: url("file://<?= $fonts ?>/<?= $chinese ? 'NotoSansSC-Regular' : 'NotoSans-Bold' ?>.ttf") format("truetype"); }
@page { margin: 2cm; }
body { font-family: "Form"; font-size: 11pt; line-height: 1.4; color: #17302B; }
h1 { font-size: 18pt; margin: 0 0 10pt; } h2 { font-size: 13pt; margin: 14pt 0 6pt; border-bottom: 1px solid #70827D; }
table.facts th { text-align: left; font-weight: normal; color: #4F615C; padding: 1pt 12pt 1pt 0; }
.row { page-break-inside: avoid; margin-bottom: 7pt; } .question { margin: 0; color: #4F615C; } .answer { margin: 0; }
</style></head><body><?= $content ?></body></html>
