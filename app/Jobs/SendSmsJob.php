<?php

namespace App\Jobs;

use App\Services\Logic\Sms;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public array $payload = []
    ) {}

    public function handle(): void
    {
        $sms = new Sms();
        $d = $this->payload;
        $sms->sendSmsFinal(
            $d['type'] ?? '',
            $d['phone'] ?? '',
            $d['param'] ?? '',
            $d['sync'] ?? 'false',
            $d['uid'] ?? '',
            $d['delay_time'] ?? 0,
            $d['is_market'] ?? false
        );
    }
}
