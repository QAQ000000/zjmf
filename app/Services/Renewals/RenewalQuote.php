<?php

namespace App\Services\Renewals;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\BillingCycleTiming;
use App\Support\ThinkDbBridge;

final class RenewalQuote
{
    public function __construct(private readonly RenewalContext $context) {}

	public function resourceBatchPrice(int $hostId, string $cycle, int $flag): array
	{
		$price = $this->context->renewal->calculatedPrice($hostId, $cycle, 1, $flag);
		$amount = $price["price_cycle"] ?? $price;

		return [
			"price_cycle" => $amount < 0 ? 0 : $amount,
			"price_sale_cycle" => $price["price_sale_cycle"] ?? 0,
		];
	}
	public function renewalEndTime(array $host, string $cycle): ?int
	{
		if (!isset(config("billing_cycle", [])[$cycle])) {
			return null;
		}
		if ($cycle === "free") {
			return 0;
		}
		$payType = json_decode((string) ($host["pay_type"] ?? ""), true);
		if (!is_array($payType)) {
			return null;
		}
		if ($cycle === "onetime") {
			return $this->context->time();
		}
		$timing = BillingCycleTiming::forProduct($payType, $cycle);
		if ($timing === null) {
			return null;
		}
		$start = (int) $host["nextduedate"];
		$end = $this->context->getNextTime($cycle, $timing["number"], $start, $timing["unit"]);
		return is_int($end) && $end > $start ? $end : null;
	}
	public function previewCyclePrice(array $host, mixed $requested, array $options, int $hostId, int $currencyId): ?array
	{
		$current = $host["billingcycle"];
		$requested = $requested ?? "";
		$target = $requested === "" ? $current : $requested;
		if ($requested === "" && $current === "ontrial") {
			$target = $options[0]["billingcycle"] ?? null;
		}
		if (!is_string($target) || !isset(config("billing_cycle", [])[$target])
			|| $this->context->renewal->renewalEndTime($host, $target) === null) {
			return null;
		}
		if ($target !== $current) {
			if ($target === "ontrial"
				|| !(new \app\common\model\ProductModel())->checkProductPrice($host["productid"], $target, $currencyId)) {
				return null;
			}
			$prices = $this->context->renewal->calculatedPrice($hostId, $target, 1, $host["flag"]);
			$host["amount"] = bcsub($prices["price_cycle"], 0, 2);
			$host["saleproducts"] = bcsub($prices["price_sale_cycle"], 0, 2);
		} else {
			$host["saleproducts"] = 0;
		}
		$host["flags"] = $host["flag"];
		$host["billingcycle"] = $target;
		$host["billingcycle_zh"] = config("billing_cycle")[$target];
		unset($host["pay_type"]);
		return $host;
	}
	public function calculatedPrice($hostid, $compute_cycle = "", $type = 0, $flags = 1)
	{
		$zeroQuote = ["price_cycle" => "0.00", "price_sale_cycle" => "0.00"];
		$itself_price = is_string($compute_cycle) ? (config("price_type", [])[$compute_cycle][0] ?? null) : null;
		if ($itself_price === null) {
			return $type == 1 ? $zeroQuote : ($compute_cycle === "free" ? 0.0 : 0);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,uid,productid,billingcycle,promoid")->where("id", $hostid)->find();
		if (!$host_data) {
			return $type == 1 ? $zeroQuote : 0;
		}
		$uid = $host_data["uid"];
		$currency = $this->context->getUserCurrency($uid);
		$currencyid = $currency["id"] ?? null;
		if ($currencyid === null) {
			return $type == 1 ? $zeroQuote : 0;
		}
		$pid = $host_data["productid"];
		$billingcycle = $compute_cycle;
		$price_cycle = 0.0;
		$product_pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)->where("currency", $currencyid)->find();
		if (($product_pricing[$billingcycle] ?? 0) < 0) {
			return $type == 1 ? $zeroQuote : $price_cycle;
		}
		if (($product_pricing[$itself_price] ?? 0) > 0) {
			$price_cycle += $product_pricing[$itself_price];
		}
		$price_sale_cycle = 0.0;
		$bates = 0;
		if ($flags == 0 && $type == 1) {
			$flag = false;
		} else {
			$flag = $this->context->getSaleProductUser($host_data["productid"], $host_data["uid"]);
			if ($flag && $flag["type"] == 1) {
				$bates = 1 - $flag["bates"] / 100;
				$price_sale_cycle += bcmul($price_cycle, $bates, 2);
				$price_cycle = sprintf("%.2f", bcsub($price_cycle, bcmul($price_cycle, $bates, 2), 2));
			}
		}
		$configgroups = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("pcg.id,pcg.name,pcg.description")->join("product_config_links pcl", "pcl.pid = p.id")->join("product_config_groups pcg", "pcg.id = pcl.gid")->where("p.id", $pid)->select()->toArray();
		foreach ($configgroups as $ckey => $configgroup) {
			if (!empty($configgroup)) {
				$gid = $configgroup["id"];
				$options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->where("hidden", 0)->select()->toArray();
				foreach ($options as $okey => $option) {
					$cid = $option["id"];
					$option_type = $option["option_type"];
					$user_config_data = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->where("configid", $cid)->find();
					if (empty($user_config_data)) {
						continue;
					}
					$qty = $user_config_data["qty"];
					$optionid = $user_config_data["optionid"];
					$config_pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("relid", $optionid)->where("currency", $currencyid)->find();
					$unitPrice = $config_pricing[$itself_price] ?? 0;
					if ($unitPrice < 0) {
						continue;
					}
					if ($flag && $flag["type"] == 1 && $option["is_discount"] == 1) {
						if ($this->context->judgeQuantity($option_type)) {
							if ($this->context->judgeQuantityStage($option_type)) {
								$sum = $this->context->quantityStagePrice($option["id"], $currency, $qty, $billingcycle);
								$price_sale_cycle += bcmul($sum[0], $bates, 2);
								$sum[0] = bcsub($sum[0], bcmul($sum[0], $bates, 2), 2);
								$price_cycle += $sum[0];
							} else {
								$s = $unitPrice * $qty;
								$price_sale_cycle += bcmul($s, $bates, 2);
								$s = bcsub($s, bcmul($s, $bates, 2), 2);
								$price_cycle += $s;
							}
						} else {
							$s = $unitPrice;
							$price_sale_cycle += bcmul($s, $bates, 2);
							$s = bcsub($s, bcmul($s, $bates, 2), 2);
							$price_cycle += $s;
						}
					} else {
						if ($this->context->judgeQuantity($option_type)) {
							if ($this->context->judgeQuantityStage($option_type)) {
								$sum = $this->context->quantityStagePrice($option["id"], $currency, $qty, $billingcycle);
								$price_cycle += $sum[0];
							} else {
								$price_cycle += $unitPrice * $qty;
							}
						} else {
							$price_cycle += $unitPrice;
						}
					}
				}
			}
		}
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
		$product = array_replace($product ?? [], HostUpstreamBinding::apply($host_data, $product));
		if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
			$price_cycle = bcmul($price_cycle, $product["upstream_price_value"], 2) / 100;
		}
		if ($product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$percent_value = $this->context->resourceUserGradePercent($uid, $pid);
			$price_cycle = bcmul($price_cycle, $percent_value / 100, 2);
		}
		if ($flag) {
			if ($flag["type"] == 1) {
			} elseif ($flag["type"] == 2) {
				$bates = $flag["bates"];
				$price_sale_cycle = $bates;
				$price_cycle = bcsub($price_cycle, $bates, 2);
			} else {
				$bates = $flag["bates"];
				$price_sale_cycle = $bates;
				$price_cycle = bcsub($price_cycle, $bates, 2);
			}
		}
		$price_cycle = sprintf("%.2f", $price_cycle);
		$price_sale_cycle = sprintf("%.2f", $price_sale_cycle);
		if ($type == 1) {
			return ["price_cycle" => $price_cycle, "price_sale_cycle" => $price_sale_cycle];
		} else {
			return $price_cycle >= 0 ? $price_cycle : 0;
		}
	}
	public function unchangePrice($hid, $billingcycle, $currency_id)
	{
		if ($billingcycle === "free") {
			return 0;
		}
		$priceColumn = is_string($billingcycle) ? (config("price_type", [])[$billingcycle][0] ?? null) : null;
		if ($priceColumn === null) {
			return -1;
		}
		$pid = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("productid");
		$price = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("currency", $currency_id)->where("relid", $pid)->value($priceColumn);
		return intval($price);
	}
}
