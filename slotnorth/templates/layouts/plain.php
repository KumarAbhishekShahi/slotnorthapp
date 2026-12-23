<!DOCTYPE html>
<html lang="<?= $this->locale() ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $this->t('app.name') ?></title>
<link rel="stylesheet" href="<?= $this->asset('app.css') ?>">
</head>
<body>
<?= $this->partial('demo_bar') ?>
<header class="site-header">
  <div class="wrap site-header__row">
    <a class="brand" href="<?= $this->path('/') ?>"><?= $this->t('app.name') ?></a>
  </div>
</header>
<main id="content" class="wrap">
<?= $content ?>
</main>
</body>
</html>
