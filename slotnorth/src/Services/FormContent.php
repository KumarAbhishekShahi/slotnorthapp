<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use SlotNorth\Core\Input;

/**
 * What a form version contains: its structure (questions, types, rules) and its wording in one language.
 * Also decides which questions apply and whether answers are complete.
 */
final class FormContent
{
    public const TYPES = ['short_text', 'long_text', 'yes_no', 'single', 'multiple', 'date', 'number', 'body_areas', 'signature'];
    public const WITH_OPTIONS = ['single', 'multiple', 'number', 'body_areas'];
    public const MAX_QUESTIONS = 60;
    public const LANGUAGES = ['en-CA', 'fr-CA', 'pa', 'zh-Hans', 'es'];

    /** Words on the patient's form pages that every extra language must also translate. */
    public const PAGE_KEYS = ['form.nocard', 'form.next', 'form.back', 'form.saved', 'form.save_error', 'form.step', 'form.review', 'form.review_text', 'form.change', 'form.sign', 'form.submit', 'form.done', 'form.missing', 'form.choose_one', 'form.choose_many', 'f.optional', 'f.signature', 'state.yes', 'state.no', 'state.saving', 'err.title'];

    /** @param array<string, mixed> $structure @param array<string, mixed> $strings */
    public function __construct(public readonly array $structure, public readonly array $strings)
    {
    }

    /** @param array<string, mixed>|null $translation */
    public static function fromRows(string $structureJson, ?array $translation): self
    {
        return new self(json_decode($structureJson, true), $translation === null ? [] : json_decode($translation['strings_json'], true));
    }

    /** @return list<array<string, mixed>> steps with questions, without the signature */
    public function steps(): array
    {
        $steps = [];
        foreach ($this->structure['steps'] as $step) {
            $questions = array_values(array_filter($step['questions'], static fn (array $question) => $question['type'] !== 'signature'));
            if ($questions !== []) {
                $steps[] = ['key' => $step['key'], 'questions' => $questions];
            }
        }

        return $steps;
    }

    /** @return list<array<string, mixed>> */
    public function questions(): array
    {
        return array_merge([], ...array_column($this->structure['steps'], 'questions'));
    }

    /** @return array<string, mixed>|null the question that asks for a signature */
    public function signature(): ?array
    {
        foreach ($this->questions() as $question) {
            if ($question['type'] === 'signature') {
                return $question;
            }
        }

        return null;
    }

    public function title(): string
    {
        return $this->strings['title'] ?? '';
    }

    public function stepName(string $key): string
    {
        return $this->strings['steps'][$key] ?? '';
    }

    public function text(string $question): string
    {
        return $this->strings['questions'][$question]['text'] ?? '';
    }

    public function help(string $question): string
    {
        return $this->strings['questions'][$question]['help'] ?? '';
    }

    public function option(string $question, string $option): string
    {
        return $this->strings['questions'][$question]['options'][$option] ?? $option;
    }

    /** @param array<string, mixed> $answers */
    public function applies(array $question, array $answers): bool
    {
        $rule = $question['show_if'] ?? null;
        if ($rule === null) {
            return true;
        }
        foreach ($this->questions() as $other) {
            if ($other['key'] === $rule['question'] && !$this->applies($other, $answers)) {
                return false;
            }
        }

        return in_array($rule['value'], (array) ($answers[$rule['question']] ?? []), true);
    }

    /**
     * Reads one step from a posted form.
     *
     * @param array<string, mixed> $before answers from other steps, for conditions
     * @return array<string, mixed> question => answer, null when empty
     */
    public function read(Input $in, array $step, array $before): array
    {
        $answers = [];
        foreach ($step['questions'] as $question) {
            $field = 'q_' . $question['key'];
            if (!$this->applies($question, $answers + $before)) {
                $answers[$question['key']] = null;
                continue;
            }
            $value = match ($question['type']) {
                'short_text' => $in->text($field, 200, false),
                'long_text' => $in->text($field, 2000, false),
                'yes_no' => in_array($in->raw($field), ['yes', 'no'], true) ? $in->raw($field) : '',
                'single' => in_array($in->raw($field), $question['options'], true) ? $in->raw($field) : '',
                'multiple', 'body_areas' => $in->choices($field, $question['options']),
                'date' => $in->date($field, false),
                'number' => $this->number($in, $field, $question),
                default => '',
            };
            if (($value === '' || $value === []) && $question['required']) {
                $in->fail($field, 'form.missing');
            }
            $answers[$question['key']] = $value === '' || $value === [] ? null : $value;
        }

        return $answers;
    }

    /** @return array{value: string, unit: string}|string the entry and its unit, exactly as given */
    private function number(Input $in, string $field, array $question): array|string
    {
        $value = str_replace(',', '.', $in->raw($field));
        if ($value === '') {
            return '';
        }
        if (preg_match('/^-?\d{1,6}(\.\d{1,3})?$/D', $value) !== 1) {
            $in->fail($field, 'err.number');

            return '';
        }
        $unit = $in->raw($field . '_unit');

        return ['value' => $value, 'unit' => in_array($unit, $question['options'], true) ? $unit : $question['options'][0]];
    }

    /** @param array<string, mixed> $answers @return int|null the first step (from 1) with a required answer missing */
    public function firstIncomplete(array $answers): ?int
    {
        foreach ($this->steps() as $index => $step) {
            foreach ($step['questions'] as $question) {
                if ($question['required'] && ($answers[$question['key']] ?? null) === null && $this->applies($question, $answers)) {
                    return $index + 1;
                }
            }
        }

        return null;
    }

    /**
     * Every text that a complete translation needs, by path such as "questions.since.options.week".
     *
     * @return array<string, string> path => text in this language, empty when missing
     */
    public function wording(string $locale): array
    {
        $paths = ['title' => $this->title()];
        foreach ($this->structure['steps'] as $step) {
            $paths['steps.' . $step['key']] = $this->stepName($step['key']);
            foreach ($step['questions'] as $question) {
                $base = 'questions.' . $question['key'];
                $paths[$base . '.text'] = $this->text($question['key']);
                if (isset($this->strings['questions'][$question['key']]['help'])) {
                    $paths[$base . '.help'] = $this->help($question['key']);
                }
                foreach ($question['options'] ?? [] as $option) {
                    $paths[$base . '.options.' . $option] = $this->strings['questions'][$question['key']]['options'][$option] ?? '';
                }
            }
        }
        if (!in_array($locale, ['en-CA', 'fr-CA'], true)) {
            foreach (self::PAGE_KEYS as $key) {
                $paths['page.' . $key] = $this->strings['page'][$key] ?? '';
            }
        }

        return $paths;
    }

    /** Questions in this structure that ask for something we must never collect. */
    public static function isForbidden(string $text): bool
    {
        $plain = strtolower((string) transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC', $text));
        $patterns = [
            'health\s*(insurance\s*)?card', 'health\s*(card\s*)?number', 'ohip', 'social insurance', 'credit\s*card', 'debit\s*card', 'bank\s*(account|card|number)', 'card number',
            'carte\s*(d\'?\s*)?(sante|soleil|assurance[\s-]*maladie|de credit|credit|de debit|bancaire)', 'assurance[\s-]*maladie', 'assurance sociale', 'compte\s*(bancaire|de banque)', 'numero de (carte|compte)',
        ];

        return preg_match('/' . implode('|', $patterns) . '/', str_replace('’', "'", $plain)) === 1 || preg_match('/\b(SIN|S\.I\.N\.|NAS|N\.A\.S\.)(\b|\s|$)/u', $text) === 1;
    }

    /** One readable answer. Options appear in this object's language; free text stays as typed. */
    public function display(array $question, mixed $answer, string $yes, string $no): string
    {
        if ($answer === null) {
            return '–';
        }

        return match ($question['type']) {
            'yes_no' => $answer === 'yes' ? $yes : $no,
            'single' => $this->option($question['key'], $answer),
            'multiple', 'body_areas' => implode(', ', array_map(fn (string $option) => $this->option($question['key'], $option), $answer)),
            'number' => $answer['value'] . ' ' . $this->option($question['key'], $answer['unit']),
            default => (string) $answer,
        };
    }
}
