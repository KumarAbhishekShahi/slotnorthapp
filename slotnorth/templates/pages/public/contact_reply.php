<h1><?= $ticket['subject'] ?></h1>
<?= $this->partial('ticket_thread', ['messages' => $messages]) ?>
<p><a href="<?= $this->path('/contact') ?>"><?= $this->t('support.write_again') ?></a></p>
