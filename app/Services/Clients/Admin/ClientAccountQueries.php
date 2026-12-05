<?php

namespace App\Services\Clients\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ClientAccountQueries
{
    public function accountPage(array $filters, ?array $clientScope, int $page, int $limit, string $order, string $sort): array
    {
        $range = [
            $this->timestamp(($filters['start_time'] ?? 0) ?: 0),
            $this->timestamp(($filters['end_time'] ?? '') ?: '2147483647'),
        ];
        $query = DB::table('accounts as a')
            ->leftJoin('orders as o', 'o.invoiceid', '=', 'a.invoice_id')
            ->leftJoin('host as h', 'h.orderid', '=', 'o.id')
            ->leftJoin('clients as c', 'c.id', '=', 'a.uid')
            ->leftJoin('currencies as cu', 'cu.code', '=', 'a.currency');
        $query->where(static function (Builder $query) use ($filters): void {
            $query->where('a.delete_time', 0);
            foreach (['uid' => 'a.uid', 'hid' => 'h.id'] as $filter => $column) {
                if (!empty($filters[$filter])) {
                    $query->where($column, $filters[$filter]);
                }
            }
            $amount = $filters['amount'] ?? null;
            $type = $filters['show'] ?? null;
            if (in_array($type, ['amount_in', 'amount_out', 'fees'], true)) {
                if (!empty($amount)) {
                    $query->where("a.$type", $amount);
                }
                $query->where("a.$type", '>', 0);
            }
            if (!empty($amount)) {
                $query->where('a.amount_in', $amount)->orWhere('a.amount_out', $amount);
            }
            foreach (['trans_id', 'description'] as $field) {
                if (!empty($filters[$field])) {
                    $query->where("a.$field", 'like', '%' . $filters[$field] . '%');
                }
            }
            if (!empty($filters['gateway'])) {
                $query->where('a.gateway', $filters['gateway']);
            }
        });
        if ($clientScope !== null) {
            $query->whereIn('c.id', $clientScope);
        }
        // The list displays payment dates. Its total historically filters creation dates.
        $count = (clone $query)->whereBetween('a.create_time', $range)->count('a.id');
        $this->order($query, $order === 'username' ? 'c.username' : "a.$order", $sort);
        $rows = self::rows($query->whereBetween('a.pay_time', $range)->forPage(max(1, $page), $limit)->select(
            'a.id', 'c.id as uid', 'c.sale_id', 'c.username', 'a.currency', 'cu.prefix', 'cu.suffix', 'a.pay_time',
            'a.update_time', 'a.gateway', 'a.description', 'a.amount_in', 'a.fees', 'a.amount_out', 'a.trans_id',
        ));

        return [$count, $rows];
    }

    public function accountTotalsByCurrency(mixed $uid): array
    {
        $query = DB::table('accounts')->where('delete_time', 0);
        if (!empty($uid)) {
            $query->where('uid', $uid);
        }
        $query->groupBy('currency')->selectRaw('currency, SUM(amount_in) AS amount_in, SUM(amount_out) AS amount_out, SUM(fees) AS fees');

        return array_column(self::rows($query), null, 'currency');
    }

    private function timestamp(int|string $value): int|false
    {
        return is_numeric($value) ? (int) $value : strtotime($value);
    }

    private function order(Builder $query, string $column, ?string $direction): void
    {
        // Keep accepting quoted identifiers and directions accepted by the previous builder.
        $identifier = '[A-Za-z_][A-Za-z0-9_]*';
        $identifier = "(?:$identifier|`$identifier`)";
        if (preg_match("/\A($identifier(?:\.$identifier)?)\z/", trim($column), $match)) {
            $query->orderBy(str_replace('`', '', $match[1]), strtolower(trim($direction ?? '')) === 'desc' ? 'desc' : 'asc');
        }
    }

    private static function rows(Builder $query): array
    {
        return $query->get()->map(static fn (object $row): array => (array) $row)->all();
    }
}
