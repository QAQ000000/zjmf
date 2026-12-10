<?php

namespace App\Services\Security;

use InvalidArgumentException;
use think\facade\Validate;

final class RegistrationEmailAllowlist
{
    public const ENABLED = 'register_email_allowlist_enabled';
    public const DOMAINS = 'register_email_allowlist';

    private const DEFAULT_DOMAINS = [
        'qq.com', 'foxmail.com', '163.com', '126.com', 'yeah.net', 'sina.com', 'sina.cn',
        'sohu.com', '139.com', '189.cn', 'aliyun.com', 'gmail.com', 'googlemail.com',
        'outlook.com', 'hotmail.com', 'live.com', 'yahoo.com', 'yahoo.co.jp', 'icloud.com',
        'me.com', 'mac.com', 'aol.com', 'proton.me', 'protonmail.com', 'pm.me', 'zoho.com',
    ];

    public function values(): array
    {
        $stored = configuration([self::ENABLED, self::DOMAINS]);

        return [
            self::ENABLED => (int) in_array($stored[self::ENABLED] ?? null, [1, '1'], true),
            self::DOMAINS => $stored[self::DOMAINS] ?? implode("\n", self::DEFAULT_DOMAINS),
        ];
    }

    public function updates(array $input): array
    {
        $updates = array_intersect_key($input, array_flip([self::ENABLED, self::DOMAINS]));
        if ($updates === []) {
            return [];
        }

        if (array_key_exists(self::ENABLED, $updates)) {
            if (!in_array($updates[self::ENABLED], [0, 1, '0', '1'], true)) {
                throw new InvalidArgumentException('注册邮箱白名单开关无效');
            }
            $updates[self::ENABLED] = (int) $updates[self::ENABLED];
        }

        $effective = $updates + $this->values();
        $domains = $this->normalize($effective[self::DOMAINS]);
        if ($effective[self::ENABLED] && $domains === '') {
            throw new InvalidArgumentException('启用白名单时至少填写一个邮箱域名');
        }
        return [self::ENABLED => $effective[self::ENABLED], self::DOMAINS => $domains];
    }

    public function allows(mixed $email): bool
    {
        $values = $this->values();
        if (!$values[self::ENABLED]) {
            return true;
        }
        if (!is_string($email) || !Validate::isEmail($email)) {
            return false;
        }

        $domain = strtolower(substr($email, strrpos($email, '@') + 1));
        foreach (explode("\n", $values[self::DOMAINS]) as $allowed) {
            if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    private function normalize(mixed $input): string
    {
        if (!is_string($input) || strlen($input) > 8192) {
            throw new InvalidArgumentException('邮箱域名名单格式无效或超过 8 KiB');
        }

        $domains = [];
        foreach (preg_split('/[,\r\n]+/', $input) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $domain = strtolower(str_starts_with($entry, '@') ? substr($entry, 1) : $entry);
            if (!str_contains($domain, '.') || str_ends_with($domain, '.')
                || filter_var($domain, FILTER_VALIDATE_IP)
                || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                throw new InvalidArgumentException('请填写有效的邮箱域名');
            }
            $domains[$domain] = true;
            if (count($domains) > 100) {
                throw new InvalidArgumentException('最多可填写 100 个邮箱域名');
            }
        }

        return implode("\n", array_keys($domains));
    }
}
