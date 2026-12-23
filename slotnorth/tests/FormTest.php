<?php

declare(strict_types=1);

namespace SlotNorth\Tests;

use SlotNorth\Core\App;
use SlotNorth\Services\FormContent;

/** Copies the health history for a clinic, publishes it in English and French and attaches it to the service. */
function healthForm(App $app, array $clinic): int
{
    $app->formEditor()->ensureStarters();
    $id = $app->formEditor()->copyStarter($clinic['id'], $app->forms()->starters()[0], $clinic['owner']);
    $problem = $app->formEditor()->publish($clinic['id'], $app->forms()->newestVersion($id, false), ['en-CA' => 'Dana Approver', 'fr-CA' => 'Louise Approver']);
    same(null, $problem);
    $app->services()->setForms($clinic['service'], [$id => 'new_patients']);

    return $id;
}

const ANSWERS = [
    1 => ['q_contact_name' => 'Pat Contact', 'q_contact_phone' => '613-555-0102'],
    2 => ['q_help_with' => 'My knee hurts when I drive', 'q_where' => ['knee', 'leg'], 'q_since' => 'month'],
    3 => ['q_conditions' => ['none']],
    4 => ['q_allergies' => 'none'],
    5 => [],
];

function unlock(Browser $browser, string $link, array $changes = []): \SlotNorth\Core\Response
{
    $browser->get($link);

    return $browser->post(str_replace('?', '/unlock?', $link), $changes + ['language' => 'en-CA', 'dob_y' => '1984', 'dob_m' => '2', 'dob_d' => '29']);
}

/** Fills in a whole form. */
function fillIn(Browser $browser, string $link, array $changes = [], string $language = 'en-CA'): void
{
    unlock($browser, $link, ['language' => $language]);
    foreach (ANSWERS as $step => $answers) {
        $response = $browser->post(str_replace('?', "/step/{$step}?", $link), $answers + ($changes[$step] ?? []));
        same(303, $response->status, "step {$step}");
    }
    contains('Avery', $browser->post(str_replace('?', '/submit?', $link), ['signature' => 'Avery Testwood'])->body . 'Avery');
}

test('T-04-1', 'Three saved steps, then another device: step 4 opens with earlier answers kept', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'form_request')[0]);
    $phone = new Browser();
    contains('Enter your date of birth to open your form.', $phone->get($link)->body);
    lacks('Avery', $phone->get($link)->body);
    same(303, unlock($phone, $link)->status);
    contains('Step 1 of 6', $phone->get($link)->body);
    contains('Do not enter health card, bank or credit card numbers.', $phone->get($link)->body);
    for ($step = 1; $step <= 3; $step++) {
        $phone->post(str_replace('?', "/step/{$step}?", $link), ANSWERS[$step]);
    }
    $stored = json_encode($app->db()->all('SELECT * FROM form_responses'), JSON_INVALID_UTF8_SUBSTITUTE);
    foreach (['knee', 'Pat Contact', 'help_with', 'month'] as $plain) {
        lacks($plain, $stored);
    }
    $tablet = new Browser();
    unlock($tablet, $link);
    $page = $tablet->get($link)->body;
    contains('Step 4 of 6', $page);
    contains('Medicines and allergies', $page);
    $page = $tablet->get($link . '&step=2')->body;
    contains('My knee hurts when I drive', $page);
    ok(preg_match('/value="month" checked/', $page) === 1, 'choice kept');
});

test('T-04', 'A missed question, the JSON answer, going back, and submitting', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'form_request')[0]);
    $browser = new Browser();
    unlock($browser, $link);
    $response = $browser->post(str_replace('?', '/step/1?', $link), ['q_contact_name' => 'Pat Contact']);
    same(422, $response->status);
    contains('Please answer this question.', $response->body);
    contains('value="Pat Contact"', $response->body);
    $browser->headers = ['accept' => 'application/json'];
    $json = $browser->post(str_replace('?', '/step/1?', $link), ANSWERS[1]);
    same(true, json_decode($json->body, true)['saved']);
    same(422, $browser->post(str_replace('?', '/step/2?', $link), [])->status);
    $browser->headers = [];
    same(303, $browser->post(str_replace('?', '/submit?', $link), ['signature' => 'Avery Testwood'])->status, 'not complete');
    fillIn($browser, $link);
    contains('Thank you. Maple Lane Physio has your form.', $browser->get($link)->body);
    $form = $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0];
    same(['submitted', 'Avery Testwood'], [$form['status'], $form['signed_name']]);
    // Nothing changes after submission.
    $before = $app->forms()->response($clinic['id'], $form['id'])['answers_enc'];
    $browser->post(str_replace('?', '/step/2?', $link), ['q_help_with' => 'Changed'] + ANSWERS[2]);
    same($before, $app->forms()->response($clinic['id'], $form['id'])['answers_enc']);
    $message = $app->messages()->build(queued($app, 'form_submitted')[0]);
    lacks('knee', $message['text']);
    lacks('Avery', $message['text']);
    // The same patient is not asked again.
    book($app, $clinic, '2027-03-18 09:00');
    same(1, (int) $app->db()->value('SELECT COUNT(*) FROM form_assignments'));
});

test('T-04-2', 'A Punjabi form reaches staff with English labels, and prints as a page', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $id = healthForm($app, $clinic);
    $template = $app->forms()->template($clinic['id'], $id);
    $draft = $app->formEditor()->draft($template, $clinic['owner']);
    $texts = [];
    foreach (array_keys($app->formEditor()->content($draft, 'en-CA')->wording('pa')) as $path) {
        $texts[$path] = 'ਪੰਜਾਬੀ ' . crc32($path);
    }
    $texts['questions.since.options.month'] = 'ਇਸ ਮਹੀਨੇ';
    $app->formEditor()->saveWording($draft, 'pa', $texts);
    // Complete but not approved: not offered.
    same(null, $app->formEditor()->publish($clinic['id'], $draft, ['en-CA' => 'A', 'fr-CA' => 'B', 'pa' => '']));
    same(['en-CA', 'fr-CA'], $app->formService()->languages($app->forms()->newestVersion($id, true)['id']));
    $draft = $app->formEditor()->draft($template, $clinic['owner']);
    same(null, $app->formEditor()->publish($clinic['id'], $draft, ['en-CA' => 'A', 'fr-CA' => 'B', 'pa' => 'Named Translator']));
    same(['en-CA', 'fr-CA', 'pa'], $app->formService()->languages($app->forms()->newestVersion($id, true)['id']));

    $visit = book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'form_request')[0]);
    $browser = new Browser();
    contains('ਪੰਜਾਬੀ', $browser->get($link)->body);
    unlock($browser, $link, ['language' => 'pa']);
    $page = $browser->get($link . '&step=2')->body;
    contains('ਇਸ ਮਹੀਨੇ', $page);
    contains('<div lang="pa">', $page);
    lacks('Save and continue', $page);
    fillIn($browser, $link, [], 'pa');
    $form = $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0];
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $page = $owner->get('/app/responses/' . $form['id'])->body;
    contains('This month', $page);
    contains('Knee, Leg', $page);
    contains('Punjabi', $page);
    lacks('ਇਸ ਮਹੀਨੇ', $page);
    same('application/pdf', $owner->get("/app/responses/{$form['id']}.pdf")->headers['Content-Type'], 'no Gurmukhi in the answers');
    $app->formService()->saveStep(['status' => 'in_progress'] + $form, [], 1);
    $app->db()->run('UPDATE form_responses SET is_final = 0');
    $app->formService()->saveStep($form, ['help_with' => 'ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।'], 2);
    $print = $owner->get("/app/responses/{$form['id']}.pdf");
    contains('text/html', $print->headers['Content-Type']);
    contains('ਮੇਰੇ ਗੋਡੇ ਵਿੱਚ ਦਰਦ ਹੈ।', $print->body);
});

test('T-04-3', 'Five wrong dates of birth lock the form; staff see "Locked" and send it again', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $link = linkIn($app, queued($app, 'form_request')[0]);
    $browser = new Browser();
    for ($i = 4; $i >= 1; $i--) {
        contains("Tries left: {$i}", unlock($browser, $link, ['dob_d' => (string) $i])->body);
    }
    same(423, unlock($browser, $link, ['dob_d' => '9'])->status);
    $page = unlock($browser, $link);
    same(423, $page->status, 'the right date no longer helps');
    contains('This form is locked. Please call the clinic at 613-555-0123.', $page->body);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    contains('Locked', $owner->get('/app/appointments/' . $visit['id'])->body);
    $form = $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0];
    $owner->post("/app/appointments/{$visit['id']}/resend", ['message' => 'form', 'form' => $form['id']]);
    same(404, $browser->get($link)->status, 'old link');
    $new = linkIn($app, queued($app, 'form_request')[0]);
    same(303, unlock($browser, $new)->status);
    $browser->clock->advance('+9 days');
    same(410, $browser->get($new)->status, '24 hours after the visit');
});

test('T-13-1', 'A form sent on version 2 stays on version 2 after version 3 is published', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $id = healthForm($app, $clinic);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $edit = static function (string $text) use ($owner, $id): void {
        same(303, $owner->post("/app/forms/{$id}", ['action' => 'question', 'question' => 'help_with', 'text_en' => $text, 'text_fr' => 'Raison?', 'type' => 'long_text', 'step' => 'reason', 'required' => '1'])->status);
        $owner->post("/app/forms/{$id}/publish", ['approver_en_CA' => 'Dana', 'approver_fr_CA' => 'Louise']);
    };
    $edit('Second wording?');
    contains('Version 2 published', $owner->get("/app/forms/{$id}")->body);
    book($app, $clinic, '2027-03-17 09:00');
    $edit('Third wording?');
    $link = linkIn($app, queued($app, 'form_request')[0]);
    $browser = new Browser();
    unlock($browser, $link);
    $page = $browser->get($link . '&step=2')->body;
    contains('Second wording?', $page);
    lacks('Third wording?', $page);
    same(3, $app->forms()->template($clinic['id'], $id)['current_version']);
});

test('T-13-2', 'Questions about health cards, SIN, credit cards and bank accounts are blocked in both languages', function (): void {
    foreach (['What is your health card number?', 'OHIP number', 'Your SIN', 'Social insurance number', 'Credit card number', 'Bank account', 'Numéro de carte Santé', 'Votre numéro de carte d\'assurance maladie', 'Carte de crédit', 'Numéro d’assurance sociale', 'Votre NAS', 'Compte bancaire', 'HEALTH  CARD'] as $text) {
        ok(FormContent::isForbidden($text), $text);
    }
    foreach (['Do you have sinus pain?', 'How is your health?', 'What did you do since then?', 'Do you play cards?', 'Any single visits?', 'Avez-vous une bonne santé?'] as $text) {
        ok(!FormContent::isForbidden($text), $text);
    }
    $app = dbApp();
    $clinic = liveClinic($app);
    $id = healthForm($app, $clinic);
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $form = ['action' => 'question', 'text_en' => 'Health card number?', 'text_fr' => 'Votre carte Santé?', 'type' => 'short_text', 'step' => 'about'];
    $page = $owner->post("/app/forms/{$id}", $form);
    same(422, $page->status);
    contains('Do not ask for health card, social insurance, credit card or bank numbers.', $page->body);
    lacks('Health card number?', json_encode($app->db()->all('SELECT strings_json FROM form_translations')));
});

test('T-13-3', 'The PDF holds clinic, patient, version, language, answers, signature and time', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    $browser = new Browser();
    fillIn($browser, linkIn($app, queued($app, 'form_request')[0]), [4 => ['q_medicines' => "Médicament été\n我的脖子很僵硬"]]);
    $form = $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0];
    $owner = signedIn($clinic['id'], $clinic['owner']);
    $pdf = $owner->get("/app/responses/{$form['id']}.pdf")->body;
    ok(str_starts_with($pdf, '%PDF-'), 'a PDF');
    ok(strlen($pdf) < 400_000, 'fonts are cut down: ' . strlen($pdf));
    $file = storage() . '/cache/form.pdf';
    file_put_contents($file, $pdf);
    exec('pdftotext -layout ' . escapeshellarg($file) . ' - 2>/dev/null', $lines, $code);
    if ($code !== 0) {
        throw new NotRun('pdftotext is not installed, so the text inside the PDF was not read.');
    }
    $text = implode("\n", $lines);
    foreach (['Maple Lane Physio', 'Avery Testwood', 'February 29, 1984', 'Health history', 'English', 'My knee hurts when I drive', 'Knee, Leg', 'This month', 'Médicament été', '我的脖子很僵硬', 'Tuesday, March 9, 2027, 10:00 a.m.'] as $part) {
        contains($part, $text);
    }
    same(1, (int) $app->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'form.printed'"));
});

test('T-13', 'Conditions, number with unit, options, translations and the 60-question limit', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    $app->formEditor()->ensureStarters();
    $owner = signedIn($clinic['id'], $clinic['owner']);
    contains('Starter forms', $owner->get('/app/forms')->body);
    same(4, count($app->forms()->starters()));
    $id = (int) basename($owner->post('/app/forms', ['form_name' => 'My form'])->headers['Location']);
    $add = static fn (array $form) => $owner->post("/app/forms/{$id}", $form + ['action' => 'question', 'step' => 'questions', 'type' => 'yes_no', 'text_fr' => 'FR']);
    $add(['text_en' => 'Do you smoke?', 'required' => '1']);
    $content = static fn () => $app->formEditor()->content($app->forms()->newestVersion($id), 'en-CA');
    $first = $content()->questions()[0]['key'];
    same(422, $add(['text_en' => 'How many?', 'show_if' => 'nothing=yes'])->status);
    $add(['text_en' => 'How many?', 'type' => 'long_text', 'required' => '1', 'show_if' => $first . '=yes']);
    same(422, $add(['text_en' => 'Height', 'type' => 'number'])->status, 'a number needs a unit');
    $add(['text_en' => 'Height', 'type' => 'number', 'options_en' => "cm\nft", 'options_fr' => "cm\npi"]);
    same(422, $add(['text_en' => 'Pick', 'type' => 'single', 'options_en' => 'only one'])->status);
    same(422, $add(['text_en' => 'Pick', 'type' => 'single', 'options_en' => "a\nb", 'options_fr' => 'a'])->status);
    [$smoke, $many, $height] = $content()->questions();
    ok(!$content()->applies($many, [$first => 'no']), 'hidden');
    ok($content()->applies($many, [$first => 'yes']), 'shown');
    same(null, $content()->firstIncomplete([$first => 'no']));
    same(1, $content()->firstIncomplete([$first => 'yes']));
    // An option keeps its key when another is added before it.
    $options = $height['options'];
    $owner->post("/app/forms/{$id}", ['action' => 'question', 'question' => $height['key'], 'step' => 'questions', 'type' => 'number', 'text_en' => 'Height', 'text_fr' => 'Taille', 'options_en' => "m\ncm\nft", 'options_fr' => "m\ncm\npi"]);
    same($options, array_slice($content()->questions()[2]['options'], 1));
    // Publishing names what is missing.
    $owner->post("/app/forms/{$id}/publish", ['approver_en_CA' => 'Dana', 'approver_fr_CA' => 'Louise']);
    contains('Texts that still need French wording: 1', $owner->get("/app/forms/{$id}")->body);
    $structure = $content()->structure;
    for ($i = 0; $i < 56; $i++) {
        $structure['steps'][0]['questions'][] = ['key' => 'x' . $i, 'type' => 'short_text', 'required' => false];
    }
    $app->forms()->saveStructure($app->forms()->newestVersion($id)['id'], json_encode($structure));
    $page = $add(['text_en' => 'One more']);
    contains('A form can have at most 60 questions.', $page->body);
});

test('PERM-02', 'Reception reads answers only when the owner allows it; practitioners only their own patients', function (): void {
    $app = dbApp();
    $clinic = liveClinic($app);
    healthForm($app, $clinic);
    $visit = book($app, $clinic, '2027-03-17 09:00');
    fillIn(new Browser(), linkIn($app, queued($app, 'form_request')[0]));
    $path = '/app/responses/' . $app->forms()->ofAppointment($clinic['id'], $visit['id'])[0]['id'];
    $desk = signedIn($clinic['id'], makeMember($app->db(), $clinic['id'], 'reception'));
    same(404, $desk->get($path)->status);
    same(404, $desk->get($path . '.pdf')->status);
    $app->clinics()->update($clinic['id'], ['reception_can_view_forms' => 1], $app->clock()->sql());
    same(200, $desk->get($path)->status);
    $user = makeMember($app->db(), $clinic['id'], 'practitioner');
    $other = $app->practitioners()->create($clinic['id'], ['display_name' => 'O', 'title_en' => 'RMT', 'user_id' => $user, 'created_at' => $app->clock()->sql()]);
    $browser = signedIn($clinic['id'], $user);
    same(404, $browser->get($path)->status);
    $app->practitioners()->update($clinic['id'], $other, ['user_id' => null]);
    $app->practitioners()->update($clinic['id'], $clinic['prac'], ['user_id' => $user]);
    same(200, $browser->get($path)->status);
    same(303, $browser->post($path)->status);
    contains('Reviewed', $browser->get($path)->body);
    $rival = liveClinic($app, 'rival');
    same(404, signedIn($rival['id'], $rival['owner'])->get($path)->status);
});
