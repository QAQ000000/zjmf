<?php

namespace App\Services\Cron;

use App\Services\Cart\CheckoutCompletion;
use App\Services\Logic\CheckoutHostCreation;
use Illuminate\Support\Facades\DB;

final class CheckoutCreationRecovery
{
    public function __construct(
        private readonly CheckoutHostCreation $creation,
        private readonly CheckoutCompletion $completion,
    ) {}

    public function run(): void
    {
        $cutoff = now()->timestamp - 300;
        DB::table('run_maping')->where('from_type', 300)->where('active_type', 1)->where('status', 0)
            ->where('last_execute_time', '<=', $cutoff)
            ->where('active_type_param', 'like', '{"checkout_order_id":%,"state":"waiting",%')
            ->chunkById(50, function ($tasks) use ($cutoff): void {
                $payloads = [];
                foreach ($tasks as $task) {
                    $payload = $this->creation->claimWaiting($task, $cutoff);
                    if ($payload !== null) {
                        $payloads[] = $payload;
                    }
                }
                $deferred = [];
                $this->completion->provision($payloads, $deferred);
                if ($deferred) {
                    CronEffects::asyncCurlMulti($deferred);
                }
            });
    }
}
