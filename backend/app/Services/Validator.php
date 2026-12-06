<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * Lightweight validation service.
 *
 * Rules are pipe-separated strings, e.g. 'required|string|min:8|max:72|confirmed'.
 * Returns an associative array of field => list of messages (empty when valid).
 */
final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string|string[]> $rules
     * @return array<string, string[]>
     */
    public static function validate(array $data, array $rules): array
    {
        $errors = [];
        foreach ($rules as $field => $ruleString) {
            $ruleList = is_array($ruleString) ? $ruleString : explode('|', $ruleString);
            $value = $data[$field] ?? null;
            foreach ($ruleList as $rule) {
                $name = $rule;
                $parameter = null;
                if (str_contains($rule, ':')) {
                    [$name, $parameter] = explode(':', $rule, 2);
                }
                $message = self::checkRule($name, $parameter, $value, $data, $field);
                if ($message !== null) {
                    $errors[$field][] = $message;
                }
            }
        }
        return $errors;
    }

    private static function checkRule(
        string $rule,
        ?string $parameter,
        mixed $value,
        array $data,
        string $field
    ): ?string {
        // Optional fields that are absent/empty skip all non-required rules.
        if ($rule !== 'required' && ($value === null || $value === '')) {
            return null;
        }
        return match ($rule) {
            'required' => ($value === null || $value === '') ? 'The ' . $field . ' field is required.' : null,
            'email' => ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL))
                ? 'The ' . $field . ' must be a valid email address.'
                : null,
            'string' => is_string($value) ? null : 'The ' . $field . ' must be a string.',
            'integer' => is_numeric($value) ? null : 'The ' . $field . ' must be an integer.',
            'date' => (self::isValidDate((string) $value) ? null : 'The ' . $field . ' must be a valid date (YYYY-MM-DD).'),
            'confirmed' => (($data[$field . '_confirmation'] ?? null) === $value)
                ? null
                : 'The ' . $field . ' confirmation does not match.',
            default => self::checkParameterizedRule($rule, $parameter, $value, $field),
        };
    }

    private static function isValidDate(string $value): bool
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    private static function checkParameterizedRule(
        string $rule,
        ?string $parameter,
        mixed $value,
        string $field
    ): ?string {
        $length = is_string($value) ? mb_strlen($value) : null;
        return match ($rule) {
            'min' => ($length !== null && $length < (int) $parameter)
                ? 'The ' . $field . ' must be at least ' . $parameter . ' characters.'
                : null,
            'max' => ($length !== null && $length > (int) $parameter)
                ? 'The ' . $field . ' may not be greater than ' . $parameter . ' characters.'
                : null,
            'in' => (in_array((string) $value, explode(',', (string) $parameter), true))
                ? null
                : 'The ' . $field . ' must be one of: ' . $parameter . '.',
            default => null,
        };
    }
}
