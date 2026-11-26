<?php

namespace App\Jobs;

use App\Services\Logic\Email;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendMailJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $email = new Email();
        $d = $this->payload;
        $email->sendEmailBaseFinal(
            $d['relid'] ?? '',
            $d['name'] ?? '',
            $d['type'] ?? '',
            true,
            $d['admin'] ?? '',
            $d['cc'] ?? '',
            $d['bcc'] ?? '',
            $d['message'] ?? '',
            $d['attachments'] ?? ''
        );
    }
}
