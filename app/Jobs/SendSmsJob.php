<?php

namespace App\Jobs;

use App\Services\Logic\Sms;
use App\Services\Notifications\NotificationQueueCredentials;
use App\Support\QueueRequestContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendSmsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        #[\SensitiveParameter] public array $payload = []
    ) {
        $this->payload = NotificationQueueCredentials::smsJob(QueueRequestContext::capture($payload), true);
    }

    public function handle(): void
    {
        $this->deliver();
    }

    public function deliver(): bool
    {
        $d = NotificationQueueCredentials::smsJob($this->payload, false);
        return QueueRequestContext::run($d, static function () use ($d): bool {
            $sms = app(Sms::class);
            $phone = $d['phone'] ?? '';
            $parameters = $d['param'] ?? '';
            $sync = $d['sync'] ?? 'false';
            $uid = $d['uid'] ?? '';
            $delay = $d['delay_time'] ?? 0;
            $isMarket = $d['is_market'] ?? false;
            $result = isset($d['msgid'])
                ? $sms->sendSmsForMarerkingFinal($phone, $d['msgid'], $parameters, $sync, $uid, $delay, $isMarket)
                : $sms->sendSmsFinal($d['type'] ?? '', $phone, $parameters, $sync, $uid, $delay, $isMarket, !empty($d['sensitive']));

            if (!empty($d['retry_on_delivery_failure']) && is_array($result)
                && isset($result['data']) && (int) ($result['status'] ?? 0) !== 200) {
                throw new RuntimeException('The SMS provider rejected the login notification.');
            }
            // Disabled channels return a response instead of invoking the provider.
            return $result instanceof \Symfony\Component\HttpFoundation\JsonResponse
                || (is_array($result) && (int) ($result['status'] ?? 0) === 200);
        });
    }
}
