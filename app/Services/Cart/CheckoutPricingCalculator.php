<?php

namespace App\Services\Cart;

use App\Services\Pricing\PromotionUsage;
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
        if (empty($promo) || !PromotionUsage::allows($promo, PromotionUsage::PURCHASE)) {
            return [];
        }
        try {
            PromotionUsage::check($promo, $uid);
        } catch (\DomainException) {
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
        int $uid,
        int $currency,
        string $payment,
        array $customfields
    ): array {
        $productItem = $this->baseHostPayload($product, $item, $uid, $payment, "free");
        $productItem["firstpaymentamount"] = 0;
        $productItem["amount"] = 0;

        $this->attachCustomFields($productItem, $item, $customfields);

        if (!empty($item["configoptions"])) {
            $configPrice = (new ProductModel())->getConfigOptionsPrice($item["pid"], $currency);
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
                    $subId = $this->matchFreeQuantitySubId($option["sub"] ?? [], $qtyVal);
                    if ($subId > 0) {
                        $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $subId, "qty" => $qtyVal];
                    }
                } elseif (isset($option["sub"][$item["configoptions"][$optionId]])) {
                    $productItem["product_config"][] = ["configid" => $optionId, "optionid" => $item["configoptions"][$optionId], "qty" => 0];
                }
            }
        }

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
        int $nextduedate,
        array $customfields,
        array $promo,
        bool &$oneTimeApplied,
        string &$total,
        bool $zeroRecurringOnFreePromo = false,
        ?CheckoutPageQuote $pageQuote = null
    ): array {
        $qty = $item["qty"];
        $productItem = $this->baseHostPayload($product, $item, $uid, $payment, $item["billingcycle"]);
        $productItem["nextduedate"] = $nextduedate;
        $productItem["nextinvoicedate"] = $nextduedate;
        $productItem["invoices_items"] = [];

        $cycle = $item["billingcycle"];
        $label = $product["name"];
        if ($cycle !== "onetime") {
            $timing = \App\Services\Logic\BillingCycleTiming::forProduct($payType, $cycle);
            $nextTime = $timing ? getNextTime($cycle, $timing["number"], $nextduedate, $timing["unit"]) : false;
            if (!$nextTime || $nextTime <= $nextduedate) {
                throw new \DomainException(lang("CART_SETTLE_PRO_BILL_ERROR"));
            }
            $label .= " (" . date("Y-m-d H", $nextduedate) . " - " . date("Y-m-d H", $nextTime) . ") ";
        }
        $itemDesc = [$label];
        $itemDescHome = [$label];

        $authId = $this->attachCustomFields($productItem, $item, $customfields);

        $linePricing = app(CheckoutLinePricing::class);
        $quote = $linePricing->calculate($product, $product, $item["billingcycle"], $currency, $uid, $item["configoptions"] ?? [], $authId);
        $this->attachPricedOptions($productItem, $quote["options"], $itemDesc, $itemDescHome);

        if ($quote["setup"] > 0) {
            $productItem["invoices_items"][] = ["uid" => $uid, "type" => "setup", "description" => "初装费", "description2" => "初装费", "amount" => $quote["setup"], "due_time" => $nextduedate, "payment" => $payment];
        }
        $productItem["invoices_items"][] = ["uid" => $uid, "type" => "host", "description" => implode("\n", $itemDesc), "description2" => implode("\n", $itemDescHome), "amount" => $quote["cycle"], "due_time" => $nextduedate, "payment" => $payment];

        $productItem["flag_cycle"] = $item["billingcycle"];
        $productItem["flag"] = $quote["rule"] ? 1 : 0;
        $groupDiscount = bcsub($quote["total"], $quote["sale_total"], 2);
        if ($groupDiscount > 0) {
            $productItem["invoices_items"][] = ["uid" => $uid, "type" => "discount", "description" => "客戶折扣", "description2" => "客戶折扣", "amount" => "-".$groupDiscount, "due_time" => $nextduedate, "payment" => $payment];
        }

        $productItem["firstpaymentamount"] = $quote["sale_total"];
        $productItem["amount"] = $quote["sale_cycle"];
        $productItem["promoid"] = 0;
        $purchase = $linePricing->purchase($quote, $promo, $item, $oneTimeApplied, $zeroRecurringOnFreePromo);
        $pageQuote?->addLine($product, $item, $quote, $purchase);
        $total = bcadd($total, $purchase["total"], 2);
        if ($purchase["promo_unit"] > 0) {
            $oneTime = !empty($promo["one_time"]);
            if ($oneTime && $qty > 1) {
                $productItem["one_time_promo_remainder"] = [
                    "firstpaymentamount" => $productItem["firstpaymentamount"], "amount" => $productItem["amount"], "promoid" => 0,
                ];
            }
            $productItem["firstpaymentamount"] = $purchase["firstpayment"];
            $productItem["amount"] = $purchase["recurring"];
            $productItem["promoid"] = $promo["id"];
            $description = promoCodeDesc($promo);
            $line = [
                "uid" => $uid, "type" => "promo", "description" => $description, "description2" => $description,
                "amount" => "-".$purchase["promo_unit"], "due_time" => $nextduedate, "payment" => $payment,
            ];
            if ($oneTime) {
                $line["one_time"] = 1;
            }
            $productItem["invoices_items"][] = $line;
        }

        return $productItem;
    }

    private function baseHostPayload(array $product, array $item, int $uid, string $payment, string $billingcycle): array
    {
        return [
            "uid" => $uid,
            "productid" => $item["pid"],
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

    private function attachCustomFields(array &$productItem, array $item, array $customfields): int
    {
        $developerApp = checkDeveloperApp($item["pid"]);
        foreach ($customfields as $cv) {
            if ($developerApp && ($cv["fieldname"] ?? "") === "hostid") {
                continue;
            }
            if (isset($item["customfield"][$cv["id"]])) {
                $productItem["customfields"][] = ["fieldid" => $cv["id"], "value" => $item["customfield"][$cv["id"]]];
            }
        }
        $authId = $developerApp ? (int) ($item["hostid"] ?? 0) : 0;
        if ($authId > 0) {
            $hostCustom = ThinkDbBridge::name("customfields")->field("id")->where("type", "product")->where("relid", $item["pid"])->where("fieldname", "hostid")->order("id", "asc")->find();
            if ($hostCustom) {
                $productItem["customfields"][] = ["fieldid" => $hostCustom["id"], "value" => $authId];
            }
        }

        return $authId;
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

    private function attachPricedOptions(array &$productItem, array $options, array &$itemDesc, array &$itemDescHome): void
    {
        foreach ($options as $option) {
            if (!$option["sub_id"]) {
                continue;
            }
            if (judgeOs($option["type"])) {
                $os = app(\app\common\logic\ConfigOptions::class)->getOs($option["id"], $option["sub_id"]);
                $productItem["os"] = $os["os"] ?? "";
                $productItem["os_url"] = $os["os_url"] ?? "";
            }
            $qty = judgeYesNo($option["type"]) ? 1 : $option["quantity"];
            $productItem["product_config"][] = ["configid" => $option["id"], "optionid" => $option["sub_id"], "qty" => $qty];

            $name = stristr($option["option_name"], "|") ?: $option["option_name"];
            if (judgeQuantity($option["type"])) {
                $name .= ": ".$option["quantity"];
            } else {
                $subName = stristr($option["sub_name"], "|");
                $name .= $subName === false ? $option["sub_name"] : ": ".$subName;
            }
            $name = str_replace("|", " ", $name);
            $itemDesc[] = $name;
            if (!$option["hidden"]) {
                $itemDescHome[] = $name;
            }
        }
    }
}
