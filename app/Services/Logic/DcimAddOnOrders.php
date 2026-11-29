<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class DcimAddOnOrders
{
    public function buyFlowPacket(int $uid, int $hostId, int $packetId): array
    {
        $host = $this->host($uid, $hostId);
        if ($host === null) {
            return $this->failure(lang('ID_ERROR'));
        }
        if ($packetId <= 0 || !in_array($host['api_type'], ['normal', 'zjmf_api'], true)) {
            return $this->failure(lang('DCIM_GET_UPSTREAM_HEADER_ERROR'));
        }

        $supplierPacket = null;
        if ($host['api_type'] === 'zjmf_api') {
            $supplierPacket = $this->supplierPacket($host, $packetId);
            if ($supplierPacket === null) {
                return $this->failure(lang('DCIM_GET_UPSTREAM_HEADER_ERROR'));
            }
        }

        return $this->placeOrder(function () use ($uid, $hostId, $packetId, $host, $supplierPacket): array {
            $current = $this->lockedHost($uid, $hostId);
            if (!$this->sameTarget($host, $current)) {
                return $this->failure(lang('ID_ERROR'));
            }
            if ($supplierPacket === null && (float) $current['bwlimit'] <= 0) {
                return $this->failure(lang('DCIM_HOST_BWLIMIT'));
            }
            $packet = $supplierPacket ?? ThinkDbBridge::name('dcim_flow_packet')
                ->where('id', $packetId)->where('status', 1)->lock()->find();
            if ($packet === null || ($supplierPacket === null && (!$this->hasLocalEndpoint($current)
                || !in_array((string) $current['productid'], explode(',', (string) $packet['allow_products']), true)))) {
                return $this->failure(lang('DCIM_GET_UPSTREAM_HEADER_ERROR'));
            }
            $capacity = $this->positiveInteger($packet['capacity'] ?? null);
            $price = $this->price($packet['price'] ?? null, $supplierPacket === null ? null : $current);
            if ($price === null || $capacity === 0 || $capacity > 2147483647 || !is_string($packet['name'] ?? null)) {
                return $this->failure(lang('DCIM_GET_UPSTREAM_HEADER_ERROR'));
            }
            $reserved = $supplierPacket === null && (int) $packet['stock'] > 0;
            if (($supplierPacket !== null && (int) $packet['leave'] === 0) || ($reserved && !self::reserveFlowPacket($packetId))) {
                return $this->failure(lang('DCIM_FLOW_PACKET_LEAVE_ERROR'));
            }

            $description = '流量包订购，大小：'.$capacity.'Gb;'.$current['productname'].'('.$current['domain'].'),IP('.$current['dedicatedip'].')';

            return $this->writeOrder($current, 'flow_packet', $packetId, $packet['name'], $capacity, $price, $description, $reserved);
        });
    }

    public function buyReinstallTimes(int $uid, int $hostId): array
    {
        $host = $this->host($uid, $hostId);
        if (!$this->canBuyReinstall($host)) {
            return $this->failure(lang('ID_ERROR'), 'invalid_host');
        }

        $supplierPrice = null;
        if ($host['api_type'] === 'zjmf_api') {
            try {
                $response = HostDriverDispatcher::remote($host, '/dcim/check_reinstall', ['id' => $host['dcimid']]);
            } catch (Throwable $error) {
                report($error);
                $response = [];
            }
            $supplierPrice = in_array($response['status'] ?? null, [400, '400'], true)
                ? $this->price($response['price'] ?? null, $host) : null;
            if ($supplierPrice === null) {
                return $this->failure('不能购买次数', 'unavailable');
            }
        }

        return $this->placeOrder(function () use ($uid, $hostId, $host, $supplierPrice): array {
            $current = $this->lockedHost($uid, $hostId);
            if (!$this->sameTarget($host, $current) || !$this->canBuyReinstall($current)) {
                return $this->failure(lang('ID_ERROR'), 'invalid_host');
            }
            $price = $supplierPrice;
            if ($price === null) {
                $settings = ThinkDbBridge::name('dcim_servers')->where('serverid', $current['serverid'])->lock()->find();
                if (!$this->hasLocalEndpoint($current) || $settings === null) {
                    return $this->failure('不能购买次数', 'unavailable');
                }
                $auth = json_decode((string) $settings['auth'], true);
                if ($current['type'] === 'dcim' && $current['config_option1'] !== 'bms' && ($auth['reinstall'] ?? null) !== 'on') {
                    return $this->failure('没有权限', 'forbidden', 403);
                }
                $price = $this->price($settings['reinstall_price'] ?? null);
                if ((int) $settings['buy_times'] !== 1 || $price === null) {
                    return $this->failure('不能购买次数', 'unavailable');
                }
                $info = json_decode((string) $current['reinstall_info'], true);
                $date = is_string($info['date'] ?? null) ? strtotime($info['date']) : false;
                $used = $date !== false && $date >= strtotime('monday this week') ? (int) ($info['num'] ?? 0) : 0;
                $limit = (int) $settings['reinstall_times'];
                if ($limit <= 0 || $used < $limit + get_buy_reinstall_times($uid, $hostId)) {
                    return $this->failure('不需要购买次数', 'not_required');
                }
            }

            $orders = DB::table('dcim_buy_record as purchase')->join('invoices as invoice', 'invoice.id', '=', 'purchase.invoiceid')
                ->where('purchase.hostid', $hostId)->where('purchase.uid', $uid)->where('purchase.type', 'reinstall_times')
                ->where('invoice.uid', $uid)->where('invoice.type', 'zjmf_reinstall_times')
                ->where('invoice.delete_time', 0)->where('invoice.is_delete', 0);
            $existing = (clone $orders)->where('purchase.status', 0)->whereIn('invoice.status', InvoiceBalance::PAYABLE_STATUSES)
                ->where('invoice.payment_status', '<>', 'Paid')->orderByDesc('purchase.id')
                ->first(['purchase.invoiceid', 'purchase.delivery_driver', 'purchase.upstream_api_id', 'purchase.upstream_host_id']);
            if ($existing !== null) {
                if (($existing->delivery_driver !== '' && $existing->delivery_driver !== $current['api_type'])
                    || ((int) $existing->upstream_api_id > 0 && ($current['api_type'] !== 'zjmf_api'
                    || (int) $existing->upstream_api_id !== (int) $current['zjmf_api_id']))
                    || ((int) $existing->upstream_host_id > 0 && (int) $existing->upstream_host_id !== (int) $current['dcimid'])) {
                    return $this->failure('上游绑定已变更，请先取消之前的重装次数账单', 'pending_binding_changed');
                }

                return $this->success((int) $existing->invoiceid);
            }
            if ($orders->where('purchase.delivery_status', '<>', 'delivered')->where(function ($query) {
                $query->where('invoice.status', 'Paid')->orWhere('invoice.payment_status', 'Paid');
            })->exists()) {
                return $this->failure('已支付的重装次数正在发放', 'awaiting_delivery');
            }

            return $this->writeOrder($current, 'reinstall_times', 0, '重装次数', 1, $price, '购买重装次数');
        });
    }

    public static function reserveFlowPacket(int $packetId): bool
    {
        return DB::table('dcim_flow_packet')->where('id', $packetId)->where('status', 1)->where('stock', '>', 0)
            ->whereColumn('sale_times', '<', 'stock')->increment('sale_times') === 1;
    }

    private function host(int $uid, int $id): ?array
    {
        if ($uid <= 0 || $id <= 0) {
            return null;
        }
        $query = ThinkDbBridge::name('host')->alias('a')->leftJoin('products b', 'a.productid=b.id')
            ->field('a.*,b.name productname,b.upstream_price_type,b.upstream_price_value')
            ->where('a.id', $id)->where('a.uid', $uid)->whereIn('a.domainstatus', ['Active', 'Suspended']);

        return HostUpstreamBinding::project($query, 'a', 'b', array_keys(HostUpstreamBinding::FIELDS))->find();
    }

    private function lockedHost(int $uid, int $id): ?array
    {
        return ThinkDbBridge::name('host')->where('id', $id)->where('uid', $uid)->lock()->find() === null
            ? null : $this->host($uid, $id);
    }

    private function sameTarget(array $quoted, ?array $current): bool
    {
        return $current !== null && (int) $current['productid'] === (int) $quoted['productid']
            && HostUpstreamBinding::identity($current) === HostUpstreamBinding::identity($quoted)
            && $current['upstream_price_type'] === $quoted['upstream_price_type']
            && $current['upstream_price_value'] === $quoted['upstream_price_value'];
    }

    private function canBuyReinstall(?array $host): bool
    {
        return $host !== null && $host['domainstatus'] === 'Active' && $this->positiveInteger($host['dcimid']) > 0
            && in_array($host['type'], ['dcim', 'dcimcloud'], true) && in_array($host['api_type'], ['normal', 'zjmf_api'], true);
    }

    private function hasLocalEndpoint(array $host): bool
    {
        return !in_array($host['type'], ['dcim', 'dcimcloud'], true)
            || ((int) $host['serverid'] > 0 && $this->positiveInteger($host['dcimid']) > 0);
    }

    private function supplierPacket(array $host, int $packetId): ?array
    {
        $header = HostHeaderUpstream::zjmf($host);
        $packets = $header['dcim']['flowpacket'] ?? [];
        foreach (is_array($packets) ? $packets : [] as $packet) {
            if (is_array($packet) && $this->positiveInteger($packet['id'] ?? null) === $packetId
                && is_numeric($packet['leave'] ?? null)) {
                return $packet;
            }
        }

        return null;
    }

    private function positiveInteger(mixed $value): int
    {
        return is_int($value) || is_string($value)
            ? (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
    }

    private function price(mixed $value, ?array $host = null): ?string
    {
        if (!is_numeric($value) || !is_finite((float) $value) || (float) $value <= 0) {
            return null;
        }
        $amount = (float) $value;
        if (($host['upstream_price_type'] ?? null) === 'percent') {
            if (!is_numeric($host['upstream_price_value']) || (float) $host['upstream_price_value'] <= 0) {
                return null;
            }
            $amount *= (float) $host['upstream_price_value'] / 100;
        }
        $amount = round($amount, 2);

        return is_finite($amount) && $amount >= 0.01 && $amount <= 99999999.99
            ? number_format($amount, 2, '.', '') : null;
    }

    private function placeOrder(callable $purchase): array
    {
        try {
            $result = ThinkDbBridge::transaction($purchase);
        } catch (Throwable $error) {
            report($error);

            return $this->failure('生成支付账单失败，请稍后重试', 'write_failed');
        }
        if (isset($result['purchase'])) {
            $this->announce($result['purchase']);
            unset($result['purchase']);
        }

        return $result;
    }

    private function writeOrder(array $host, string $type, int $relId, string $name, int $capacity, string $price, string $description, bool $reserved = false): array
    {
        $invoice = add_custom_invoice([
            'uid' => $host['uid'], 'price' => $price, 'relid' => $host['id'], 'description' => $description, 'type' => 'zjmf_'.$type,
        ]);
        if (($invoice['status'] ?? null) !== 200 || ($invoice['invoiceid'] ?? 0) <= 0) {
            throw new RuntimeException('Unable to create DCIM add-on invoice');
        }
        $record = [
            'uid' => $host['uid'], 'name' => $name, 'type' => $type, 'price' => $price, 'capacity' => $capacity,
            'status' => 0, 'create_time' => time(), 'hostid' => $host['id'], 'invoiceid' => $invoice['invoiceid'],
            'relid' => $relId, 'stock_reserved' => (int) $reserved, 'delivery_driver' => $host['api_type'],
        ];
        if ($host['api_type'] === 'zjmf_api') {
            $record['upstream_api_id'] = (int) $host['zjmf_api_id'];
            $record['upstream_host_id'] = (int) $host['dcimid'];
        }
        if (ThinkDbBridge::name('dcim_buy_record')->insertGetId($record) <= 0) {
            throw new RuntimeException('Unable to create DCIM add-on purchase record');
        }

        return $this->success((int) $invoice['invoiceid']) + ['purchase' => $record];
    }

    private function announce(array $record): void
    {
        try {
            $lang = home_system_lang();
            if ($record['type'] === 'flow_packet') {
                $description = sprintf($lang['Dcim_home_buyFlowPacket'], $record['name'], $record['capacity'], $record['hostid'], $record['invoiceid']);
            } else {
                $description = sprintf($lang['Dcim_home_buyReinstallTimes'], $record['hostid'], $record['invoiceid']);
            }
            active_log_final($description, $record['uid'], 2, $record['hostid'], 2);

            if ($record['type'] === 'flow_packet') {
                hook('flow_packet_invoice_create', array_intersect_key($record, array_flip(['invoiceid', 'hostid', 'price', 'name', 'capacity']))
                    + ['flowpacketid' => $record['relid']]);
            }
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function success(int $invoiceId): array
    {
        return ['status' => 200, 'msg' => lang('DCIM_MAKE_PAY_SUCCESS'), 'data' => ['invoiceid' => $invoiceId]];
    }

    private function failure(string $message, ?string $reason = null, int $status = 400): array
    {
        return ['status' => $status, 'msg' => $message] + ($reason === null ? [] : ['reason' => $reason]);
    }
}
