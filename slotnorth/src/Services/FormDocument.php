<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use SlotNorth\Core\App;
use SlotNorth\Core\Page;

/**
 * A submitted form as a document: clinic, patient, version, language, answers, signature and time.
 *
 * The PDF library places letters one by one. That is right for English, French and Chinese, but Gurmukhi
 * and similar scripts need letters to change places, so those forms become a page to print from the browser.
 */
final class FormDocument
{
    public function __construct(private readonly App $app)
    {
    }

    /** @return array{type: string, body: string} type is "pdf" or "html" */
    public function make(array $form, string $locale): array
    {
        $data = $this->data($form, $locale);
        $text = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $clinic = $this->app->clinics()->find($form['clinic_id']);
        $page = new Page($locale, '/', '/', false, timezone: $clinic['timezone']);
        // Hebrew and Arabic, the scripts of India and its neighbours, Thai, Lao, Tibetan, Burmese and Khmer
        if (preg_match('/[\x{0590}-\x{08FF}\x{0900}-\x{0DFF}\x{0E00}-\x{109F}\x{1780}-\x{17FF}]/u', $text) === 1) {
            return ['type' => 'html', 'body' => $this->app->view()->render($page, 'pdf/form', $data, 'pdf/print')];
        }
        $chinese = preg_match('/[\x{2E80}-\x{9FFF}\x{F900}-\x{FAFF}\x{FF00}-\x{FFEF}\x{20000}-\x{2FA1F}]/u', $text) === 1;
        $html = $this->app->view()->render($page, 'pdf/form', $data + ['chinese' => $chinese, 'fonts' => $this->app->root . '/templates/pdf/fonts'], 'pdf/layout');
        $cache = $this->app->storage('cache/fonts');
        if (!is_dir($cache)) {
            mkdir($cache, 0700, true);
        }
        $pdf = new Dompdf(new Options([
            'fontDir' => $cache, 'fontCache' => $cache, 'tempDir' => $cache, 'chroot' => [$this->app->root . '/templates/pdf'],
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'isFontSubsettingEnabled' => true,
        ]));
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('letter');
        $pdf->render();

        return ['type' => 'pdf', 'body' => (string) $pdf->output()];
    }

    /** What pages C8 and the document show. Choice answers are in English; free text stays as typed. @return array<string, mixed> */
    public function data(array $form, string $locale): array
    {
        $content = $this->app->formService()->content($form, 'en-CA');
        $answers = $this->app->formService()->answers($form);
        $names = ['en-CA' => 'English', 'fr-CA' => 'French', 'pa' => 'Punjabi', 'zh-Hans' => 'Simplified Chinese', 'es' => 'Spanish'];
        $steps = [];
        foreach ($content->steps() as $step) {
            $rows = [];
            foreach ($step['questions'] as $question) {
                if ($content->applies($question, $answers)) {
                    $free = in_array($question['type'], ['short_text', 'long_text'], true);
                    $rows[] = [
                        'key' => $question['key'], 'question' => $content->text($question['key']), 'answer' => $content->display($question, $answers[$question['key']] ?? null, 'Yes', 'No'),
                        'long' => $question['type'] === 'long_text' && isset($answers[$question['key']]),
                        'translate' => $free && isset($answers[$question['key']]) && $form['locale'] !== 'en-CA',
                    ];
                }
            }
            $steps[] = ['name' => $content->stepName($step['key']), 'rows' => $rows];
        }
        $patient = $this->app->patients()->find($form['clinic_id'], $form['patient_id']);

        return [
            'clinic' => $this->app->clinics()->find($form['clinic_id'])['name'],
            'title' => $content->title(),
            'patient' => $patient['first_name'] . ' ' . $patient['last_name'],
            'dob' => $this->app->patientRecords()->dob($patient),
            'version' => $form['version'],
            'language' => $names[$form['locale']] ?? $form['locale'],
            'steps' => $steps,
            'agreement' => $content->signature() === null ? '' : $content->text($content->signature()['key']),
            'signed_name' => $form['signed_name'] ?? '',
            'submitted_at' => $form['submitted_at'],
        ];
    }
}
