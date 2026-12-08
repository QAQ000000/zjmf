<?php

namespace App\Services\Admin\Reports;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProductIncomeReport
{
    public function read(array $params): array
    {
        $year = !empty($params['year']) ? $params['year'] : date('Y');
        $month = !empty($params['month']) ? $params['month'] : date('m');
        $start = strtotime($year.'-'.$month.'-01');
        $end = strtotime($year.'-'.$month.'-'.date('t', $start).' 23:59:59');
        $currency = (array) DB::table('currencies')->where('default', 1)->first();
        $groups = \App\Support\ThinkDbBridge::name('product_groups')->where('hidden', 0)->field('id,name')
            ->order('order', 'ASC')->page(input('get.page', 1, 'int'))->limit(input('get.limit', 50, 'int'))->select()->toArray();
        $count = DB::table('product_groups')->where('hidden', 0)->count();
        if ($groups) {
            $products = DB::table('products')->where('hidden', 0)->whereIntegerInRaw('gid', array_column($groups, 'id'))
                ->orderByDesc('create_time')->orderByDesc('order')->get(['id', 'name', 'gid']);
            $income = $products->isEmpty() ? [] : $this->income($products->pluck('id')->all(), $start, $end);
            $byGroup = [];
            foreach ($products as $product) {
                $row = ['id' => $product->id, 'name' => $product->name] + $income[$product->id];
                foreach (['new_order', 'renew_order'] as $kind) {
                    $row[$kind.'_prefix'] = $currency['prefix'] ?? null;
                    $row[$kind.'_suffix'] = $currency['suffix'] ?? null;
                }
                $byGroup[$product->gid][] = $row;
            }
            foreach ($groups as &$group) {
                $group['products'] = $byGroup[$group['id']] ?? [];
            }
            unset($group);
        }
        $year = \App\Support\ThinkDbBridge::name('orders')->alias('o')->join('invoices i', 'i.id=o.invoiceid')
            ->where('i.status', 'Paid')->where('i.delete_time', 0)->order('i.create_time', 'asc')
            ->group('year')->fieldRaw("FROM_UNIXTIME(i.create_time,'%Y') as year")->value('year');
        $years = [];
        $nowYear = date('Y');
        if ($year) {
            for ($value = $year; $value <= $nowYear; $value++) {
                $years[] = ['label' => $value.'年', 'value' => $value];
            }
        } else {
            $years[] = ['label' => $nowYear.'年', 'value' => $nowYear];
        }

        return ['status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'years' => $years, 'groups_count' => $count, 'data' => $groups];
    }

    private function matchedItems(array $productIds, int $start, int $end, bool $renewal): Builder
    {
        $query = DB::table('host as h')->join('invoice_items as im', 'im.rel_id', '=', 'h.id')
            ->join('invoices as i', 'i.id', '=', 'im.invoice_id')->whereIntegerInRaw('h.productid', $productIds)
            ->whereBetween('i.paid_time', [$start, $end])->where('i.type', $renewal ? 'renew' : 'product');

        return $renewal ? $query->where('i.status', 'Paid')->where('im.type', 'renew')
            : $query->whereIn('i.status', ['Paid', 'Refunded']);
    }

    private function income(array $productIds, int $start, int $end): array
    {
        $newItems = $this->matchedItems($productIds, $start, $end, false);
        $renewItems = $this->matchedItems($productIds, $start, $end, true);
        $grammar = DB::connection()->getQueryGrammar();
        $itemAmount = $grammar->wrap('im.amount');
        $hostId = $grammar->wrap('h.id');
        $itemId = $grammar->wrap('im.id');
        $new = (clone $newItems)->groupBy('h.productid')->select('h.productid')
            ->selectRaw("SUM($itemAmount) AS amount, COUNT(DISTINCT $hostId) AS num")->get()->keyBy('productid');
        $renew = (clone $renewItems)->groupBy('h.productid')->select('h.productid')
            ->selectRaw("COUNT(DISTINCT $itemId) AS num")->get()->keyBy('productid');
        // Deduplicate identities, not amounts. A shared invoice historically counts once for each matching product.
        $newInvoices = $newItems->select('h.productid', 'i.id as invoice_id')->distinct();
        $renewInvoices = $renewItems->select('h.productid', 'i.id as invoice_id')->distinct();
        $newRefunds = $this->refunds($newInvoices);
        $renewRefunds = $this->refunds($renewInvoices);
        $creditAmount = $grammar->wrap('c.amount');
        $creditRefunds = DB::table('credit as c')->joinSub($newInvoices, 'matched', 'matched.invoice_id', '=', 'c.relid')
            ->where('c.description', 'like', '%Credit Removed from Invoice #%')->groupBy('matched.productid')
            ->select('matched.productid')->selectRaw("SUM($creditAmount) AS amount")->pluck('amount', 'productid');
        $subtotal = $grammar->wrap('i.subtotal');
        $renewAmounts = DB::table('invoices as i')->joinSub($renewInvoices, 'matched', 'matched.invoice_id', '=', 'i.id')
            ->groupBy('matched.productid')->select('matched.productid')->selectRaw("SUM($subtotal) AS amount")->pluck('amount', 'productid');
        $result = [];
        foreach ($productIds as $productId) {
            $newRow = $new->get($productId);
            $renewRow = $renew->get($productId);
            $newAmount = $newRow->amount ?? 0;
            if ($newRow) {
                // Keep legacy sum() numeric coercion and its implicit bcscale stage before the final cents subtraction.
                $refund = bcsub(($newRefunds[$productId] ?? 0) + 0, ($creditRefunds[$productId] ?? 0) + 0);
                $newAmount = bcsub($newAmount, $refund, 2);
            }
            $renewAmount = $renewRow ? bcsub(($renewAmounts[$productId] ?? 0) + 0, ($renewRefunds[$productId] ?? 0) + 0, 2) : 0;
            $result[$productId] = [
                'new_order_amount' => $newAmount, 'new_order_num' => $newRow->num ?? 0,
                'renew_order_amount' => $renewAmount, 'renew_order_num' => $renewRow->num ?? 0,
                'total_amount' => bcadd($renewAmount, $newAmount, 2),
            ];
        }

        return $result;
    }

    private function refunds(Builder $invoices): array
    {
        $amount = DB::connection()->getQueryGrammar()->wrap('a.amount_out');
        return DB::table('accounts as a')->joinSub($invoices, 'matched', 'matched.invoice_id', '=', 'a.invoice_id')
            ->where('a.refund', '>', 0)->groupBy('matched.productid')->select('matched.productid')
            ->selectRaw("SUM($amount) AS amount")->pluck('amount', 'productid')->all();
    }
}
