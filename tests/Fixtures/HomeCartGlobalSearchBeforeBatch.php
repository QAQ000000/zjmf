<?php

namespace Tests\Fixtures;

use app\common\logic\Cart;
use App\Http\Controllers\Home\CartController;
use App\Services\Logic\ProductDisplayCycle;
use App\Support\ThinkDbBridge;
use think\db\Query;

final class HomeCartGlobalSearchBeforeBatch extends CartController
{
    public function globalSearch()
    {
        $params = $this->request->param();
        $currencies = get_currency();
        $currenciesfilter = [];
        foreach ($currencies as $kk => $currencie) {
            $currenciesfilter[$kk] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $currencie);
        }
        $currency = isset($params['currencyid']) ? intval($params['currencyid']) : '';
        $uid = ! empty(request()->uid) ? request()->uid : '';
        $currency = $this->currencyPriority($currency, $uid);
        $currencyid = $currency['id'] ?? 0;
        if (! $currencyid) {
            return jsons(['status' => 400, 'msg' => lang('NO_THIS_CURRENCY')]);
        }
        $keywords = isset($params['keywords']) ? trim($params['keywords']) : '';
        if (empty($keywords)) {
            return jsons(['status' => 200, 'msg' => '请求成功', 'count' => 0, 'currencies' => $currenciesfilter, 'default_currency' => $currency, 'products' => []]);
        }
        $app_gid = ThinkDbBridge::name('product_groups')->where('order_frm_tpl', 'uuid')->value('id');
        $where = function (Query $query) use ($app_gid, $keywords) {
            if ($app_gid !== null) {
                $query->where('a.gid', '<>', $app_gid);
            }
            $query->where('a.hidden', 0)->where('b.hidden', 0)->where('c.hidden', 0)->where('a.retired', 0);
            if (! empty($keywords)) {
                $query->where('a.name', 'like', "%{$keywords}%");
            }
        };
        $count = ThinkDbBridge::name('products')->alias('a')->leftJoin('product_groups b', 'a.gid = b.id')->leftJoin('product_first_groups c', 'b.gid = c.id')->where($where)->count();
        $products = ThinkDbBridge::name('products')->alias('a')->field('a.id,a.type,a.gid,a.name,a.description,a.pay_method,a.tax,a.order,a.pay_type,a.api_type,a.upstream_version,a.upstream_price_type,a.upstream_price_value,a.stock_control,a.qty')->leftJoin('product_groups b', 'a.gid = b.id')->leftJoin('product_first_groups c', 'b.gid = c.id')->where($where)->order('a.order', 'asc')->select()->toArray();
        $filterproducts = [];
        foreach ($products as $kkk => $product) {
            $filterproducts[$kkk] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $product);
        }
        $newfilterproducts = [];
        foreach ($filterproducts as $key => $v) {
            if (! empty($v)) {
                $paytype = (array) json_decode($v['pay_type']);
                $paytype['pay_type'] ??= '';
                $pricing = ThinkDbBridge::name('pricing')->where('type', 'product')->where('relid', $v['id'])->where('currency', $currencyid)->find();
                if (! empty($paytype['pay_ontrial_status']) && isset($pricing['ontrial'])) {
                    if ($pricing['ontrial'] >= 0) {
                        $v['product_price'] = $pricing['ontrial'];
                        $v['setup_fee'] = $pricing['ontrialfee'];
                        $v['billingcycle'] = 'ontrial';
                        $v['billingcycle_zh'] = lang('ONTRIAL');
                    } else {
                        $v['product_price'] = 0;
                        $v['setup_fee'] = 0;
                        $v['billingcycle'] = '';
                        $v['billingcycle_zh'] = lang('PRICE_NO_CONFIG');
                    }
                    $v['ontrial'] = 1;
                    $v['ontrial_cycle'] = $paytype['pay_ontrial_cycle'] ?? 0;
                    $v['ontrial_cycle_type'] = ($paytype['pay_ontrial_cycle_type'] ?? '') ?: 'day';
                    $v['ontrial_price'] = $pricing['ontrial'];
                    $v['ontrial_setup_fee'] = $pricing['ontrialfee'];
                } else {
                    $v['ontrial'] = 0;
                }
                if ($paytype['pay_type'] == 'free') {
                    $v['product_price'] = 0;
                    $v['setup_fee'] = 0;
                    $v['billingcycle'] = 'free';
                    $v['billingcycle_zh'] = lang('FREE');
                } elseif ($paytype['pay_type'] == 'onetime') {
                    if (isset($pricing['onetime']) && $pricing['onetime'] >= 0) {
                        $v['product_price'] = $pricing['onetime'];
                        $v['setup_fee'] = $pricing['osetupfee'];
                        $v['billingcycle'] = 'onetime';
                        $v['billingcycle_zh'] = lang('ONETIME');
                    } else {
                        $v['product_price'] = 0;
                        $v['setup_fee'] = 0;
                        $v['billingcycle'] = '';
                        $v['billingcycle_zh'] = lang('PRICE_NO_CONFIG');
                    }
                } else {
                    if (! empty($pricing) && $paytype['pay_type'] == 'recurring') {
                        $displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
                        if ($displayPrice !== null) {
                            $v = array_replace($v, $displayPrice);
                        } else {
                            $v['product_price'] = 0;
                            $v['setup_fee'] = 0;
                            $v['billingcycle'] = '';
                            $v['billingcycle_zh'] = lang('PRICE_CONFIG_ERROR');
                        }
                    } else {
                        $v['product_price'] = 0;
                        $v['setup_fee'] = 0;
                        $v['billingcycle'] = '';
                        $v['billingcycle_zh'] = lang('PRICE_NO_CONFIG');
                    }
                }
                if ($paytype['pay_type'] == 'recurring' && in_array($v['type'], array_keys(config('developer_app_product_type')))) {
                    if (($pricing['annually'] ?? -1) > 0) {
                        $v['product_price'] = $pricing['annually'];
                        $v['setup_fee'] = $pricing['asetupfee'];
                        $v['billingcycle'] = 'annually';
                        $v['billingcycle_zh'] = lang('ANNUALLY');
                    }
                }
                $v['product_price'] = bcadd($v['setup_fee'], $v['product_price'], 2);
                $cart_logic = new Cart;
                $rebate_total = 0;
                $config_total = $v['billingcycle'] !== '' ? $cart_logic->getProductDefaultConfigPrice($v['id'], $currencyid, $v['billingcycle'], $rebate_total) : 0;
                $rebate_total = bcadd($v['product_price'], $rebate_total, 2);
                $v['product_price'] = bcadd($v['product_price'], $config_total, 2);
                if ($v['api_type'] == 'zjmf_api' && $v['upstream_version'] > 0 && $v['upstream_price_type'] == 'percent') {
                    $v['product_price'] = bcmul($v['product_price'], $v['upstream_price_value'], 2) / 100;
                    if ($v['ontrial'] == 1) {
                        $v['ontrial_price'] = bcmul($v['ontrial_price'], $v['upstream_price_value'] / 100, 2);
                        $v['ontrial_setup_fee'] = bcmul($v['ontrial_setup_fee'], $v['upstream_price_value'] / 100, 2);
                    }
                    $rebate_total = bcmul($rebate_total, $v['upstream_price_value'], 2) / 100;
                }
                if ($v['api_type'] == 'resource') {
                    $grade = resourceUserGradePercent($uid, $v['id']);
                    $v['product_price'] = bcmul($v['product_price'], $grade / 100, 2);
                    if ($v['ontrial'] == 1) {
                        $v['ontrial_price'] = bcmul($v['ontrial_price'], $grade / 100, 2);
                        $v['ontrial_setup_fee'] = bcmul($v['ontrial_setup_fee'], $grade / 100, 2);
                    }
                    $rebate_total = bcmul($rebate_total, $grade / 100, 2);
                }
                $flag = getSaleProductUser($v['id'], $uid);
                $v['sale_price'] = $v['bates'] = 0;
                if ($flag) {
                    if ($flag['type'] == 1) {
                        $bates = bcdiv($flag['bates'], 100, 2);
                        $rebate = bcmul($rebate_total, 1 - $bates, 2) < 0 ? 0 : bcmul($rebate_total, 1 - $bates, 2);
                        $v['sale_price'] = bcsub($v['product_price'], $rebate, 2) < 0 ? 0 : bcsub($v['product_price'], $rebate, 2);
                        $v['bates'] = bcmul($v['product_price'], 1 - $bates, 2);
                    } elseif ($flag['type'] == 2) {
                        $bates = $flag['bates'];
                        $rebate = $rebate_total < $bates ? $rebate_total : $bates;
                        $v['sale_price'] = bcsub($v['product_price'], $rebate, 2) < 0 ? 0 : bcsub($v['product_price'], $rebate, 2);
                        $v['bates'] = $bates;
                    }
                }
            }
            $v['pay_type'] = json_decode($v['pay_type'], true);
            $newfilterproducts[$key] = $v;
        }

        return jsons(['status' => 200, 'msg' => lang('SUCCESS MESSAGE'), 'count' => $count, 'currencies' => $currenciesfilter, 'default_currency' => $currency, 'products' => $newfilterproducts ?: [], 'order_page_style' => intval(configuration('order_page_style'))]);
    }
}
