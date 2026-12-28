<?php

namespace App\Services\Cart;

final class CheckoutEligibility
{
    public static function resourceAvailable(): bool
    {
        return function_exists('resourceUserGradePercent') && function_exists('resourceHostCreate') && function_exists('resourceCurl');
    }

    public function check(int $uid, array $cart_data, array $user_info, mixed $payment, CheckoutChannel $channel, CheckoutCallbacks $callbacks): ?array
    {
        $prod = $quotas = [];
        foreach ($cart_data["products"] as $value) {
            $pid = $value["pid"];
            if (isset($prod[$pid])) {
                $prod[$pid]["qty"] += $value["qty"];
                continue;
            }
            $product = \App\Support\ThinkDbBridge::name("products")->field("id,name,is_truename,is_bind_phone,clientscount,api_type,upstream_pid,zjmf_api_id,pay_type")->where("id", $value["pid"])->find();
            if (!$product) {
                return $channel->error("product_missing");
            }
            if ($product['api_type'] === 'resource' && !self::resourceAvailable()) {
                return $channel->error('resource_unavailable');
            }
            $api = \App\Support\ThinkDbBridge::name("api_user_product")->field("ontrial,qty")->where("uid", $uid)->where("pid", $value["pid"])->find();
            if (!empty($api)) {
                $product["clientscount"] = intval($api["qty"]);
            }
            if ($product["api_type"] == "zjmf_api") {
                $key = $product["zjmf_api_id"].':'.$product["upstream_pid"];
                if (!array_key_exists($key, $quotas)) {
                    $res = ($callbacks->upstream)($product["zjmf_api_id"], "cart/ontrialmax", ["pid" => $product["upstream_pid"]], 5, "GET");
                    try {
                        $quotas[$key] = UpstreamPurchaseConstraints::quota($res);
                    } catch (\UnexpectedValueException $error) {
                        return ["status" => $channel->errorStatus(), "msg" => $error->getMessage()];
                    }
                }
                $product["clientscount"] = $quotas[$key] ?? $product["clientscount"];
            }
            $product["qty"] = $value["qty"];
            $product["clientscount_rule"] = json_decode($product["pay_type"], true)["clientscount_rule"] ?? 0;
            $prod[$pid] = $product;
        }
        foreach ($prod as $k => $value) {
            if ($value["clientscount"] > 0) {
                $pay_ontrial_num_rule = $value["clientscount_rule"];
                $whereMap = [];
                if ($pay_ontrial_num_rule) {
                    $whereMap["domainstatus"] = "Active";
                }
                $productcounbt = \App\Support\ThinkDbBridge::name("host")->field("id")->where("productid", $k)->where("uid", $uid)->where($whereMap)->count();
                if ($value["clientscount"] < $productcounbt + $value["qty"]) {
                    $result["status"] = $channel->errorStatus();
                    $result["msg"] = $channel->message("client_limit", [$value["name"]]);
                    return $result;
                }
            }
        }
        $msg = $msg1 = $res_msg1 = $res_msg2 = [];
        $flag = ($callbacks->certified)($uid);
        $flag1 = $user_info["phonenumber"];
        foreach ($cart_data["products"] as $value) {
            $product = $prod[$value["pid"]];
            if (!$flag && ($product["is_truename"] == 1 || configuration("certifi_isrealname") == 1)) {
                $msg[] = $product["name"];
            }
            if (!$flag1 && $product["is_bind_phone"] == 1) {
                $msg1[] = $product["name"];
            }
        }
        if (!$flag && count($msg) >= 1) {
            $msg = array_unique($msg);
            $res_msg1 = ["status" => 410, "msg" => $channel->message("certification", [implode("，", $msg)])];
        }
        if (!$flag1 && count($msg1) >= 1) {
            $res_msg2 = ["status" => 415, "msg" => $channel->message("phone", [implode("，", $msg1)])];
        }
        if ($res_msg1 && $res_msg2) {
            $res_msg["status"] = $res_msg1["status"];
            $res_msg["msg"] = $res_msg1["msg"];
            $res_msg["msg_phone"] = $res_msg2["msg"];
            return $res_msg;
        } else {
            if ($res_msg1) {
                return $res_msg1;
            } else {
                if ($res_msg2) {
                    return $res_msg2;
                }
            }
        }
        $gateway = gateway_list1();
        if (!empty($payment) && !in_array($payment, array_column($gateway, "name"))) {
            $result["status"] = $channel->errorStatus();
            $result["msg"] = $channel->message("payment");
            return $result;
        }
        return null;
    }
}
