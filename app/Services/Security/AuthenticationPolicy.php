<?php

namespace App\Services\Security;

use InvalidArgumentException;

final class AuthenticationPolicy
{
    // default, minimum, maximum; durations are seconds.
    public const FIELDS = [
        'admin_login_pair_limit' => [5, 1, 50],
        'admin_login_ip_limit' => [30, 5, 500],
        'admin_login_window' => [300, 30, 3600],
        'admin_login_cooldown' => [300, 30, 1800],
        'client_login_pair_limit' => [5, 1, 50],
        'client_login_ip_limit' => [30, 5, 500],
        'client_login_window' => [300, 30, 3600],
        'client_login_cooldown' => [300, 30, 1800],
        'resource_api_login_pair_limit' => [5, 1, 50],
        'resource_api_login_ip_limit' => [30, 5, 500],
        'resource_api_login_window' => [300, 30, 3600],
        'resource_api_login_cooldown' => [300, 30, 1800],
        'password_reset_code_ttl' => [600, 60, 1800],
        'password_reset_max_attempts' => [5, 1, 10],
    ];

    public function values(): array
    {
        $stored = configuration(array_keys(self::FIELDS));
        $values = [];
        foreach (self::FIELDS as $key => [$default, $minimum, $maximum]) {
            $value = filter_var($stored[$key] ?? null, FILTER_VALIDATE_INT);
            $values[$key] = $value !== false && $value >= $minimum && $value <= $maximum ? $value : $default;
        }
        return $values;
    }

    public function value(string $key): int
    {
        if (!isset(self::FIELDS[$key])) {
            throw new InvalidArgumentException('Unknown authentication policy setting.');
        }
        return $this->values()[$key];
    }

    public function rules(): array
    {
        $rules = [];
        foreach (self::FIELDS as $key => [, $minimum, $maximum]) {
            $rules[$key] = ['sometimes', 'required', 'integer', "between:$minimum,$maximum"];
        }
        return $rules;
    }
}
