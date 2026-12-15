<?php

namespace App\Services\Clients\Admin;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class CreditLimitDirectory
{
    public function listing(array $params): array
    {
        $page = !empty($params["page"]) ? intval($params["page"]) : config("page");
        $limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
        $order = !empty($params["order"]) ? trim($params["order"]) : "id";
        $sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
        $month = strtotime(date("Y-m"));
        $now = time();
        $clients = DB::table('clients as a')->leftJoin('currencies as b', 'a.currency', '=', 'b.id')
            ->whereExists(static function (Builder $history): void {
                $history->selectRaw('1')->from('invoices')->whereColumn('invoices.uid', 'a.id')
                    ->where('is_delete', 0)->where('delete_time', 0)
                    ->where(static fn (Builder $invoices) => $invoices->where('type', 'credit_limit')
                        ->orWhere(static fn (Builder $settled) => $settled->where('use_credit_limit', 1)
                            ->whereIn('status', ['Paid', 'Refunded'])));
            });
        if (!empty($params['keywords'])) {
            $clients->where(function ($query) use ($params): void {
                $keyword = '%'.trim($params['keywords']).'%';
                $query->where('a.username', 'like', $keyword)->orWhere('a.email', 'like', $keyword)->orWhere('a.phonenumber', 'like', $keyword);
            });
        }
        $status = !empty($params['payment_status']) ? trim($params['payment_status']) : '';
        if ($status !== '') {
            $matching = DB::table('invoices')->select('uid')->where('type', 'credit_limit')->where('create_time', '>=', $month)->where('is_delete', 0);
            if (in_array($status, ['Prepayment', 'Paid'], true)) {
                $matching->where('status', 'Paid')->where('credit_limit_prepayment', $status === 'Prepayment' ? 1 : 0);
            } elseif (in_array($status, ['Unpaid', 'Overdue'], true)) {
                $matching->where('status', 'Unpaid')->where('due_time', $status === 'Unpaid' ? '>' : '<=', $now);
            } else {
                $matching->whereRaw('1 = 0');
            }
            $clients->whereIn('a.id', $matching);
        }
        $total = (clone $clients)->count();
        $derivedSort = in_array($order, ['amount_to_be_settled', 'credit_limit_unpaid', 'credit_limit_balance', 'payment_status'], true);
        $scope = (clone $clients)->select('a.id');
        if (!$derivedSort) {
            $scope->orderBy('a.'.$order, $sort)->forPage(max(1, $page), $limit);
        }
        $totals = DB::table('invoices')->joinSub($scope, 'selected_clients', 'selected_clients.id', '=', 'invoices.uid')->select('uid')->where('is_delete', 0)
            ->selectRaw("SUM(CASE WHEN status = 'Paid' AND use_credit_limit = 1 AND invoice_id = 0 THEN total ELSE 0 END) AS settled,
                SUM(CASE WHEN type = 'credit_limit' AND status = 'Unpaid' THEN total ELSE 0 END) AS unpaid")->groupBy('uid');
        $latest = DB::table('invoices')->select('id')->whereColumn('uid', 'a.id')->where('type', 'credit_limit')
            ->where('create_time', '>=', $month)->where('is_delete', 0)->orderBy('create_time', 'desc')->limit(1);
        $ties = $this->latestTies($scope, $month);
        $latestSql = '('.$latest->toSql().')';
        $latestBindings = $latest->getBindings();
        if ($ties !== []) {
            $cases = [];
            $bindings = [];
            foreach ($ties as $uid => $invoiceId) {
                $cases[] = 'WHEN ? THEN ?';
                array_push($bindings, $uid, $invoiceId);
            }
            $latestSql = 'CASE '.$clients->getGrammar()->wrap('a.id').' '.implode(' ', $cases).' ELSE '.$latestSql.' END';
            $latestBindings = [...$bindings, ...$latestBindings];
        }
        $clients->leftJoinSub($totals, 'credit_totals', 'credit_totals.uid', '=', 'a.id')
            ->leftJoin('invoices as bill', function ($join) use ($latestSql, $latestBindings): void {
                $join->on('bill.id', '=', DB::raw($latestSql))->addBinding($latestBindings);
            });
        $wrap = $clients->getGrammar()->wrap(...);
        $settled = 'COALESCE('.$wrap('credit_totals.settled').', 0)';
        $unpaid = 'COALESCE('.$wrap('credit_totals.unpaid').', 0)';
        $payment = 'CASE WHEN '.$wrap('bill.id')." IS NULL THEN '' WHEN BINARY ".$wrap('bill.status')." = 'Paid' THEN CASE WHEN ".$wrap('bill.credit_limit_prepayment')." = 1 THEN 'Prepayment' ELSE 'Paid' END WHEN ".$wrap('bill.due_time')." > $now THEN 'Unpaid' WHEN ".$wrap('bill.due_time')." < $now THEN 'Overdue' END";
        $derived = ['amount_to_be_settled' => $settled, 'credit_limit_unpaid' => $unpaid,
            'credit_limit_balance' => 'GREATEST('.$wrap('a.credit_limit')." - ($settled + $unpaid), 0)", 'payment_status' => $payment];
        $clients->select(['a.id', 'a.username', 'a.phonenumber', 'a.email', 'a.is_open_credit_limit', 'a.credit_limit', 'b.prefix', 'b.suffix'])
            ->selectRaw("$settled AS settled, $unpaid AS unpaid, $payment AS payment_status");
        if (isset($derived[$order])) {
            // array_multisort used ascending row IDs to break equal derived values, regardless of primary direction.
            $clients->orderByRaw($derived[$order].($sort === 'desc' ? ' DESC' : ' ASC'))->orderBy('a.id');
        } else {
            $clients->orderBy('a.'.$order, $sort);
        }
        $list = $clients->forPage(max(1, $page), $limit)->get()->map(static function ($row): array {
            $value = (array) $row;
            $unpaid = $value['unpaid'];
            unset($value['settled'], $value['unpaid'], $value['payment_status']);
            $value['amount_to_be_settled'] = number_format($row->settled, 2, '.', '');
            $value['credit_limit_unpaid'] = number_format($unpaid, 2, '.', '');
            $value['credit_limit_used'] = number_format($value['amount_to_be_settled'] + $unpaid, 2, '.', '');
            $value['credit_limit_balance'] = number_format(max($value['credit_limit'] - $value['credit_limit_used'], 0), 2, '.', '');
            if ($row->payment_status !== null) {
                $value['payment_status'] = $row->payment_status;
            }
            return $value;
        })->all();
        return compact('total', 'list');
    }

    private function latestTies(Builder $scope, int $month): array
    {
        $latestTimes = DB::table('invoices')->joinSub($scope, 'selected_clients', 'selected_clients.id', '=', 'invoices.uid')
            ->where('type', 'credit_limit')->where('create_time', '>=', $month)->where('is_delete', 0)
            ->select('uid')->selectRaw('MAX(create_time) AS latest_time')->groupBy('uid');
        $uids = DB::table('invoices as i')->joinSub($latestTimes, 'latest', function ($join): void {
            $join->on('i.uid', '=', 'latest.uid')->on('i.create_time', '=', 'latest.latest_time');
        })->where('i.type', 'credit_limit')->where('i.is_delete', 0)->select('i.uid')
            ->groupBy('i.uid')->havingRaw('COUNT(*) > 1')->pluck('i.uid')->all();
        $ids = [];
        foreach (array_chunk($uids, 500) as $chunk) {
            $batch = null;
            foreach ($chunk as $uid) {
                // Projection width changes MySQL filesort tie selection. Keep the old SELECT * and LIMIT.
                $query = DB::table('invoices')->where('type', 'credit_limit')->where('create_time', '>=', $month)
                    ->where('is_delete', 0)->where('uid', $uid)->orderBy('create_time', 'desc')->limit(1);
                $batch = $batch === null ? $query : $batch->unionAll($query);
            }
            foreach ($batch->get() as $invoice) {
                $ids[$invoice->uid] = $invoice->id;
            }
        }
        return $ids;
    }
}
