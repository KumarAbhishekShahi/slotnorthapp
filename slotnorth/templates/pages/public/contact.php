<div class="narrow"><h1><?= $this->t('nav.contact') ?></h1>
<p><?= $this->t('contact.lead') ?></p><p><?= $this->t('support.hours') ?></p>
<?= $this->errorSummary() ?>
<form <?= $this->mainForm('contact') ?> novalidate><?= $this->formFields() ?><?= $this->field('email', ['type' => 'email', 'autocomplete' => 'email']) ?><?= $this->partial('ticket_form', ['categories' => $categories]) ?></form></div>
