<?php

namespace App\Services\Renewals;

use App\Services\Pricing\PriceDecimal;
use App\Services\Pricing\PromotionUsage;
use App\Support\ContactPermissions;
use DomainException;
use Illuminate\Support\Facades\DB;

final class RenewalPromotion
{
    private function __construct(private string $code, private string $quote, private int $source) {}

    public static function fromInput(array $input): ?self
    {
        $code = $input['renew_promo'] ?? '';
        $source = $input['renew_invoice'] ?? 0;
        if ($code === '' && ! $source && ($input['renew_quote'] ?? '') === '') {
            return null;
        }

        return new self(is_string($code) ? trim($code) : '', (string) (is_string($input['renew_quote'] ?? null) ? $input['renew_quote'] : ''),
            is_scalar($source) ? (int) $source : -1);
    }

    public function lockHosts(int $uid, array $ids): void
    {
        $locked = DB::table('host')->where('uid', $uid)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
        if ($locked->count() !== count($ids)) {
            throw new DomainException('产品归属已变化，请刷新后重试');
        }
    }

    public function preview(int $uid, array $data): array
    {
        $lines = array_column($data['hosts'], null, 'id');
        $expected = RenewalInvoiceReplacement::latestRenewalInvoices($uid, array_keys($lines));
        $offer = $this->calculate($uid, $lines, $expected, false);
        $data['original_total'] = $data['total'];
        $data['total'] = $offer['total'];
        $data['promo_discount'] = $offer['discount'];
        $data['renew_quote'] = $offer['quote'];
        foreach ($data['hosts'] as &$host) {
            $host['promo_discount'] = $offer['reductions'][$host['id']] ?? '0.00';
            $host['payable'] = bcsub((string) $host['amount'], $host['promo_discount'], 2);
        }

        return $data;
    }

    /** Recalculate from the locked customer's actual renewal lines, never from the posted amounts. */
    public function apply(int $uid, array $lines, array $expected, array &$invoice, array &$discounts): void
    {
        $offer = $this->calculate($uid, $lines, $expected, true);
        if ($this->quote !== $offer['quote']) {
            throw new DomainException('续费报价已变化，请重新确认优惠');
        }
        $invoice['total'] = $invoice['subtotal'] = $offer['total'];
        foreach ($offer['reductions'] as $hid => $amount) {
            $discounts[] = ['uid' => $uid, 'type' => 'discount', 'rel_id' => $hid,
                'description' => '续费优惠码抵扣（仅本次）', 'amount' => '-'.$amount];
        }
        $invoice['renewal_usage_id'] = DB::table('promo_code_usage')->insertGetId([
            'promo_id' => $offer['id'], 'code' => $offer['code'], 'uid' => $uid, 'invoice_id' => 0,
            'discount' => $offer['discount'], 'created_at' => time(),
        ]);
    }

    public static function link(array $invoice, int $invoiceId): void
    {
        if (! empty($invoice['renewal_usage_id'])) {
            DB::table('promo_code_usage')->where('id', $invoice['renewal_usage_id'])->update(['invoice_id' => $invoiceId]);
        }
    }

    private function calculate(int $uid, array $lines, array $expected, bool $lock): array
    {
        if (! $lines || $uid <= 0 || $uid !== (int) request()->attributes->get('uid')
            || ! ContactPermissions::allows(request(), 'orders') || ! ContactPermissions::allows(request(), 'products')) {
            throw new DomainException('无权操作该产品');
        }
        if ($this->code === '' || mb_strlen($this->code) > 50) {
            throw new DomainException('请输入有效的续费优惠码');
        }
        $replacing = [];
        $snapshot = [];
        ksort($lines);
        foreach ($lines as $id => $line) {
            $prior = $expected[$id] ?? null;
            if ($prior && $prior->status === 'Unpaid') {
                $replacing[$prior->id] = (int) $prior->id;
            }
            $snapshot[$id] = [(int) $line['productid'], $line['billingcycle'], (int) $line['nextduedate'],
                bcadd((string) $line['amount'], '0', 2), (int) ($prior->id ?? 0), $prior->status ?? ''];
        }
        if ($this->source && (count($replacing) !== 1 || ! isset($replacing[$this->source])
            || ! ContactPermissions::allows(request(), 'invoices'))) {
            throw new DomainException('原续费账单已变化，请刷新后重试');
        }
        foreach ($replacing as $invoiceId) {
            $cycles = RenewalInvoiceOffer::cycles($uid, $invoiceId, $lock);
            if (! $cycles || array_diff_key($cycles, $lines) || ($this->source && array_diff_key($lines, $cycles))) {
                throw new DomainException('该账单已进入支付、合并或包含其他项目，无法使用优惠码');
            }
        }
        $promo = (array) DB::table('promo_code')->where('code', $this->code)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $promo || ! PromotionUsage::allows($promo, PromotionUsage::RENEW) || ! in_array($promo['type'], ['percent', 'fixed'], true)) {
            throw new DomainException('优惠码不存在或不适用于续费');
        }
        if ($promo['start_time'] > time() || ($promo['expiration_time'] && $promo['expiration_time'] <= time())) {
            throw new DomainException('优惠码未生效或已过期');
        }
        if ($promo['only_new_client'] || ($promo['only_old_client'] && ! DB::table('orders')->where('uid', $uid)->where('status', 'Active')->exists())) {
            throw new DomainException('当前账户不符合优惠码使用条件');
        }
        if ($promo['requires']) {
            $required = explode(',', $promo['requires']);
            if (! array_intersect($required, array_column($lines, 'productid')) && (! $promo['requires_exist']
                || ! DB::table('host')->where('uid', $uid)->where('domainstatus', 'Active')->whereIn('productid', $required)->exists())) {
                throw new DomainException('未满足优惠码所需产品条件');
            }
        }
        PromotionUsage::check($promo, $uid, $lock, $replacing);
        $reductions = $this->reductions($promo, $lines, $uid);
        $total = $discount = '0.00';
        foreach ($lines as $id => $line) {
            $total = bcadd($total, (string) $line['amount'], 2);
            $discount = bcadd($discount, $reductions[$id] ?? '0', 2);
        }
        if (! $reductions || bccomp($total, $discount, 2) <= 0) {
            throw new DomainException('该优惠码不适用于所选产品、周期或客户折扣，或抵扣后金额不足');
        }

        return ['id' => $promo['id'], 'code' => $promo['code'], 'reductions' => $reductions, 'discount' => $discount,
            'total' => bcsub($total, $discount, 2), 'quote' => hash('sha256', json_encode([$uid, (int) $promo['id'], $snapshot, $reductions], JSON_THROW_ON_ERROR))];
    }

    private function reductions(array $promo, array $lines, int $uid): array
    {
        $eligible = [];
        $sum = '0.00';
        $groups = [];
        foreach ($lines as $id => $line) {
            $pid = (int) $line['productid'];
            if (($promo['appliesto'] && ! in_array((string) $pid, explode(',', $promo['appliesto']), true))
                || ($promo['cycles'] && ! in_array($line['billingcycle'], explode(',', $promo['cycles']), true))
                || (! $promo['is_discount'] && ($groups[$pid] ??= getSaleProductUser($pid, $uid)))
                || bccomp((string) $line['amount'], '0', 2) <= 0) {
                continue;
            }
            $eligible[$id] = (string) $line['amount'];
            $sum = bcadd($sum, $eligible[$id], 2);
            if ($promo['one_time']) {
                break;
            }
        }
        $value = (string) $promo['value'];
        if (bccomp($value, '0', 2) <= 0 || ($promo['type'] === 'percent' && bccomp($value, '100', 2) >= 0)
            || ($promo['type'] === 'fixed' && $eligible && bccomp($value, $sum, 2) >= 0)) {
            throw new DomainException('优惠后应付金额必须大于零，请更换优惠码');
        }
        $reductions = [];
        foreach ($eligible as $id => $amount) {
            if ($promo['type'] === 'percent') {
                $off = PriceDecimal::percent($amount, bcsub('100', $value, 2));
            } else {
                // Split the remaining fixed reduction proportionally, assigning rounding cents once.
                $off = bcdiv(bcmul($value, $amount, 4), $sum, 2);
                $sum = bcsub($sum, $amount, 2);
                $value = bcsub($value, $off, 2);
            }
            if (bccomp($off, $amount, 2) >= 0) {
                throw new DomainException('每台产品优惠后应付金额必须大于零');
            }
            if (bccomp($off, '0', 2) > 0) {
                $reductions[$id] = $off;
            }
        }

        return $reductions;
    }
}
