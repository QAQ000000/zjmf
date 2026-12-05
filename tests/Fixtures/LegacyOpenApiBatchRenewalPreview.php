<?php

namespace Tests\Fixtures;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Renew;

use App\Models\Product;
use App\Support\ThinkDbBridge;
use Illuminate\Http\Request;

/** Frozen pre-batch preview from 5b8dc34; response compatibility oracle only. */
final class LegacyOpenApiBatchRenewalPreview
{
    public function quote(Request $request): array
    {
        if (!ClientHostDetails::canView($request)) {
            return ['status' => 400, 'msg' => lang('THE_PRODUCT_WAS_NOT_FOUND')];
        }
        return $this->quoteForHosts(
            (int) $request->attributes->get('uid'),
            $request->input('ids', $request->route('ids')) ?? [],
            $request->input('billingcycles', $request->route('billingcycles')) ?? [],
        );
    }

    public function quoteForHosts(int $uid, mixed $hostIds, mixed $cycles, array $amounts = []): array
    {
        $cycles = $cycles === '' ? [] : $cycles;
        if (empty($hostIds)) {
            return ['status' => 400, 'msg' => lang('Host_EMPTY')];
        }
        if (!is_array($hostIds)) {
            return ['status' => 400, 'msg' => lang('ID_ERROR')];
        }
        $hostIds = array_map([ClientHostDetails::class, 'positiveId'], $hostIds);
        if (in_array(0, $hostIds, true)) {
            return ['status' => 400, 'msg' => lang('ID_ERROR')];
        }
        $hostIds = array_values(array_unique($hostIds));
        if (!is_array($cycles) || array_filter($cycles, static fn ($cycle) => $cycle !== '' && !Renew::isBatchRenewalCycle($cycle))) {
            return ['status' => 400, 'msg' => lang('CYCLE_ERROR')];
        }

        $query = ThinkDbBridge::name('host')->alias('a')
            ->field('a.productid,a.dedicatedip,a.uid,a.id,a.domainstatus,b.id as pid,b.name,b.pay_type,b.pay_method,'
                .'a.nextduedate,a.billingcycle,a.amount,a.flag,b.groupid,a.promoid')
            ->leftJoin('products b', 'a.productid = b.id')->where('a.uid', $uid)->whereIn('a.id', $hostIds);
        $ownedHosts = HostUpstreamBinding::project($query, 'a', 'b', ['api_type'])->select()->toArray();
        if (count($ownedHosts) !== count($hostIds)) {
            return ['status' => 400, 'msg' => lang('THE_PRODUCT_WAS_NOT_FOUND')];
        }

        $currency = getUserCurrency($uid);
        $currencyId = $currency['id'] ?? null;
        if ($currencyId === null) {
            return ['status' => 400, 'msg' => lang('CYCLE_ERROR')];
        }
        $cycleLabels = config('billing_cycle');
        $renew = new Renew();
        $product = new Product();
        $total = $totalDiscount = 0;
        $hosts = [];
        foreach ($ownedHosts as $host) {
            $currentCycle = $host['billingcycle'];
            if ($host['amount'] < 0 || in_array($currentCycle, ['free', 'onetime'], true)
                || $host['pay_method'] !== 'prepayment' || !in_array($host['domainstatus'], ['Active', 'Suspended'], true)) {
                continue;
            }

            $hostId = $host['id'];
            $productId = $host['pid'];
            $cycle = ($cycles[$hostId] ?? '') ?: $currentCycle;
            if ($cycle !== 'ontrial' && !Renew::isBatchRenewalCycle($cycle)) {
                return ['status' => 400, 'msg' => lang('CYCLE_ERROR')];
            }
            $options = $product->getProductCycle(
                $productId, $currencyId, $hostId, $cycle, $host['amount'], '', $currentCycle, $host['amount'], $host['flag']
            );
            $options = array_column(array_filter($options, static fn (array $option) =>
                Renew::isBatchRenewalCycle($option['billingcycle']) && $renew->renewalEndTime($host, $option['billingcycle']) !== null
            ), null, 'billingcycle');
            if ($cycle === 'ontrial') {
                $cycle = array_key_first($options);
            }
            if (!Renew::isBatchRenewalCycle($cycle) || ($cycle !== $currentCycle && !isset($options[$cycle]))) {
                return ['status' => 400, 'msg' => lang('CYCLE_ERROR')];
            }
            $renewalEnd = $renew->renewalEndTime($host, $cycle);
            if ($renewalEnd === null) {
                return ['status' => 400, 'msg' => lang('CYCLE_ERROR')];
            }

            $amount = $cycle === $currentCycle ? $host['amount'] : $options[$cycle]['amount'];
            $discount = $cycle === $currentCycle ? 0.0 : $options[$cycle]['saleproducts'];
            if ($host['api_type'] === 'resource') {
                $price = $renew->resourceBatchPrice($hostId, $cycle, (int) $host['flag']);
                $amount = $price['price_cycle'];
                $discount = $price['price_sale_cycle'];
            } elseif (($customAmount = Renew::customAmount($amounts, $hostId)) !== null) {
                $amount = $customAmount;
                $discount = 0.0;
            }

            foreach (array_keys($options) as $availableCycle) {
                $options[$availableCycle]['flags'] = $host['flag'];
                if ($availableCycle === $cycle) {
                    $options[$availableCycle]['amount'] = $amount;
                    $options[$availableCycle]['saleproducts'] = $discount;
                }
            }

            if (!getSaleProductUser($productId, $uid)) {
                if ($renew->unchangePrice($hostId, $cycle, $currencyId) !== -1
                    && round($renew->calculatedPrice($hostId, $cycle), 2) !== round($amount, 2)
                    && $host['promoid'] == 0) {
                    $options = [];
                }
                $options[$cycle] ??= [
                    'billingcycle' => $cycle, 'billingcycle_zh' => $cycleLabels[$cycle],
                    'setup_fee' => 0, 'price' => 0, 'amount' => $amount, 'saleproducts' => 0,
                ];
            }

            $host['groupn'] = ThinkDbBridge::name('nav_group')->where('id', $host['groupid'])->find();
            $host['amount'] = $amount;
            $host['saleproducts'] = $discount;
            $host['billingcycle'] = $cycle;
            $host['nextduedate_renew'] = $renewalEnd;
            $host['allow_billingcycle'] = array_values($options);
            $host['flags'] = (int) ($host['flag'] == 1);
            unset($host['domainstatus'], $host['pay_method'], $host['pid'], $host['pay_type'], $host['api_type']);
            $hosts[] = $host;
            $total = bcadd($total, $amount, 2);
            $totalDiscount = bcadd($totalDiscount, $discount, 2);
        }

        if (ThinkDbBridge::name('host')->where('uid', $uid)->whereIn('id', $hostIds)->count() !== count($hostIds)) {
            return ['status' => 400, 'msg' => lang('THE_PRODUCT_WAS_NOT_FOUND')];
        }

        return ['status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'data' => [
            'currency' => $currency, 'hosts' => $hosts, 'total' => $total, 'totalsale' => $totalDiscount,
        ]];
    }
}
