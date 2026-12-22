<?php

namespace App\Jobs;

use App\Services\Logic\Email;
use App\Services\Notifications\NotificationQueueCredentials;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendActivationMarketingJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public array $payload = []
    ) {
        $this->payload = NotificationQueueCredentials::mail($payload, true);
    }

    public function handle(): void
    {
        $d = NotificationQueueCredentials::mail($this->payload, false);
        if (!empty($d['relid']) && !empty($d['name'])) {
            (new Email())->sendEmailBaseFinal(
                $d['relid'],
                $d['name'],
                $d['type'] ?? 'general',
                true,
                $d['admin'] ?? '',
                $d['cc'] ?? '',
                $d['bcc'] ?? '',
                $d['message'] ?? '',
                $d['attachments'] ?? ''
            );
        }
    }
}
