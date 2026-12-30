<?php
declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /** @return array<string,string> field => message */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleString) {
            $fieldRules = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $data[$field] ?? null;
            $isNullable = in_array('nullable', $fieldRules, true);
            $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);
            if ($isEmpty) {
                if (in_array('required', $fieldRules, true)) {
                    $errors[$field] = __('validation.required', ['field' => self::label($field)]);
                }
                continue;
            }
            // Every rule here is scalar; an array/object value (e.g.
            // email[]=x) otherwise reaches (string) casts and emits
            // "Array to string conversion" warnings instead of an error.
            if (!is_scalar($value)) {
                $errors[$field] = __('validation.format', ['field' => self::label($field)]);
                continue;
            }
            foreach ($fieldRules as $rule) {
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $message = self::check($name, $value, $param, $data, $field);
                if ($message !== null) {
                    $errors[$field] = $message;
                    break;
                }
            }
        }
        return $errors;
    }

    private static function check(string $rule, mixed $value, ?string $param, array $data, string $field): ?string
    {
        $label = self::label($field);
        switch ($rule) {
            case 'required':
            case 'nullable':
                return null;
            case 'email':
                return filter_var((string) $value, FILTER_VALIDATE_EMAIL) ? null : __('validation.email', ['field' => $label]);
            case 'min':
                return mb_strlen(trim((string) $value)) >= (int) $param ? null : __('validation.min', ['field' => $label, 'min' => (string) $param]);
            case 'max':
                return mb_strlen(trim((string) $value)) <= (int) $param ? null : __('validation.max', ['field' => $label, 'max' => (string) $param]);
            case 'numeric':
                return is_numeric($value) ? null : __('validation.numeric', ['field' => $label]);
            case 'integer':
                return filter_var($value, FILTER_VALIDATE_INT) !== false ? null : __('validation.integer', ['field' => $label]);
            case 'url':
                // FILTER_VALIDATE_URL alone accepts javascript://… and
                // other non-web schemes that later render as hrefs.
                $url = trim((string) $value);
                $ok = preg_match('#^https?://#i', $url) === 1
                    && filter_var($url, FILTER_VALIDATE_URL) !== false;
                return $ok ? null : __('validation.url', ['field' => $label]);
            case 'in':
                $allowed = explode(',', (string) $param);
                return in_array((string) $value, $allowed, true) ? null : __('validation.in', ['field' => $label]);
            case 'date':
                return strtotime((string) $value) !== false ? null : __('validation.date', ['field' => $label]);
            case 'confirmed':
                return ((string) $value) === ((string) ($data[$field . '_confirmation'] ?? '')) ? null : __('validation.confirmed', ['field' => $label]);
            case 'boolean':
                return in_array((string) $value, ['0', '1', 'true', 'false', 'on', 'off'], true) ? null : __('validation.boolean', ['field' => $label]);
            case 'password':
                return self::password($value, $label);
            case 'alpha_dash':
                return preg_match('/^[A-Za-z0-9_\-\.]+$/', (string) $value) ? null : __('validation.alpha_dash', ['field' => $label]);
            case 'regex':
                return @preg_match('/' . str_replace('/', '\/', (string) $param) . '/', (string) $value) === 1 ? null : __('validation.format', ['field' => $label]);
            default:
                return null;
        }
    }

    public static function password(mixed $value, string $label = 'Password'): ?string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $ok = mb_strlen($value) >= 10
            && preg_match('/[A-Za-z]/', $value)
            && preg_match('/[0-9]/', $value);
        return $ok ? null : __('validation.password', ['field' => $label]);
    }

    private static function label(string $field): string
    {
        $key = 'field.' . $field;
        $translated = __($key);
        return $translated === $key ? ucfirst(str_replace('_', ' ', $field)) : $translated;
    }

    public static function sanitizeString(mixed $value, int $max = 5000): string
    {
        $value = is_string($value) ? $value : '';
        $value = str_replace(["\0", "\r"], '', $value);
        return mb_substr(trim($value), 0, $max);
    }

    public static function sanitizeMultiline(mixed $value, int $max = 20000): string
    {
        $value = is_string($value) ? $value : '';
        $value = str_replace("\0", '', $value);
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        return mb_substr(trim($value), 0, $max);
    }
}
