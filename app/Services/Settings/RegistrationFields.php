<?php

namespace App\Services\Settings;

use InvalidArgumentException;

final class RegistrationFields
{
    public static function requiredError(array $values): ?string
    {
        $raw = configuration('login_register_custom_require');
        $fields = is_string($raw) ? json_decode($raw, true) : null;
        $labels = config('login_register_custom_require');
        foreach (is_array($fields) ? $fields : [] as $field) {
            $name = $field['name'] ?? null;
            // Older forms omitted the checkbox entirely for optional fields.
            if (is_string($name) && isset($labels[$name]) && ! empty($field['require']) && empty($values[$name])) {
                return $labels[$name].'必填';
            }
        }

        return null;
    }

    public static function forSave(mixed $fields): array
    {
        if (! is_array($fields)) {
            throw new InvalidArgumentException('注册资料配置格式错误');
        }
        $labels = config('login_register_custom_require');
        $result = [];
        foreach ($fields as $field) {
            $name = $field['name'] ?? null;
            $required = $field['require'] ?? '0';
            if (! is_string($name) || ! isset($labels[$name]) || ! in_array($required, [0, 1, '0', '1', false, true], true)) {
                throw new InvalidArgumentException('注册资料配置格式错误');
            }
            $result[] = ['name' => $name, 'require' => $required ? '1' : '0'];
        }

        return $result;
    }
}
