<?php

namespace App\Services\Products;

use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Services\Pricing\PriceDecimal;
use App\Services\Products\Catalogue\ProductDisplayPrice;
use App\Services\Logic\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ApiProductDetails
{
    public const PRODUCT_COLUMNS = [
        'id', 'type', 'gid', 'name', 'description', 'pay_method', 'tax', 'order', 'pay_type', 'api_type',
        'upstream_version', 'upstream_price_type', 'upstream_price_value', 'stock_control', 'qty',
    ];

    public function proDetail(Request $request)
    {
        $param = $request->param();

        if (isset($param['pids'])) {
            if (!is_array($param['pids']) && !is_scalar($param['pids'])) {
                return json(['status' => 400, 'msg' => '商品ID格式错误']);
            }
            $pids = is_array($param['pids']) ? $param['pids'] : explode(',', (string) $param['pids']);
            foreach ($pids as &$pid) {
                if (!is_scalar($pid) || !ctype_digit(trim((string) $pid))) {
                    return json(['status' => 400, 'msg' => '商品ID格式错误']);
                }
                $pid = (int) trim((string) $pid);
            }
            unset($pid);
            $pids = array_values(array_unique($pids));
        } else {
            $pids = DB::table('products')->pluck('id')->all();
        }

        $logic = new Product();

        $concurrent = $logic->concurrent;

        if (count($pids)>$concurrent){

            return json(['status'=>400,'msg'=>"商品数量过多,请分批请求,最大请求数量为{$concurrent}个"]);

        }

        $detail = [];

        foreach ($pids as $pid){

            $tmp = $logic->getDetailCache($pid);

            if (empty($tmp)){

                $logic->updateDetailCache([$pid]);

            }

            $tmp = $logic->getDetailCache($pid);

            if (isset($tmp[$pid])) {
                $detail[$pid] = $tmp[$pid];
            }

        }

        $data = [
            'detail' => $detail
        ];

        return json([
            'status' => 200,
            'msg' => '请求成功',
            'data' => $data
        ]);
    }

    public function detail(Request $request)
    {
        $param = $request->param();

        $id = $param['id']??0;

        $v = (array) DB::table('products')->where('id', $id)->first(self::PRODUCT_COLUMNS);
        if (empty($v)) {
            return json(['status' => 404, 'msg' => '商品不存在']);
        }

        $currency = (int) app(Currencies::class)->getDefaultCurrencyId();
        $uid = (int) ($request->uid ?? 0);
        $cart = new Cart();
        $catalogue = $cart->cataloguePricing([$v], $currency, $uid);
        if (empty($catalogue['products'][$id]) && !empty(json_decode((string) $v['pay_type'], true)['pay_ontrial_status'])) {
            return json(['status' => 400, 'msg' => '商品计费周期未配置']);
        }
        $v = self::displayProduct($cart, $catalogue, $v, $currency, $uid);
        if ($v['billingcycle'] === '') {
            return json(['status' => 400, 'msg' => '商品计费周期未配置']);
        }

        $logic = new \app\common\logic\Product();
        $tmp = $logic->getDetailCache($id);
        if (empty($tmp)) {
            $logic->updateDetailCache([$id]);
            $tmp = $logic->getDetailCache($id);
        }
        $v["customfields"] = $tmp[$id]["customfields"] ?? [];

        return json([
            'status' => 200,
            'msg' => '请求成功',
            'data' => [
                'product' => $v
            ]
        ]);
    }

    public static function displayProduct(Cart $cart, array $catalogue, array $product, int $currency, int $uid): array
    {
        $display = ProductDisplayPrice::forProduct($cart, $catalogue, $product, $currency, $uid, $eligible);
        $rule = $catalogue['discounts'][$product['id']] ?? false;
        $product += $display + ProductDisplayPrice::discount($display['product_price'], $eligible, $rule);
        $type = json_decode((string) $product['pay_type'], true)['pay_type'] ?? '';
        $product['pay_type'] = $type === 'recurring' ? 'recurring_prepayment' : $type;
        foreach (['setup_fee', 'ontrial_price', 'ontrial_setup_fee'] as $field) {
            if (isset($product[$field]) && $product['billingcycle'] !== 'free') {
                $product[$field] = bcadd(PriceDecimal::normalize($product[$field]), '0', 2);
            }
        }
        $product['has_bates'] = (int) (bool) $rule;
        $product['price'] = $display['product_price'];
        $product['cycle'] = $display['billingcycle_zh'];

        return $product;
    }
}
