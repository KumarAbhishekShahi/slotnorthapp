<!DOCTYPE html>
<html lang="<?= $this->locale() ?>"><head><title><?= $title ?></title><?= $this->partial('head') ?></head>
<body class="print-page"><?= $this->partial('demo_bar') ?><main class="wrap wrap--text">
<p class="no-print"><?= $this->t('response.print_page') ?></p>
<p class="no-print actions"><button class="button" type="button" data-print hidden><?= $this->t('response.print_now') ?></button></p>
<?= $content ?></main></body></html>
