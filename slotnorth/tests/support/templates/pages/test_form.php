<form <?= $this->mainForm('test-form') ?>>
<?= $this->formFields() ?>
<div class="field">
<label for="first_name">First name</label>
<input id="first_name" name="first_name" value="<?= $this->old('first_name') ?>">
</div>
<div class="field">
<label for="password">Password</label>
<input id="password" name="password" type="password" value="<?= $this->old('password') ?>">
</div>
<div class="field">
<label><input type="checkbox" name="days[]" value="mon"<?= $this->oldHas('days', 'mon') ? ' checked' : '' ?>> Monday</label>
</div>
<button class="button" type="submit" data-busy="<?= $this->t('state.saving') ?>">Send</button>
</form>
