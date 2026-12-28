<?php

namespace App\Services\Logic;

use App\Services\Upstream\ExpiryUpstream;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PaidUpstreamRenewal
{
    public static function tracks(array $host): bool
    {
        return in_array($host['api_type'] ?? '', ['zjmf_api', 'resource'], true);
    }

    public function prepare(int $itemId, array $host, string $cycle, int $cycleSeconds = 0): void
    {
        $this->store($itemId, $host, $cycle, $cycleSeconds, 'pending');
    }

    public function complete(int $itemId, array $host, string $cycle, array $options = []): array
    {
        $lock = Cache::lock('zjmf:upstream-renew-host:'.$host['id'], 300);
        if (!$lock->get()) {
            return ['status' => 409, 'msg' => '上游正在处理此产品的续费'];
        }
        try {
            return $this->withLock($itemId, $host, $cycle, $options);
        } finally {
            $lock->release();
        }
    }

    // The operator supplies the original expiry from supplier history. Never infer it from today's date.
    public function restoreBaseline(int $itemId, int $invoiceId, int $remoteId, int $before): bool
    {
        $hostId = (int) $this->record($itemId)->value('host_id');
        if (!$hostId || $before <= 0) {
            return false;
        }
        return Cache::lock('zjmf:upstream-renew-host:'.$hostId, 300)->get(function () use ($itemId, $invoiceId, $remoteId, $before, $hostId) {
            $record = $this->record($itemId)->where('host_id', $hostId)->where('supplier_invoice_id', $invoiceId)
                ->where('state', 'paid_pending')->where('remote_due_before', 0)->where('remote_due_expected', 0)->first();
            $host = HostUpstreamBinding::forHost($hostId);
            if (!$record || !$host || (int) $host['dcimid'] !== $remoteId || $record->binding !== self::binding($host)
                || !$this->bindingIsCurrent($host) || !$this->paidItem($itemId, $host)
                || !DB::table('renew_cycle')->where('relid', $itemId)->where('delete_time', 0)->where('paid', 'Y')
                    ->where('new_cycle', $record->cycle)->where('status', 'Pending')->exists()) {
                return false;
            }
            $expected = $this->expectedDue($record, $before);

            return $expected > $before && $this->paid($this->remoteInvoice($host, $invoiceId))
                && $this->remoteDue($host, 10) === $expected && $this->bindingIsCurrent($host)
                && $this->paidItem($itemId, $host) && $this->saveBaseline($record, $before, $expected);
        });
    }

    private function paidItem(int $itemId, array $host): bool
    {
        return DB::table('invoice_items as item')->join('invoices as invoice', 'invoice.id', '=', 'item.invoice_id')
            ->where('item.id', $itemId)->where('item.rel_id', $host['id'])->where('item.uid', $host['uid'])
            ->where('item.type', 'renew')->where('item.delete_time', 0)
            ->whereColumn('invoice.uid', 'item.uid')->where('invoice.status', 'Paid')
            ->where('invoice.delete_time', 0)->where('invoice.is_delete', 0)->exists();
    }

    private function withLock(int $itemId, array $host, string $cycle, array $options): array
    {
        if (!$this->paidItem($itemId, $host)) {
            return ['status' => 400, 'msg' => '续费账单明细未付款或已变更'];
        }

        // Existing paid cycles may already have sent an order before tracking was added.
        $this->store($itemId, $host, $cycle, 0, 'review');
        $record = $this->record($itemId)->first();
        if ($record->state === 'completed') {
            return $this->success();
        }
        if ($record->binding !== self::binding($host) || (int) $record->host_id !== (int) $host['id']
            || !$this->bindingIsCurrent($host)) {
            return $this->review('本地产品或上游绑定已变更');
        }
        if ($record->cycle === '') {
            return $this->review('账单续费周期未确认');
        }

        if (in_array($record->state, ['creating', 'review'], true)) {
            $observedDue = $this->remoteDue($host);
            $this->record($itemId)->update(['remote_due_observed' => $observedDue, 'updated_at' => time()]);
            // Only a matching term anchored before this order is evidence that its work is fulfilled.
            if ($record->state === 'creating' && (int) $record->remote_due_before > 0
                && $observedDue > (int) $record->remote_due_before
                && $observedDue === (int) $record->remote_due_expected && $this->bindingIsCurrent($host)) {
                return $this->finish($itemId);
            }

            return $this->review('上游续费账单未确认，请核对上游记录');
        }

        if ($record->state === 'paid_pending') {
            return $this->verifyPaidTerm($itemId, $host, $record);
        }
        if (in_array($record->state, ['paying', 'payment_rejected', 'invoice_ready'], true)) {
            $invoice = $this->remoteInvoice($host, (int) $record->supplier_invoice_id);
            if (!$invoice) {
                return $this->review("上游账单 #{$record->supplier_invoice_id} 查询失败或明细不匹配，未再次付款");
            }
            if ($this->paid($invoice)) {
                return $this->verifyPaidTerm($itemId, $host, $record, $invoice);
            }
            if (in_array($record->state, ['invoice_ready', 'payment_rejected'], true)
                && in_array($invoice['data']['detail']['status'] ?? null, InvoiceBalance::PAYABLE_STATUSES, true)) {
                // Older unpaid orders may have been created without a usable expiry snapshot.
                if ($this->requiresTerm($record) && !(int) $record->remote_due_before) {
                    $before = $this->remoteDue($host);
                    $expected = $this->expectedDue($record, $before);
                    if ($expected <= $before || !$this->saveBaseline($record, $before, $expected)) {
                        return $this->review('上游续费前期限未确认，暂未付款');
                    }
                }
                return $this->pay($itemId, $host, (int) $record->supplier_invoice_id, $record->state);
            }

            return $this->review('上游账单支付结果未确认，请核对上游记录');
        }

        if (DB::table('paid_upstream_renewals')->where('host_id', $host['id'])->where('invoice_item_id', '<>', $itemId)
            ->whereIn('state', ['creating', 'review', 'paying', 'invoice_ready', 'payment_rejected', 'paid_pending'])->exists()) {
            return $this->review('同一产品有尚未确认的上游续费');
        }

        $before = $this->requiresTerm($record) ? $this->remoteDue($host) : 0;
        $expected = $this->expectedDue($record, $before);
        if ($this->requiresTerm($record) && $expected <= $before) {
            return $this->review('上游续费前期限未确认，暂未采购，请稍后重试');
        }

        if (!$this->bindingIsCurrent($host) || !$this->advance($itemId, 'pending', 'creating', [
            'remote_due_before' => $before, 'remote_due_expected' => $expected,
        ])) {
            return $this->review('本地产品或续费状态已变更');
        }
        $result = HostDriverDispatcher::remote($host, '/host/renew', [
            'hostid' => $host['dcimid'], 'billingcycles' => $record->cycle,
        ] + $options);
        $supplierInvoiceId = ClientHostDetails::positiveId($result['data']['invoiceid'] ?? null);
        if (!HostDriverDispatcher::succeeded($result) || !$supplierInvoiceId) {
            return $this->review('上游续费账单未确认，请核对上游记录');
        }
        if (!$this->advance($itemId, 'creating', 'invoice_ready', ['supplier_invoice_id' => $supplierInvoiceId])) {
            return $this->review('上游续费状态已变更');
        }

        return $this->pay($itemId, $host, $supplierInvoiceId, 'invoice_ready');
    }

    private function pay(int $itemId, array $host, int $invoiceId, string $state): array
    {
        if (!$invoiceId || !$this->bindingIsCurrent($host) || !$this->advance($itemId, $state, 'paying')) {
            return $this->review('本地产品或续费状态已变更');
        }
        $result = HostDriverDispatcher::remote($host, '/apply_credit', ['invoiceid' => $invoiceId, 'use_credit' => 1]);
        $status = $result['status'];
        if (isset($result['http_code']) || !empty($result['uncertain']) || isset($result['data']['processing'])
            || ClientHostDetails::positiveId($result['data']['invoiceid'] ?? $invoiceId) !== $invoiceId) {
            return $this->review('上游账单支付结果未确认，请核对上游记录');
        }
        // A balance response can precede both settlement and delivery. Read the original bill.
        if (in_array($status, [1001, '1001'], true) || ($result['data']['PayStatus'] ?? null) === 'Paid') {
            $invoice = $this->remoteInvoice($host, $invoiceId);
            if ($this->paid($invoice)) {
                $record = $this->record($itemId)->where('state', 'paying')->where('supplier_invoice_id', $invoiceId)->first();
                return $record ? $this->verifyPaidTerm($itemId, $host, $record, $invoice) : $this->review('上游续费状态已变更');
            }
        }
        $message = $result['msg'];
        $insufficient = in_array($status, [200, '200', 400, '400'], true)
            && (str_starts_with($message, '余额不足') || $message === '当前余额小于等于0,不可使用余额');
        $partial = in_array($status, [200, '200'], true) && $message === '使用余额成功'
            && ClientHostDetails::positiveId($result['data']['invoiceid'] ?? null) === $invoiceId;
        if (($insufficient || $partial) && !isset($result['data']['PayStatus']) && !isset($result['data']['paid'])
            && $this->advance($itemId, 'paying', 'payment_rejected')) {
            return $this->review($insufficient ? "上游余额不足，补款后可重试原账单 #{$invoiceId}"
                : "上游账单 #{$invoiceId} 已抵扣部分余额，重试时将核对原单");
        }

        return $this->review('上游账单支付结果未确认，请核对上游记录');
    }

    private function verifyPaidTerm(int $itemId, array $host, object $record, ?array $invoice = null): array
    {
        // Once payment is confirmed, even a later conflicting bill must never authorize another debit.
        if ($record->state !== 'paid_pending' && !$this->advance($itemId, $record->state, 'paid_pending')) {
            return $this->review('上游续费状态已变更');
        }
        if ($this->requiresTerm($record)) {
            $observed = $this->remoteDue($host, 10);
            $this->record($itemId)->where('state', 'paid_pending')->update([
                'remote_due_observed' => $observed, 'updated_at' => time(),
            ]);
            $before = (int) $record->remote_due_before;
            if (!$before) {
                return $this->review("上游账单 #{$record->supplier_invoice_id} 已支付，缺少续费前期限，请核对原单并补录");
            }
            if ($observed <= $before || $observed !== (int) $record->remote_due_expected) {
                return $this->review("上游账单 #{$record->supplier_invoice_id} 已支付，续费期限待核对，重试不会再次付款");
            }
        }
        // While waiting for delivery only poll expiry. Recheck the original line and cost at completion.
        $invoice ??= $this->remoteInvoice($host, (int) $record->supplier_invoice_id);
        if (!$this->paid($invoice)) {
            return $this->review("上游账单 #{$record->supplier_invoice_id} 支付记录待核对，重试不会再次付款");
        }
        if (!$this->bindingIsCurrent($host)) {
            return $this->review('本地产品或上游绑定已变更');
        }

        return $this->finishInvoice($itemId, $host, $invoice);
    }

    private function requiresTerm(object $record): bool
    {
        return !in_array($record->cycle, ['onetime', 'free', 'ontrial'], true);
    }

    private function expectedDue(object $record, int $before): int
    {
        if (!$before || !$this->requiresTerm($record)) {
            return 0;
        }

        return in_array($record->cycle, ['day', 'hour'], true)
            ? $before + (int) $record->cycle_seconds
            : (int) getNextTime($record->cycle, 0, $before);
    }

    private function saveBaseline(object $record, int $before, int $expected): bool
    {
        return $this->record($record->invoice_item_id)->where('state', $record->state)
            ->where('binding', $record->binding)->where('supplier_invoice_id', $record->supplier_invoice_id)
            ->where('remote_due_before', 0)->where('remote_due_expected', 0)
            ->update(['remote_due_before' => $before, 'remote_due_expected' => $expected, 'updated_at' => time()]) === 1;
    }

    private function remoteDue(array $host, int $timeout = 30): int
    {
        $result = HostDriverDispatcher::remote($host, '/host/header', ['host_id' => $host['dcimid']], $timeout, 'GET');
        $data = $result['data']['host_data'] ?? [];
        if (isset($data['id']) && ClientHostDetails::positiveId($data['id']) !== (int) $host['dcimid']) {
            return 0;
        }

        return HostDriverDispatcher::succeeded($result) && !isset($result['http_code']) && empty($result['uncertain'])
            ? ExpiryUpstream::timestamp($data['nextduedate'] ?? null)
            : 0;
    }

    private function remoteInvoice(array $host, int $invoiceId, int $timeout = 15): array
    {
        return FinanceInvoiceLookup::read($host, $invoiceId, 'renew', (int) $host['dcimid'], $timeout);
    }

    private function paid(array $invoice): bool
    {
        return ($invoice['data']['detail']['status'] ?? null) === 'Paid';
    }

    private function finishInvoice(int $itemId, array $host, array $invoice): array
    {
        // Cost calculation cannot undo confirmed delivery.
        $success = $this->finish($itemId);
        try {
            $cost = $this->cost($host, $invoice);
            if ($cost !== '') {
                $this->record($itemId)->update(['cost' => $cost]);
            }
        } catch (\Throwable $error) {
            report($error);
        }

        return $success;
    }

    private function cost(array $host, array $invoice): string
    {
        if (!$this->paid($invoice)) {
            return '';
        }
        $items = $invoice['data']['invoice_items'] ?? [];
        $amounts = [];
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && ($item['type'] ?? null) === 'renew'
                && (int) ($item['rel_id'] ?? 0) === (int) $host['dcimid']) {
                $amounts[] = $item['amount'] ?? null;
            }
        }
        $amount = $amounts[0] ?? null;
        if (count($amounts) !== 1 || !is_scalar($amount) || !preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/', (string) $amount)) {
            return '';
        }
        $amount = (string) $amount;
        if (bccomp($amount, '0', 20) === 0) {
            return '0.00';
        }
        if ($host['api_type'] === 'resource') {
            $rate = (string) DB::table('res_products')->where('productid', $host['productid'])->value('current_rate');

            return preg_match('/\A[0-9]+(?:\.[0-9]+)?\z/', $rate) && bccomp($rate, '0', 20) > 0 ? bcmul($amount, $rate, 2) : '';
        }
        $upstreamCurrency = $invoice['data']['currency']['code'] ?? '';
        if (!is_string($upstreamCurrency) || $upstreamCurrency === '') {
            return '';
        }
        $localCurrency = DB::table('clients as c')->join('currencies as cur', 'cur.id', '=', 'c.currency')
            ->where('c.id', $host['uid'])->value('cur.code');
        $conversion = is_string($localCurrency) ? app(Currencies::class)->gatewayConversion($amount, $upstreamCurrency, $localCurrency) : null;

        return (string) ($conversion['amount'] ?? '');
    }

    private function store(int $itemId, array $host, string $cycle, int $seconds, string $state): void
    {
        DB::table('paid_upstream_renewals')->insertOrIgnore([
            'invoice_item_id' => $itemId, 'host_id' => $host['id'], 'binding' => self::binding($host),
            'cycle' => $cycle, 'cycle_seconds' => max(0, $seconds), 'state' => $state, 'updated_at' => time(),
        ]);
    }

    public static function binding(array $host): string
    {
        return json_encode([
            $host['api_type'], (int) ($host['zjmf_api_id'] ?? 0), (int) ($host['resource_pid'] ?? 0),
            (int) $host['dcimid'], (int) $host['productid'], (int) $host['uid'],
        ], JSON_THROW_ON_ERROR);
    }

    private function bindingIsCurrent(array $host): bool
    {
        $current = HostUpstreamBinding::forHost((int) $host['id']);

        return $current && in_array($current['domainstatus'], ['Active', 'Suspended'], true)
            && (int) $current['dcimid'] > 0 && self::binding($current) === self::binding($host)
            && ($current['api_type'] !== 'resource' || HostUpstreamBinding::resourceMatchesProduct($current));
    }

    private function advance(int $itemId, string $from, string $to, array $values = []): bool
    {
        return $this->record($itemId)->where('state', $from)
            ->update(['state' => $to, 'updated_at' => time()] + $values) === 1;
    }

    private function finish(int $itemId): array
    {
        if ($this->record($itemId)->whereIn('state', ['creating', 'paid_pending'])
            ->update(['state' => 'completed', 'updated_at' => time()]) !== 1) {
            throw new RuntimeException('Unable to confirm upstream renewal');
        }

        return $this->success();
    }

    private function record(int $itemId): Builder
    {
        return DB::table('paid_upstream_renewals')->where('invoice_item_id', $itemId);
    }

    private function review(string $message): array
    {
        return ['status' => 409, 'msg' => $message];
    }

    private function success(): array
    {
        return ['status' => 200, 'msg' => '上游续费已完成'];
    }
}
