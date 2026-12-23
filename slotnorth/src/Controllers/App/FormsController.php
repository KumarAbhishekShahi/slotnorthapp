<?php

declare(strict_types=1);

namespace SlotNorth\Controllers\App;

use SlotNorth\Controllers\Controller;
use SlotNorth\Core\Input;
use SlotNorth\Core\Request;
use SlotNorth\Core\Response;
use SlotNorth\Services\FormContent;

/** Pages C6 and C7. */
final class FormsController extends Controller
{
    private const NAMES = ['en-CA' => 'English', 'fr-CA' => 'Français', 'pa' => 'ਪੰਜਾਬੀ', 'zh-Hans' => '简体中文', 'es' => 'Español'];

    public function index(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'templates');
        $this->app->formEditor()->ensureStarters();

        return $this->page($request, 'app/forms', [
            'templates' => $this->app->forms()->templates($actor->clinicId),
            'starters' => $this->app->forms()->starters(),
            'waiting' => $this->app->forms()->toReview($actor->clinicId),
        ]);
    }

    /** Copies a starter, or starts an empty form. */
    public function create(Request $request, array $params): Response
    {
        $actor = $this->require($request, 'templates');
        $starter = (int) $request->input('starter');
        if ($starter !== 0) {
            $id = $this->app->formEditor()->copyStarter($actor->clinicId, $this->found($this->app->forms()->starter($starter)), $actor->userId);
        } else {
            $in = new Input($request);
            $name = $in->text('form_name', 120);
            if (!$in->ok()) {
                return $this->done('/app/forms', 'forms.need_name', kind: 'warning');
            }
            $id = $this->app->formEditor()->createEmpty($actor->clinicId, $name, $actor->userId);
        }
        $this->audit($request, 'form_template.created', 'form_template', $id);

        return Response::redirect('/app/forms/' . $id);
    }

    public function show(Request $request, array $params): Response
    {
        $template = $this->template($request, $params);
        if ($request->queryText('preview') !== '') {
            return $this->preview($request, $template);
        }
        $language = $request->queryText('language');
        if (in_array($language, array_slice(FormContent::LANGUAGES, 1), true)) {
            return $this->translation($request, $template, $language);
        }

        return $this->editor($request, $template);
    }

    public function save(Request $request, array $params): Response
    {
        $template = $this->template($request, $params);
        $actor = $this->actor($request);
        $editor = $this->app->formEditor();
        $back = '/app/forms/' . $template['id'];
        $action = $request->input('action');
        if ($action === 'archive') {
            $this->app->forms()->updateTemplate($actor->clinicId, $template['id'], ['archived_at' => $this->app->clock()->sql()]);
            $this->audit($request, 'form_template.archived', 'form_template', $template['id']);

            return $this->done('/app/forms', 'state.saved');
        }
        $draft = $this->app->db()->transaction(fn () => $editor->draft($template, $actor->userId));
        $key = preg_replace('/[^a-z0-9_]/', '', $request->input('question'));
        switch ($action) {
            case 'question':
                return $this->saveQuestion($request, $template, $draft);
            case 'remove':
                $editor->removeQuestion($draft, $key);
                break;
            case 'up':
            case 'down':
                $editor->moveQuestion($draft, $key, $action === 'up' ? -1 : 1);
                break;
            case 'step':
                $in = new Input($request);
                $names = ['en-CA' => $in->text('step_en', 80), 'fr-CA' => $in->text('step_fr', 80, false)];
                if (!$in->ok()) {
                    return $this->editor($request, $template, $in);
                }
                $editor->addStep($draft, $names);
                break;
            case 'wording':
                return $this->saveWording($request, $template, $draft);
            default:
                $this->found(null);
        }
        $this->audit($request, 'form_template.changed', 'form_template', $template['id']);

        return $this->done($back . ($key === '' || $action === 'remove' ? '' : '#' . $key), 'state.saved');
    }

    public function publish(Request $request, array $params): Response
    {
        $template = $this->template($request, $params);
        $actor = $this->actor($request);
        $draft = $this->app->forms()->newestVersion($template['id'], false);
        if ($draft === null) {
            return $this->done('/app/forms/' . $template['id'], 'forms.nothing_new', kind: 'warning');
        }
        $in = new Input($request);
        $approvers = [];
        foreach (FormContent::LANGUAGES as $locale) {
            $approvers[$locale] = $in->text('approver_' . str_replace('-', '_', $locale), 120, false);
        }
        $problem = $in->ok() ? $this->app->formEditor()->publish($actor->clinicId, $draft, $approvers) : ['forms.no_approver', []];
        if ($problem !== null) {
            return $this->done('/app/forms/' . $template['id'] . '#publish', $problem[0], $problem[1], 'error');
        }
        $this->audit($request, 'form_template.published', 'form_template', $template['id']);

        return $this->done('/app/forms/' . $template['id'], 'forms.published', ['version' => $draft['version']]);
    }

    private function saveQuestion(Request $request, array $template, array $draft): Response
    {
        $editor = $this->app->formEditor();
        $content = $editor->content($draft, 'en-CA');
        $key = preg_replace('/[^a-z0-9_]/', '', $request->input('question')) ?: null;
        $existing = null;
        foreach ($content->questions() as $question) {
            $existing = $question['key'] === $key ? $question : $existing;
        }
        if ($key !== null && $existing === null) {
            $this->found(null);
        }
        $in = new Input($request);
        $signature = ($existing['type'] ?? '') === 'signature';
        $type = $signature ? 'signature' : $in->choice('type', array_values(array_diff(FormContent::TYPES, ['signature'])));
        $steps = array_column($content->structure['steps'], 'key');
        $wording = [
            'en-CA' => ['text' => $in->text('text_en', 300), 'help' => $in->text('help_en', 300, false), 'options' => $this->lines($in, 'options_en')],
            'fr-CA' => ['text' => $in->text('text_fr', 300, false), 'help' => $in->text('help_fr', 300, false), 'options' => $this->lines($in, 'options_fr')],
        ];
        foreach (['text_en' => $wording['en-CA']['text'], 'text_fr' => $wording['fr-CA']['text'], 'help_en' => $wording['en-CA']['help'], 'help_fr' => $wording['fr-CA']['help']] as $field => $text) {
            if (FormContent::isForbidden($text)) {
                $in->fail($field, 'forms.forbidden');
            }
        }
        if (in_array($type, FormContent::WITH_OPTIONS, true)) {
            $options = $wording['en-CA']['options'];
            $least = $type === 'number' ? 1 : 2;
            if (count($options) < $least || count($options) > 20 || count(array_unique($options)) !== count($options)) {
                $in->fail('options_en', 'forms.options');
            } elseif ($wording['fr-CA']['options'] !== [] && count($wording['fr-CA']['options']) !== count($options)) {
                $in->fail('options_fr', 'forms.options_match');
            }
        }
        if ($existing === null && count($content->questions()) >= FormContent::MAX_QUESTIONS) {
            $in->fail('text_en', 'forms.too_many');
        }
        $rule = null;
        if ($in->raw('show_if') !== '' && !$signature) {
            [$other, $value] = array_pad(explode('=', $in->raw('show_if'), 2), 2, '');
            if (isset($this->conditions($content, $key)[$other . '=' . $value])) {
                $rule = ['question' => $other, 'value' => $value];
            } else {
                $in->fail('show_if', 'forms.condition');
            }
        }
        $step = $signature ? $this->stepOf($content, $key) : $in->choice('step', $steps);
        if (!$in->ok()) {
            return $this->editor($request, $template, $in, $key ?? 'new');
        }
        $saved = $editor->saveQuestion($draft, $key, ['type' => $type, 'required' => $signature || $in->checked('required'), 'step' => $step, 'show_if' => $rule], $wording);
        $this->audit($request, 'form_template.changed', 'form_template', $template['id']);

        return $this->done('/app/forms/' . $template['id'] . '#' . $saved, 'state.saved');
    }

    private function saveWording(Request $request, array $template, array $draft): Response
    {
        $locale = $request->input('wording_language');
        if (!in_array($locale, array_slice(FormContent::LANGUAGES, 1), true)) {
            $this->found(null);
        }
        $in = new Input($request);
        $texts = [];
        foreach (array_keys($this->app->formEditor()->content($draft, 'en-CA')->wording($locale)) as $index => $path) {
            $texts[$path] = $in->text('w' . $index, 600, false);
            if (str_ends_with($path, '.text') && FormContent::isForbidden($texts[$path])) {
                $in->fail('w' . $index, 'forms.forbidden');
            }
        }
        if (!$in->ok()) {
            return $this->translation($request, $template, $locale, $in);
        }
        $this->app->formEditor()->saveWording($draft, $locale, $texts);
        $this->audit($request, 'form_template.translated', 'form_template', $template['id']);

        return $this->done('/app/forms/' . $template['id'] . '?language=' . $locale, 'state.saved');
    }

    /** @return list<string> */
    private function lines(Input $in, string $field): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $in->text($field, 3000, false))), static fn (string $line) => $line !== ''));
        foreach ($lines as $line) {
            if (mb_strlen($line) > 120) {
                $in->fail($field, 'err.long', ['max' => 120]);
            }
        }

        return $lines;
    }

    private function stepOf(FormContent $content, ?string $key): string
    {
        foreach ($content->structure['steps'] as $step) {
            if (in_array($key, array_column($step['questions'], 'key'), true)) {
                return $step['key'];
            }
        }

        return $content->structure['steps'][0]['key'];
    }

    /** Earlier questions with fixed answers, which this one may depend on. @return array<string, string> "question=value" => text */
    private function conditions(FormContent $content, ?string $before): array
    {
        $list = [];
        foreach ($content->questions() as $question) {
            if ($question['key'] === $before) {
                break;
            }
            $values = match ($question['type']) {
                'yes_no' => ['yes' => 'Yes', 'no' => 'No'],
                'single', 'multiple' => array_combine($question['options'], array_map(static fn (string $option) => $content->option($question['key'], $option), $question['options'])),
                default => [],
            };
            foreach ($values as $value => $text) {
                $list[$question['key'] . '=' . $value] = mb_substr($content->text($question['key']), 0, 60) . ': ' . $text;
            }
        }

        return $list;
    }

    /** @return array<string, mixed> */
    private function template(Request $request, array $params): array
    {
        $actor = $this->require($request, 'templates');
        $template = $this->found($this->app->forms()->template($actor->clinicId, $this->id($params)));

        return $template['archived_at'] === null ? $template : $this->found(null);
    }

    private function editor(Request $request, array $template, ?Input $in = null, string $open = ''): Response
    {
        $editor = $this->app->formEditor();
        $version = $this->app->forms()->newestVersion($template['id']);
        $english = $editor->content($version, 'en-CA');
        $french = $editor->content($version, 'fr-CA');
        $open = $open ?: $request->queryText('question');
        $steps = [];
        $edit = null;
        foreach ($english->structure['steps'] as $step) {
            $rows = [];
            foreach ($step['questions'] as $question) {
                $row = $question + ['text_en' => $english->text($question['key']), 'text_fr' => $french->text($question['key'])];
                $row['condition'] = isset($question['show_if']) ? ($this->conditions($english, $question['key'])[$question['show_if']['question'] . '=' . $question['show_if']['value']] ?? '') : '';
                $rows[] = $row;
                if ($question['key'] === $open) {
                    $names = static fn (FormContent $content) => implode("\n", array_map(static fn (string $option) => $content->strings['questions'][$question['key']]['options'][$option] ?? '', $question['options'] ?? []));
                    $edit = $row + ['step' => $step['key'], 'help_en' => $english->help($question['key']), 'help_fr' => $french->help($question['key']), 'options_en' => $names($english), 'options_fr' => $names($french)];
                    $edit['rule'] = isset($question['show_if']) ? $question['show_if']['question'] . '=' . $question['show_if']['value'] : '';
                }
            }
            $steps[] = ['key' => $step['key'], 'name' => $english->stepName($step['key']), 'questions' => $rows];
        }
        $languages = [];
        $approved = $this->app->forms()->translations($version['id']);
        foreach (FormContent::LANGUAGES as $locale) {
            $languages[$locale] = ['name' => self::NAMES[$locale], 'missing' => $editor->missing($version, $locale), 'started' => isset($approved[$locale]), 'approved_by' => $approved[$locale]['approved_by'] ?? ''];
        }

        return $this->page($request, 'app/form_editor', [
            'template' => $template,
            'version' => ['number' => $version['version'], 'published' => $version['published_at'] !== null],
            'steps' => $steps,
            'edit' => $edit,
            'adding' => $open === 'new',
            'types' => array_values(array_diff(FormContent::TYPES, ['signature'])),
            'conditions' => $this->conditions($english, $edit['key'] ?? null),
            'languages' => $languages,
            'total' => count($english->questions()),
            'most' => FormContent::MAX_QUESTIONS,
        ], $in);
    }

    private function translation(Request $request, array $template, string $locale, ?Input $in = null): Response
    {
        $version = $this->app->forms()->newestVersion($template['id']);
        $english = $this->app->formEditor()->content($version, 'en-CA');
        $have = $this->app->formEditor()->content($version, $locale)->wording($locale);
        $rows = [];
        foreach ($english->wording($locale) as $path => $text) {
            $source = str_starts_with($path, 'page.') ? $this->app->lang()->get('en-CA', substr($path, 5)) : $text;
            $rows[] = ['source' => $source, 'text' => $have[$path] ?? ''];
        }

        return $this->page($request, 'app/form_translation', ['template' => $template, 'language' => $locale, 'name' => self::NAMES[$locale], 'rows' => $rows, 'missing' => $this->app->formEditor()->missing($version, $locale)], $in);
    }

    private function preview(Request $request, array $template): Response
    {
        $version = $this->app->forms()->newestVersion($template['id']);
        $locale = in_array($request->queryText('preview'), FormContent::LANGUAGES, true) ? $request->queryText('preview') : 'en-CA';
        $content = $this->app->formEditor()->content($version, $locale);
        $steps = [];
        foreach ($content->steps() as $step) {
            $questions = [];
            foreach ($step['questions'] as $question) {
                $questions[] = ['key' => $question['key'], 'type' => $question['type'], 'required' => $question['required'], 'text' => $content->text($question['key']), 'help' => $content->help($question['key']), 'answer' => null, 'show_if' => null,
                    'options' => array_map(static fn (string $option) => ['value' => $option, 'text' => $content->option($question['key'], $option)], $question['options'] ?? [])];
            }
            $steps[] = ['name' => $content->stepName($step['key']), 'questions' => $questions];
        }

        return $this->page($request, 'app/form_preview', ['template' => $template, 'title' => $content->title(), 'steps' => $steps, 'agreement' => $content->signature() === null ? '' : $content->text($content->signature()['key']), 'language' => $locale]);
    }
}
