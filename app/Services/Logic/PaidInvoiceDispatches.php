<?php

namespace App\Services\Logic;

use App\Jobs\InvoicePaidJob;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

final class PaidInvoiceDispatches
{
    public function record(int $invoiceId, bool $email, bool $isAdmin): ?int
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)
            ->where('delete_time', 0)->where('status', 'Paid')->first(['paid_time']);
        if ($invoice === null) {
            return null;
        }

        $request = request();
        DB::table('paid_invoice_dispatches')->upsert([
            'invoice_id' => $invoiceId,
            'paid_time' => $invoice->paid_time,
            'email' => $email,
            'is_admin' => $isAdmin,
            'domain' => $request->attributes->get('queue_domain') ?? $request->domain(),
            'root_url' => $request->attributes->get('queue_rootUrl') ?? $request->rootUrl(),
        ], ['invoice_id', 'paid_time'], ['invoice_id']);

        return (int) DB::table('paid_invoice_dispatches')->where('invoice_id', $invoiceId)
            ->where('paid_time', $invoice->paid_time)->value('id');
    }

    public function publish(int $id): bool
    {
        try {
            $now = now()->timestamp;
            $token = bin2hex(random_bytes(16));
            $claimed = DB::table('paid_invoice_dispatches')->where('id', $id)
                ->where('status', 'pending')->where('next_dispatch_at', '<=', $now)
                ->update(['dispatch_token' => $token, 'next_dispatch_at' => $now + 60]);
            if ($claimed !== 1) {
                return true;
            }

            // The same token lets a worker accept the job even if the queue acknowledges late.
            Queue::push(new InvoicePaidJob(['dispatch_id' => $id, 'dispatch_token' => $token]), '', 'billing');
            $this->currentDispatch($id, $token)->where('status', 'pending')->update(['status' => 'queued']);

            return true;
        } catch (Throwable $error) {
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

    public function start(int $id, string $token): ?object
    {
        $dispatch = $this->currentDispatch($id, $token);
        // A worker can reserve the queue job before the publisher updates the outbox.
        (clone $dispatch)->whereIn('status', ['pending', 'failed'])->update(['status' => 'queued']);

        return $dispatch->where('status', 'queued')->first();
    }

    public function finish(int $id, string $token, string $status): void
    {
        $this->currentDispatch($id, $token)->where('status', 'queued')->update(['status' => $status]);
    }

    private function currentDispatch(int $id, string $token): Builder
    {
        return DB::table('paid_invoice_dispatches')->where('id', $id)->where('dispatch_token', $token);
    }
}
