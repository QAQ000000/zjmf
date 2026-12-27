<?php

namespace App\Services\Logic;

use App\Jobs\InvoicePaidJob;
use App\Support\QueueRequestContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

final class PaidInvoiceDispatches
{
    public function record(int $invoiceId, bool $email, bool $isAdmin, string $operation = ''): ?int
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)
            ->where('delete_time', 0)->where('status', 'Paid')->first();
        if ($invoice === null) {
            return null;
        }

        if (!empty($invoice->renewal_usage_id)) {
            \App\Services\Pricing\PromotionUsage::confirm((int) $invoice->renewal_usage_id, $invoiceId, (int) $invoice->paid_time);
        }
        $request = request();
        $data = [
            'invoice_id' => $invoiceId,
            'paid_time' => $invoice->paid_time,
            'email' => $email,
            'is_admin' => $isAdmin,
            'domain' => $request->attributes->get('queue_domain') ?? $request->getSchemeAndHttpHost(),
            'root_url' => $request->attributes->get('queue_rootUrl') ?? $request->rootUrl(),
        ];
        if ($operation !== '') {
            $data['operation'] = $operation;
        }
        DB::table('paid_invoice_dispatches')->upsert($data, ['invoice_id', 'paid_time'], ['invoice_id']);
        app(\App\Services\Bots\BotNotifications::class)->invoicePaid($invoiceId, (int) $invoice->paid_time);

        return (int) DB::table('paid_invoice_dispatches')->where('invoice_id', $invoiceId)
            ->where('paid_time', $invoice->paid_time)->value('id');
    }

    public function fulfillLegacy(array $payload): void
    {
        QueueRequestContext::run($payload, function () use ($payload): void {
            $id = $this->record((int) ($payload['invoiceid'] ?? 0), (bool) ($payload['email'] ?? true), (bool) ($payload['is_admin'] ?? false));
            if ($id !== null) {
                $this->publish($id, inline: true, propagateFailure: true);
            }
        });
    }

    public function publish(int $id, bool $inline = false, bool $propagateFailure = false): bool
    {
        try {
            $now = now()->timestamp;
            $token = bin2hex(random_bytes(16));
            $claimed = DB::table('paid_invoice_dispatches')->where('id', $id)
                ->where('status', 'pending')->where('next_dispatch_at', '<=', $now)
                ->update(['dispatch_token' => $token, 'next_dispatch_at' => $now + ($inline ? 300 : 60)]);
            if ($claimed !== 1) {
                return true;
            }

            // The same token lets a worker accept the job even if the queue acknowledges late.
            $job = new InvoicePaidJob(['dispatch_id' => $id, 'dispatch_token' => $token]);
            if ($inline) {
                $job->handle(inline: true);
                return true;
            }
            Queue::push($job, '', 'billing');
            $this->currentDispatch($id, $token)->where('status', 'pending')->update(['status' => 'queued']);

            return true;
        } catch (Throwable $error) {
            if ($inline && isset($token)) {
                $this->currentDispatch($id, $token)->where('status', 'pending')
                    ->update(['next_dispatch_at' => $propagateFailure ? 0 : now()->timestamp + 60]);
            }
            if ($propagateFailure) {
                throw $error;
            }
            report($error);

            return false;
        }
    }

    public function recover(?int $invoiceId = null): bool
    {
        $pending = DB::table('paid_invoice_dispatches')->where('status', 'pending')
            ->where('next_dispatch_at', '<=', now()->timestamp);
        if ($invoiceId !== null) {
            $pending->where('invoice_id', $invoiceId);
        }
        $success = true;
        $pending->select('id')->chunkById(100, function ($batch) use (&$success): void {
            foreach ($batch as $dispatch) {
                if (!$this->publish($dispatch->id)) {
                    $success = false;
                }
            }
        });

        return $success;
    }

    public function stalledQueued(?int $invoiceId = null): Builder
    {
        $retryAfter = (int) config('queue.connections.'.config('queue.default').'.retry_after', 120);

        return DB::table('paid_invoice_dispatches')->where('status', 'queued')
            ->where('next_dispatch_at', '<=', now()->timestamp - max(120, $retryAfter))
            ->when($invoiceId !== null, fn (Builder $query) => $query->where('invoice_id', $invoiceId));
    }

    public function retryLost(int $invoiceId, int $id): bool
    {
        // Serialize with InvoicePaidJob. Invalidate the old payload before publishing outside the lock.
        $reset = Cache::lock('zjmf:paid-invoice-dispatch:'.$id, 100)->get(function () use ($invoiceId, $id) {
            return $this->stalledQueued($invoiceId)->where('id', $id)
                ->whereExists(DB::table('invoices')->selectRaw('1')->where('id', $invoiceId)
                    ->where('status', 'Paid')->where('delete_time', 0)
                    ->whereColumn('invoices.paid_time', 'paid_invoice_dispatches.paid_time'))
                ->whereNotExists(DB::table('paid_invoice_effects')->selectRaw('1')->where('dispatch_id', $id))
                ->update(['status' => 'pending', 'dispatch_token' => '', 'next_dispatch_at' => 0]) === 1;
        });

        return $reset && $this->publish($id);
    }

    public function start(int $id, string $token, bool $inline = false): ?object
    {
        $dispatch = $this->currentDispatch($id, $token);
        if ($inline) {
            return $dispatch->where('status', 'pending')->first();
        }
        // A worker can reserve the queue job before the publisher updates the outbox.
        (clone $dispatch)->whereIn('status', ['pending', 'failed'])->update(['status' => 'queued']);

        return $dispatch->where('status', 'queued')->first();
    }

    public function finish(int $id, string $token, string $status, bool $inline = false): void
    {
        $this->currentDispatch($id, $token)->where('status', $inline ? 'pending' : 'queued')->update(['status' => $status]);
    }

    public function defer(int $id, string $token): void
    {
        // A worker can acknowledge this delivery after handing it back to the outbox.
        $this->currentDispatch($id, $token)->where('status', 'queued')->update([
            'status' => 'pending', 'dispatch_token' => '', 'next_dispatch_at' => now()->timestamp + 15,
        ]);
    }

    private function currentDispatch(int $id, string $token): Builder
    {
        return DB::table('paid_invoice_dispatches')->where('id', $id)->where('dispatch_token', $token);
    }
}
