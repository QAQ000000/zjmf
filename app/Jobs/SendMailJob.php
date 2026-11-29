<?php

namespace App\Jobs;

use App\Services\Logic\Email;
use App\Support\QueueRequestContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendMailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {
        $this->payload = QueueRequestContext::capture($payload);
    }

    public function handle(): void
    {
        $d = $this->payload;
        QueueRequestContext::run($d, static function () use ($d): void {
            $email = app(Email::class);
            $isAdmin = $email->is_admin;
            $email->is_admin = $d['is_admin'] ?? $isAdmin;
            try {
                $result = $email->sendEmailBaseFinal(
                    $d['relid'] ?? '',
                    $d['name'] ?? '',
                    $d['type'] ?? '',
                    true,
                    $d['admin'] ?? '',
                    $d['cc'] ?? '',
                    $d['bcc'] ?? '',
                    $d['message'] ?? '',
                    $d['attachments'] ?? '',
                    $d['adminid'] ?? '',
                    $d['ip'] ?? ''
                );
                if (!empty($d['retry_on_delivery_failure']) && is_array($result) && ($result['status'] ?? null) !== 'success') {
                    throw new RuntimeException('The mail provider rejected the login notification.');
                }
            } finally {
                $email->is_admin = $isAdmin;
            }
        });
    }
}
