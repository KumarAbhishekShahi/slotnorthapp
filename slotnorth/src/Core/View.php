<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use LogicException;
use SlotNorth\Security\Policy;
use Stringable;

/**
 * Renders PHP templates. Every text value given to a template arrives as Safe, so
 * <?= $name ?> is always escaped. Only Markup is printed as is.
 */
final class View
{
    /** The id a page gives its main form, so the language switch can keep what was typed. */
    private ?string $mainForm = null;

    private const PORTRAITS = [
        'Dana Fictif' => 'dana-fictif', 'Sam Modelo' => 'sam-modelo', 'Marcus Pretend' => 'marcus-pretend', 'Avery Testwood' => 'avery', 'Béatrice Lafiction' => 'beatrice', 'Harjit Namoona' => 'harjit', 'Lin Shifan' => 'lin', 'Mateo Ejemplo' => 'mateo',
        'Priya Udaharan' => 'priya', 'Owen Placeholder' => 'owen', 'Sofia Campione' => 'sofia', 'Noah Samplewell' => 'noah', 'Émile Exemple' => 'emile', 'Grace Mockford' => 'grace', 'Tariq Misaal' => 'tariq',
    ];

    private Page $page;

    /** @param list<string> $directories searched in order */
    public function __construct(
        private readonly array $directories,
        private readonly Lang $lang,
        private readonly Router $router,
        private readonly string $url,
        private readonly bool $isDemo,
        private readonly string $version,
        private readonly Format $format,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function render(Page $page, string $template, array $data = [], string $layout = 'layouts/public'): string
    {
        $this->page = $page;
        $this->mainForm = null;
        $content = $this->include($template, $data);

        return $this->include($layout, $data + ['content' => new Markup($content)]);
    }

    /** One partial on its own, for pages that load a part again. */
    public function fragment(Page $page, string $partial, array $data): string
    {
        $this->page = $page;

        return $this->include('partials/' . $partial, $data);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $template, array $data = []): Markup
    {
        return new Markup($this->include('partials/' . $template, $data));
    }

    /** @param array<string, string|int|Safe> $params */
    public function t(string $key, array $params = []): Safe
    {
        $plain = array_map(static fn ($value) => $value instanceof Safe ? $value->unescaped() : $value, $params);

        if (isset($this->page->wording[$key])) {
            return new Safe(strtr($this->page->wording[$key], array_combine(array_map(static fn (string $name) => '{' . $name . '}', array_keys($plain)), array_map('strval', $plain))));
        }

        return new Safe($this->lang->get($this->page->locale, $key, $plain));
    }

    /** Address of a public page in the current language. */
    public function path(string $path): Safe
    {
        return new Safe(LocalePath::build($path, $this->page->locale));
    }

    public function absolute(string $path, string $locale): Safe
    {
        return new Safe($this->url . LocalePath::build($path, $locale));
    }

    public function asset(string $file): Safe
    {
        return new Safe('/assets/' . $file . '?v=' . $this->version);
    }

    public function has(string $path): bool
    {
        return $this->router->has($path);
    }

    public function icon(string $name): Markup
    {
        return new Markup(
            '<svg class="icon" aria-hidden="true" focusable="false"><use href="' . $this->asset('icons.svg') . '#' . new Safe($name) . '"></use></svg>',
        );
    }

    /** A decorative picture. Meaning is always in the text beside it. */
    public function pic(string $name, int $size = 48): Markup
    {
        return new Markup('<img class="pic" src="' . $this->asset('img/3d/' . $name . '.webp') . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">');
    }

    /** A drawn portrait for the fictional people of the demo, coloured initials for anyone else. */
    public function portrait(Safe|string|null $first, Safe|string|null $last = '', int $size = 48): Markup
    {
        $name = trim(self::plain($first ?? '') . ' ' . self::plain($last ?? ''));
        $file = self::PORTRAITS[$name] ?? null;
        if ($file !== null && $this->isDemo) {
            return new Markup('<img class="face" src="' . $this->asset('img/people/' . $file . '.svg') . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy">');
        }
        $parts = preg_split('/[\s-]+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
        $letters = mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '');

        return new Markup('<span class="face face--' . (crc32($name) % 5) . ($size > 60 ? ' face--big' : '') . '" aria-hidden="true">' . new Safe(mb_strtoupper($letters)) . '</span>');
    }

    /** Opens the page's main form: <form <?= $this->mainForm('book') ?>> */
    public function mainForm(string $id): Markup
    {
        $this->mainForm = $id;

        return new Markup('id="' . new Safe($id) . '" method="post"');
    }

    public function mainFormId(): ?Safe
    {
        return $this->mainForm === null ? null : new Safe($this->mainForm);
    }

    /** Hidden fields that every form needs. */
    public function formFields(): Markup
    {
        return new Markup(
            '<input type="hidden" name="_csrf" value="' . new Safe($this->page->csrfToken) . '">'
            . '<input type="hidden" name="return" value="' . new Safe($this->page->target) . '">',
        );
    }

    /** What the visitor typed before the page was shown again. */
    public function old(string $name): Safe
    {
        $value = $this->page->old[$name] ?? '';

        return new Safe(is_string($value) ? $value : '');
    }

    public function oldHas(string $name, string $option): bool
    {
        $value = $this->page->old[$name] ?? null;

        return is_array($value) ? in_array($option, $value, true) : $value === $option;
    }

    /** A stored UTC time, in the clinic's zone. */
    public function when(Safe|string|null $utc, string $style = 'date_time'): Safe
    {
        return new Safe($utc === null ? '–' : $this->format->when(self::plain($utc), $style, $this->page->locale, $this->page->timezone));
    }

    /** A calendar date such as a date of birth. */
    public function day(Safe|string $date, string $style = 'plain_date'): Safe
    {
        return new Safe($this->format->date(self::plain($date), $this->page->locale, $style));
    }

    public function money(?int $cents): Safe
    {
        return new Safe($cents === null ? '–' : $this->format->money($cents, $this->page->locale));
    }

    public function percent(?float $ratio): Safe
    {
        return new Safe($this->format->percent($ratio, $this->page->locale));
    }

    public function phone(Safe|string|null $stored): Safe
    {
        return new Safe(Format::phone($stored === null ? null : self::plain($stored)));
    }

    /** The text of a column that exists in both languages, such as name_en and name_fr. */
    public function both(array $row, string $column): Safe
    {
        $french = $row[$column . '_fr'] ?? null;
        $use = $this->page->locale === Lang::FR && $french !== null && self::plain($french) !== '' ? $french : ($row[$column . '_en'] ?? '');

        return new Safe(self::plain($use));
    }

    public function can(string $action): bool
    {
        $actor = $this->page->actor;

        return $actor !== null && Policy::allows($actor->role, $action, (bool) $actor->clinic['reception_can_view_forms']);
    }

    /** The message beside a field that needs attention. */
    public function error(string $name): Markup
    {
        if (!isset($this->page->errors[$name])) {
            return new Markup('');
        }

        return new Markup('<p class="field__error" id="' . new Safe($name) . '-error">' . $this->icon('error') . '<span>' . $this->errorText($name) . '</span></p>');
    }

    /** The list at the top of a form. Each item leads to its field. */
    public function errorSummary(): Markup
    {
        if ($this->page->errors === []) {
            return new Markup('');
        }
        $items = '';
        foreach (array_keys($this->page->errors) as $name) {
            $items .= '<li><a href="#' . new Safe((string) $name) . '">' . $this->errorText((string) $name) . '</a></li>';
        }

        return new Markup('<div class="alert alert--error" role="alert" tabindex="-1" data-focus>' . $this->icon('error') . '<div><strong>' . $this->t('err.title') . '</strong><ul>' . $items . '</ul></div></div>');
    }

    private function errorText(string $name): Safe
    {
        [$key, $params] = $this->page->errors[$name];
        foreach ($params as $param => $value) {
            if (is_string($value) && str_starts_with($value, '@')) {
                $label = $this->t('f.' . substr($value, 1))->unescaped();
                $params[$param] = mb_strtolower(mb_substr($label, 0, 1)) . mb_substr($label, 1);
            }
        }

        return $this->t($key, $params);
    }

    /**
     * One labelled field: label, help, control, error. The label is the language key f.{name} unless given.
     *
     * Options: type, label, help, value, required, options (value => text), max, min, step, rows, autocomplete, inputmode, attrs.
     *
     * @param array<string, mixed> $o
     */
    public function field(string $name, array $o = []): Markup
    {
        $type = $o['type'] ?? 'text';
        $required = $o['required'] ?? true;
        $label = $o['label'] ?? $this->t('f.' . $name);
        $id = new Safe($o['id'] ?? $name);
        $posted = $this->page->old !== [];
        $value = $posted && $type !== 'password' ? $this->old($name) : ($o['value'] ?? '');
        $value = $value instanceof Safe ? $value : new Safe((string) $value);
        $described = [];
        $help = '';
        if (isset($o['help'])) {
            $described[] = $id . '-help';
            $help = '<p class="field__help" id="' . $id . '-help">' . ($o['help'] instanceof Stringable ? $o['help'] : $this->t($o['help'])) . '</p>';
        }
        if (isset($this->page->errors[$name])) {
            $described[] = $id . '-error';
        }
        $attrs = ' id="' . $id . '" name="' . new Safe($name) . '"'
            . ($described === [] ? '' : ' aria-describedby="' . implode(' ', $described) . '"')
            . (isset($this->page->errors[$name]) ? ' aria-invalid="true"' : '')
            . ($required ? ' required' : '');
        foreach (['max', 'min', 'step', 'autocomplete', 'inputmode', 'maxlength', 'placeholder', 'list'] as $attribute) {
            if (isset($o[$attribute])) {
                $attrs .= ' ' . $attribute . '="' . new Safe((string) $o[$attribute]) . '"';
            }
        }
        if ($type === 'checkbox') {
            $checked = $posted ? $this->oldHas($name, '1') : (bool) ($o['value'] ?? false);

            return new Markup('<div class="field field--check"><input type="checkbox" value="1"' . $attrs . ($checked ? ' checked' : '') . '><label for="' . $id . '">' . $label . '</label>' . $help . $this->error($name) . '</div>');
        }
        $optional = $required || $type === 'search' ? '' : ' <span class="optional">' . $this->t('f.optional') . '</span>';
        $head = '<div class="field"><label for="' . $id . '">' . $label . $optional . '</label>' . $help;
        if ($type === 'select') {
            $control = '<select' . $attrs . '>';
            foreach ($o['options'] as $option => $text) {
                $control .= '<option value="' . new Safe((string) $option) . '"' . ($value->is((string) $option) ? ' selected' : '') . '>' . ($text instanceof Stringable ? $text : new Safe((string) $text)) . '</option>';
            }
            $control .= '</select>';
        } elseif ($type === 'textarea') {
            $control = '<textarea rows="' . (int) ($o['rows'] ?? 4) . '"' . $attrs . '>' . $value . '</textarea>';
        } else {
            $control = '<input type="' . new Safe($type) . '"' . $attrs . ($type === 'password' || $type === 'file' ? '' : ' value="' . $value . '"') . '>';
        }

        return new Markup($head . $control . $this->error($name) . '</div>');
    }

    /** Three number boxes. Easier than a calendar for a birthday long ago. */
    public function birthDate(string $name, string $help = 'book.dobhelp', Safe|string $value = ''): Markup
    {
        $parts = array_pad(explode('-', self::plain($value)), 3, '');
        $boxes = '';
        foreach (['y' => [4, 'f.year', 'bday-year'], 'm' => [2, 'f.month', 'bday-month'], 'd' => [2, 'f.day', 'bday-day']] as $part => [$length, $label, $auto]) {
            $id = $part === 'y' ? $name : $name . '_' . $part;
            $current = $this->page->old !== [] ? $this->old($name . '_' . $part) : new Safe(ltrim($parts[['y' => 0, 'm' => 1, 'd' => 2][$part]], '0'));
            $boxes .= '<div><label for="' . new Safe($id) . '">' . $this->t($label) . '</label><input class="w' . $length . '" id="' . new Safe($id) . '" name="' . new Safe($name . '_' . $part) . '" inputmode="numeric" maxlength="' . $length . '" autocomplete="' . $auto . '" required value="' . $current . '"'
                . (isset($this->page->errors[$name]) ? ' aria-invalid="true" aria-describedby="' . new Safe($name) . '-error"' : '') . '></div>';
        }

        return new Markup('<fieldset class="field"><legend>' . $this->t('book.dob') . '</legend>' . ($help === '' ? '' : '<p class="field__help">' . $this->t($help) . '</p>') . '<div class="parts">' . $boxes . '</div>' . $this->error($name) . '</fieldset>');
    }

    /**
     * A small form with one button.
     *
     * @param array<string, string|int|Safe> $values hidden fields
     */
    public function postButton(string $action, string $label, array $values = [], string $style = 'outline'): Markup
    {
        $hidden = '';
        foreach ($values as $name => $value) {
            $hidden .= '<input type="hidden" name="' . new Safe($name) . '" value="' . ($value instanceof Safe ? $value : new Safe((string) $value)) . '">';
        }

        return new Markup('<form method="post" action="' . new Safe($action) . '" class="inline">' . $this->formFields() . $hidden . '<button class="button' . ($style === '' ? '' : ' button--' . new Safe($style)) . '" type="submit">' . $this->t($label) . '</button></form>');
    }

    public function submit(string $label = 'state.save'): Markup
    {
        return new Markup('<p class="actions"><button class="button" type="submit" data-busy="' . $this->t('state.saving') . '">' . $this->t($label) . '</button></p>');
    }

    private static function plain(Safe|string $value): string
    {
        return $value instanceof Safe ? $value->unescaped() : $value;
    }

    public function page(): Page
    {
        return $this->page;
    }

    public function isDemo(): bool
    {
        return $this->isDemo;
    }

    public function locale(): Safe
    {
        return new Safe($this->page->locale);
    }

    /** @param array<string, mixed> $data */
    private function include(string $template, array $data): string
    {
        if (preg_match('~^[a-z0-9_/]+$~', $template) !== 1) {
            throw new LogicException('Unsafe template name.');
        }
        foreach ($this->directories as $directory) {
            $file = $directory . '/' . $template . '.php';
            if (is_file($file)) {
                return $this->capture($file, $this->protect($data));
            }
        }
        throw new LogicException('Template not found: ' . $template);
    }

    private function capture(string $__file, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function protect(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => new Safe($value),
            is_array($value) => array_map($this->protect(...), $value),
            $value === null, is_int($value), is_float($value), is_bool($value),
            $value instanceof Safe, $value instanceof Markup => $value,
            default => throw new LogicException('Templates accept text, numbers and lists only.'),
        };
    }
}
