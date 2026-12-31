<?php

namespace App\Services\Cron;

enum CronMailResult: string
{
    case Queued = '已入队';
    case Sent = '成功';
    case Skipped = '未发送';
    case Failed = '失败';

    public static function fromReply(mixed $reply): self
    {
        if ($reply === true) {
            return self::Queued;
        }

        return match (is_array($reply) ? ($reply['status'] ?? null) : null) {
            'success' => self::Sent,
            'skipped' => self::Skipped,
            default => self::Failed,
        };
    }

    public function accepted(): bool
    {
        return $this === self::Queued || $this === self::Sent;
    }
}
