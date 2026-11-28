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

    public function calculateRows(array $rows, array $ladder, int $affiliateUid, bool $withItems = false): array
    {
        if ($rows === []) {
            return [];
        }

        $settings = $this->settings();
        $affiliate = $this->affiliateSettings($affiliateUid);
        $result = [];
        foreach ($rows as $invoice) {
            $result[] = $this->projectInvoice($invoice, $ladder, $settings, $affiliate, $withItems);
        }

        return $result;
    }

    public function calculateInvoice(array $invoice, array $ladder, int $affiliateUid, bool $withItems = false, ?array $refundTotals = null): array
    {
        return $this->projectInvoice($invoice, $ladder, $this->settings(), $this->affiliateSettings($affiliateUid), $withItems, $refundTotals);
    }

    private function projectInvoice(array $invoice, array $ladder, array $settings, array $affiliate, bool $withItems, ?array $refundTotals = null): array
    {
        $invoiceId = (int) ($invoice['invoiceid'] ?? 0);
        $type = $this->purchaseType($invoice['type'] ?? '', (int) ($invoice['uid'] ?? 0), (int) ($invoice['create_time'] ?? 0), $invoiceId);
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
                $children = $this->projectApprovedItems($invoiceId, $type, $rateType, $ladder, $rate);
            }
        } elseif (($settings['affiliate_enabled'] ?? 0) == 1 && isset(self::RULES[$type])) {
            $override = $this->rule($affiliate, $type);
            if ($override !== null) {
                [$rate, $rateType] = $override;
                $gross = $this->roundMoney($this->commission($invoice['subtotal'] ?? 0, $rate, $rateType, $ladder));
                if ($withItems) {
                    $children = $this->invoiceDetails($invoiceId, $this->itemTypes($type), $rateType, $ladder, $rate);
                }
            } else {
                $result = $this->calculateProductItems($invoiceId, $type, $ladder, $settings, $withItems);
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
            $children = $this->invoiceDetails(
                $invoiceId, [...self::RENEWAL_ITEMS, 'host', 'setup'],
                $affiliate['affiliate_renew_type'] ?? null, $ladder, $affiliate['affiliate_renew'] ?? null
            );
        }

        if ($approved || $rateType !== 0) {
            $refund = $refundTotals ?? $this->refundTotals($invoiceId);
            // Posted commission already reflects refunds marked as reconciled.
            $pending = $approved ? $this->refundTotals($invoiceId, pendingOnly: true) : $refund;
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

    private function calculateProductItems(int $invoiceId, string $type, array $ladder, array $settings, bool $withItems): array|false
    {
        if (! isset(self::RULES[$type])) {
            return false;
        }

        $items = $this->invoiceItems($invoiceId, $this->itemTypes($type));
        $productIds = array_unique(array_column($items, 'id'));
        $products = DB::table('affiliates_products_setting')->whereIn('pid', $productIds)->get()->keyBy('pid');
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

        return array_map(fn (array $item): array => $this->itemDetail($item, $rateType, $ladder, $rate, false), $this->invoiceItems($invoiceId, $types));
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

    private function projectApprovedItems(int $invoiceId, string $type, mixed $rateType, array $ladder, mixed $rate): array
    {
        return array_map(fn (array $item): array => $this->itemDetail($item, $rateType, $ladder, $rate, preferSnapshot: true), $this->invoiceItems($invoiceId, $this->itemTypes($type)));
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

        $description = $item['name'].'('.$item['domain'].')';
        $indent = $labelDiscounts ? '            ' : '                ';
        $item['names'] = '<a class="el-link el-link--primary is-underline" '."\n".$indent
            .'href="#/customer-view/product-innerpage?hid='.$item['hostid'].'&id='.$item['uid'].'">'."\n".$indent
            .'<span class="el-link--inner" style="display: block;height: 24px;line-height: 24px;">'
            .$description.'</span></a>';
        if ($item['type'] === 'renew') {
            $item['names'] = $labels['renew'].'-'.$item['names'];
        } elseif (isset($labels[$item['type']]) && $item['type'] !== 'host') {
            $item['names'] = $labels[$item['type']];
        }
        $item['type'] = $labels[$item['type']] ?? $item['type'];
        $item['domainstatus'] = config('domainstatus')[$item['domainstatus']] ?? null;

        return $item;
    }

    private function invoiceItems(int $invoiceId, array $types): array
    {
        if ($invoiceId <= 0 || $types === []) {
            return [];
        }

        return DB::table('host as h')->join('products as p', 'h.productid', '=', 'p.id')
            ->join('invoice_items as ii', 'ii.rel_id', '=', 'h.id')
            ->where('ii.invoice_id', $invoiceId)->whereIn('ii.type', $types)
            ->orderBy('h.id')->orderBy('ii.id')
            ->get([
                'h.domainstatus', 'h.domain', 'p.id', 'h.id as hostid', 'h.uid', 'p.name', 'ii.type', 'ii.amount',
                'ii.invoice_id', 'ii.id as inid', 'ii.aff_sure_time', 'ii.aff_commission', 'ii.aff_commmission_bates',
                'ii.aff_commmission_bates_type', 'ii.is_aff',
            ])->map(static fn (object $item): array => (array) $item)->all();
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
