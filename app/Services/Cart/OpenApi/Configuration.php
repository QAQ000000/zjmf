<?php

namespace App\Services\Cart\OpenApi;

use App\Services\Cart\CheckoutCartInput;
use App\Services\Logic\Cart;

final class Configuration
{
    public function productsConfig($request, \Closure $subPricing)
    {
        $param = $request->param();
        $uid = request()->uid;
        $currencyid = priorityCurrency($uid);
        $currency = get_currency();
        $pid = null;
        $group_id = null;
        $fgid = null;
        if (isset($param["product_id"])) {
            $pid = intval($param["product_id"]);
            $group_id = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->value("gid") ?: 0;
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["group_id"])) {
            $group_id = intval($param["group_id"]);
            $fgid = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $group_id)->value("gid") ?: 0;
        } elseif (isset($param["first_group_id"])) {
            $fgid = intval($param["first_group_id"]);
        }
        if (empty($fgid) && empty($group_id) && empty($pid)) {
            return json(["status" => 400, "msg" => "param miss"]);
        }
        $fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where(function (\think\db\Query $query) use($fgid) {
            if (isset($fgid)) {
                $query->where("id", $fgid);
            }
        })->order("order", "asc")->order("id", "asc")->select()->toArray();
        if (empty($fgs)) {
            $fgs[] = ["id" => 0, "name" => "", "fields" => [], "group" => []];
        }
        foreach ($fgs as &$fg) {
            $fg["fields"] = \App\Support\ThinkDbBridge::name("product_first_groups_customfields")->field("name,value")->where("relid", $fg["id"])->select()->toArray();
            $gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline")->where("hidden", 0)->where(function (\think\db\Query $query) use($fg, $group_id) {
                if ($fg["id"] == 0) {
                    $query->where("order_frm_tpl", "uuid");
                } else {
                    $query->where("gid", $fg["id"]);
                }
                if (isset($group_id)) {
                    $query->where("id", $group_id);
                }
            })->order("order", "asc")->select()->toArray();
            foreach ($gs as &$g) {
                $g["fields"] = \App\Support\ThinkDbBridge::name("product_groups_customfields")->field("name,value")->where("relid", $g["id"])->select()->toArray();
                if ($pid) {
                    $pids = [$pid];
                } else {
                    $pids = \App\Support\ThinkDbBridge::name("products")->where("gid", $g["id"])->column("id");
                }
                foreach ($pids as $productId) {
                    $cart = new \app\common\logic\Cart();
                    $product = $cart->getProductCycle($productId, $currencyid);
                    $customfields = new \app\common\logic\Customfields();
                    $fields = $customfields->getCartCustomField($productId);
                    $config_logic = new \app\common\logic\ConfigOptions();
                    $alloption = $config_logic->openAPIConfig($productId);
                    $configoptions_cycle = array_column($product["cycle"], "billingcycle");
                    foreach ($alloption as $con_k => $con_v) {
                        if (!empty($con_v["sub"])) {
                            foreach ($con_v["sub"] as $sub_k => $sub_v) {
                                $alloption[$con_k]["sub"][$sub_k]["pricing"][0] = $subPricing($configoptions_cycle, array_slice($sub_v["pricing"] ?? [], 0, 1));
                            }
                        }
                    }
                    $product["configoptions"] = $alloption;
                    $product["custom_fields"] = $fields;
                    $g["products"][] = $product;
                }
            }
            $fg["group"] = $gs;
        }
        $data = ["currency" => $currency, "first_group" => $fgs];
        return json(["status" => 200, "msg" => "Success message", "data" => $data]);
    }

    public function goodsConfig($request, \Closure $linkage, \Closure $tree, \Closure $filterConfig)
    {
        $param = $request->param();
        $pid = intval($param["pid"] ?? 0);
        $billingcycle = $param["billingcycle"] ?? "";
        if (!$pid || !\App\Support\ThinkDbBridge::name("products")->where("id", $pid)->count()) {
            return json(["status" => 400, "msg" => "param miss"]);
        }
        $uid = request()->uid;
        $currencyid = priorityCurrency($uid);
        $currency = get_currency();
        $cart = new Cart();
        $product = $cart->getProductCycle($pid, $currencyid);
        if (!$product) {
            return json(["status" => 400, "msg" => "Product does not exist"]);
        }
        if ($billingcycle === "") {
            $billingcycle = Cart::defaultProductCycle($product);
        } elseif (!in_array($billingcycle, array_column($product["cycle"], "billingcycle"), true)) {
            return json(["status" => 400, "msg" => "Cycle is error"]);
        }
        $customfields = new \app\common\logic\Customfields();
        $fields = $customfields->getCartCustomField($pid);
        $config_logic = new \app\common\logic\ConfigOptions();
        $alloption = $config_logic->getConfigInfo($pid);
        $hook_filter = $filterConfig("pre_cart_product_config", ["uid" => $uid, "pid" => $pid, "options" => $alloption]);
        if ($hook_filter) {
            $alloption = $hook_filter;
        }
        $alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
        $data = ["currency" => $currency, "product" => $product, "option" => $alloption, "custom_fields" => $fields];
        if (getEdition()) {
            $alloption = $linkage($alloption);
            $alloption = $tree($alloption);
            $cids = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id")->leftJoin("product_config_links b", "b.gid = a.gid")->leftJoin("product_config_groups c", "a.gid = c.id")->where("b.pid", $pid)->order("a.order", "asc")->order("a.id", "asc")->column("a.id");
            $links = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIN("config_id", $cids)->where("type", "condition")->where("relation_id", 0)->withAttr("sub_id", function ($value) {
                return json_decode($value, true);
            })->select()->toArray();
            if (!empty($links[0])) {
                foreach ($links as &$link) {
                    $result = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("relation_id", $link["id"])->withAttr("sub_id", function ($value) {
                        return json_decode($value, true);
                    })->select()->toArray();
                    $link["result"] = $result;
                }
            }
            $data["option"] = $alloption;
            $data["links"] = $links;
        }
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }

    public function cartEditPage($request, \Closure $linkage, \Closure $tree)
    {
        $param = $request->param();
        $i = filter_var($param["position"] ?? null, FILTER_VALIDATE_INT);
        if ($i === false || $i < 0) {
            return json(["status" => 400, "msg" => "Product does not exist"]);
        }
        $uid = request()->uid;
        $shop = new \app\common\logic\Shop($uid);
        $cart_data = $shop->getProductSession($i);
        if (empty($cart_data["pid"]) || !is_string($cart_data["billingcycle"] ?? null) || !db("products")->where("id", $cart_data["pid"])->value("id")) {
            return json(["status" => 400, "msg" => "Product does not exist"]);
        }
        $pid = $cart_data["pid"];
        $billingcycle = $cart_data["billingcycle"];
        foreach (["configoptions", "customfield"] as $field) {
            if (!is_array($cart_data[$field] ?? [])) {
                return json(["status" => 400, "msg" => "Cart product data is invalid"]);
            }
            $cart_data[$field] ??= [];
        }
        $quantity = CheckoutCartInput::quantity($cart_data["qty"] ?? 1);
        if (!$quantity) {
            return json(["status" => 400, "msg" => "Cart product data is invalid"]);
        }
        $currencyid = priorityCurrency(intval($uid));
        $currency = get_currency();
        $customfields = new \app\common\logic\Customfields();
        $fields = $customfields->getCartCustomField($pid);
        $cart = new \app\common\logic\Cart();
        $product = $cart->getProductCycle($pid, $currencyid);
        $config_logic = new \app\common\logic\ConfigOptions();
        $alloption = $config_logic->getConfigInfo($pid);
        $alloption = $config_logic->configShow($alloption, $currencyid, $billingcycle);
        $data = ["currency" => $currency, "product" => $product, "option" => $alloption, "custom_fields" => $fields, "config_options" => $cart_data["configoptions"], "custom_fields_value" => $cart_data["customfield"], "billingcyle" => $billingcycle, "host" => $cart_data["host"] ?? "", "password" => $cart_data["password"] ?? "", "qty" => $quantity, "hostid" => intval($cart_data["hostid"] ?? 0)];
        if (getEdition()) {
            $alloption_ids = $alloption ? array_column($alloption, "id") : [];
            $cart_data_ids = $cart_data["configoptions"] ? array_keys($cart_data["configoptions"]) : [];
            if (array_intersect($alloption_ids, $cart_data_ids)) {
                foreach ($alloption as $key => $val) {
                    if (!in_array($val["id"], $cart_data_ids)) {
                        unset($alloption[$key]);
                    }
                }
            }
            $alloption = $linkage($alloption);
            $alloption = $tree($alloption);
            $cids = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id")->leftJoin("product_config_links b", "b.gid = a.gid")->leftJoin("product_config_groups c", "a.gid = c.id")->where("b.pid", $pid)->order("a.order", "asc")->order("a.id", "asc")->column("a.id");
            $links = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIN("config_id", $cids)->where("type", "condition")->where("relation_id", 0)->withAttr("sub_id", function ($value) {
                return json_decode($value, true);
            })->select()->toArray();
            if (!empty($links[0])) {
                foreach ($links as &$link) {
                    $result = \App\Support\ThinkDbBridge::name("product_config_options_links")->where("relation_id", $link["id"])->withAttr("sub_id", function ($value) {
                        return json_decode($value, true);
                    })->select()->toArray();
                    $link["result"] = $result;
                }
            }
            $data["option"] = $alloption;
            $data["links"] = $links;
        }
        return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
    }
}
