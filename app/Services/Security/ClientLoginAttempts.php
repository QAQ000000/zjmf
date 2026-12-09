<?php

namespace App\Services\Security;

use InvalidArgumentException;

final class ClientLoginAttempts
{
    public function __construct(private readonly ClientLoginLimiter $limiter) {}

    public function check(string $kind, mixed $account, bool $english = false): ?array
    {
        $retry = $this->limiter->retryAfter($this->identifier($kind, $account), (string) request()->ip());
        return $retry > 0 ? $this->limited($retry, $english) : null;
    }

    public function failed(string $kind, mixed $account, bool $english = false): array
    {
        $retry = $this->limiter->recordFailure($this->identifier($kind, $account), (string) request()->ip());
        return $retry > 0 ? $this->limited($retry, $english)
            : ['status' => 400, 'msg' => $english ? 'Incorrect username or password' : '账号或密码错误'];
    }

    public function passed(string $kind, mixed $account): void
    {
        $this->limiter->clearPair($this->identifier($kind, $account), (string) request()->ip());
    }

    private function identifier(string $kind, mixed $account): string
    {
        if (!in_array($kind, ['email', 'id', 'phone'], true)) {
            throw new InvalidArgumentException('Unknown client login identifier.');
        }
        $account = is_scalar($account) ? trim((string) $account) : '';
        if ($kind === 'id' && ctype_digit($account)) {
            $account = ltrim($account, '0') ?: '0';
        }
        return $kind.':'.$account;
    }

    private function limited(int $retry, bool $english): array
    {
        return ['status' => 400, 'msg' => $english ? 'Too many attempts; try again later' : '尝试次数过多，请稍后重试',
            'retry_after' => $retry];
    }
}
