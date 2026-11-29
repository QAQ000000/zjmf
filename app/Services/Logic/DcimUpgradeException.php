<?php

namespace App\Services\Logic;

use RuntimeException;

final class DcimUpgradeException extends RuntimeException
{
    private function __construct(public readonly string $state, string $message)
    {
        parent::__construct($message);
    }

    public static function rejected(string $message): self
    {
        return new self('rejected', $message);
    }

    public static function review(string $message): self
    {
        return new self('review', $message);
    }

    public static function pendingSync(string $message): self
    {
        return new self('pending_sync', $message);
    }

    public function result(): array
    {
        return ['status' => 'error', 'msg' => $this->getMessage(), 'upgrade_state' => $this->state];
    }
}
