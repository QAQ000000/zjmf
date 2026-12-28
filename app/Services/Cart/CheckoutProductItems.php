<?php

namespace App\Services\Cart;

use App\Models\Product;
use App\Services\Products\StockAvailability;

final class CheckoutProductItems
{
    public function prepare(int $uid, array $cart_data, array $user_info, mixed $payment, mixed $checkout, bool $is_direct_purchase, CheckoutChannel $channel, CheckoutCallbacks $callbacks, ?CheckoutPageQuote $pageQuote = null): array
    {
        $product_items = [];
        $product_error = [];
        $create_invoice = false;
        $pricingCalculator = app(\App\Services\Cart\CheckoutPricingCalculator::class);
        $promo = $pricingCalculator->resolveCartPromo((int) $uid, $cart_data, (int) $checkout);
        $one_time = false;
        $currency_info = \App\Support\ThinkDbBridge::name("currencies")->field("id")->where("id", $user_info["currency"])->find();
        if (empty($currency_info)) {
            $currency_info = \App\Support\ThinkDbBridge::name("currencies")->field("id")->where("default", 1)->find();
        }
        if (!$currency_info) {
            return ["error" => $channel->error("currency")];
        }
        $currency = $currency_info["id"];
        $total = "0.00";
        $products = [];
        $requestedStock = [];
        $price_type = config("price_type");
        foreach ($cart_data["products"] as $k => $v) {
            $qty = $v["qty"];
            if ($v["billingcycle"] == "free") {
                $product = \App\Support\ThinkDbBridge::name("products")->where("id", $v["pid"])->find();
            } else {
                $product_price_type = $price_type[$v["billingcycle"]] ?? [];
                if (empty($product_price_type)) {
                    $result["status"] = $channel->errorStatus();
                    $result["msg"] = $channel->message("cycle");
                    return ["error" => $result];
                }
                $product_price_field = "b." . implode(",b.", $product_price_type);
                $product = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.*," . $product_price_field)->leftJoin("pricing b", "b.type=\"product\" and a.id=b.relid and currency=" . $currency)->where("a.id", $v["pid"])->find();
            }
            $products[] = $product;
            if (empty($product)) {
                $result["status"] = $channel->errorStatus();
                $result["msg"] = $channel->message("id");
                return ["error" => $result];
            }
            $pay_type = json_decode((string) $product["pay_type"], true);
            if (!is_array($pay_type) || !Product::isPurchaseCycleAvailable($pay_type, $product, $v["billingcycle"])) {
                return ["error" => $channel->error("cycle", status: 400)];
            }
            if ($v["billingcycle"] == "ontrial" && !($callbacks->trialAllowed)($v["pid"], $uid, $qty, false, true, includeCart: !$is_direct_purchase)) {
                return ["error" => $channel->error("trial_limit", [$product["name"]], 400)];
            }
            if (!empty($pay_type["pay_ontrial_condition"]) && $v["billingcycle"] == "ontrial") {
                $one_error = [];
                foreach ($pay_type["pay_ontrial_condition"] as $vv) {
                    if ($vv == "realname" && !($callbacks->certified)($uid)) {
                        $one_error[] = "实名认证";
                    }
                    if ($vv == "email" && empty($user_info["email"])) {
                        $one_error[] = "邮箱验证";
                    }
                    if ($vv == "phone" && empty($user_info["phonenumber"])) {
                        $one_error[] = "手机验证";
                    }
                    if ($vv == "wechat" && empty($user_info["wechat_id"])) {
                        $one_error[] = "微信验证";
                    }
                }
                if (!empty($one_error)) {
                    $product_error[] = "产品" . $product["name"] . ",试用需要" . implode(",", $one_error);
                }
            }
            if (!empty($product_error)) {
                continue;
            }
            if (!empty($product["retired"]) || (($product["api_type"] ?? null) === "zjmf_api" && !empty($product["hidden"]))) {
                $result["status"] = $channel->errorStatus();
                $result["msg"] = lang("CART_SETTLE_PRO_RETIRED", [$product["name"]]);
                return ["error" => $result];
            }
            $pid = $v["pid"];
            $requestedStock[$pid] = ($requestedStock[$pid] ?? 0) + $qty;
            if ($requestedStock[$pid] > (StockAvailability::quantity($product) ?? PHP_INT_MAX)) {
                $result["status"] = $channel->errorStatus();
                $result["msg"] = $channel->stockError($product["name"]);
                return ["error" => $result];
            }
            $nextduedate = time();
            $customfields = \App\Support\ThinkDbBridge::name("customfields")->where("relid", $v["pid"])->where("type", "product")->order("sortorder", "asc")->select()->toArray();
            if ($v["billingcycle"] === "free") {
                $pageQuote?->addLine($product, $v);
                $product_items[] = $pricingCalculator->buildFreeProductItem(
                    $product,
                    $v,
                    (int) $uid,
                    (int) $currency,
                    (string) $payment,
                    $customfields
                );
            } else {
                $create_invoice = true;
                try {
                    $product_items[] = $pricingCalculator->buildPaidProductItem(
                        $product,
                        $v,
                        $pay_type,
                        (int) $uid,
                        (int) $currency,
                        (string) $payment,
                        (int) $nextduedate,
                        $customfields,
                        $promo,
                        $one_time,
                        $total,
                        $channel === CheckoutChannel::OpenApi, $pageQuote
                    );
                } catch (\DomainException) {
                    return ["error" => $channel->error("cycle", status: 400)];
                }
            }
        }
        if (!empty($product_error)) {
            $result["status"] = $channel->errorStatus();
            $result["msg"] = implode("\n", $product_error);
            return ["error" => $result];
        }
        $total = $total > 0 ? $total : 0;
        return compact('product_items', 'products', 'promo', 'total', 'create_invoice', 'currency');
    }
}
