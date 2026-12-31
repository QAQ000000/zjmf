<?php

namespace App\Services\Logic;

use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Services\Billing\Core\ProductRefundLedger;
use app\queue\job\AutoCreate;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class PaidInvoiceEffects
{
    public function __construct(private readonly int $dispatchId) {}

    public function run(int $itemId, string $action, callable $operation, bool $atomic = false, bool $reconcile = false): bool
    {
        $execute = function () use ($itemId, $action, $operation, $atomic, $reconcile): bool {
            $now = time();
            $this->prepare($itemId, $action);
            $effect = $this->effect($itemId, $action);
            if ((clone $effect)->whereIn('status', ['pending', 'failed'])->update([
                'status' => 'running', 'last_error' => '', 'updated_at' => $now,
            ]) !== 1) {
                $status = $effect->value('status');
                // Only the invoice lock holder may re-enter a separately journaled operation.
                // Keep the interrupted marker until that operation returns a definite result.
                if (!$reconcile || !in_array($status, ['running', 'unknown'], true)) {
                    return $status === 'completed';
                }
            }

            try {
                $success = $operation() !== false;
            } catch (Throwable $error) {
                if (!$atomic) {
                    // An interrupted external call may have committed remotely.
                    $this->storeResult($effect, 'unknown', $error::class);
                }
                throw $error;
            }

            $this->storeResult($effect, $success ? 'completed' : 'failed', $success ? '' : 'Operation reported failure');

            return $success;
        };

        return $atomic ? DB::transaction($execute) : $execute();
    }

    public function prepare(int $itemId, string $action): void
    {
        DB::table('paid_invoice_effects')->insertOrIgnore([
            'dispatch_id' => $this->dispatchId, 'item_id' => $itemId,
            'action' => $action, 'updated_at' => time(),
        ]);
    }

    public function recordTransportFailure(int $itemId, string $action, string $error): void
    {
        $this->storeResult($this->effect($itemId, $action)->where('status', 'pending'), 'failed', $error);
    }

    public function hasIncomplete(array $refundedItems = []): bool
    {
        return DB::table('paid_invoice_effects')->where('dispatch_id', $this->dispatchId)
            ->whereNotIn('action', ['paid_hook', 'before_email_hook'])
            ->whereNotIn('item_id', $refundedItems)
            ->where('status', '<>', 'completed')->exists();
    }

    public function completed(int $itemId, string $action): bool
    {
        return $this->effect($itemId, $action)->value('status') === 'completed';
    }

    public function resumeConfirmed(int $itemId, string $action): void
    {
        $this->storeResult($this->effect($itemId, $action)->where('status', '<>', 'completed'), 'completed', '');
    }

    private function storeResult(Builder $effect, string $status, string $error): void
    {
        $effect->update(['status' => $status, 'last_error' => $error, 'updated_at' => time()]);
    }

    private function effect(int $itemId, string $action): Builder
    {
        return DB::table('paid_invoice_effects')->where('dispatch_id', $this->dispatchId)
            ->where('item_id', $itemId)->where('action', $action);
    }

    public function task(int $itemId, string $action, array $payload): array
    {
        return [
            'dispatch_id' => $this->dispatchId, 'item_id' => $itemId, 'action' => $action,
            'payload' => $payload,
        ];
    }

    /** The legacy sender authenticates this batch before handing over its tasks. */
    public static function deliver(array $task): bool
    {
        $invoiceId = DB::table('paid_invoice_dispatches')->where('id', $task['dispatch_id'])->value('invoice_id');
        if ($invoiceId === null) {
            return false;
        }

        return app(InvoiceFulfillmentLock::class)->effect((int) $invoiceId,
            static fn () => self::deliverLocked($task));
    }

    private static function deliverLocked(array $task): bool
    {
        $dispatch = DB::table('paid_invoice_dispatches as d')
            ->join('invoices as i', 'i.id', '=', 'd.invoice_id')
            ->join('invoice_items as item', 'item.invoice_id', '=', 'i.id')
            ->where('d.id', $task['dispatch_id'])->where('item.id', $task['item_id'])
            ->where('item.type', 'host')->where('item.delete_time', 0)
            ->where('i.delete_time', 0)->where('i.status', 'Paid')->whereColumn('i.paid_time', 'd.paid_time')
            ->first(['item.rel_id', 'd.invoice_id', 'd.is_admin', 'i.uid']);
        if (!$dispatch || isset(ProductRefundLedger::fullyRefundedHosts((int) $dispatch->uid, (int) $dispatch->invoice_id)[$dispatch->rel_id])) {
            return false;
        }

        $payload = $task['payload'];
        $action = $task['action'];
        $effects = new self((int) $task['dispatch_id']);

        if ($action === 'create') {
            $state = DB::table('host')->where('id', $dispatch->rel_id)->value('domainstatus');
            if ($state === 'Active') {
                if (!$effects->completed((int) $task['item_id'], $action)) {
                    $effects->run((int) $task['item_id'], $action, static fn () => true, true);
                    $effects->resumeConfirmed((int) $task['item_id'], $action);
                }
                return true;
            }
            if ($state !== 'Pending') {
                return $effects->run((int) $task['item_id'], $action, static fn () => false, true);
            }
            if (isset($payload['free_invoice_id'])
                && !CheckoutHostCreation::freeHostEligible((int) $dispatch->rel_id, (int) $payload['free_invoice_id'])) {
                return $effects->run((int) $task['item_id'], $action, static fn () => false, true);
            }
        }

        return $effects->run((int) $task['item_id'], $action, static function () use ($action, $payload, $dispatch): bool {
            return match (true) {
                $action === 'create' => (new AutoCreate())->handle(
                    ['hid' => $dispatch->rel_id, 'is_admin' => (bool) $dispatch->is_admin] + $payload,
                    retryByCaller: true,
                ) === true,
                $action === 'sms' => (new SendSmsJob($payload))->deliver(),
                str_starts_with($action, 'mail:') => (new SendMailJob([
                    'relid' => (int) $dispatch->rel_id, 'invoice_id' => (int) $dispatch->invoice_id,
                ] + $payload))->deliver(tracked: true),
                default => false,
            };
        });
    }
}
