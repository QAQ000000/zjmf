<?php

namespace Tests\Fixtures;

/** Frozen quotation implementation for regression comparisons. */
final class CycleConversionPricingBeforeBatch
{
	public function calculatedPrice($hostid, $compute_cycle = "")
	{
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("id,uid,productid,billingcycle,promoid")->where("id", $hostid)->find();
		if (!$host_data) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "产品不存在"]));
		}
		$uid = $host_data["uid"];
		$currency = getUserCurrency($uid);
		if (!$currency) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "货币配置不存在"]));
		}
		$currencyid = $currency["id"];
		$pid = $host_data["productid"];
		$billingcycle = $host_data["billingcycle"];
		if ($compute_cycle) {
			$billingcycle = $compute_cycle;
		}
		if ($billingcycle == "free") {
			return 0.0;
		}
		$promoid = $host_data["promoid"];
		$price_type = config("price_type");
		if (!isset($price_type[$billingcycle][0])) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "错误的购买周期"]));
		}
		$itself_price = $price_type[$billingcycle][0];
		$price_cycle = 0.0;
		$host_config_options = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->select()->toArray();
		$product_pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)->where("currency", $currencyid)->find();
		if (!isset($product_pricing[$billingcycle], $product_pricing[$itself_price]) || $product_pricing[$billingcycle] < 0) {
			throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "错误的购买周期"]));
		}
		if ($product_pricing[$itself_price] > 0) {
			$price_cycle += $product_pricing[$itself_price];
		}
		$configgroups = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("pcg.id,pcg.name,pcg.description")->join("product_config_links pcl", "pcl.pid = p.id")->join("product_config_groups pcg", "pcg.id = pcl.gid")->where("p.id", $pid)->select()->toArray();
		$alloption = [];
		foreach ($configgroups as $ckey => $configgroup) {
			if (!empty($configgroup)) {
				$gid = $configgroup["id"];
				$options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->select()->toArray();
				foreach ($options as $okey => $option) {
					$cid = $option["id"];
					$option_type = $option["option_type"];
					$option_qty_minimum = $option["qty_minimum"];
					$option_qty_maximum = $option["qty_maximum"];
					$user_config_data = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->where("configid", $cid)->find();
					if (empty($user_config_data)) {
						continue;
					}
					$qty = $user_config_data["qty"];
					$optionid = $user_config_data["optionid"];
					$config_pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("relid", $optionid)->where("currency", $currencyid)->find();
					if (!isset($config_pricing[$itself_price])) {
						throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json(["status" => 400, "msg" => "产品配置价格不存在"]));
					}
					if ($config_pricing[$itself_price] < 0) {
						continue;
					}
					if (judgeQuantity($option_type)) {
						if (judgeQuantityStage($option_type)) {
							$sum = quantityStagePrice($option["id"], $currency, $qty, $billingcycle);
							$price_cycle += $sum[0];
						} else {
							$price_cycle += $config_pricing[$itself_price] * $qty;
						}
					} else {
						$price_cycle += $config_pricing[$itself_price];
					}
				}
			}
		}
		return $price_cycle >= 0 ? $price_cycle : 0;
	}
}
