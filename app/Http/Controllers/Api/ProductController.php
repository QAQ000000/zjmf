<?php
namespace App\Http\Controllers\Api;

use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Services\Logic\Product;
use App\Services\Products\ApiProductDetails;
use App\Services\Logic\Provision;
use Illuminate\Support\Facades\DB;

class ProductController
{
    /**
     * @time 2021-12-02
     * @title 获取所有(或者指定商品ID)商品的ID、名称、本地版本号,以及货币代码
     * @description 获取所有(或者指定商品ID)商品的ID、名称、本地版本号,以及货币代码
     * @url api/product/proinfo
     * @method  GET
     * @author wyh
     * @param .name:pids[] type:array require:0 default:1 other: desc:指定商品ID,数组(可选参数)
     * @return info:商品信息@
     * @info id:ID
     * @info name:名称
     * @info location_version:本地版本号
     */
    public function proInfo()
    {
        $param = request()->param();

        if (isset($param['pids'])){
            if (!is_array($param['pids'])){
                $pids = [$param['pids']];
            }else{
                $pids = $param['pids'];
            }
        }else{
            $pids = [];
        }

        # 全局永久缓存:添加/编辑/修改商品信息、商品配置项信息、价格时,会修改此值
        $logic = new Product();

        $infos = $logic->getInfoCache();

        if (empty($infos)){

            $logic->updateInfoCache();

            $infos = $logic->getInfoCache();
        }

        if (!empty($pids[0])){

            $infos = array_filter($infos,function ($value) use ($pids){
                if (!in_array($value['id'],$pids)){
                    return false;
                }
                return true;
            });

            $infos = array_values($infos);

            # TODO 解决目前新增商品未缓存数据的问题
            if (empty($infos)){

                $logic->updateInfoCache();

                $infos = $logic->getInfoCache();

                $infos = array_filter($infos,function ($value) use ($pids){
                    if (!in_array($value['id'],$pids)){
                        return false;
                    }
                    return true;
                });

                $infos = array_values($infos);

            }
        }

        $currency = DB::table('currencies')->where('default', 1)->value('code');

        $data = [
            'info' => $infos,
            'currency' => $currency
        ];

        return json([
            'status' => 200,
            'msg' => '请求成功',
            'data' => $data
        ]);
    }

    /**
     * @time 2021-12-02
     * @title 获取所有(或者指定商品ID)商品的详细信息
     * @description 获取所有(或者指定商品ID)商品的详细信息
     * @url api/product/prodetail
     * @method  GET
     * @author wyh
     * @param .name:pids[] type:array require:0 default:1 other: desc:指定商品ID,数组(可选参数,尽量传输,否则会内存溢出)
     * @return detail:商品信息@
     */
    public function proDetail()
    {
        return (new ApiProductDetails())->proDetail(request());
    }

    public function proList()
    {
        $filterproducts = DB::table('products')->whereIn('type', ['dcim', 'dcimcloud'])
            ->get(ApiProductDetails::PRODUCT_COLUMNS)->map(static fn (object $row): array => (array) $row)->all();
        $products = $this->displayProducts($filterproducts);
        return json([
            'status' => 200,
            'msg' => '请求成功',
            'data' => [
                'list' => $products
            ]
        ]);
    }

    public function detail()
    {
        return (new ApiProductDetails())->detail(request());
    }

    public function getUpgradeProduct()
    {
        $param = request()->param();
        $id = (int) ($param['id'] ?? 0);
        $pids = DB::table('product_upgrade_products')
            ->where('product_id', $id)
            ->pluck('upgrade_product_id')->all();
        $filterproducts = DB::table('products as p')
            ->leftJoin('product_groups as g', 'g.id', '=', 'p.gid')
            ->leftJoin('product_first_groups as fg', 'fg.id', '=', 'g.gid')
            ->whereIn('p.id', $pids)
            ->whereIn('p.type', ['dcim', 'dcimcloud'])
            ->where('p.hidden', 0)
            ->where('g.hidden', 0)
            ->where('fg.hidden', 0)
            ->where('p.api_type', '<>', 'resource')
            ->get(array_map(static fn (string $column): string => 'p.'.$column, ApiProductDetails::PRODUCT_COLUMNS))
            ->map(static fn (object $row): array => (array) $row)->all();
        $products = array_map(static function (array $product): array {
            unset($product['api_type'], $product['upstream_version'], $product['upstream_price_type'], $product['upstream_price_value']);

            return $product;
        }, $this->displayProducts($filterproducts));
        return json([
            'status' => 200,
            'msg' => '请求成功',
            'data' => ['list' => $products],
        ]);
    }

    private function displayProducts(array $products): array
    {
        $currency = (int) app(Currencies::class)->getDefaultCurrencyId();
        $uid = (int) (request()->uid ?? 0);
        $cart = new Cart();
        $catalogue = $cart->cataloguePricing($products, $currency, $uid);
        $displayed = [];
        foreach ($products as $product) {
            $product = ApiProductDetails::displayProduct($cart, $catalogue, $product, $currency, $uid);
            if ($product['billingcycle'] !== '') {
                $displayed[] = $product;
            }
        }

        return $displayed;
    }

    public function downloadResource(){
        $param = request()->param();

        $Provision = new Provision();
        $result = $Provision->downloadResource($param);
        return json($result);
    }

}
