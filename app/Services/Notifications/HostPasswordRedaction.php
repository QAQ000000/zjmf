<?php

namespace App\Services\Notifications;

use Closure;
use RuntimeException;
use Throwable;

final class HostPasswordRedaction
{
    private array $values = [];

    public function __construct(private readonly bool $hideContent = false) {}

    public function remember(#[\SensitiveParameter] string $password): void
    {
        if ($password !== '') {
            $this->values += array_fill_keys([
                $password,
                htmlspecialchars($password, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                htmlspecialchars($password, ENT_COMPAT | ENT_SUBSTITUTE, 'UTF-8'),
            ], '[已隐藏]');
        }
    }

    public function redact($text)
    {
        if ($this->hideContent) {
            return '';
        }

        return is_string($text) && $this->values !== [] ? strtr($text, $this->values) : $text;
    }

    public function failure($reason)
    {
        return (! $this->hideContent && $this->values === []) || empty($reason) ? $reason : '通知投递失败';
    }

    public static function deliver(bool $sensitive, Closure $send): mixed
    {
        if (! $sensitive) {
            return $send();
        }

        try {
            return $send();
        } catch (Throwable) {
            throw new RuntimeException('The notification provider failed to deliver the message.');
        }
    }

    public function send(Closure $send): mixed
    {
        return self::deliver($this->hideContent || $this->values !== [], $send);
    }
}
