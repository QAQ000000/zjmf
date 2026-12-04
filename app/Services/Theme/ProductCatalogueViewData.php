<?php

namespace App\Services\Theme;

use App\Services\Logic\Currencies;
use App\Support\ClientRequestRecord;

final class ProductCatalogueViewData
{
    public function currencyPriority($currencyId = "", $uid = "")
    {
        $currencies = app(Currencies::class);
        if (!empty($currencyId)) {
            $currency = $currencies->findById((int) $currencyId);
        } else {
            $clientCurrency = ClientRequestRecord::read((int) $uid)["currency"] ?? null;
            $currency = $clientCurrency ? $currencies->findById($clientCurrency) : $currencies->findDefault();
        }
        $currency = array_map(function ($v) {
            return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
        }, $currency ?? []);
        unset($currency["format"]);
        unset($currency["rate"]);
        unset($currency["default"]);
        return $currency;
    }

    public function firstGroups($param, $tagDataVal)
    {
        if (is_array($tagDataVal) && count($tagDataVal) > 0) {
            $in = " AND id IN (" . implode(",", $tagDataVal) . ")";
        }
        $productgroups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name,hidden,order")->where("hidden=0" . $in)->order("order", "asc")->select();
        foreach ($productgroups as $key => $productgroup) {
            $filterproductgroups[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $productgroup);
        }
        return $filterproductgroups;
    }

    public function secondGroups($param, $tagDataVal)
    {
        $in = "";
        $secondGroups = [];
        if (is_array($tagDataVal) && count($tagDataVal) > 0) {
            $in = " AND id IN (" . implode(",", $tagDataVal) . ")";
        }
        $productgroups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden=0" . $in)->where("order_frm_tpl", "<>", "uuid")->order("order", "asc")->select();
        $products = \App\Support\ThinkDbBridge::name("products")->field("count(`gid`) as count,gid")->group("gid")->select()->toArray();
        $products = array_column($products, "count", "gid");
        foreach ($productgroups as $key => $productgroup) {
            $secondGroups[$key] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $productgroup);
            $secondGroups[$key]["count"] = $products[$productgroup["id"]] ?? 0;
        }
        return $secondGroups;
    }

    public function product($params, $tagDataVal, callable $currencyPriority)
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
        $currencyid = $currency["id"];
        if (!$currencyid) {
            return jsons(["status" => 400, "msg" => lang("NO_THIS_CURRENCY")]);
        }
        if (is_array($tagDataVal) && count($tagDataVal) > 0) {
            $in = " AND id IN (" . implode(",", $tagDataVal) . ")";
        }
        if (empty($in)) {
            $in = $tagDataVal;
        }
        $products = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,upstream_version,upstream_price_type,upstream_price_value,stock_control,qty")->where("hidden=0" . $in)->where("p_uid", 0)->where("retired", 0)->order("order", "asc")->select()->toArray();
        foreach ($products as $kkk => $product) {
            $filterproducts[$kkk] = array_map(function ($v) {
                return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
            }, $product);
        }
        $cart_logic = new \app\common\logic\Cart();
        $catalogue = $cart_logic->cataloguePricing($filterproducts ?? [], $currencyid, $uid);
        foreach ($filterproducts ?? [] as $key => $v) {
            if (!empty($v)) {
                $paytype = (array) json_decode($v["pay_type"]);
                $pricing = $catalogue["products"][$v["id"]] ?? null;
                if (!empty($paytype["pay_ontrial_status"])) {
                    if ($pricing["ontrial"] >= 0) {
                        $v["product_price"] = $pricing["ontrial"];
                        $v["setup_fee"] = $pricing["ontrialfee"];
                        $v["billingcycle"] = "ontrial";
                        $v["billingcycle_zh"] = lang("ONTRIAL");
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                    $v["ontrial"] = 1;
                    $v["ontrial_cycle"] = $paytype["pay_ontrial_cycle"];
                    $v["ontrial_cycle_type"] = $paytype["pay_ontrial_cycle_type"] ?: "day";
                    $v["ontrial_price"] = $pricing["ontrial"];
                    $v["ontrial_setup_fee"] = $pricing["ontrialfee"];
                } else {
                    $v["ontrial"] = 0;
                }
                if ($paytype["pay_type"] == "free") {
                    $v["product_price"] = 0;
                    $v["setup_fee"] = 0;
                    $v["billingcycle"] = "free";
                    $v["billingcycle_zh"] = lang("FREE");
                } elseif ($paytype["pay_type"] == "onetime") {
                    if ($pricing["onetime"] >= 0) {
                        $v["product_price"] = $pricing["onetime"];
                        $v["setup_fee"] = $pricing["osetupfee"];
                        $v["billingcycle"] = "onetime";
                        $v["billingcycle_zh"] = lang("ONETIME");
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                } else {
                    if (!empty($pricing) && $paytype["pay_type"] == "recurring") {
                        if ($pricing["hour"] >= 0) {
                            $v["product_price"] = $pricing["hour"];
                            $v["setup_fee"] = $pricing["hsetupfee"];
                            $v["billingcycle"] = "hour";
                            $v["billingcycle_zh"] = lang("HOUR");
                        } elseif ($pricing["day"] >= 0) {
                            $v["product_price"] = $pricing["day"];
                            $v["setup_fee"] = $pricing["dsetupfee"];
                            $v["billingcycle"] = "day";
                            $v["billingcycle_zh"] = lang("DAY");
                        } elseif ($pricing["monthly"] >= 0) {
                            $v["product_price"] = $pricing["monthly"];
                            $v["setup_fee"] = $pricing["msetupfee"];
                            $v["billingcycle"] = "monthly";
                            $v["billingcycle_zh"] = lang("MONTHLY");
                        } elseif ($pricing["quarterly"] >= 0) {
                            $v["product_price"] = $pricing["quarterly"];
                            $v["setup_fee"] = $pricing["qsetupfee"];
                            $v["billingcycle"] = "quarterly";
                            $v["billingcycle_zh"] = lang("QUARTERLY");
                        } elseif ($pricing["semiannually"] >= 0) {
                            $v["product_price"] = $pricing["semiannually"];
                            $v["setup_fee"] = $pricing["ssetupfee"];
                            $v["billingcycle"] = "semiannually";
                            $v["billingcycle_zh"] = lang("SEMIANNUALLY");
                        } elseif ($pricing["annually"] >= 0) {
                            $v["product_price"] = $pricing["annually"];
                            $v["setup_fee"] = $pricing["asetupfee"];
                            $v["billingcycle"] = "annually";
                            $v["billingcycle_zh"] = lang("ANNUALLY");
                        } elseif ($pricing["biennially"] >= 0) {
                            $v["product_price"] = $pricing["biennially"];
                            $v["setup_fee"] = $pricing["bsetupfee"];
                            $v["billingcycle"] = "biennially";
                            $v["billingcycle_zh"] = lang("BIENNIALLY");
                        } elseif ($pricing["triennially"] >= 0) {
                            $v["product_price"] = $pricing["triennially"];
                            $v["setup_fee"] = $pricing["tsetupfee"];
                            $v["billingcycle"] = "triennially";
                            $v["billingcycle_zh"] = lang("TRIENNIALLY");
                        } elseif ($pricing["fourly"] >= 0) {
                            $v["product_price"] = $pricing["fourly"];
                            $v["setup_fee"] = $pricing["foursetupfee"];
                            $v["billingcycle"] = "fourly";
                            $v["billingcycle_zh"] = lang("FOURLY");
                        } elseif ($pricing["fively"] >= 0) {
                            $v["product_price"] = $pricing["fively"];
                            $v["setup_fee"] = $pricing["fivesetupfee"];
                            $v["billingcycle"] = "fively";
                            $v["billingcycle_zh"] = lang("FIVELY");
                        } elseif ($pricing["sixly"] >= 0) {
                            $v["product_price"] = $pricing["sixly"];
                            $v["setup_fee"] = $pricing["sixsetupfee"];
                            $v["billingcycle"] = "sixly";
                            $v["billingcycle_zh"] = lang("SIXLY");
                        } elseif ($pricing["sevenly"] >= 0) {
                            $v["product_price"] = $pricing["sevenly"];
                            $v["setup_fee"] = $pricing["sevensetupfee"];
                            $v["billingcycle"] = "sevenly";
                            $v["billingcycle_zh"] = lang("SEVENLY");
                        } elseif ($pricing["eightly"] >= 0) {
                            $v["product_price"] = $pricing["eightly"];
                            $v["setup_fee"] = $pricing["eightsetupfee"];
                            $v["billingcycle"] = "eightly";
                            $v["billingcycle_zh"] = lang("EIGHTLY");
                        } elseif ($pricing["ninely"] >= 0) {
                            $v["product_price"] = $pricing["ninely"];
                            $v["setup_fee"] = $pricing["ninesetupfee"];
                            $v["billingcycle"] = "ninely";
                            $v["billingcycle_zh"] = lang("NINELY");
                        } elseif ($pricing["tenly"] >= 0) {
                            $v["product_price"] = $pricing["tenly"];
                            $v["setup_fee"] = $pricing["tensetupfee"];
                            $v["billingcycle"] = "tenly";
                            $v["billingcycle_zh"] = lang("TENLY");
                        } else {
                            $v["product_price"] = 0;
                            $v["setup_fee"] = 0;
                            $v["billingcycle"] = "";
                            $v["billingcycle_zh"] = lang("PRICE_CONFIG_ERROR");
                        }
                    } else {
                        $v["product_price"] = 0;
                        $v["setup_fee"] = 0;
                        $v["billingcycle"] = "";
                        $v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
                    }
                }
                if ($paytype["pay_type"] == "recurring" && in_array($v["type"], array_keys(config("developer_app_product_type")))) {
                    if ($pricing["annually"] > 0) {
                        $v["product_price"] = $pricing["annually"];
                        $v["setup_fee"] = $pricing["asetupfee"];
                        $v["billingcycle"] = "annually";
                        $v["billingcycle_zh"] = lang("ANNUALLY");
                    }
                }
                $v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
                $rebate_total = 0;
                $config_total = $cart_logic->catalogueDefaultConfigPrice($catalogue, $v["id"], $currencyid, $v["billingcycle"], $rebate_total);
                $rebate_total = bcadd($v["product_price"], $rebate_total, 2);
                $v["product_price"] = bcadd($v["product_price"], $config_total, 2);
                if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
                    $v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
                    $rebate_total = bcmul($rebate_total, $v["upstream_price_value"], 2) / 100;
                }
                $flag = $catalogue["discounts"][$v["id"]] ?? false;
                $v["sale_price"] = $v["bates"] = 0;
                if ($flag) {
                    if ($flag["type"] == 1) {
                        $bates = bcdiv($flag["bates"], 100, 2);
                        $rebate = bcmul($rebate_total, 1 - $bates, 2) < 0 ? 0 : bcmul($rebate_total, 1 - $bates, 2);
                        $v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
                        $v["bates"] = bcmul($v["product_price"], 1 - $bates, 2);
                    } elseif ($flag["type"] == 2) {
                        $bates = $flag["bates"];
                        $rebate = $rebate_total < $bates ? $rebate_total : $bates;
                        $v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
                        $v["bates"] = $bates;
                    }
                }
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
