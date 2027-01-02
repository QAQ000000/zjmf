<?php

namespace App\Services\Billing\Home;

use Illuminate\Support\Facades\DB;

/** Related display data for an already selected set of customer invoices. */
final class CreditStatementDetails
{
    public function read(array $invoiceIds, int $uid, ?array $gateways = null): array
    {
        $invoiceIds = array_values(array_unique(array_map('intval', $invoiceIds)));
        if ($invoiceIds === []) {
            return [];
        }
        $details = array_fill_keys($invoiceIds, ['detail' => null, 'invoice_items' => [], 'accounts' => []]);
        $types = config('invoice_type');
        $items = DB::table('invoice_items')->selectRaw('invoice_id,type,description,description2,amount,type as type_zh,rel_id')
            ->whereIntegerInRaw('invoice_id', $invoiceIds)->where('uid', $uid)->orderByDesc('rel_id')->get()
            ->map(static fn ($row) => (array) $row)->all();
        foreach ($this->projectItems($items) as $item) {
            $invoiceId = $item['invoice_id'];
            unset($item['invoice_id']);
            $item['type_zh'] = $types[$item['type']] ?? '';
            $details[$invoiceId]['invoice_items'][] = $item;
        }

        $titles = [];
        foreach ($gateways ?? gateway_list1() as $gateway) {
            $titles[$gateway['name']] ??= $gateway['title'];
        }
        $accounts = DB::table('accounts')->select('invoice_id', 'id', 'pay_time', 'gateway', 'trans_id', 'amount_in', 'amount_out', 'fees')
            ->whereIntegerInRaw('invoice_id', $invoiceIds)->where('delete_time', 0)->get();
        foreach ($accounts as $row) {
            $row = (array) $row;
            $invoiceId = $row['invoice_id'];
            unset($row['invoice_id']);
            $row['gateway'] = $titles[$row['gateway']] ?? $row['gateway'];
            $details[$invoiceId]['accounts'][] = $row;
        }
        $this->appendCreditHistory($details, $invoiceIds, $uid);

        return $details;
    }

    private function projectItems(array $items): array
    {
        if ($items === []) {
            return [];
        }
        $hostIds = array_values(array_unique(array_column($items, 'rel_id')));
        $hosts = DB::table('host as h')->leftJoin('products as p', 'h.productid', '=', 'p.id')
            ->whereIntegerInRaw('h.id', $hostIds)->get(['h.id', 'h.productid', 'p.groupid'])
            ->mapWithKeys(static fn ($row) => [$row->id => (array) $row])->all();
        $productIds = [];
        $fieldHostIds = [];
        foreach ($items as $item) {
            if ($item['type'] === 'host' && isset($hosts[$item['rel_id']])) {
                $productIds[] = (int) $hosts[$item['rel_id']]['productid'];
                $fieldHostIds[] = (int) $item['rel_id'];
            }
        }
        $fields = $productIds === [] ? collect() : DB::table('customfields')->where('type', 'product')
            ->whereIntegerInRaw('relid', array_unique($productIds))->where('showorder', '<>', 0)
            ->get(['id', 'relid', 'fieldname'])->groupBy('relid');
        $values = [];
        if ($fields->isNotEmpty()) {
            $fieldIds = $fields->flatten(1)->pluck('id')->all();
            $rows = DB::table('customfieldsvalues')->whereIntegerInRaw('fieldid', $fieldIds)
                ->whereIntegerInRaw('relid', array_unique($fieldHostIds))->orderBy('id')->get(['fieldid', 'relid', 'value']);
            foreach ($rows as $row) {
                if (!array_key_exists($row->fieldid, $values[$row->relid] ?? [])) {
                    $values[$row->relid][$row->fieldid] = $row->value;
                }
            }
        }
        foreach ($items as &$item) {
            $host = $hosts[$item['rel_id']] ?? null;
            $item['groupid'] = ($host['groupid'] ?? 0) ?: 1;
            $item['hid'] = $host['id'] ?? 0;
            if ($item['type'] !== 'host' || $host === null) {
                continue;
            }
            $lines = [];
            foreach ($fields->get($host['productid'], []) as $field) {
                $lines[] = $field->fieldname.'='.($values[$host['id']][$field->id] ?? '');
            }
            $item['description'] = (!empty($item['description2']) ? $item['description2'] : $item['description'])
                ."\n".implode("\n", $lines);
        }
        unset($item);

        return $items;
    }

    private function appendCreditHistory(array &$details, array $invoiceIds, int $uid): void
    {
        // Legacy entries can lack relid/invoice_id. Match their final invoice number,
        // then validate the original description suffix before attaching the row.
        $rows = DB::table('credit')->where('uid', $uid)
            ->whereIntegerInRaw(DB::raw("CAST(SUBSTRING_INDEX(description, '#', -1) AS UNSIGNED)"), $invoiceIds)
            ->where(static function ($query): void {
                $query->where('description', 'like', '%Credit Applied to Invoice #%')
                    ->orWhere('description', 'like', '%Credit Removed from Invoice #%')
                    ->orWhere('description', 'like', '%Credit Applied to Renew Invoice #%');
            })->get(['id', 'create_time as pay_time', 'amount as amount_in', 'description as gateway']);
        foreach ($rows as $row) {
            $row = (array) $row;
            if (!preg_match('/Credit (?:Applied to (?:Renew )?Invoice|Removed from Invoice) #([0-9]+)$/iD', $row['gateway'], $match)
                || !isset($details[$match[1]])) {
                continue;
            }
            $invoiceId = $match[1];
            $labels = [
                'Credit Applied to Invoice #'.$invoiceId => 'CREDITLIMIT_CREDIT_APPLIED',
                'Credit Removed from Invoice #'.$invoiceId => 'CREDITLIMIT_CREDIT_REMOVED',
                'Credit Applied to Renew Invoice #'.$invoiceId => 'CREDITLIMIT_CREDIT_APPLIED_RENEW',
            ];
            $row['gateway'] = isset($labels[$row['gateway']]) ? lang($labels[$row['gateway']]) : null;
            $row['id'] = '';
            $row['trans_id'] = '';
            $row['fees'] = '';
            $details[$invoiceId]['accounts'][] = $row;
        }
    }
}
