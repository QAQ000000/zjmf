<?php

namespace App\Services\Security;

use InvalidArgumentException;

final class AlternativeLoginPolicy
{
    public const FIELDS = [
        'client_email_code_login' => '客户邮箱验证码登录',
        'client_passkey_login' => '客户 Passkey 登录',
        'admin_email_code_login' => '管理员邮箱验证码登录',
        'admin_passkey_login' => '管理员 Passkey 登录',
    ];

    public function values(): array
    {
        $stored = configuration(array_keys(self::FIELDS));

        return array_map(static fn ($value) => (int) ($value === '1' || $value === 1),
            array_replace(array_fill_keys(array_keys(self::FIELDS), 0), $stored));
    }

    public function enabled(string $scope, string $method): bool
    {
        $this->scope($scope);

        return ($this->values()[$scope.'_'.$method.'_login'] ?? 0) === 1;
    }

    public function scope(string $scope): string
    {
        if (! in_array($scope, ['client', 'admin'], true)) {
            throw new InvalidArgumentException('登录类型错误');
        }

        return $scope;
    }
}
