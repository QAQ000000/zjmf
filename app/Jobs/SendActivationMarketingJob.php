<?php

namespace App\Jobs;

use App\Services\Logic\Email;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendActivationMarketingJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $d = $this->payload;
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
