<?php

namespace App\Services\ProductOptions\Admin;

final class OptionFormData
{
    public function addOptionsPage($params)
    {
        $param = $params;
        $gid = isset($param["gid"]) ? intval($param["gid"]) : "";
        if (!$gid) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $currency = new \app\common\logic\Currencies();
        $currencies = $currency->getCurrencies("id,code");
        $pid = isset($param["pid"]) ? intval($param["pid"]) : "";
        $pay_type_recurring = [];
        if (!empty($pid)) {
            $pay_type = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("pay_type");
            $pay_type = json_decode($pay_type, true);
            $paytype = $pay_type["pay_type"] ?? "";
            $pay_ontrial_status = $pay_type["pay_ontrial_status"] ?? 0;
            // A product whose pay_type is absent (or an unknown value) previously left
            // $field undefined, so the later $field[] writes raised an error and the
            // new-option page answered 500. Start from an empty cycle list.
            $field = [];
            if ($paytype == "onetime") {
                $field = ["osetupfee", "onetime"];
            } elseif ($paytype == "free") {
                $field = [];
            } elseif ($paytype == "recurring") {
                $productPrices = $this->productPrices($pid, $currencies);
                foreach ($currencies as $v) {
                    $product_pricing = $productPrices[$v["id"]] ?? [];
                    $price_type = config("price_type");
                    foreach ($price_type as $vv) {
                        if (($product_pricing[$vv[0]] ?? 0) >= 0 && $vv[0] != "onetime" && $vv[0] != "free") {
                            $field[] = $vv[0];
                            $field[] = $vv[1];
                            $pay_type_recurring[] = $vv[0];
                        }
                    }
                }
            }
            if ($pay_ontrial_status) {
                $field[] = "ontrialfee";
                $field[] = "ontrial";
            }
            $data = ["paytype" => $paytype, "pay_type_recurring" => $pay_type_recurring, "pay_ontrial_status" => $pay_ontrial_status, "cycle" => $field, "type" => config("configurable_option_type_name")];
        } else {
            $data = ["paytype" => "", "pay_type_recurring" => $pay_type_recurring, "pay_ontrial_status" => "", "cycle" => [], "type" => config("configurable_option_type_name")];
        }
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
    }

    public function editConfig($request, callable $getLinkAgeList)
    {
        $params = $request->param();
        $linkAgeList = [];
        $cid = isset($params["cid"]) ? intval($params["cid"]) : "";
        if (!$cid) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $currency = new \app\common\logic\Currencies();
        $currencies = $currency->getCurrencies("id,code");
        $price_type = config("price_type");
        if (isset($params["pid"])) {
            $pid = intval($params["pid"]);
            $productstype = \App\Support\ThinkDbBridge::name("products")->field("type,pay_type")->where("id", $pid)->find();
            $pay_type = json_decode($productstype["pay_type"], true);
            $paytype = $pay_type["pay_type"] ?? "";
            $pay_ontrial_status = $pay_type["pay_ontrial_status"] ?? 0;
            $products_type = $productstype["type"];
            $field = "";
            $pay_type_recurring = [];
            if ($paytype == "onetime") {
                $field .= ",p.osetupfee,p.onetime";
            } elseif ($paytype == "free") {
            } elseif ($paytype == "recurring") {
                $productPrices = $this->productPrices($pid, $currencies);
                foreach ($currencies as $v) {
                    $product_pricing = $productPrices[$v["id"]] ?? [];
                    foreach ($price_type as $vv) {
                        if ($product_pricing[$vv[0]] >= 0 && $vv[0] != "onetime" && $vv[0] != "free") {
                            $field .= ",p." . $vv[1] . ",p." . $vv[0];
                            $pay_type_recurring[] = $vv[0];
                        }
                    }
                }
            }
            if ($pay_ontrial_status) {
                $field .= ",p.ontrialfee,p.ontrial";
            }
        } else {
            $field = ",p.*";
        }
        $option = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->find();
        if (empty($option)) {
            return ["status" => 400, "msg" => lang("ID_ERROR")];
        }
        $optiontype = $option["option_type"];
        $suboptionsQuery = \App\Support\ThinkDbBridge::name("product_config_options_sub")
            ->where("config_id", $cid)->order("sort_order ASC")->order("id ASC");
        if ($optiontype == 3) {
            $suboptionsQuery->limit(1);
        }
        $suboptions = $suboptionsQuery->select()->toArray();
        $pricesBySuboption = [];
        if ($suboptions) {
            $prices = \App\Support\ThinkDbBridge::name("pricing")->alias("p")->field("c.code,p.currency" . $field . ",p.relid as export_relid")
                ->leftJoin("currencies c", "c.id = p.currency")->where("p.type", "configoptions")
                ->whereIn("p.relid", array_column($suboptions, "id"))->select()->toArray();
            foreach ($prices as $price) {
                $subid = $price["export_relid"];
                unset($price["export_relid"]);
                $pricesBySuboption[$subid][] = $price;
            }
        }
        $suboptionsfilter = [];
        foreach ($suboptions as $key => $suboption) {
            $suboption["child"] = new \App\Support\ThinkCollection($pricesBySuboption[$suboption["id"]] ?? []);
            $suboption["cost"] = [];
            $suboptionsfilter[$key] = $suboption;
        }
        $is_upstream_percent_product = false;
        if ($option["upstream_id"] > 0) {
            $product = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.upstream_price_type,a.api_type,a.zjmf_api_id,a.upstream_pid")->leftJoin("product_config_links b", "a.id = b.pid")->leftJoin("product_config_groups c", "b.gid = c.id")->leftJoin("product_config_options d", "d.gid = c.id")->where("d.id", $cid)->find();
            if (!empty($product)) {
                $res = getZjmfUpstreamProductConfig($product["zjmf_api_id"], $product["upstream_pid"]);
                if ($res["status"] == 200) {
                    $upstream_product = $res["data"]["products"];
                    if ($upstream_product["api_type"] == "zjmf_api" && $upstream_product["upstream_pid"] > 0 && $upstream_product["upstream_price_type"] == "percent") {
                        $is_upstream_percent_product = true;
                    }
                    $config_groups = $res["data"]["config_groups"];
                    foreach ($config_groups as $config_group) {
                        $options = $config_group["options"];
                        foreach ($options as $v) {
                            if ($v["id"] == $option["upstream_id"]) {
                                $upstream_option = $v;
                            }
                        }
                    }
                    unset($config_groups);
                }
                if ($upstream_option) {
                    $subs = $upstream_option["sub"];
                    foreach ($subs as $kk => $vv) {
                        foreach ($suboptionsfilter as $kkk => $vvv) {
                            if ($vv["id"] == $vvv["upstream_id"]) {
                                $upstream_config_pricings = $vv["pricings"];
                                if ($is_upstream_percent_product) {
                                    foreach ($upstream_config_pricings as $k4 => $v4) {
                                        foreach ($price_type as $v5) {
                                            $upstream_config_pricings[$k4][$v5[0]] = $v4[$v5[0]] * $upstream_product["upstream_price_value"] / 100;
                                            $upstream_config_pricings[$k4][$v5[1]] = $v4[$v5[1]] * $upstream_product["upstream_price_value"] / 100;
                                        }
                                    }
                                }
                                $suboptionsfilter[$kkk]["cost"] = $upstream_config_pricings;
                            }
                        }
                    }
                    unset($subs);
                    unset($upstream_option);
                }
            }
        }
        $request->sub_id = 0;
        $linkAgeList = $getLinkAgeList($cid);
        unset($is_upstream_percent_product);
        return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "currencies" => $currencies, "option" => $option ?? "", "suboptions" => $suboptionsfilter, "products_type" => $products_type, "pay_type" => $paytype, "pay_type_recurring" => $pay_type_recurring, "pay_ontrial_status" => $pay_ontrial_status, "type" => config("configurable_option_type_name"), "product" => $product ?? [], "link_age_list" => $linkAgeList];
    }

    private function productPrices(int $pid, array $currencies): array
    {
        $rows = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)
            ->whereIn("currency", array_column($currencies, "id"))->select()->toArray();
        $prices = [];
        foreach ($rows as $row) {
            $prices[$row["currency"]] ??= $row;
        }

        return $prices;
    }
}
