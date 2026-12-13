<?php

namespace App\Services\Theme;

use App\Services\Products\Catalogue\ProductDisplayPrice;

use App\Services\Logic\Currencies;

final class ProductCatalogueViewData
{
    public function currencyPriority($currencyId = "", $uid = "")
    {
        return app(Currencies::class)->catalogueCurrency($currencyId, $uid);
    }

    public function firstGroups($param, $tagDataVal)
    {
        $filterproductgroups = [];
        $productgroups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name,hidden,order")->where("hidden", 0)->where(function (\think\db\Query $query) use ($tagDataVal) {
            if (is_array($tagDataVal) && $tagDataVal !== []) $query->whereIn("id", $tagDataVal);
        })->order("order", "asc")->select();
        foreach ($productgroups as $key => $productgroup) {
            $filterproductgroups[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $productgroup);
        }
        return $filterproductgroups;
    }

    public function secondGroups($param, $tagDataVal)
    {
        $secondGroups = [];
        $productgroups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden", 0)->where(function (\think\db\Query $query) use ($tagDataVal) {
            if (is_array($tagDataVal) && $tagDataVal !== []) $query->whereIn("id", $tagDataVal);
        })->where("order_frm_tpl", "<>", "uuid")->order("order", "asc")->select();
        $products = \App\Support\ThinkDbBridge::name("products")->fieldRaw("count(`gid`) as count,gid")->group("gid")->select()->toArray();
        $products = array_column($products, "count", "gid");
        foreach ($productgroups as $key => $productgroup) {
            $secondGroups[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $productgroup);
            $secondGroups[$key]["count"] = $products[$productgroup["id"]] ?? 0;
        }
        return $secondGroups;
    }

    public function product($params, $tagDataVal, callable $currencyPriority, bool $byGroup = false)
    {
        $currencies = get_currency();
        $currenciesfilter = [];
        foreach ($currencies as $kk => $currencie) {
            $currenciesfilter[$kk] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $currencie);
        }
        $currency = isset($params["currencyid"]) ? intval($params["currencyid"]) : "";
        $uid = !empty(request()->uid) ? request()->uid : "";
        $currency = $currencyPriority($currency, $uid);
        $currencyid = $currency["id"] ?? 0;
        if (!$currencyid) {
            return jsons(["status" => 400, "msg" => lang("NO_THIS_CURRENCY")]);
        }
        $products = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,upstream_version,upstream_price_type,upstream_price_value,stock_control,qty")->where("hidden", 0)->where(function (\think\db\Query $query) use ($tagDataVal, $byGroup) {
            if (is_array($tagDataVal) && $tagDataVal !== []) $query->whereIn($byGroup ? "gid" : "id", $tagDataVal);
        })->where("p_uid", 0)->where("retired", 0)->order("order", "asc")->select()->toArray();
        foreach ($products as $kkk => $product) {
            $filterproducts[$kkk] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $product);
        }
        $cart_logic = new \app\common\logic\Cart();
        $catalogue = $cart_logic->cataloguePricing($filterproducts ?? [], $currencyid, $uid);
        foreach ($filterproducts ?? [] as $key => $v) {
            if (!empty($v)) {
                $display = ProductDisplayPrice::forProduct($cart_logic, $catalogue, $v, (int) $currencyid, (int) $uid, $eligible);
                $flag = $catalogue["discounts"][$v["id"]] ?? false;
                $v += $display + ProductDisplayPrice::discount($display["product_price"], $eligible, $flag);
            }
            $v["pay_type"] = json_decode($v["pay_type"], true);
            $newfilterproducts[$key] = $v;
            if ($v["billingcycle"] == "") {
                unset($newfilterproducts[$key]);
            }
        }
        $newfilterproducts = array_values($newfilterproducts ?? []);
        $array = ["default_currency" => $currency, "products" => $newfilterproducts];
        return $array;
    }
}
