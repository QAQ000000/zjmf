<?php

namespace App\Services\Cart;

use App\Support\ThinkDbBridge;
use app\common\model\ProductModel;

/**
 * Shared checkout promo validation and per-item pricing/discount calculator for Home and OpenAPI carts.
 */
class CheckoutPricingCalculator
{
    /**
     * Validate and hydrate an applicable cart promo code against client/order/product rules.
     */
    public function resolveCartPromo(int $uid, array $cartData, int $checkout): array
    {
        if (empty($cartData["promo"]) || $checkout != 0) {
            return [];
        }
        $promo = ThinkDbBridge::name("promo_code")->where("code", $cartData["promo"])->find();
        if (empty($promo)) {
            return [];
        }
        if ($promo["start_time"] > 0 && $promo["start_time"] > time()) {
            $promo = [];
        }
        if (!empty($promo) && (($promo["max_times"] != 0 && $promo["used"] >= $promo["max_times"]) || ($promo["expiration_time"] > 0 && $promo["expiration_time"] <= time()))) {
            $promo = [];
        }
        $hasOrder = ThinkDbBridge::name("orders")->where("uid", $uid)->find();
        if (!empty($promo["only_new_client"]) && !empty($hasOrder)) {
            $promo = [];
        }
        $hasActiveOrder = ThinkDbBridge::name("orders")->where("uid", $uid)->where("status", "Active")->find();
        if (!empty($promo["only_old_client"]) && empty($hasActiveOrder)) {
            $promo = [];
        }
        if (!empty($promo["once_per_client"])) {
            if (ThinkDbBridge::name("orders")->where("uid", $uid)->where("promo_code", $cartData["promo"])->find()) {
                $promo = [];
            }
        }
        if (!empty($promo["requires"])) {
            $needPid = explode(",", $promo["requires"]);
            $nowPid = array_column($cartData["products"], "pid");
            if (!empty($promo["requires_exist"])) {
                $hasProducts = ThinkDbBridge::name("host")->field("productid")->where("uid", $uid)->where("domainstatus", "Active")->select()->toArray();
                $hasProducts = array_column($hasProducts, "productid") ?: [];
                $nowPid = array_merge($nowPid, $hasProducts);
            }
            if (empty(array_intersect($needPid, $nowPid))) {
                $promo = [];
            }
        }
        if (!empty($promo)) {
            $promo["appliesto"] = explode(",", $promo["appliesto"]);
        }

        return $promo ?: [];
    }

    /**
     * Build a free-product host payload (no invoice generated).
     */
    public function buildFreeProductItem(
        array $product,
        array $item,
        array $payType,
        int $uid,
        int $currency,
        string $payment,
        int $serverId,
        array $customfields,
        ProductModel $productModel,
        $productPriceType = null,
        int &$authId = 0,
        int &$appId = 0
    ): array {
        $qty = $item["qty"];
        $productItem = $this->baseHostPayload($product, $item, $uid, $serverId, $payment, "free");
        $productItem["firstpaymentamount"] = 0;
        $productItem["amount"] = 0;

        $this->attachCustomFields($productItem, $item, $customfields, $authId, $appId);

        $configPrice = $productModel->getConfigOptionsPrice($item["pid"], $currency, $productPriceType);
        if (!empty($item["configoptions"])) {
            foreach ($configPrice as $option) {
                $optionId = $option["id"];
                if (!isset($item["configoptions"][$optionId])) {
                    continue;
                }
                if (judgeOs($option["option_type"])) {
                    $osLogic = new \app\common\logic\ConfigOptions();
                    $os = $osLogic->getOs($optionId, $item["configoptions"][$optionId]);
                    $productItem["os"] = $os["os"] ?? "";
                    $productItem["os_url"] = $os["os_url"] ?? "";
                }
                if (judgeQuantity($option["option_type"])) {
                    $qtyVal = $this->clampOptionQuantity($item["configoptions"][$optionId], $option["qty_minimum"], $option["qty_maximum"]);
                    $item["configoptions"][$optionId] = $qtyVal;
                    $subId = $this->matchFreeQuantitySubId($option["sub"], $qtyVal);
                    if ($subId > 0) {
                        $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $subId, "qty" => $qtyVal];
                    }
                } elseif (isset($option["sub"][$item["configoptions"][$optionId]])) {
                    $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $item["configoptions"][$optionId], "qty" => 0];
                }
            }
        }

        unset($productItem["invoices_items"]);
        return $productItem;
    }

    /**
     * Build a paid/recurring/onetime host payload, its invoice items, and update running total.
     */
    public function buildPaidProductItem(
        array $product,
        array $item,
        array $payType,
        int $uid,
        int $currency,
        string $payment,
        int $serverId,
        int $nextduedate,
        array $customfields,
        ProductModel $productModel,
        array $productPriceType,
        array $promo,
        bool &$oneTimeApplied,
        float|string &$total,
        int &$authId,
        int &$appId,
        bool $zeroRecurringOnFreePromo = false,
        bool $clampFirstPaymentNonNegative = true
    ): array {
        $qty = $item["qty"];
        $productItem = $this->baseHostPayload($product, $item, $uid, $serverId, $payment, $item["billingcycle"]);
        $productItem["nextduedate"] = $nextduedate;
        $productItem["nextinvoicedate"] = $nextduedate;
        $productItem["invoices_items"] = [];

        $nextTime = getNextTime($item["billingcycle"], $payType["pay_" . $item["billingcycle"] . "_cycle"], 0, $payType["pay_ontrial_cycle_type"] ?: "day");
        $label = $payType["pay_type"] == "onetime"
            ? $product["name"]
            : $product["name"] . " (" . date("Y-m-d H", time()) . " - " . date("Y-m-d H", $nextTime) . ") ";
        $itemDesc = [$label];
        $itemDescHome = [$label];

        $this->attachCustomFields($productItem, $item, $customfields, $authId, $appId);

        $priceSetup = $product[$productPriceType[1]];
        $priceCycle = $product[$productPriceType[0]];
        if ($appId > 0 && $authId > 0) {
            $priceCycle = $this->applyDeveloperAppCyclePrice($appId, $authId, $priceCycle);
            $product = ThinkDbBridge::name("products")->field("id,professional_discount")->where("id", $appId)->where("p_uid", ">", 0)->find();
        }

        $pricing = [
            "price_setup" => $priceSetup,
            "price_cycle" => $priceCycle,
            "product_base_sale" => $product[$productPriceType[1]] + $product[$productPriceType[0]],
            "product_base_sale_setupfee" => $product[$productPriceType[1]],
            "product_base_sale_price" => $product[$productPriceType[0]],
            "product_rebate_price" => $product[$productPriceType[0]],
            "product_rebate_setupfee" => $product[$productPriceType[1]],
            "config_base_sale_setupfee" => 0,
            "configoptions_base_sale" => [],
        ];

        $edition = getEdition();
        $configPrice = $productModel->getConfigOptionsPrice($item["pid"], $currency, $productPriceType);
        $this->applyPaidConfigOptions($pricing, $productItem, $item, $configPrice, $currency, $itemDesc, $itemDescHome);
        $this->applyChannelModifiers($pricing, $product, $uid);

        $productTotalPrice = bcadd($pricing["price_setup"], $pricing["price_cycle"]);
        if ($productTotalPrice < 0) {
            $productTotalPrice = 0;
        }
        if ($pricing["price_setup"] > 0) {
            $productItem["invoices_items"][] = ["uid" => $uid, "type" => "setup", "description" => "初装费", "description2" => "初装费", "amount" => $pricing["price_setup"], "due_time" => $nextduedate, "payment" => $payment];
        }
        $productItem["invoices_items"][] = ["uid" => $uid, "type" => "host", "description" => implode("\n", $itemDesc), "description2" => implode("\n", $itemDescHome) ?? "", "amount" => $pricing["price_cycle"], "due_time" => $nextduedate, "payment" => $payment];

        $flag = getSaleProductUser($item["pid"], $uid);
        [
            $productTotalPriceSale,
            $productTotalPriceSaleSetupfee,
            $productTotalPriceSalePrice,
        ] = $this->applyClientGroupDiscount(
            $pricing,
            $productItem,
            $item,
            $flag,
            $edition,
            $productTotalPrice,
            $uid,
            $nextduedate,
            $payment,
            $qty,
            $total
        );

        $this->applyPromoDiscount(
            $productItem,
            $item,
            $promo,
            $flag,
            $pricing["product_base_sale"],
            $pricing["product_base_sale_price"],
            $pricing["configoptions_base_sale"],
            $productTotalPriceSale,
            $productTotalPriceSaleSetupfee,
            $productTotalPriceSalePrice,
            $uid,
            $nextduedate,
            $payment,
            $qty,
            $oneTimeApplied,
            $total,
            $zeroRecurringOnFreePromo
        );

        $productItem["firstpaymentamount"] = $clampFirstPaymentNonNegative
            ? ($productTotalPriceSale > 0 ? $productTotalPriceSale : 0)
            : $productTotalPriceSale;
        $productItem["amount"] = $productTotalPriceSalePrice > 0 ? $productTotalPriceSalePrice : 0;

        return $productItem;
    }

    private function baseHostPayload(array $product, array $item, int $uid, int $serverId, string $payment, string $billingcycle): array
    {
        return [
            "uid" => $uid,
            "productid" => $item["pid"],
            "serverid" => $serverId,
            "regdate" => time(),
            "payment" => $payment,
            "billingcycle" => $billingcycle,
            "domainstatus" => "Pending",
            "create_time" => time(),
            "auto_terminate_reason" => "",
            "product_config" => [],
            "customfields" => [],
            "dcim_os" => array_keys($item["os"] ?? [])[0] ?? 0,
            "os" => array_values($item["os"] ?? [])[0] ?? "",
            "host" => $item["host"] ?? "",
            "password" => $item["password"] ?? "",
            "qty" => $item["qty"],
            "percent_value" => $product["upstream_price_value"],
        ];
    }

    private function attachCustomFields(array &$productItem, array $item, array $customfields, int &$authId, int &$appId): void
    {
        foreach ($customfields as $cv) {
            if (isset($item["customfield"][$cv["id"]])) {
                $productItem["customfields"][] = ["fieldid" => $cv["id"], "value" => $item["customfield"][$cv["id"]]];
            }
        }
        $developerApp = checkDeveloperApp($item["pid"]);
        if (!empty($developerApp)) {
            $hostCustom = ThinkDbBridge::name("customfields")->field("id")->where("type", "product")->where("relid", $item["pid"])->where("fieldname", "hostid")->order("id", "asc")->find();
            if (!empty($hostCustom)) {
                $productItem["customfields"][] = ["fieldid" => $hostCustom["id"], "value" => $item["hostid"]];
            }
            $authId = $item["hostid"];
            $appId = $item["pid"];
        }
    }

    private function clampOptionQuantity($value, $min, $max)
    {
        if ($value < $min || $value > $max) {
            return $min;
        }
        return $value;
    }

    private function matchFreeQuantitySubId(array $subs, $qtyVal): int
    {
        $subId = 0;
        foreach ($subs as $k => $v) {
            if ($subId == 0) {
                $subId = $k;
            }
            if (strpos($v["option_name"], "-") !== false) {
                $range = explode("-", $v["option_name"]);
                if (is_numeric($range[0]) && is_numeric($range[1]) && $range[1] >= $qtyVal && $qtyVal >= $range[0]) {
                    return (int) $k;
                }
            }
        }
        return (int) $subId;
    }

    private function applyDeveloperAppCyclePrice(int $appId, int $authId, $priceCycle)
    {
        $appProduct = ThinkDbBridge::name("products")->field("id,professional_discount")->where("id", $appId)->where("p_uid", ">", 0)->find();
        $activity = ThinkDbBridge::name("app_activity_rel")->alias("a")->field("a.id,b.object,b.discount")->leftJoin("app_activity b", "b.id=a.activity_id")->where("b.start_time", "<=", time())->where("b.end_time", ">=", time())->where("a.pid", $appId)->find();
        $auth = ThinkDbBridge::name("host")->alias("a")->field("a.id,b.config_option2")->leftJoin("products b", "b.id=a.productid")->where("a.id", $authId)->find();
        if (!empty($auth) && $auth["config_option2"] == "professional") {
            if (!empty($activity)) {
                $priceCycle = in_array($activity["object"], [0, 1]) ? round($priceCycle * (100 - $activity["discount"]) / 100, 2) : $priceCycle;
            }
            return round($priceCycle * (100 - $appProduct["professional_discount"]) / 100, 2);
        }
        if (!empty($activity)) {
            $priceCycle = in_array($activity["object"], [0, 2]) ? round($priceCycle * (100 - $activity["discount"]) / 100, 2) : $priceCycle;
        }
        return $priceCycle;
    }

    private function applyPaidConfigOptions(array &$pricing, array &$productItem, array $item, array $configPrice, int $currency, array &$itemDesc, array &$itemDescHome): void
    {
        if (empty($item["configoptions"])) {
            return;
        }
        foreach ($configPrice as $option) {
            $optionId = $option["id"];
            if (!isset($item["configoptions"][$optionId])) {
                continue;
            }
            if (judgeOs($option["option_type"])) {
                $osLogic = app("app\\common\\logic\\ConfigOptions");
                $os = $osLogic->getOs($optionId, $item["configoptions"][$optionId]);
                $productItem["os"] = $os["os"] ?? "";
                $productItem["os_url"] = $os["os_url"] ?? "";
            }
            $itemDescName = strpos($option["option_name"], "|") !== false
                ? substr($option["option_name"], strpos($option["option_name"], "|"))
                : $option["option_name"];

            if (judgeQuantity($option["option_type"])) {
                $qtyVal = $this->clampOptionQuantity($item["configoptions"][$optionId], $option["qty_minimum"], $option["qty_maximum"]);
                $item["configoptions"][$optionId] = $qtyVal;
                $subPriceSetup = 0;
                $subPriceCycle = 0;
                $configBaseSale = 0;
                $configBaseSaleSetupfee = 0;
                $subId = 0;
                foreach ($option["sub"] as $subKey => $subVal) {
                    if ($qtyVal >= $subVal["qty_minimum"] && $qtyVal <= $subVal["qty_maximum"]) {
                        $subPriceSetup = $subVal["price_setup"];
                        $subPriceCycle = $subVal["price_cycle"];
                        $subId = $subKey;
                        break;
                    }
                }
                if ($subId > 0) {
                    $itemDescName .= ": " . $qtyVal;
                    $subPriceSetup = $subPriceSetup < 0 ? 0 : $subPriceSetup;
                    $subPriceCycle = $subPriceCycle < 0 ? 0 : $subPriceCycle;
                    if ($option["hidden"] != 1) {
                        if (judgeQuantityStage($option["option_type"])) {
                            $sum = quantityStagePrice($optionId, $currency, $qtyVal, $item["billingcycle"]);
                            $pricing["price_cycle"] = bcadd($pricing["price_cycle"], $sum[0]);
                            $pricing["price_setup"] = bcadd($pricing["price_setup"], $sum[1]);
                            $configBaseSale = $sum[0] + $sum[1];
                            $configBaseSaleSetupfee = $sum[1];
                        } else {
                            if (intval($qtyVal) > 0) {
                                $pricing["price_setup"] = bcadd($pricing["price_setup"], $subPriceSetup);
                            }
                            $pricing["price_cycle"] = bcadd($pricing["price_cycle"], bcmul($subPriceCycle, $qtyVal));
                            $configBaseSale = (intval($qtyVal) > 0 ? $subPriceSetup : 0) + bcmul($subPriceCycle, $qtyVal);
                            $configBaseSaleSetupfee = intval($qtyVal) > 0 ? $subPriceSetup : 0;
                        }
                    }
                    $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $subId, "qty" => $qtyVal];
                }
                $pricing["config_base_sale_setupfee"] = $configBaseSaleSetupfee;
                $pricing["configoptions_base_sale"][] = [
                    "config_base_sale" => $configBaseSale,
                    "config_base_sale_setupfee" => $configBaseSaleSetupfee,
                    "is_discount" => $option["is_discount"],
                    "id" => $optionId,
                    "is_rebate" => $option["is_rebate"],
                ];
            } else {
                $configBaseSale = 0;
                $configBaseSaleSetupfee = 0;
                $selectedSub = $item["configoptions"][$optionId];
                if (isset($option["sub"][$selectedSub])) {
                    $sub = $option["sub"][$selectedSub];
                    if ($sub["price_setup"] > 0 && $option["hidden"] != 1) {
                        $pricing["price_setup"] = bcadd($pricing["price_setup"], $sub["price_setup"]);
                        $configBaseSale += $sub["price_setup"];
                        $configBaseSaleSetupfee = $sub["price_setup"];
                    }
                    if ($sub["price_cycle"] > 0 && $option["hidden"] != 1) {
                        $pricing["price_cycle"] = bcadd($pricing["price_cycle"], $sub["price_cycle"]);
                        $configBaseSale += $sub["price_cycle"];
                    }
                    $itemDescName .= strpos($sub["option_name"], "|") !== false
                        ? ": " . substr($sub["option_name"], strpos($sub["option_name"], "|"))
                        : $sub["option_name"];
                    $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $selectedSub, "qty" => judgeYesNo($option["option_type"]) ? 1 : 0];
                    $pricing["configoptions_base_sale"][] = [
                        "config_base_sale" => $configBaseSale,
                        "config_base_sale_setupfee" => $configBaseSaleSetupfee,
                        "is_discount" => $option["is_discount"],
                        "id" => $optionId,
                        "is_rebate" => $option["is_rebate"],
                    ];
                }
                $pricing["config_base_sale_setupfee"] = $configBaseSaleSetupfee;
            }

            $itemDescName = str_replace("|", " ", $itemDescName);
            if (empty($option["hidden"])) {
                $itemDescHome[] = $itemDescName;
            }
            $itemDesc[] = $itemDescName;
        }
    }

    private function applyChannelModifiers(array &$pricing, array $product, int $uid): void
    {
        if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
            $value = $product["upstream_price_value"];
            $this->scalePricing($pricing, static fn ($v) => bcmul($v, $value) / 100);
        }
        if ($product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
            $percent = resourceUserGradePercent($uid, $product["id"]) / 100;
            $this->scalePricing($pricing, static fn ($v) => bcmul($v, $percent));
        }
    }

    private function scalePricing(array &$pricing, callable $scaler): void
    {
        $pricing["price_setup"] = $scaler($pricing["price_setup"]);
        $pricing["price_cycle"] = $scaler($pricing["price_cycle"]);
        $pricing["product_base_sale"] = $scaler($pricing["product_base_sale"]);
        $pricing["config_base_sale_setupfee"] = $scaler($pricing["config_base_sale_setupfee"]);
        $pricing["product_base_sale_price"] = $pricing["product_base_sale"] - $pricing["config_base_sale_setupfee"];
        foreach ($pricing["configoptions_base_sale"] as &$m) {
            $m["config_base_sale"] = $scaler($m["config_base_sale"]);
            $m["config_base_sale_setupfee"] = $scaler($m["config_base_sale_setupfee"]);
        }
        $pricing["product_rebate_price"] = $scaler($pricing["product_rebate_price"]);
        $pricing["product_rebate_setupfee"] = $scaler($pricing["product_rebate_setupfee"]);
    }

    private function applyClientGroupDiscount(
        array &$pricing,
        array &$productItem,
        array $item,
        $flag,
        $edition,
        $productTotalPrice,
        int $uid,
        int $nextduedate,
        string $payment,
        $qty,
        &$total
    ): array {
        $productItem["flag_cycle"] = $item["billingcycle"];
        if (!$flag) {
            $productItem["flag"] = 0;
            $total = bcadd($total, $productTotalPrice * $qty);
            return [$productTotalPrice, $pricing["price_setup"], $pricing["price_cycle"]];
        }

        $configTotal = 0;
        $configTotalSetupfee = 0;
        $configTotalPrice = 0;
        $userdiscount = 0;
        if ($flag["type"] == 1) {
            $bates = $flag["bates"];
            $userdiscount += (1 - $bates / 100) * ($pricing["product_rebate_price"] + $pricing["product_rebate_setupfee"]);
            foreach ($pricing["configoptions_base_sale"] as &$mm) {
                if ($mm["is_rebate"] || !$edition) {
                    $userdiscount += (1 - $bates / 100) * $mm["config_base_sale"];
                    $mm["config_base_sale"] = bcmul($bates / 100, $mm["config_base_sale"]);
                    $mm["config_base_sale_setupfee"] = bcmul($bates / 100, $mm["config_base_sale_setupfee"]);
                }
                $configTotal += $mm["config_base_sale"];
                $configTotalSetupfee += $mm["config_base_sale_setupfee"];
                $configTotalPrice += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
            }
            $pricing["product_base_sale"] = bcmul($bates / 100, $pricing["product_base_sale"]);
            $pricing["product_base_sale_setupfee"] = bcmul($bates / 100, $pricing["product_base_sale_setupfee"]);
            $pricing["product_base_sale_price"] = $pricing["product_base_sale"] - $pricing["product_base_sale_setupfee"];
        } elseif ($flag["type"] == 2) {
            $bates = $flag["bates"];
            $productTotalRebatePrice = $productTotalPrice;
            $pricing["product_base_sale"] = $pricing["product_base_sale"] / $productTotalPrice * ($productTotalPrice - $bates);
            $pricing["product_base_sale_setupfee"] = $pricing["product_base_sale_setupfee"] / $productTotalPrice * ($productTotalPrice - $bates);
            $pricing["product_base_sale_price"] = $pricing["product_base_sale"] - $pricing["product_base_sale_setupfee"];
            foreach ($pricing["configoptions_base_sale"] as &$mm) {
                if ($mm["is_rebate"] || !$edition) {
                    $mm["config_base_sale"] = $mm["config_base_sale"] / $productTotalPrice * ($productTotalPrice - $bates);
                    $mm["config_base_sale_setupfee"] = $mm["config_base_sale_setupfee"] / $productTotalPrice * ($productTotalPrice - $bates);
                } else {
                    $productTotalRebatePrice -= $mm["config_base_sale"];
                }
                $configTotal += $mm["config_base_sale"];
                $configTotalSetupfee += $mm["config_base_sale_setupfee"];
                $configTotalPrice += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
            }
            $userdiscount = $bates < $productTotalRebatePrice ? $bates : $productTotalRebatePrice;
        }

        $userdiscount = $userdiscount > 0 ? $userdiscount : 0;
        $productItem["invoices_items"][] = ["uid" => $uid, "type" => "discount", "description" => "客戶折扣", "description2" => "客戶折扣", "amount" => "-" . $userdiscount, "due_time" => $nextduedate, "payment" => $payment];
        $productItem["flag"] = 1;
        $saleTotal = bcadd($pricing["product_base_sale"], $configTotal);
        $saleSetupfee = bcadd($pricing["product_base_sale_setupfee"], $configTotalSetupfee);
        $salePrice = bcadd($pricing["product_base_sale_price"], $configTotalPrice);
        $total = $total + $saleTotal * $qty;

        return [$saleTotal, $saleSetupfee, $salePrice];
    }

    private function applyPromoDiscount(
        array &$productItem,
        array $item,
        array $promo,
        $flag,
        $productBaseSale,
        $productBaseSalePrice,
        array $configoptionsBaseSale,
        &$productTotalPriceSale,
        $productTotalPriceSaleSetupfee,
        &$productTotalPriceSalePrice,
        int $uid,
        int $nextduedate,
        string $payment,
        $qty,
        bool &$oneTimeApplied,
        &$total,
        bool $zeroRecurringOnFreePromo
    ): void {
        if (empty($promo) || $productTotalPriceSale <= 0) {
            $productItem["promoid"] = 0;
            return;
        }
        if ($flag && $promo["is_discount"] == 0) {
            $productItem["promoid"] = 0;
            return;
        }
        $matchesProduct = empty($promo["appliesto"][0]) || in_array($item["pid"], $promo["appliesto"]);
        $matchesCycle = empty($promo["cycles"]) || in_array($item["billingcycle"], explode(",", $promo["cycles"]));
        if (!$matchesProduct || !$matchesCycle) {
            return;
        }

        if ($promo["type"] == "percent") {
            $promoValue = $promo["value"] > 100 ? 100 : ($promo["value"] > 0 ? $promo["value"] : 0);
            $discountPricing = $productBaseSale * (1 - $promoValue / 100);
            $discountRecurring = $productBaseSalePrice * (1 - $promoValue / 100);
            foreach ($configoptionsBaseSale as $h) {
                if ($h["is_discount"] == 1) {
                    $discountPricing += $h["config_base_sale"] * (1 - $promoValue / 100);
                    $discountRecurring += ($h["config_base_sale"] - $h["config_base_sale_setupfee"]) * (1 - $promoValue / 100);
                }
            }
            if ($promo["recurring"] > 0) {
                $productTotalPriceSalePrice = bcsub($productTotalPriceSalePrice, $discountRecurring);
            }
        } elseif ($promo["type"] == "fixed") {
            $discountPricing = $productTotalPriceSale < $promo["value"] ? $productTotalPriceSale : $promo["value"];
            if ($promo["recurring"] > 0) {
                $productTotalPriceSalePrice = $productTotalPriceSalePrice - $promo["value"] > 0 ? bcsub($productTotalPriceSalePrice, $promo["value"]) : 0;
            }
        } elseif ($promo["type"] == "override") {
            $discountPricing = $productTotalPriceSale < $promo["value"] ? $productTotalPriceSale : $productTotalPriceSale - $promo["value"];
            if ($promo["recurring"] > 0) {
                $productTotalPriceSalePrice = $productTotalPriceSale < $promo["value"] ? $productTotalPriceSale : $promo["value"];
            }
        } elseif ($promo["type"] == "free") {
            $discountPricing = $productTotalPriceSaleSetupfee;
            if ($zeroRecurringOnFreePromo && $promo["recurring"] > 0) {
                $productTotalPriceSalePrice = 0;
            }
        } else {
            $discountPricing = 0;
        }

        $discountPricing = $discountPricing > 0 ? $discountPricing : 0;
        $productTotalPriceSale = bcsub($productTotalPriceSale, $discountPricing, 2) > 0 ? bcsub($productTotalPriceSale, $discountPricing, 2) : 0;
        if ($promo["one_time"] == 1) {
            if (!$oneTimeApplied) {
                $total = bcsub($total, $discountPricing * 1);
                $productItem["invoices_items"][] = ["uid" => $uid, "type" => "promo", "description" => promoCodeDesc($promo), "description2" => promoCodeDesc($promo) ?? "", "amount" => "-" . $discountPricing, "due_time" => $nextduedate, "payment" => $payment, "one_time" => 1];
                $oneTimeApplied = true;
            }
        } else {
            $total = bcsub($total, $discountPricing * $qty);
            $productItem["invoices_items"][] = ["uid" => $uid, "type" => "promo", "description" => promoCodeDesc($promo), "description2" => promoCodeDesc($promo) ?? "", "amount" => "-" . $discountPricing, "due_time" => $nextduedate, "payment" => $payment];
        }
        $productItem["promoid"] = $promo["id"];
    }
}
