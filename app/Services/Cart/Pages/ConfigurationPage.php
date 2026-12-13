<?php

namespace App\Services\Cart\Pages;

use App\Services\Cart\Home\CartItems;
use App\Services\Cart\Home\HomeCartContext;
use App\Services\Cart\Home\ProductConfiguration;
use App\Services\Cart\Home\ProductQuote;

final class ConfigurationPage
{
    public function data($request, HomeCartContext $cartContext, $param, CartPageContext $context)
    {
        if ($request->isPost()) {
            $url_param = $context->customUrl($param);
            $site = !empty($param["site"]) ? "&site=" . $param["site"] : "";
            $senior = new \app\common\logic\SeniorConf();
            $msg = $senior->checkConf($param["pid"] ?? 0, $param["configoption"] ?? []);
            $data["ErrorMsg"] = $msg;
            if (empty($msg)) {
                if (isset($param["i"])) {
                    $editToShop = app(CartItems::class, ["context" => $cartContext])->editToShop($request);
                    if ($editToShop["status"] == 200) {
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($context->viewModel()->domain . "/cart?action=viewcart" . $site . $url_param));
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
                        throw new \Illuminate\Http\Exceptions\HttpResponseException(redirect($context->viewModel()->domain . "/cart?action=viewcart" . $site . $url_param));
                    } else {
                        $data["ErrorMsg"] = $addToShop["msg"];
                    }
                }
            }
        }
        $editing = isset($param["i"]) && $param["i"] >= 0;
        $configuration = app(ProductConfiguration::class, ["context" => $cartContext]);
        $setConfig = $editing ? $configuration->editToShopPage() : $configuration->setConfig();
        $data["Title"] = get_title_lang("title_confProductFun");
        $context->selectTheme();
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
        if (\is_profession()) {
            $getTotalConfigoption = [];
            $range = [4, 7, 9, 11, 14, 15, 16, 17, 18, 19];
            foreach ($setConfig["option"] as $setConfigOption) {
                $configoptionKey = $setConfigOption["id"];
                $configoptionVal = null;
                if ($setConfigOption["option_type"] == 5) {
                    foreach (($setConfigOption["sub"] ?? []) as $setConfigOptionSub) {
                        if (!empty($setConfigOptionSub["child"][0]["id"])) {
                            $configoptionVal = $setConfigOptionSub["child"][0]["id"];
                            break;
                        }
                    }
                } elseif ($setConfigOption["option_type"] == 12) {
                    $configoptionVal = $setConfigOption["sub"][0]["area"][0]["id"] ?? null;
                } else {
                    if (in_array($setConfigOption["option_type"], $range)) {
                        $configoptionVal = $setConfigOption["sub"][0]["qty_minimum"] ?? null;
                    } else {
                        $configoptionVal = $setConfigOption["sub"][0]["id"] ?? null;
                    }
                }
                if ($configoptionVal !== null && $configoptionVal >= 0) {
                    $getTotalConfigoption[$configoptionKey] = $configoptionVal;
                }
            }
            $billing_cycle_unit = ["hour" => 1, "day" => 24, "monthly" => 720, "quarterly" => 2160, "semiannually" => 4320, "annually" => 8640, "biennially" => 17280, "triennially" => 25920, "fourly" => 34560, "fively" => 43200, "sixly" => 51840, "sevenly" => 60480, "eightly" => 69120, "ninely" => 77760, "tenly" => 86400];
            $billing_cycle_base = "";
            $cycle_base_pricing = 0;
            foreach ($setConfig["product"]["cycle"] as $cycleKey => $cycle) {
                if ($cycle["billingcycle"] == "ontrial" || $cycle["billingcycle"] == "free" || $cycle["billingcycle"] == "onetime") {
                    continue;
                }
                $request->billingcycle = $cycle["billingcycle"];
                $request->configoption = $getTotalConfigoption;
                $request->pid = $setConfig["product"]["id"];
                $request->qty = 1;
                $getTotal2 = app(ProductQuote::class, ["context" => $cartContext])->getTotal();
                if (($getTotal2["status"] ?? 400) != 200) {
                    if (empty($data["ErrorMsg"])) {
                        $data["ErrorMsg"] = $getTotal2["msg"] ?? lang("ERROR MESSAGE");
                    }
                    continue;
                }
                $setConfig["product"]["cycle"][$cycleKey]["total"] = $getTotal2["products"]["total"];
                if (empty($billing_cycle_base)) {
                    $billing_cycle_base = $cycle["billingcycle"];
                    $cycle_base_pricing = $getTotal2["products"]["total"];
                    if ($cycle["billingcycle"] == "hour") {
                        $cycle_base_pricing = ($cycle["hour_cycle"] ?? 0) > 0 ? $cycle_base_pricing / $cycle["hour_cycle"] : 0;
                    } elseif ($cycle["billingcycle"] == "day") {
                        $cycle_base_pricing = ($cycle["day_cycle"] ?? 0) > 0 ? $cycle_base_pricing / $cycle["day_cycle"] : 0;
                    }
                } else {
                    if (!empty($billing_cycle_base)) {
                        if ($cycle["billingcycle"] == "day") {
                            $cycle_base_multiple = $billing_cycle_unit["day"] * ($cycle["day_cycle"] ?? 0) / $billing_cycle_unit[$billing_cycle_base];
                        } else {
                            $cycle_base_multiple = $billing_cycle_unit[$cycle["billingcycle"]] / $billing_cycle_unit[$billing_cycle_base];
                        }
                        $difference = $cycle_base_multiple * $cycle_base_pricing;
                        if ($difference <= 0) {
                            continue;
                        }
                        $discount = sprintf("%.2f", $getTotal2["products"]["total"] / $difference) * 10;
                        if ($discount < 10) {
                            $setConfig["product"]["cycle"][$cycleKey]["cycle_discount"] = $discount;
                        }
                    }
                }
            }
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
        $data = $context->markDiscounts($data);
        $data["addParam"] = $context->additionalParameters();
        return $data;
    }
}
