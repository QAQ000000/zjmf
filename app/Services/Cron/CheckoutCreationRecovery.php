<?php

namespace App\Services\Cron;

use App\Services\Cart\CheckoutCompletion;
use App\Services\Logic\CheckoutHostCreation;
use App\Services\Logic\RunMap;
use Illuminate\Database\Query\Builder;

final class CheckoutCreationRecovery
{
    public function __construct(
        private readonly CheckoutHostCreation $creation,
        private readonly CheckoutCompletion $completion,
    ) {}

    public function run(): void
    {
        $cutoff = now()->timestamp - 300;
        RunMap::waitingCheckouts($cutoff)
            // Skip stale rows in one query. claimWaiting still checks the live binding before dispatch.
            ->whereExists(static function (Builder $query): void {
                $query->selectRaw('1')->from('host')->join('orders', 'orders.id', '=', 'host.orderid')
                    ->join('clients', 'clients.id', '=', 'orders.uid')
                    ->whereColumn('host.id', 'run_maping.host_id')->whereColumn('host.uid', 'run_maping.user_id')
                    ->whereColumn('orders.uid', 'host.uid')->where('orders.delete_time', 0)
                    ->whereIn('orders.status', CheckoutHostCreation::CURRENT_ORDER_STATUSES)
                    ->where('host.domainstatus', 'Pending')->where('host.dcimid', 0);
            })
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
