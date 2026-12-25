<?php

namespace App\Services\Logic;

use App\Services\Upgrades\AdminConfigurationTask;
use Illuminate\Support\Facades\DB;

final class RunMapRetry
{
    private const REVIEW = ['status' => 400, 'msg' => '任务与原付款、实例或配置无法唯一核对，请人工核查'];

    public function retry(array $record, array $state): array
    {
        $id = (int) $record['host_id'];
        $type = (int) $record['active_type'];
        $host = HostUpstreamBinding::forHost($id);
        if (! $host || (int) $host['uid'] !== (int) $record['user_id']) {
            return self::REVIEW;
        }
        if (isset($state['admin_configuration'])) {
            return $type === 6 && ! isset($state['paid_operation_id']) && ! isset($state['upgrade_id']) ? app(AdminConfigurationTask::class)->retry($record) : self::REVIEW;
        }
        if (array_key_exists('paid_operation_id', $state)) {
            $item = ClientHostDetails::positiveId($state['paid_operation_id']);
            $args = $state['arguments'] ?? null;
            if (! $item || ! is_array($args) || isset($state['legacy']) || isset($state['upgrade_id'])
                || (new RunMap)->records($id, $type, $item)->getBuilder()->limit(2)->pluck('id')->map(static fn ($task) => (int) $task)->all() !== [(int) $record['id']]) {
                return self::REVIEW;
            }
            if ($type === 6) {
                return $this->upgrade($host, $item, $args);
            }
            if (array_diff_key($args, array_flip(['balance_renewal_dispatch_id', 'binding', 'uncertain']))
                || isset($state['finance_upgrade']) || isset($state['dcim_upgrade'])
                || ((int) $record['from_type'] === 400 && ! PaidUpstreamRenewal::tracks($host))) {
                return self::REVIEW;
            }

            return $this->renew($id, $item, $args);
        }
        if ($type === 5 && (int) $record['from_type'] === 400 && array_is_list($state) && count($state) === 1 && ClientHostDetails::positiveId($state[0]) === $id) {
            return $this->legacyRenewal($host, (int) $record['create_time']);
        }
        if ($type === 6 && isset($state['upgrade_id'], $state['legacy']) && ! isset($state['arguments'])) {
            return $this->legacyUpgrade($host, $state['legacy'], ClientHostDetails::positiveId($state['upgrade_id']));
        }
        if ($type === 6 && array_is_list($state)) {
            $ids = DB::table('upgrades')->where('relid', $id)->where('uid', $host['uid'])
                ->where('paid', 'Y')->where('status', 'Pending')->limit(2)->pluck('id');
            if ($ids->count() === 1) {
                return $this->legacyUpgrade($host, $state, (int) $ids->first());
            }
        }

        return self::REVIEW;
    }

    private function legacyRenewal(array $host, int $created): array
    {
        if (! PaidUpstreamRenewal::tracks($host)) {
            return self::REVIEW;
        }
        $id = (int) $host['id'];
        $candidates = DB::table('invoice_items as item')->join('invoices as i', 'i.id', '=', 'item.invoice_id')
            ->join('renew_cycle as c', 'c.relid', '=', 'item.id')
            ->where('item.type', 'renew')->where('item.rel_id', $id)->where('item.uid', $host['uid'])
            ->whereColumn('i.uid', 'item.uid')->where('item.delete_time', 0)->where('i.delete_time', 0)
            ->where('i.is_delete', 0)->where('i.status', 'Paid')->where('c.paid', 'Y')->where('c.status', 'Pending')
            ->where('c.delete_time', 0)->limit(2)->get(['item.id', 'item.invoice_id', 'c.new_cycle', 'i.paid_time']);
        if ($candidates->count() !== 1) {
            return self::REVIEW;
        }
        $line = $candidates->first();
        if ((int) $line->paid_time > $created) {
            return self::REVIEW;
        }
        $item = (int) $line->id;
        $purchase = DB::table('paid_upstream_renewals')->where('invoice_item_id', $item)->where('host_id', $id)
            ->where('cycle', $line->new_cycle)->where('supplier_invoice_id', '>', 0)
            ->whereIn('state', ['invoice_ready', 'paying', 'payment_rejected', 'paid_pending', 'completed'])->first();
        if (! $purchase || $purchase->binding !== PaidUpstreamRenewal::binding($host)) {
            return self::REVIEW;
        }
        $dispatches = DB::table('paid_invoice_dispatches')->where('invoice_id', $line->invoice_id)
            ->where('operation', 'balance_renewal')->limit(2)->get(['id', 'paid_time']);
        if ($dispatches->count() > 1 || ($dispatches->isNotEmpty() && (int) $dispatches->first()->paid_time !== (int) $line->paid_time)) {
            return self::REVIEW;
        }
        $dispatch = $dispatches->first()?->id;

        return $this->renew($id, $item, $dispatch ? ['balance_renewal_dispatch_id' => $dispatch] : []);
    }

    private function renew(int $id, int $item, array $args): array
    {
        if (array_key_exists('balance_renewal_dispatch_id', $args)) {
            $dispatch = ClientHostDetails::positiveId($args['balance_renewal_dispatch_id']);
            $invoices = new Invoices;
            $invoices->is_admin = true;

            return $dispatch ? $invoices->retryBalanceRenewal($dispatch, $item, $id) : self::REVIEW;
        }
        $renew = new Renew;
        $renew->is_admin = true;

        return $renew->completePaidRenewal($item, $id);
    }

    private function legacyUpgrade(array $host, mixed $legacy, int $item): array
    {
        $id = (int) $host['id'];
        if (! $item || ! is_array($legacy) || ! array_is_list($legacy) || count($legacy) !== 4
            || ClientHostDetails::positiveId($legacy[0]) !== $id) {
            return self::REVIEW;
        }
        $map = new RunMap;
        $original = $map->findRecord($id, 6, $item);
        $state = json_decode($original['active_type_param'] ?? '{}', true);
        if ($map->records($id, 6, $item)->count() !== 1 || empty($state['finance_upgrade']['order_id'])
            || ($state['arguments'] ?? null) !== array_slice($legacy, 1)) {
            return self::REVIEW;
        }

        return $this->upgrade($host, $item, $state['arguments']);
    }

    private function upgrade(array $host, int $item, array $args): array
    {
        if (! array_is_list($args) || count($args) !== 3 || ! is_array($args[0])
            || ! in_array($args[1], [0, 1], true) || ! in_array($args[2], [0, 1], true)) {
            return self::REVIEW;
        }
        $id = (int) $host['id'];
        $type = $args[1] ? 'configoptions' : 'product';
        if (($args[1] && $args[2]) || ! DB::table('upgrades')->where('id', $item)->where('relid', $id)
            ->where('uid', $host['uid'])->where('type', $type)->where('paid', 'Y')->where('status', 'Pending')->exists()) {
            return self::REVIEW;
        }

        return (new Upgrade)->completePaidUpgrade($item, $id, true);
    }
}
