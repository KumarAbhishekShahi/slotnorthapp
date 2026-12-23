<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\App;
use SlotNorth\Core\Ids;
use SlotNorth\Core\Lang;

/** Changes to templates. Published versions never change; editing one starts the next draft. */
final class FormEditor
{
    public function __construct(private readonly App $app)
    {
    }

    /** Adds the platform starters to a new database. */
    public function ensureStarters(): void
    {
        if ($this->app->forms()->starters() !== []) {
            return;
        }
        $now = $this->app->clock()->sql();
        $this->app->db()->transaction(function () use ($now): void {
            foreach (require $this->app->root . '/database/starter_forms.php' as $form) {
                $id = $this->app->forms()->createTemplate(null, $form['name'], $now);
                $version = $this->app->forms()->createVersion($id, 1, json_encode($form['structure'], JSON_THROW_ON_ERROR), null, $now, $now);
                foreach ($form['strings'] as $locale => $strings) {
                    $this->app->forms()->saveTranslation($version, $locale, json_encode($strings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
                }
            }
        });
    }

    /** @return int the clinic's new template */
    public function copyStarter(int $clinicId, array $starter, int $userId): int
    {
        return $this->app->db()->transaction(function () use ($clinicId, $starter, $userId): int {
            $now = $this->app->clock()->sql();
            $id = $this->app->forms()->createTemplate($clinicId, $starter['name'], $now);
            $this->copyVersion($this->app->forms()->newestVersion($starter['id'], true), $id, 1, $userId);

            return $id;
        });
    }

    public function createEmpty(int $clinicId, string $name, int $userId): int
    {
        return $this->app->db()->transaction(function () use ($clinicId, $name, $userId): int {
            $now = $this->app->clock()->sql();
            $id = $this->app->forms()->createTemplate($clinicId, $name, $now);
            $structure = ['steps' => [
                ['key' => 'questions', 'questions' => []],
                ['key' => 'agreement', 'questions' => [['key' => 'agree', 'type' => 'signature', 'required' => true]]],
            ]];
            $version = $this->app->forms()->createVersion($id, 1, json_encode($structure, JSON_THROW_ON_ERROR), $userId, $now);
            foreach (['en-CA' => ['Questions', 'Agreement', 'I confirm these answers are correct to the best of my knowledge.'], 'fr-CA' => ['Questions', 'Accord', 'Je confirme que ces réponses sont exactes au meilleur de ma connaissance.']] as $locale => [$first, $last, $sign]) {
                $this->save($version, $locale, ['title' => $locale === 'en-CA' ? $name : '', 'steps' => ['questions' => $first, 'agreement' => $last], 'questions' => ['agree' => ['text' => $sign]]]);
            }

            return $id;
        });
    }

    /** The version that is being edited. @return array<string, mixed> */
    public function draft(array $template, int $userId): array
    {
        $newest = $this->app->forms()->newestVersion($template['id']);
        if ($newest['published_at'] === null) {
            return $newest;
        }
        $this->copyVersion($newest, $template['id'], $newest['version'] + 1, $userId);

        return $this->app->forms()->newestVersion($template['id'], false);
    }

    public function content(array $version, string $locale): FormContent
    {
        return FormContent::fromRows($version['structure_json'], $this->app->forms()->translations($version['id'])[$locale] ?? null);
    }

    /**
     * Adds or changes one question in the draft, with its English and French wording.
     *
     * @param array{type: string, required: bool, step: string, show_if: array{question: string, value: string}|null} $rules
     * @param array<string, array{text: string, help: string, options: list<string>}> $wording by locale; options in the same order
     */
    public function saveQuestion(array $version, ?string $key, array $rules, array $wording): string
    {
        $english = $this->content($version, 'en-CA');
        $structure = $english->structure;
        $old = null;
        foreach ($english->questions() as $question) {
            $old = $question['key'] === $key ? $question : $old;
        }
        $key ??= 'q' . substr(Ids::publicId(), 0, 8);
        $question = ['key' => $key, 'type' => $rules['type'], 'required' => $rules['required']];
        if (in_array($rules['type'], FormContent::WITH_OPTIONS, true)) {
            // An option keeps its key while its English text stays the same, so old answers and translations still fit.
            $known = $old === null ? [] : array_flip(array_map(static fn (string $option) => $english->option($key, $option), $old['options'] ?? []));
            foreach ($wording['en-CA']['options'] as $index => $text) {
                $question['options'][] = isset($known[$text]) ? $old['options'][$known[$text]] : 'o' . substr(Ids::publicId(), 0, 6);
            }
        }
        if ($rules['show_if'] !== null) {
            $question['show_if'] = $rules['show_if'];
        }
        $placed = false;
        foreach ($structure['steps'] as &$step) {
            foreach ($step['questions'] as $index => $existing) {
                if ($existing['key'] === $key) {
                    if ($step['key'] === $rules['step']) {
                        $step['questions'][$index] = $question;
                        $placed = true;
                    } else {
                        unset($step['questions'][$index]);
                    }
                }
            }
            $step['questions'] = array_values($step['questions']);
        }
        foreach ($structure['steps'] as &$target) {
            if (!$placed && $target['key'] === $rules['step']) {
                $target['questions'][] = $question;
                $placed = true;
            }
        }
        unset($step, $target);
        $this->app->db()->transaction(function () use ($version, $structure, $wording, $question, $key): void {
            $this->app->forms()->saveStructure($version['id'], json_encode($structure, JSON_THROW_ON_ERROR));
            foreach ($wording as $locale => $words) {
                $strings = $this->strings($version, $locale);
                $entry = ['text' => $words['text']];
                if ($wording['en-CA']['help'] !== '') {
                    $entry['help'] = $words['help'];
                }
                foreach ($question['options'] ?? [] as $index => $option) {
                    $entry['options'][$option] = $words['options'][$index] ?? '';
                }
                $strings['questions'][$key] = $entry;
                $this->save($version['id'], $locale, $strings);
            }
        });

        return $key;
    }

    public function removeQuestion(array $version, string $key): void
    {
        $structure = json_decode($version['structure_json'], true);
        foreach ($structure['steps'] as &$step) {
            $step['questions'] = array_values(array_filter($step['questions'], static fn (array $question) => $question['key'] !== $key || $question['type'] === 'signature'));
            foreach ($step['questions'] as &$question) {
                if (($question['show_if']['question'] ?? '') === $key) {
                    unset($question['show_if']);
                }
            }
            unset($question);
        }
        $this->app->forms()->saveStructure($version['id'], json_encode($structure, JSON_THROW_ON_ERROR));
    }

    /** Up or down within the step. A question cannot move above the one it depends on. */
    public function moveQuestion(array $version, string $key, int $by): void
    {
        $structure = json_decode($version['structure_json'], true);
        foreach ($structure['steps'] as &$step) {
            $keys = array_column($step['questions'], 'key');
            $from = array_search($key, $keys, true);
            $to = $from === false ? -1 : $from + $by;
            if ($from === false || !isset($step['questions'][$to])) {
                continue;
            }
            [$upper, $lower] = $by < 0 ? [$step['questions'][$from], $step['questions'][$to]] : [$step['questions'][$to], $step['questions'][$from]];
            if (($upper['show_if']['question'] ?? '') === $lower['key']) {
                return;
            }
            [$step['questions'][$from], $step['questions'][$to]] = [$step['questions'][$to], $step['questions'][$from]];
            break;
        }
        unset($step);
        $this->app->forms()->saveStructure($version['id'], json_encode($structure, JSON_THROW_ON_ERROR));
    }

    /** @param array{en-CA: string, fr-CA: string} $names */
    public function addStep(array $version, array $names): void
    {
        $structure = json_decode($version['structure_json'], true);
        $key = 's' . substr(Ids::publicId(), 0, 6);
        // Before the step that holds the signature.
        $at = count($structure['steps']);
        foreach ($structure['steps'] as $index => $step) {
            if (in_array('signature', array_column($step['questions'], 'type'), true)) {
                $at = $index;
                break;
            }
        }
        array_splice($structure['steps'], $at, 0, [['key' => $key, 'questions' => []]]);
        $this->app->db()->transaction(function () use ($version, $structure, $names, $key): void {
            $this->app->forms()->saveStructure($version['id'], json_encode($structure, JSON_THROW_ON_ERROR));
            foreach ($names as $locale => $name) {
                $strings = $this->strings($version, $locale);
                $strings['steps'][$key] = $name;
                $this->save($version['id'], $locale, $strings);
            }
        });
    }

    /** @param array<string, string> $texts path => text */
    public function saveWording(array $version, string $locale, array $texts): void
    {
        $strings = $this->strings($version, $locale);
        foreach ($texts as $path => $text) {
            $parts = explode('.', $path);
            if ($parts[0] === 'title') {
                $strings['title'] = $text;
            } elseif ($parts[0] === 'steps') {
                $strings['steps'][$parts[1]] = $text;
            } elseif ($parts[0] === 'page') {
                $strings['page'][substr($path, 5)] = $text;
            } elseif (($parts[2] ?? '') === 'options') {
                $strings['questions'][$parts[1]]['options'][$parts[3]] = $text;
            } else {
                $strings['questions'][$parts[1]][$parts[2]] = $text;
            }
        }
        $this->save($version['id'], $locale, $strings);
    }

    /** How many texts a language still needs, compared with English. */
    public function missing(array $version, string $locale): int
    {
        $english = $this->content($version, 'en-CA');
        $other = $this->content($version, $locale);
        $have = $other->wording($locale);
        $missing = 0;
        foreach (array_keys($english->wording($locale)) as $path) {
            $missing += trim($have[$path] ?? '') === '' ? 1 : 0;
        }

        return $missing;
    }

    /**
     * Publishes the draft. Each language is offered only when it is complete and someone put their name to it.
     *
     * @param array<string, string> $approvers locale => name
     * @return array{0: string, 1: array<string, string|int>}|null a language key and values when it cannot be published
     */
    public function publish(int $clinicId, array $version, array $approvers): ?array
    {
        $content = $this->content($version, 'en-CA');
        if ($content->steps() === [] || $content->signature() === null) {
            return ['forms.empty', []];
        }
        foreach ([Lang::EN, Lang::FR] as $locale) {
            $missing = $this->missing($version, $locale);
            if ($missing > 0) {
                return ['forms.missing_' . substr($locale, 0, 2), ['count' => $missing]];
            }
            if (($approvers[$locale] ?? '') === '') {
                return ['forms.no_approver', []];
            }
        }
        $this->app->db()->transaction(function () use ($clinicId, $version, $approvers): void {
            $now = $this->app->clock()->sql();
            foreach ($approvers as $locale => $name) {
                if ($name !== '' && $this->missing($version, $locale) === 0) {
                    $this->app->forms()->approve($version['id'], $locale, $name, $now);
                }
            }
            $this->app->forms()->publish($version['id'], $now);
            $this->app->forms()->updateTemplate($clinicId, $version['template_id'], ['current_version' => $version['version']]);
        });

        return null;
    }

    private function copyVersion(array $from, int $templateId, int $number, int $userId): void
    {
        $id = $this->app->forms()->createVersion($templateId, $number, $from['structure_json'], $userId, $this->app->clock()->sql());
        foreach ($this->app->forms()->translations($from['id']) as $locale => $row) {
            $this->app->forms()->saveTranslation($id, $locale, $row['strings_json'], $row['approved_by'], $row['approved_at']);
        }
    }

    /** @return array<string, mixed> */
    private function strings(array $version, string $locale): array
    {
        $row = $this->app->forms()->translations($version['id'])[$locale] ?? null;

        return $row === null ? ['title' => '', 'steps' => [], 'questions' => []] : json_decode($row['strings_json'], true);
    }

    private function save(int $versionId, string $locale, array $strings): void
    {
        $this->app->forms()->saveTranslation($versionId, $locale, json_encode($strings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
