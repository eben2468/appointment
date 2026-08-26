<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Server-side validation. Client-side hints exist for usability only — this is
 * the authority, and every write path runs through it.
 *
 * Rule syntax: 'field' => 'required|string|max:120'
 * Supported: required, required_if:other,value, string, email, phone, integer,
 *            numeric, min:n, max:n, between:a,b, in:a,b,c, date, time,
 *            date_after_or_equal:today|YYYY-MM-DD, confirmed, url, boolean,
 *            exists:table,column, unique:table,column[,ignoreId], regex:/…/,
 *            array, nullable, password
 */
final class Validator
{
    private array $data;
    private array $rules;
    private array $labels;
    private array $errors = [];

    public function __construct(array $data, array $rules, array $labels = [])
    {
        $this->data   = $data;
        $this->rules  = $rules;
        $this->labels = $labels;
    }

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $validator = new self($data, $rules, $labels);
        $validator->run();

        return $validator;
    }

    public function run(): void
    {
        foreach ($this->rules as $field => $ruleString) {
            $rules    = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value    = $this->value($field);
            $nullable = in_array('nullable', $rules, true);

            // "required" family first.
            foreach ($rules as $rule) {
                [$name, $args] = $this->parse($rule);

                if ($name === 'required' && $this->isEmpty($value)) {
                    $this->add($field, $this->label($field) . ' is required.');
                    continue 2;
                }

                if ($name === 'required_if') {
                    $other = $this->value($args[0] ?? '');
                    if ((string) $other === (string) ($args[1] ?? '') && $this->isEmpty($value)) {
                        $this->add($field, $this->label($field) . ' is required.');
                        continue 2;
                    }
                }

                if ($name === 'required_with') {
                    if (!$this->isEmpty($this->value($args[0] ?? '')) && $this->isEmpty($value)) {
                        $this->add($field, $this->label($field) . ' is required.');
                        continue 2;
                    }
                }
            }

            // Skip remaining checks when the value is absent and allowed to be.
            if ($this->isEmpty($value) && ($nullable || !in_array('required', $rules, true))) {
                continue;
            }

            foreach ($rules as $rule) {
                [$name, $args] = $this->parse($rule);
                $this->apply($field, $name, $args, $value);
            }
        }
    }

    private function apply(string $field, string $rule, array $args, mixed $value): void
    {
        $label = $this->label($field);

        switch ($rule) {
            case 'string':
                if (!is_string($value)) {
                    $this->add($field, $label . ' must be text.');
                }
                break;

            case 'array':
                if (!is_array($value)) {
                    $this->add($field, $label . ' must be a list.');
                }
                break;

            case 'email':
                if (!filter_var((string) $value, FILTER_VALIDATE_EMAIL)) {
                    $this->add($field, 'Enter a valid email address.');
                }
                break;

            case 'phone':
                if (!preg_match('/^[0-9+()\s-]{7,20}$/', (string) $value)) {
                    $this->add($field, 'Enter a valid phone number (digits, spaces, + and - only).');
                }
                break;

            case 'url':
                if (!filter_var((string) $value, FILTER_VALIDATE_URL)) {
                    $this->add($field, $label . ' must be a valid link.');
                }
                break;

            case 'integer':
                if (!is_int($value) && !preg_match('/^-?\d+$/', (string) $value)) {
                    $this->add($field, $label . ' must be a whole number.');
                }
                break;

            case 'numeric':
                if (!is_numeric($value)) {
                    $this->add($field, $label . ' must be a number.');
                }
                break;

            case 'boolean':
                if (!in_array((string) $value, ['0', '1', 'true', 'false', 'on', 'off', ''], true)) {
                    $this->add($field, $label . ' must be yes or no.');
                }
                break;

            case 'min':
                $min = (float) ($args[0] ?? 0);
                if (is_numeric($value) && !is_string($value)) {
                    if ((float) $value < $min) {
                        $this->add($field, $label . ' must be at least ' . $min . '.');
                    }
                } elseif (mb_strlen((string) $value) < $min) {
                    $this->add($field, $label . ' must be at least ' . (int) $min . ' characters.');
                }
                break;

            case 'max':
                $max = (float) ($args[0] ?? 0);
                if (is_numeric($value) && !is_string($value)) {
                    if ((float) $value > $max) {
                        $this->add($field, $label . ' may not be greater than ' . $max . '.');
                    }
                } elseif (mb_strlen((string) $value) > $max) {
                    $this->add($field, $label . ' may not exceed ' . (int) $max . ' characters.');
                }
                break;

            case 'between':
                $value = (float) $value;
                if ($value < (float) ($args[0] ?? 0) || $value > (float) ($args[1] ?? 0)) {
                    $this->add($field, sprintf('%s must be between %s and %s.', $label, $args[0] ?? '', $args[1] ?? ''));
                }
                break;

            case 'in':
                if (!in_array((string) $value, $args, true)) {
                    $this->add($field, 'Choose a valid option for ' . lcfirst($label) . '.');
                }
                break;

            case 'date':
                if (!self::isDate((string) $value)) {
                    $this->add($field, $label . ' must be a valid date (YYYY-MM-DD).');
                }
                break;

            case 'time':
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', (string) $value)) {
                    $this->add($field, $label . ' must be a valid time.');
                }
                break;

            case 'date_after_or_equal':
                $boundary = ($args[0] ?? 'today') === 'today'
                    ? Dates::today()
                    : (string) $args[0];
                if (self::isDate((string) $value) && $value < $boundary) {
                    $this->add($field, $label . ' cannot be in the past.');
                }
                break;

            case 'date_before_or_equal':
                $boundary = ($args[0] ?? 'today') === 'today' ? Dates::today() : (string) $args[0];
                if (self::isDate((string) $value) && $value > $boundary) {
                    $this->add($field, $label . ' cannot be later than ' . Dates::humanDate($boundary) . '.');
                }
                break;

            case 'confirmed':
                if ((string) $value !== (string) $this->value($field . '_confirmation')) {
                    $this->add($field . '_confirmation', 'The two entries do not match.');
                }
                break;

            case 'password':
                $errors = self::passwordProblems((string) $value);
                foreach ($errors as $problem) {
                    $this->add($field, $problem);
                }
                break;

            case 'regex':
                $pattern = $args[0] ?? '';
                if ($pattern !== '' && !preg_match($pattern, (string) $value)) {
                    $this->add($field, $label . ' has an invalid format.');
                }
                break;

            case 'exists':
                $table  = $args[0] ?? '';
                $column = $args[1] ?? 'id';
                if ($table !== '') {
                    $found = Database::value(
                        sprintf('SELECT COUNT(*) FROM `%s` WHERE `%s` = ?', $table, $column),
                        [$value]
                    );
                    if ((int) $found === 0) {
                        $this->add($field, 'The selected ' . lcfirst($label) . ' is no longer available.');
                    }
                }
                break;

            case 'unique':
                $table  = $args[0] ?? '';
                $column = $args[1] ?? $field;
                $ignore = $args[2] ?? null;
                if ($table !== '') {
                    $sql      = sprintf('SELECT COUNT(*) FROM `%s` WHERE `%s` = ?', $table, $column);
                    $bindings = [$value];
                    if ($ignore !== null && $ignore !== '') {
                        $sql       .= ' AND id <> ?';
                        $bindings[] = (int) $ignore;
                    }
                    if ((int) Database::value($sql, $bindings) > 0) {
                        $this->add($field, 'That ' . lcfirst($label) . ' is already in use.');
                    }
                }
                break;
        }
    }

    /** @return string[] */
    public static function passwordProblems(string $password): array
    {
        $problems = [];

        if (mb_strlen($password) < 10) {
            $problems[] = 'Password must be at least 10 characters long.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            $problems[] = 'Password must contain at least one capital letter.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            $problems[] = 'Password must contain at least one lowercase letter.';
        }
        if (!preg_match('/\d/', $password)) {
            $problems[] = 'Password must contain at least one number.';
        }
        if (preg_match('/^(password|welcome|letmein|vvu|123456)/i', $password)) {
            $problems[] = 'Please choose a less predictable password.';
        }

        return $problems;
    }

    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    private function parse(string $rule): array
    {
        if (!str_contains($rule, ':')) {
            return [$rule, []];
        }

        [$name, $argString] = explode(':', $rule, 2);

        // regex patterns may legitimately contain commas — keep them whole.
        $args = $name === 'regex' ? [$argString] : explode(',', $argString);

        return [$name, $args];
    }

    private function value(string $field): mixed
    {
        $value = $this->data[$field] ?? null;

        return is_string($value) ? trim($value) : $value;
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || (is_array($value) && $value === []);
    }

    private function label(string $field): string
    {
        return $this->labels[$field] ?? ucfirst(str_replace(['_id', '_'], ['', ' '], $field));
    }

    private function add(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    /** Flat list of every message, for API responses and toasts. */
    public function firstError(): ?string
    {
        foreach ($this->errors as $messages) {
            return $messages[0] ?? null;
        }

        return null;
    }

    public function flatErrors(): array
    {
        $flat = [];
        foreach ($this->errors as $field => $messages) {
            $flat[$field] = $messages[0];
        }

        return $flat;
    }
}
