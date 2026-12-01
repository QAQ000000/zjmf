<?php

namespace App\Services\Client;

use App\Services\Logic\Currencies;
use App\Services\Logic\GatewayDirectory;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class HostBilling
{
    public function listing(int $uid, int $hostId, int $page, int $limit): array
    {
        $items = static fn (): Builder => DB::table('invoice_items as ii')
            ->join('invoices as i', 'i.id', '=', 'ii.invoice_id')
            ->where('ii.rel_id', $hostId)->where('ii.uid', $uid)->where('i.uid', $uid)
            ->where('ii.delete_time', 0)->where('i.delete_time', 0)->where('i.is_delete', 0)
            ->whereIn('ii.type', ['host', 'renew', 'upgrade']);
        // Every hand-written column reference needs the real table prefix; the
        // query builder only prefixes table names it generates itself.
        $accounts = $items()->join('accounts as a', 'a.invoice_id', '=', 'i.id')
            ->where('a.uid', $uid)->where('a.delete_time', 0)
            ->selectRaw(implode(', ', [
                "'account' as source",
                db_alias('a.id').' as record_id',
                db_alias('ii.id').' as item_id',
                db_alias('i.id').' as invoice_id',
                db_alias('a.trans_id'),
                db_alias('a.pay_time'),
                db_alias('a.gateway'),
                db_alias('a.refund'),
                db_alias('a.amount_out'),
                db_alias('ii.type'),
                db_alias('ii.amount').' as amount_in',
            ]));
        $credit = $items()->join('credit as c', 'c.relid', '=', 'i.id')->where('c.uid', $uid)
            ->where(static fn (Builder $query) => $query->where('c.description', 'like', 'Credit Applied to Invoice #%')
                ->orWhere('c.description', 'like', 'Credit Removed from Invoice #%')
                ->orWhere('c.description', 'like', 'Credit Applied to Renew Invoice #%'))
            ->selectRaw(implode(', ', [
                "'credit' as source",
                db_alias('c.id').' as record_id',
                db_alias('ii.id').' as item_id',
                db_alias('i.id').' as invoice_id',
                db_alias('c.id').' as trans_id',
                db_alias('c.create_time').' as pay_time',
                db_alias('c.description').' as gateway',
                '0 as refund',
                '0 as amount_out',
                db_alias('ii.type'),
                db_alias('ii.amount').' as amount_in',
            ]));
        $query = DB::query()->fromSub($accounts->unionAll($credit), 'payments');
        $total = (clone $query)->count();
        $gateways = array_column(app(GatewayDirectory::class)->listWithoutIcons(0), 'title', 'name');
        $list = $query->orderByDesc('pay_time')->orderByDesc('record_id')->orderBy('source')->orderBy('item_id')
            ->forPage($page, $limit)->get()->map(static function (object $record) use ($gateways): array {
                $row = (array) $record;
                $row['type_label'] = ['host' => '产品', 'renew' => '续费', 'upgrade' => '升降级'][$row['type']];
                $row['gateway'] = $row['source'] === 'credit'
                    ? (str_starts_with($row['gateway'], 'Credit Removed') ? '移除余额' : '余额支付')
                    : ($gateways[$row['gateway']] ?? $row['gateway']);
                $row['amount_in'] = (string) $row['amount_in'];
                $row['amount_out'] = (string) $row['amount_out'];

                return $row;
            })->all();

        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit,
            'currency' => app(Currencies::class)->getUserCurrency($uid)];
    }
}
