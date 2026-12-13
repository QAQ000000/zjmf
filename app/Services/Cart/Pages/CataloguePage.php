<?php

namespace App\Services\Cart\Pages;

use App\Services\Cart\Home\CartItems;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductCatalogue;
use App\Services\Cart\Home\ProductConfiguration;

final class CataloguePage
{
    public function data($request, HomeCartContext $cartContext, $param, $products, CartPageContext $context)
    {
        $cartindex = app(ProductCatalogue::class, ["context" => $cartContext])->index();
        $first_groups = $cartindex["first_groups"];
        $product_groups = $context->viewModel()->secondGroups("", "");
        $gidgroup = array_column($product_groups, "id");
        if (!in_array($param["gid"], $gidgroup) && !empty($param["gid"])) {
            $query = http_build_query(array_intersect_key($param, array_flip(["site", "promocode", "aff", "sale"])));
            throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($context->viewModel()->domain . "/cart" . ($query !== "" ? "?" . $query : "")));
        }
        $product_groups_checked = [];
        $order_frm_tpl = $tpl_type = "";
        $_second_k = $_first_k = 0;
        if ($products) {
            $request->pid = $param["pid"] = $param["pid"] ?: $products[0]["id"] ?? null;
            $_second_k = $products[0]["gid"] ?? 0;
            $_second_arr = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $_second_k)->find();
            $_first_k = $_second_arr["gid"] ?? 0;
        }
        if ($_second_k != 0) {
            $request->gid = $param["gid"] = $_second_k;
        }
        if ($_first_k != 0) {
            $request->fid = $param["fid"] = $_first_k;
        }
        foreach ($first_groups as $first_k => $first) {
            if ($param["fid"] == $first["id"]) {
                $_first_k = $first_k;
            }
            foreach ($product_groups as $second) {
                if ($first["id"] == $second["gid"]) {
                    $first_groups[$first_k]["second"][] = $second;
                }
                if ($second["id"] == $param["gid"]) {
                    $product_groups_checked["name"] = $second["name"];
                    $product_groups_checked["headline"] = $second["headline"];
                    $product_groups_checked["tagline"] = $second["tagline"];
                    $order_frm_tpl = $second["order_frm_tpl"];
                    $tpl_type = $second["tpl_type"];
                    $context->selectTheme($order_frm_tpl, $tpl_type);
                }
            }
        }
        $gid_is_true = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $param["gid"])->whereNotIn("gid", [0])->find();
        if (!$gid_is_true) {
            $param["gid"] = null;
        }
        if (!$param["gid"]) {
            $default_group = $first_groups[$_first_k]["second"][0] ?? [];
            $order_frm_tpl = $default_group["order_frm_tpl"] ?? "";
            $tpl_type = $default_group["tpl_type"] ?? "";
            $context->selectTheme($order_frm_tpl, $tpl_type);
            $product_groups_checked["name"] = $default_group["name"] ?? "";
            $product_groups_checked["headline"] = $default_group["headline"] ?? "";
            $product_groups_checked["tagline"] = $default_group["tagline"] ?? "";
        }
        if ($request->isPost()) {
            $url_param = $context->customUrl($param);
            if (isset($param["i"]) && $param["i"]) {
                $editToShop = app(CartItems::class, ["context" => $cartContext])->editToShop($request);
                if ($editToShop["status"] == 200) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($context->viewModel()->domain . "/cart?action=viewcart" . $url_param));
                } else {
                    $data["ErrorMsg"] = $editToShop["msg"];
                }
            } else {
                if ($param["promocode"] ?? "") {
                    $request->promo = $param["promocode"];
                    $context->addPromotion($request);
                }
                $addToShop = app(CartItems::class, ["context" => $cartContext])->addToShop($request);
                if ($addToShop["status"] == 200) {
                    throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($context->viewModel()->domain . "/cart?action=viewcart" . $url_param));
                } else {
                    $data["ErrorMsg"] = $addToShop["msg"];
                }
            }
        }
        if (empty($param["pid"])) {
            $param["pid"] = $cartindex["products"][0]["id"] ?? 0;
            $request->pid = $param["pid"];
        }
        $data["Cart"]["product_groups"] = $first_groups;
        $data["Cart"]["products"] = $param["keywords"] ? $products : $cartindex["products"];
        $data["Cart"]["product_groups_checked"] = $product_groups_checked;
        $data["Cart"]["currency"] = $cartindex["default_currency"];
        $data["Title"] = get_title_lang("title_productFun");
        if ($param["pid"]) {
            $editing = !empty($param["i"]);
            $configuration = app(ProductConfiguration::class, ["context" => $cartContext]);
            $setConfig = $editing ? $configuration->editToShopPage() : $configuration->setConfig();
            if (($setConfig["status"] ?? 400) != 200) {
                $data["ErrorMsg"] = $setConfig["msg"] ?? lang("ERROR MESSAGE");
                return $data;
            }
            if ($editing) {
                $CartConfig["config_options"] = $setConfig["config_options"];
                $CartConfig["custom_fields_value"] = $setConfig["custom_fields_value"];
                $CartConfig["billingcyle"] = $setConfig["billingcyle"];
                $CartConfig["host"] = $setConfig["host"];
                $CartConfig["password"] = $setConfig["password"];
                $CartConfig["qty"] = $setConfig["qty"];
            }
            $CartConfig["product"] = $setConfig["product"];
            $CartConfig["option"] = $setConfig["option"];
            $CartConfig["custom_fields"] = $setConfig["custom_fields"];
            $CartConfig["hosts"] = $setConfig["hosts"];
            $CartConfig["links"] = $setConfig["links"];
            $CartConfig["dafault_currencyid"] = $setConfig["dafault_currencyid"];
            foreach ($setConfig["currency"] as $v) {
                if ($v["id"] == $setConfig["dafault_currencyid"]) {
                    unset($v["default"]);
                    $CartConfig["currency"] = $v;
                }
            }
            $data["CartConfig"] = $CartConfig;
            $data["order_frm_tpl"] = empty($param["carttheme"]) ? $order_frm_tpl : $param["carttheme"];
            $data["tpl_type"] = empty($param["carttheme"]) ? $tpl_type : "custom";
        }
        return $context->markDiscounts($data);
    }
}
