<?php

namespace App\Services\Logic;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class DcimAddOnDelivery
{
    public const PENDING = 'pending';
    public const PROCESSING = 'processing';
    public const DELIVERED = 'delivered';
    public const REVIEW = 'review';

    public function deliver(int $invoiceId): bool
    {
        $record = $this->claim($invoiceId);
        if ($record === null) {
            return false;
        }

        $accepted = false;
        $confirm = function () use ($record, &$accepted): void {
            if (!$accepted && !$this->setProgress($record->id, ['delivery_status' => self::DELIVERED])) {
                throw new RuntimeException('Unable to record DCIM add-on delivery');
            }
            $accepted = true;
        };

        try {
            $host = HostUpstreamBinding::forHost((int) $record->hostid);
            if (!$host || (int) $host['uid'] !== (int) $record->uid) {
                return $this->defer($record, 'Host unavailable or ownership changed');
            }
            if (in_array($host['domainstatus'], ['Cancelled', 'Terminated', 'Deleted', 'Fraud'], true)) {
                return $this->defer($record, 'Host cannot receive paid add-ons in its current state');
            }

            if ($record->delivery_driver !== '' && $record->delivery_driver !== $host['api_type']) {
                return $this->defer($record, 'Host add-on driver changed', self::REVIEW);
            }
            $upstream = $host['api_type'] === 'zjmf_api' || ($host['api_type'] === 'resource' && $record->type === 'flow_packet');
            if ($upstream) {
                if (!$this->deliverUpstream($record, $host)) {
                    return false;
                }
            } elseif ($host['api_type'] !== 'normal' || $record->upstream_api_id > 0 || $record->upstream_invoice_id > 0) {
                return $this->defer($record, 'Host driver changed or does not support add-ons', self::REVIEW);
            } elseif ($record->type === 'flow_packet' && !$this->deliverLocalFlow($record, $host, $confirm)) {
                return false;
            }

            $confirm();
            if ($upstream) {
                active_log_final("上游增值服务交付成功 - Invoice ID:{$record->invoiceid} - Host ID:{$record->hostid}", $record->uid, 2, $record->hostid);
            }
            return true;
        } catch (Throwable $error) {
            report($error);
            return $accepted || $this->defer($record, 'Delivery interrupted', self::REVIEW);
        }
    }

    private function claim(int $invoiceId): ?object
    {
        if ($invoiceId <= 0 || !DB::table('dcim_buy_record')->where('invoiceid', $invoiceId)->exists()) {
            return null;
        }

        return DB::transaction(function () use ($invoiceId): ?object {
            $invoice = DB::table('invoices')->where('id', $invoiceId)->where('status', 'Paid')
                ->where('delete_time', 0)->where('is_delete', 0)->lockForUpdate()->first();
            if ($invoice === null) {
                return null;
            }

            $records = DB::table('dcim_buy_record')->where('invoiceid', $invoiceId)->limit(2)->get();
            $record = $records->first();
            if ($records->count() !== 1 || $record->delivery_status !== self::PENDING || (int) $record->uid !== (int) $invoice->uid
                || !in_array($record->type, ['reinstall_times', 'flow_packet'], true)
                || $invoice->type !== 'zjmf_'.$record->type) {
                return null;
            }
            if (DB::table('dcim_buy_record')->where('id', $record->id)->where('delivery_status', self::PENDING)->update([
                'status' => 1,
                'pay_time' => $record->pay_time ?: ($invoice->paid_time ?: time()),
                'delivery_status' => self::PROCESSING,
            ]) !== 1) {
                return null;
            }

            return $record;
        });
    }

    private function deliverUpstream(object $record, array $host): bool
    {
        $apiId = (int) $host['zjmf_api_id'];
        $remoteHostId = (int) $host['dcimid'];
        $resource = $host['api_type'] === 'resource';
        if ((!$resource && $apiId <= 0) || $remoteHostId <= 0) {
            return $this->defer($record, 'Upstream binding unavailable');
        }
        if ($resource && !HostUpstreamBinding::resourceMatchesProduct($host)) {
            return $this->defer($record, 'Upstream binding changed', self::REVIEW);
        }
        $upstreamInvoiceId = (int) $record->upstream_invoice_id;
        if (($record->upstream_api_id > 0 && (int) $record->upstream_api_id !== $apiId)
            || ($record->upstream_host_id > 0 && (int) $record->upstream_host_id !== $remoteHostId)) {
            return $this->defer($record, 'Upstream binding changed', self::REVIEW);
        }
        if (((!$resource && $record->upstream_api_id <= 0) || $record->upstream_host_id <= 0)
            && !$this->setProgress($record->id, ['upstream_api_id' => $apiId, 'upstream_host_id' => $remoteHostId])) {
            throw new RuntimeException('Unable to record DCIM upstream binding');
        }

        if ($upstreamInvoiceId === 0) {
            $payload = ['id' => $remoteHostId];
            if ($record->type === 'flow_packet') {
                $payload['fid'] = (int) $record->relid;
            }
            $response = HostDriverDispatcher::remote($host, '/dcim/buy_'.$record->type, $payload);
            if (!in_array($response['status'] ?? null, [200, '200'], true)) {
                return $this->deferResponse($record, $response, 'Upstream invoice creation failed');
            }
            $remoteId = $response['data']['invoiceid'] ?? null;
            $upstreamInvoiceId = is_int($remoteId) || is_string($remoteId)
                ? filter_var($remoteId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($upstreamInvoiceId === false) {
                return $this->defer($record, 'Upstream accepted purchase without an invoice ID', self::REVIEW);
            }
            if (!$this->setProgress($record->id, ['upstream_invoice_id' => $upstreamInvoiceId])) {
                throw new RuntimeException('Unable to record DCIM upstream invoice');
            }
        }

        $current = HostUpstreamBinding::forHost((int) $record->hostid);
        if (!$current || (int) $current['uid'] !== (int) $record->uid || (int) $current['productid'] !== (int) $host['productid']
            || HostUpstreamBinding::identity($current) !== HostUpstreamBinding::identity($host)
            || ($resource && !HostUpstreamBinding::resourceMatchesProduct($current))) {
            return $this->defer($record, 'Upstream binding changed before payment', self::REVIEW);
        }
        $response = HostDriverDispatcher::remote($current, '/apply_credit', ['invoiceid' => $upstreamInvoiceId, 'use_credit' => 1]);
        $status = $response['status'] ?? null;
        if (in_array($status, [1001, '1001'], true)) {
            return true;
        }
        if (in_array($status, [200, '200'], true)) {
            return $this->defer($record, 'Upstream invoice needs full balance payment');
        }

        return $this->deferResponse($record, $response, 'Upstream invoice payment failed');
    }

    private function deliverLocalFlow(object $record, array $host, Closure $confirm): bool
    {
        $module = match ($host['type']) {
            'dcim' => app(Dcim::class),
            'dcimcloud' => app(DcimCloud::class),
            default => null,
        };
        if ($module !== null) {
            $module->is_admin = true;
            $module->setUrl((int) $host['serverid']);
            if ($module->error || (int) $host['dcimid'] <= 0) {
                return $this->defer($record, 'Local module binding unavailable');
            }
        }

        // Previously issued invoices and orders for unlimited packages have no checkout reservation.
        if (!$record->stock_reserved && !$this->reservePaidFlow($record)) {
            return $this->defer($record, 'Local flow packet unavailable');
        }

        $params = [
            'dcimid' => (int) $host['dcimid'],
            'bill_type' => $module instanceof Dcim ? DB::table('dcim_servers')->where('serverid', $host['serverid'])->value('bill_type') ?: 'month' : null,
            'capacity' => (int) $record->capacity,
            'hostid' => (int) $record->hostid,
            'invoiceid' => (int) $record->invoiceid,
            'nextduedate' => (int) $host['nextduedate'],
            'domainstatus' => $host['domainstatus'],
            'suspendreason' => $host['suspendreason'],
            'serverid' => (int) $host['serverid'],
            'uid' => (int) $host['uid'],
        ];
        $response = $module === null
            ? app(Provision::class)->afterFlowPacketPaid($params['hostid'], ['capacity' => $params['capacity']])
            : $module->buyFlowPacket($params, $confirm);
        if (in_array($response['status'] ?? null, [200, '200', 'success'], true)) {
            return true;
        }

        return $this->deferResponse($record, $response, 'Local flow packet delivery failed');
    }

    private function reservePaidFlow(object $record): bool
    {
        return DB::transaction(function () use ($record): bool {
            $reserved = DB::table('dcim_flow_packet')->where('id', $record->relid)
                ->where(fn ($packet) => $packet->where('stock', '<=', 0)->orWhereColumn('sale_times', '<', 'stock'))
                ->increment('sale_times');
            if ($reserved !== 1) {
                return false;
            }
            if (!$this->setProgress($record->id, ['stock_reserved' => 1])) {
                throw new RuntimeException('Unable to record DCIM stock reservation');
            }

            return true;
        });
    }

    private function deferResponse(object $record, mixed $response, string $reason): bool
    {
        $status = $response['status'] ?? null;
        $httpCode = (int) ($response['http_code'] ?? 0);
        $message = $response['msg'] ?? '';
        $explicitRejection = ($status === 'error' || (is_numeric($status) && $status >= 400 && $status < 500))
            && !in_array((int) $status, [408, 409], true) && !in_array($httpCode, [408, 409], true)
            && $httpCode < 500 && !($response['uncertain'] ?? false)
            && !(is_string($message) && str_contains($message, 'CURL ERROR:'));

        return $this->defer($record, $reason, $explicitRejection ? self::PENDING : self::REVIEW);
    }

    private function defer(object $record, string $reason, string $state = self::PENDING): bool
    {
        if ($this->setProgress($record->id, ['delivery_status' => $state])) {
            Log::warning('DCIM add-on delivery deferred', [
                'invoice_id' => $record->invoiceid, 'host_id' => $record->hostid, 'status' => $state, 'reason' => $reason,
            ]);
        }

        return false;
    }

    private function setProgress(int $recordId, array $changes): bool
    {
        return DB::table('dcim_buy_record')->where('id', $recordId)->where('delivery_status', self::PROCESSING)
            ->update($changes) === 1;
    }
}
