<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use DateTimeImmutable;

/** Reads posted fields and collects one message for each field that is wrong. */
final class Input
{
    /** @var array<string, array{0: string, 1: array<string, string|int>}> field => language key and values */
    public array $errors = [];

    public function __construct(private readonly Request $request)
    {
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** @param array<string, string|int> $params */
    public function fail(string $field, string $key, array $params = []): void
    {
        $this->errors[$field] ??= [$key, $params];
    }

    public function text(string $field, int $max, bool $required = true, int $min = 1): string
    {
        $value = $this->raw($field);
        if ($value === '') {
            if ($required) {
                $this->fail($field, 'err.required', ['field' => '@' . $field]);
            }

            return '';
        }
        if (mb_strlen($value) > $max) {
            $this->fail($field, 'err.long', ['max' => $max]);
        } elseif (mb_strlen($value) < $min) {
            $this->fail($field, 'err.short', ['min' => $min]);
        }

        return $value;
    }

    /** Any script, spaces, hyphens and apostrophes. */
    public function name(string $field, bool $required = true, int $max = 80): string
    {
        $value = $this->text($field, $max, $required);
        if ($value !== '' && preg_match('/^[\p{L}\p{M}][\p{L}\p{M} \'’.\-]*$/u', $value) !== 1) {
            $this->fail($field, 'err.name');
        }

        return $value;
    }

    public function email(string $field, bool $required = true): string
    {
        $value = mb_strtolower($this->raw($field));
        if ($value === '' && !$required) {
            return '';
        }
        if (strlen($value) > 190 || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            $this->fail($field, 'err.email');
        }

        return $value;
    }

    /** Returns +1XXXXXXXXXX. */
    public function phone(string $field, bool $required = true): string
    {
        $value = $this->raw($field);
        if ($value === '' && !$required) {
            return '';
        }
        $digits = (string) preg_replace('/\D/', '', $value);
        if (strlen($digits) === 11 && $digits[0] === '1') {
            $digits = substr($digits, 1);
        }
        if (preg_match('/^[2-9]\d{9}$/', $digits) !== 1 || preg_match('/[^\d\s().+\-]/', $value) === 1) {
            $this->fail($field, 'err.phone');

            return '';
        }

        return '+1' . $digits;
    }

    /** Returns A1A 1A1. */
    public function postal(string $field, string $pattern, bool $required = true): string
    {
        $value = strtoupper((string) preg_replace('/[\s\-]/', '', $this->raw($field)));
        if ($value === '' && !$required) {
            return '';
        }
        $value = substr($value, 0, 3) . ' ' . substr($value, 3);
        if (preg_match($pattern, $value) !== 1) {
            $this->fail($field, 'err.postal');
        }

        return $value;
    }

    public function int(string $field, int $min, int $max, int $step = 1): int
    {
        $value = $this->raw($field);
        if (preg_match('/^\d{1,9}$/D', $value) !== 1 || (int) $value < $min || (int) $value > $max || (int) $value % $step !== 0) {
            $this->fail($field, 'err.range', ['min' => $min, 'max' => $max]);

            return $min;
        }

        return (int) $value;
    }

    /** Dollars to cents. Empty means "not shown". */
    public function cents(string $field, int $max): ?int
    {
        $value = str_replace([',', '$', ' ', "\u{a0}"], ['.', '', '', ''], $this->raw($field));
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/D', $value, $found) !== 1) {
            $this->fail($field, 'err.money');

            return null;
        }
        $cents = (int) $found[1] * 100 + (int) str_pad($found[2] ?? '0', 2, '0');
        if ($cents > $max) {
            $this->fail($field, 'err.money');
        }

        return $cents;
    }

    /** A real calendar date, as YYYY-MM-DD. */
    public function date(string $field, bool $required = true): string
    {
        $value = $this->raw($field);
        if ($value === '' && !$required) {
            return '';
        }
        if (!self::isDate($value)) {
            $this->fail($field, $value === '' ? 'err.required' : 'err.date', ['field' => '@' . $field]);

            return '';
        }

        return $value;
    }

    /** Year, month and day fields named {field}_y, {field}_m and {field}_d. */
    public function birthDate(string $field, string $today): string
    {
        [$y, $m, $d] = [$this->raw($field . '_y'), $this->raw($field . '_m'), $this->raw($field . '_d')];
        $value = ctype_digit($y . $m . $d) && strlen($y) === 4 && strlen($m) <= 2 && strlen($d) <= 2 && $m !== '' && $d !== ''
            ? sprintf('%04d-%02d-%02d', $y, $m, $d)
            : '';
        if ($value === '' || !self::isDate($value) || $value > $today || (int) $y < (int) substr($today, 0, 4) - 120) {
            $this->fail($field, 'err.birth');

            return '';
        }

        return $value;
    }

    public function time(string $field): string
    {
        $value = $this->raw($field);
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $value) !== 1) {
            $this->fail($field, 'err.time');

            return '';
        }

        return $value;
    }

    /** @param list<string> $options */
    public function choice(string $field, array $options): string
    {
        $value = $this->raw($field);
        if (!in_array($value, $options, true)) {
            $this->fail($field, 'err.choose', ['field' => '@' . $field]);

            return $options[0] ?? '';
        }

        return $value;
    }

    /**
     * @param list<string> $options
     * @return list<string>
     */
    public function choices(string $field, array $options, bool $required = false): array
    {
        $value = $this->request->post[$field] ?? [];
        $value = is_array($value) ? array_values(array_intersect($options, array_filter($value, 'is_string'))) : [];
        if ($required && $value === []) {
            $this->fail($field, 'err.choose', ['field' => '@' . $field]);
        }

        return $value;
    }

    public function checked(string $field): bool
    {
        return $this->raw($field) === '1';
    }

    public function raw(string $field): string
    {
        $value = str_replace("\r\n", "\n", $this->request->input($field));

        return trim((string) preg_replace('/[\x00-\x08\x0b-\x1f\x7f]/', '', $value));
    }

    /** Passwords keep their spaces. */
    public function secret(string $field): string
    {
        return $this->request->input($field);
    }

    public static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value && (int) $date->format('Y') >= 1850 && (int) $date->format('Y') < 2200;
    }
}
