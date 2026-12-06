<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

class AffiliateCommissionCalculator
{
    private const RULES = [
        'product' => ['affiliate_enabled', 'affiliate_bates', 'affiliate_type'],
        'product2' => ['affiliate_is_reorder', 'affiliate_reorder', 'affiliate_reorder_type'],
        'renew' => ['affiliate_is_renew', 'affiliate_renew', 'affiliate_renew_type'],
    ];

    private const PURCHASE_ITEMS = ['host', 'setup', 'promo', 'discount'];

    private const RENEWAL_ITEMS = ['renew', 'promo', 'discount'];

    private const BATCH_SIZE = 500;

    public function calculateRows(array $rows, array $ladder, int $affiliateUid, bool $withItems = false): array
    {
        if ($rows === []) {
            return [];
        }

        $settings = $this->settings();
        $affiliate = $this->affiliateSettings($affiliateUid);
        $result = [];
        foreach (array_chunk($rows, self::BATCH_SIZE) as $chunk) {
            $chunk = $this->purchaseTypes($chunk);
            $batch = $this->batchInputs($chunk, $settings, $affiliate, $withItems);
            foreach ($chunk as $invoice) {
                $result[] = $this->projectInvoice($invoice, $ladder, $settings, $affiliate, $withItems, batch: $batch);
            }
        }

        return $result;
    }

    public function calculateInvoice(array $invoice, array $ladder, int $affiliateUid, bool $withItems = false, ?array $refundTotals = null): array
    {
        return $this->projectInvoice($invoice, $ladder, $this->settings(), $this->affiliateSettings($affiliateUid), $withItems, $refundTotals);
    }

    private function projectInvoice(array $invoice, array $ladder, array $settings, array $affiliate, bool $withItems, ?array $refundTotals = null, ?array $batch = null): array
    {
        $invoiceId = (int) ($invoice['invoiceid'] ?? 0);
        $type = $batch === null
            ? $this->purchaseType($invoice['type'] ?? '', (int) ($invoice['uid'] ?? 0), (int) ($invoice['create_time'] ?? 0), $invoiceId)
            : (string) ($invoice['type'] ?? '');
        $invoice['type'] = $type;
        $approved = ($invoice['is_aff'] ?? 0) == 1;
        $gross = '0.00';
        $rate = 0.0;
        $rateType = 0;
        $children = '';
        $unavailable = false;

        if ($approved) {
            $gross = $this->decimal($invoice['aff_commission'] ?? 0);
            $rate = $invoice['aff_commmission_bates'] ?? 0.0;
            $rateType = $invoice['aff_commmission_bates_type'] ?? 0;
            if ($withItems) {
                $children = $this->projectApprovedItems($invoiceId, $type, $rateType, $ladder, $rate, $batch);
            }
        } elseif (($settings['affiliate_enabled'] ?? 0) == 1 && isset(self::RULES[$type])) {
            $override = $this->rule($affiliate, $type);
            if ($override !== null) {
                [$rate, $rateType] = $override;
                $gross = $this->roundMoney($this->commission($invoice['subtotal'] ?? 0, $rate, $rateType, $ladder));
                if ($withItems) {
                    $children = $this->projectItems($invoiceId, $this->itemTypes($type), $rateType, $ladder, $rate, $batch);
                }
            } else {
                $result = $this->calculateProductItems($invoiceId, $type, $ladder, $settings, $withItems, $batch);
                if ($result !== false) {
                    $gross = $this->roundMoney($result['sum']);
                    $rate = $result['bates'] ?? 0.0;
                    $rateType = $result['types'] ?? 0;
                    $children = $result['items'];
                } else {
                    $unavailable = true;
                }
            }
        } elseif ($withItems && ($settings['affiliate_enabled'] ?? 0) != 1) {
            $children = $this->projectItems(
                $invoiceId, [...self::RENEWAL_ITEMS, 'host', 'setup'],
                $affiliate['affiliate_renew_type'] ?? null, $ladder, $affiliate['affiliate_renew'] ?? null, $batch
            );
        }

        if ($approved || $rateType !== 0) {
            $refund = $refundTotals ?? ($batch === null ? $this->refundTotals($invoiceId) : $batch['refunds'][$invoiceId]['all']);
            // Posted commission already reflects refunds marked as reconciled.
            $pending = ! $approved ? $refund : ($batch === null ? $this->refundTotals($invoiceId, pendingOnly: true) : $batch['refunds'][$invoiceId]['pending']);
            $reduction = $approved
                ? $this->pendingRefundAmount($refund, $pending['refunded'], $pending['removedCredit'], $gross, $rate, $rateType)
                : $this->refundAmount($refund['refunded'], $refund['removedCredit'], $gross, $rate, $rateType);
            $net = bcsub($gross, $reduction, 2);
            $gross = bccomp($net, '0', 2) > 0 ? $net : '0.00';

            $refunded = bcsub($refund['refunded'], $refund['removedCredit'], 2);
            // Approved snapshots store the net amount, so display the reduction from the full refund history.
            $displayReduction = $approved ? $this->refundCommission($refunded, $rate, $rateType) : $reduction;
            if (bccomp($displayReduction, '0', 2) > 0) {
                $invoice['is_refound'] = 1;
                $invoice['refound'] = '金额-'.$refunded.',佣金-'.$displayReduction;
                $invoice['refounds'] = $displayReduction;
            }
        }

        $invoice['commission'] = (float) $gross;
        $invoice['commission_bates'] = $rate;
        $invoice['commission_bates_type'] = $rateType;
        if ($approved) {
            $invoice['aff_commission'] = $gross;
        }
        if ($withItems || $unavailable) {
            $invoice['child'] = $children;
        }

        return $invoice;
    }

    public function productCommission(int $invoiceId, string $type, int $buyerUid, int $createdAt, array $ladder, bool $withItems): array|false
    {
        $type = $this->purchaseType($type, $buyerUid, $createdAt, $invoiceId);
        $settings = $this->settings();
        // Direct legacy helpers resolve first-order rates even if the listing feature is disabled.
        $settings['affiliate_enabled'] = 1;
        $commission = $this->calculateProductItems($invoiceId, $type, $ladder, $settings, $withItems);
        if ($commission === false) {
            return false;
        }

        $result = ['sum' => $commission['sum'], 'bates' => $commission['bates'], 'type' => $type === 'product2' ? $type : ''];
        if ($withItems) {
            $result['arr'] = $commission['items'];
        }
        $result['types'] = $commission['types'];

        return $result;
    }

    private function calculateProductItems(int $invoiceId, string $type, array $ladder, array $settings, bool $withItems, ?array $batch = null): array|false
    {
        if (! isset(self::RULES[$type])) {
            return false;
        }

        $items = $this->invoiceItems($invoiceId, $this->itemTypes($type), $batch);
        $productIds = array_unique(array_column($items, 'id'));
        $products = $batch === null ? DB::table('affiliates_products_setting')->whereIn('pid', $productIds)->get()->keyBy('pid') : $batch['products'];
        $systemRule = $this->rule($settings, $type);
        $sum = 0;
        $firstRate = $firstType = null;
        $details = [];
        $unavailable = false;

        foreach ($items as $item) {
            $product = (array) ($products[$item['id']] ?? []);
            $mode = (int) ($product['affiliate_enabled'] ?? 0);
            $rule = match (true) {
                $mode === 2 => null,
                $mode === 1 && $type !== 'product2' => $this->rule($product, $type),
                default => $systemRule,
            };
            if ($rule === null) {
                $unavailable = $unavailable || $mode !== 2;
                if ($withItems) {
                    $details[] = $this->formatItem($item, 1, 0, '0.00', true);
                }

                continue;
            }

            [$rate, $rateType] = $rule;
            $firstRate ??= $rate;
            $firstType ??= $rateType;
            $amount = $this->commission($item['amount'], $rate, $rateType, $ladder, $item['type']);
            $sum = bcadd((string) $sum, $amount, 4);
            if ($withItems) {
                $details[] = $this->formatItem($item, $rateType, $rate, $this->roundMoney($amount), true);
            }
        }

        if ($firstType === null && $unavailable) {
            return false;
        }

        return ['sum' => $sum, 'bates' => $firstRate, 'types' => $firstType, 'items' => $details];
    }

    public function invoiceDetails(int $invoiceId, array|string|null $types, mixed $rateType, array $ladder, mixed $rate): array
    {
        $types = is_string($types) ? explode(',', $types) : ($types ?? []);

        return $this->projectItems($invoiceId, $types, $rateType, $ladder, $rate);
    }

    private function projectItems(int $invoiceId, array $types, mixed $rateType, array $ladder, mixed $rate, ?array $batch = null): array
    {
        return array_map(fn (array $item): array => $this->itemDetail($item, $rateType, $ladder, $rate, false), $this->invoiceItems($invoiceId, $types, $batch));
    }

    public function itemDetail(array $item, mixed $rateType, array $ladder, mixed $rate, bool $labelDiscounts = true, bool $preferSnapshot = false): array
    {
        if ($preferSnapshot && ($item['is_aff'] ?? 0) == 1) {
            $amount = $this->roundMoney($this->decimal($item['aff_commission'] ?? 0));
            $rate = $item['aff_commmission_bates'] ?? 0;
            $rateType = $item['aff_commmission_bates_type'] ?? 0;
        } else {
            $amount = $this->roundMoney($this->commission($item['amount'], $rate, $rateType, $ladder, $item['type']));
        }

        return $this->formatItem($item, $rateType, $rate, $amount, $labelDiscounts);
    }

    private function projectApprovedItems(int $invoiceId, string $type, mixed $rateType, array $ladder, mixed $rate, ?array $batch = null): array
    {
        return array_map(fn (array $item): array => $this->itemDetail($item, $rateType, $ladder, $rate, preferSnapshot: true), $this->invoiceItems($invoiceId, $this->itemTypes($type), $batch));
    }

    private function formatItem(array $item, mixed $rateType, mixed $rate, string $amount, bool $labelDiscounts): array
    {
        $item['commission'] = $amount;
        $item['commission_bates'] = $rate;
        $item['commission_bates_type'] = $rateType;
        $labels = ['renew' => '续费', 'host' => '产品', 'setup' => '初装'];
        if ($labelDiscounts) {
            $labels += ['promo' => '优惠码', 'discount' => '客户折扣'];
        }

        $type = $item['type'];
        $hostId = (int) ($item['hostid'] ?? 0);
        $uid = (int) ($item['uid'] ?? 0);
        $isProduct = ! isset($labels[$type]) || in_array($type, ['host', 'renew'], true);
        $item['names_label'] = $isProduct ? $item['name'].'('.$item['domain'].')' : $labels[$type];
        $item['names_prefix'] = $type === 'renew' ? $labels['renew'].'-' : '';
        $item['names_link'] = $isProduct && $hostId > 0 && $uid > 0 ? ['hostid' => $hostId, 'uid' => $uid] : null;
        $item['names'] = htmlspecialchars($item['names_prefix'].$item['names_label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $item['type'] = $labels[$item['type']] ?? $item['type'];
        $item['domainstatus'] = config('domainstatus')[$item['domainstatus']] ?? null;

        return $item;
    }

    private function invoiceItems(int $invoiceId, array $types, ?array $batch = null): array
    {
        if ($invoiceId <= 0 || $types === []) {
            return [];
        }

        if ($batch !== null) {
            $group = $types === self::RENEWAL_ITEMS ? 'renew' : ($types === self::PURCHASE_ITEMS ? 'purchase' : 'all');

            return $batch['items'][$invoiceId][$group] ?? [];
        }

        return $this->loadInvoiceItems([$invoiceId], $types);
    }

    private function loadInvoiceItems(array $invoiceIds, array $types, bool $groupTypes = false): array
    {
        $query = DB::table('host as h')->join('products as p', 'h.productid', '=', 'p.id')
            ->join('invoice_items as ii', 'ii.rel_id', '=', 'h.id')
            ->whereIn('ii.invoice_id', $invoiceIds)->whereIn('ii.type', $types)
            ->orderBy('h.id')->orderBy('ii.id')
            ->select([
                'h.domainstatus', 'h.domain', 'p.id', 'h.id as hostid', 'h.uid', 'p.name', 'ii.type', 'ii.amount',
                'ii.invoice_id', 'ii.id as inid', 'ii.aff_sure_time', 'ii.aff_commission', 'ii.aff_commmission_bates',
                'ii.aff_commmission_bates_type', 'ii.is_aff',
            ]);
        if ($groupTypes) {
            // Let the column's database collation classify legacy item types.
            $type = $query->getGrammar()->wrap('ii.type');
            $query->selectRaw("$type IN ('host','setup','promo','discount') AS batch_purchase, $type IN ('renew','promo','discount') AS batch_renew");
        }

        return $query->get()->map(static fn (object $item): array => (array) $item)->all();
    }

    private function batchInputs(array $rows, array $settings, array $affiliate, bool $withItems): array
    {
        $itemIds = $productInvoices = $refundIds = [];
        $refunds = [];
        foreach ($rows as $row) {
            $id = (int) ($row['invoiceid'] ?? 0);
            $type = $row['type'] ?? '';
            $approved = ($row['is_aff'] ?? 0) == 1;
            $enabled = ($settings['affiliate_enabled'] ?? 0) == 1;
            $productRule = ! $approved && $enabled && isset(self::RULES[$type]) && $this->rule($affiliate, $type) === null;
            $needsItems = $productRule || ($withItems && ($approved ? $this->itemTypes($type) !== [] : (! $enabled || isset(self::RULES[$type]))));
            if ($id > 0 && $needsItems) {
                $itemIds[$id] = $id;
            }
            if ($productRule) {
                $productInvoices[$id] = true;
            }
            $refunds[$id] = ['all' => ['refunded' => '0.00', 'removedCredit' => '0.00'], 'pending' => ['refunded' => '0.00', 'removedCredit' => '0.00']];
            if ($id > 0 && ($approved || ($enabled && isset(self::RULES[$type])))) {
                $refundIds[$id] = $id;
            }
        }

        $items = $products = $productIds = [];
        if ($itemIds !== []) {
            foreach ($this->loadInvoiceItems(array_values($itemIds), [...self::RENEWAL_ITEMS, 'host', 'setup'], true) as $item) {
                $purchase = $item['batch_purchase'];
                $renew = $item['batch_renew'];
                unset($item['batch_purchase'], $item['batch_renew']);
                $items[$item['invoice_id']]['all'][] = $item;
                if ($purchase) {
                    $items[$item['invoice_id']]['purchase'][] = $item;
                }
                if ($renew) {
                    $items[$item['invoice_id']]['renew'][] = $item;
                }
                if (isset($productInvoices[$item['invoice_id']])) {
                    $productIds[$item['id']] = $item['id'];
                }
            }
        }
        if ($productIds !== []) {
            $products = DB::table('affiliates_products_setting')->whereIn('pid', array_values($productIds))->get()->keyBy('pid')->all();
        }

        if ($refundIds !== []) {
            foreach ([['accounts', 'invoice_id', 'amount_out', 'refunded'], ['credit', 'relid', 'amount', 'removedCredit']] as [$table, $id, $amount, $field]) {
                $query = DB::table($table)->whereIn($id, array_values($refundIds));
                $table === 'accounts' ? $query->where('refund', '>', 0) : $query->where('description', 'like', '%Removed%');
                foreach ($query->select($id)->selectRaw("SUM($amount) AS total, SUM(CASE WHEN aff_refund = 0 THEN $amount ELSE 0 END) AS pending")->groupBy($id)->get() as $row) {
                    $refunds[$row->$id]['all'][$field] = $this->roundMoney($this->decimal($row->total));
                    $refunds[$row->$id]['pending'][$field] = $this->roundMoney($this->decimal($row->pending));
                }
            }
        }

        return compact('items', 'products', 'refunds');
    }

    private function purchaseTypes(array $rows): array
    {
        $targets = null;
        foreach ($rows as $key => $row) {
            if (($row['type'] ?? '') === 'product') {
                $target = DB::query()->selectRaw('? AS row_key, ? AS buyer_uid, ? AS created_at, ? AS invoice_id', [
                    $key, (int) ($row['uid'] ?? 0), (int) ($row['create_time'] ?? 0), (int) ($row['invoiceid'] ?? 0),
                ]);
                $targets = $targets === null ? $target : $targets->unionAll($target);
            }
        }
        if ($targets === null) {
            return $rows;
        }
        // Keep each row's timestamp and excluded invoice without loading a buyer's full order history.
        $prior = DB::query()->fromSub($targets, 'target')->select('target.row_key')->whereExists(function ($query): void {
            $query->selectRaw('1')->from('orders as o')->join('clients as c', 'o.uid', '=', 'c.id')
                ->join('invoices as i', 'i.id', '=', 'o.invoiceid')->whereIn('i.status', ['Paid', 'Refunded'])
                ->whereColumn('o.create_time', '<', 'target.created_at')->whereColumn('i.id', '<>', 'target.invoice_id')
                ->whereColumn('c.id', 'target.buyer_uid');
        })->pluck('row_key');
        foreach ($prior as $key) {
            $rows[$key]['type'] = 'product2';
        }

        return $rows;
    }

    private function itemTypes(string $type): array
    {
        return match ($type) {
            'renew' => self::RENEWAL_ITEMS,
            'product', 'product2' => self::PURCHASE_ITEMS,
            default => [],
        };
    }

    private function purchaseType(string $type, int $buyerUid, int $createdAt, int $invoiceId): string
    {
        if ($type !== 'product') {
            return $type;
        }

        $hasPriorOrder = DB::table('orders as o')->join('clients as c', 'o.uid', '=', 'c.id')
            ->join('invoices as i', 'i.id', '=', 'o.invoiceid')
            ->whereIn('i.status', ['Paid', 'Refunded'])->where('o.create_time', '<', $createdAt)
            ->where('i.id', '<>', $invoiceId)->where('c.id', $buyerUid)->exists();

        return $hasPriorOrder ? 'product2' : $type;
    }

    private function settings(): array
    {
        return configuration(array_merge(...array_values(self::RULES)));
    }

    private function affiliateSettings(int $affiliateUid): array
    {
        return (array) DB::table('affiliates_user_setting')->where('uid', $affiliateUid)->first();
    }

    private function rule(array $settings, string $type): ?array
    {
        [$enabled, $rate, $rateType] = self::RULES[$type];
        if (($settings[$enabled] ?? 0) != 1) {
            return null;
        }

        return [$settings[$rate] ?? 0, ($settings[$rateType] ?? 0) == 1 ? 1 : 2];
    }

    private function commission(mixed $amount, mixed $rate, mixed $rateType, array $ladder, ?string $itemType = null): string
    {
        $fixed = $rateType == 1;
        if ($fixed && in_array($itemType, ['discount', 'setup', 'promo'], true)) {
            return '0.0000';
        }

        $amount = $this->decimal($amount);
        $rate = $this->decimal($rate);
        $base = $fixed ? $rate : bcmul(bcdiv($rate, '100', 8), $amount, 4);
        $ladderRate = empty($ladder['turnover']['turnover']) ? '0' : $this->decimal($ladder['turnover']['bates'] ?? 0);

        return bcadd($base, bcmul(bcdiv($ladderRate, '100', 8), $amount, 4), 4);
    }

    /** @return array{refunded: string, removedCredit: string} */
    public function refundTotals(int $invoiceId, bool $pendingOnly = false): array
    {
        if ($invoiceId <= 0) {
            return ['refunded' => '0.00', 'removedCredit' => '0.00'];
        }

        $accounts = DB::table('accounts')->where('invoice_id', $invoiceId)->where('refund', '>', 0);
        $credit = DB::table('credit')->where('relid', $invoiceId)->where('description', 'like', '%Removed%');
        if ($pendingOnly) {
            $accounts->where('aff_refund', 0);
            $credit->where('aff_refund', 0);
        }

        return [
            'refunded' => $this->roundMoney($this->decimal($accounts->sum('amount_out'))),
            'removedCredit' => $this->roundMoney($this->decimal($credit->sum('amount'))),
        ];
    }

    public function refundAmount(mixed $refunded, mixed $removedCredit, mixed $commission, mixed $bates, mixed $batesType): string
    {
        $refund = bcsub($this->decimal($refunded), $this->decimal($removedCredit), 2);

        return $this->capReduction($this->refundCommission($refund, $bates, $batesType), $commission);
    }

    public function pendingRefundAmount(
        array $totals,
        string $pendingRefunded,
        string $pendingCredit,
        mixed $commission,
        mixed $bates,
        mixed $batesType
    ): string {
        $total = bcsub($totals['refunded'], $totals['removedCredit'], 2);
        $pending = bcsub($pendingRefunded, $pendingCredit, 2);
        // Compare cumulative reductions so fractional cents carry across separate refunds.
        $previous = $this->refundCommission(bcsub($total, $pending, 2), $bates, $batesType);
        $current = $this->refundCommission($total, $bates, $batesType);

        return $this->capReduction(bcsub($current, $previous, 2), $commission);
    }

    private function capReduction(string $reduction, mixed $commission): string
    {
        $commission = bcadd($this->decimal($commission), '0', 2);
        if (bccomp($commission, '0', 2) <= 0 || bccomp($reduction, '0', 2) <= 0) {
            return '0.00';
        }

        return bccomp($reduction, $commission, 2) < 0 ? $reduction : $commission;
    }

    private function refundCommission(string $refund, mixed $bates, mixed $batesType): string
    {
        if (bccomp($refund, '0', 2) <= 0) {
            return '0.00';
        }

        $reduction = $batesType == 1 ? $refund : bcmul(bcdiv($this->decimal($bates), '100', 8), $refund, 2);

        return bccomp($reduction, '0', 2) > 0 ? $reduction : '0.00';
    }

    private function decimal(mixed $amount): string
    {
        if (! is_numeric($amount)) {
            return '0';
        }

        $value = trim((string) $amount);

        return stripos($value, 'e') === false ? $value : sprintf('%.14F', (float) $value);
    }

    private function roundMoney(string $amount): string
    {
        return bccomp($amount, '0', 4) < 0 ? bcsub($amount, '0.005', 2) : bcadd($amount, '0.005', 2);
    }
}
