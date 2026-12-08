<?php

namespace App\Jobs;

use App\Services\Bots\BotDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendBotJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 0;
    public int $timeout = 90;

    public function __construct(public int $deliveryId) {}

    public function handle(BotDelivery $delivery): void
    {
        $delay = $delivery->deliver($this->deliveryId);
        if ($delay !== null) {
            $this->release($delay);
        }
    }
}
