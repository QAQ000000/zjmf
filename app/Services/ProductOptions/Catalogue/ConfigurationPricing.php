<?php

namespace App\Services\ProductOptions\Catalogue;

use Illuminate\Support\Facades\DB;

final class ConfigurationPricing
{
    public function __construct(private readonly ConfigurationContext $context) {}

	public function configShow($configInfo, $user_currcy_id, $billingcycle, $uid = 0, $upgrade = false)
	{
		$currency = (array) DB::table("currencies")->where("id", $user_currcy_id)->first(["prefix", "suffix"]);
		$prefix = $currency["prefix"] ?? "";
		$suffix = $currency["suffix"] ?? "";
		$cycleField = $this->context->config("price_type")[$billingcycle][0] ?? null;
		$config_array = [];
		$discounts = [];
		$i = 0;
		foreach ($configInfo as $key => $val) {
			$j = 0;
			$config_array[$i]["id"] = $val["id"];
			$config_array[$i]["pid"] = $val["pid"];
			$config_array[$i]["option_name"] = $val["option_name"];
			$config_array[$i]["option_type"] = $val["option_type"];
			$config_array[$i]["notes"] = $val["notes"];
			$config_array[$i]["qty_minimum"] = $val["qty_minimum"];
			$config_array[$i]["qty_maximum"] = $val["qty_maximum"];
			$config_array[$i]["upgrade"] = $val["upgrade"];
			$config_array[$i]["is_discount"] = $val["is_discount"];
			$config_array[$i]["qty_stage"] = $val["qty_stage"];
			$config_array[$i]["unit"] = $val["unit"];
			$config_array[$i]["linkage_pid"] = $val["linkage_pid"];
			$config_array[$i]["linkage_top_pid"] = $val["linkage_top_pid"];
			$sub = $val["sub"] ?? [];
			$option_sub = [];
			if (!$upgrade) {
				$bates = 0;
				$flags = false;
				$flag = $discounts[$val["pid"]] ??= $this->context->getSaleProductUser($val["pid"], $uid);
				if ($flag && $flag["type"] == 1 && $val["is_discount"] == 1) {
					$bates = 1 - $flag["bates"] / 100;
					$flags = true;
				}
			} else {
				$bates = 0;
				$flags = false;
			}
			$qty_minimum = [];
			$qty_maximum = [];
			if ($val["option_type"] == 5) {
				foreach ($sub as $k => $v) {
					$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
					if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
						continue;
					}
					$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
					$version = [];
					if (!isset($option_sub[$v["option_name"]]["child"])) {
						$option_sub[$v["option_name"]]["child"] = [];
					}
					$version["id"] = $v["id"];
					$version["version"] = $v["version"];
					$version["pricing"] = $show_pricing1;
					$version["show_pricing"] = $v["version"] . $show_pricing;
					$option_sub[$v["option_name"]]["ico_url"] = $v["ico_url"];
					$option_sub[$v["option_name"]]["child"][] = $version;
					$option_sub[$v["option_name"]]["qty_stage"] = $val["qty_stage"];
				}
			} else {
				if ($this->context->judgeNoc($val["option_type"])) {
					foreach ($sub as $k => $v) {
						$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
						if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
							continue;
						}
						$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
						$area = [];
						if (!isset($option_sub[$v["option_name"]])) {
							$option_sub[$v["option_name"]] = [];
						}
						$area["id"] = $v["id"];
						$area["pricing"] = $show_pricing1;
						$area["area"] = $v["area"];
						$area["area_zh"] = $v["area_zh"];
						$area["show_pricing"] = $v["area"] . $show_pricing;
						$option_sub[$v["option_name"]]["option_name"] = $v["option_name"];
						$option_sub[$v["option_name"]]["option_name_first"] = $v["option_name_first"];
						$option_sub[$v["option_name"]]["country_code"] = strtoupper($v["country_code"]);
						$option_sub[$v["option_name"]]["area"][] = $area;
						$option_sub[$v["option_name"]]["qty_stage"] = $val["qty_stage"];
					}
					$option_sub = combine($option_sub, "option_name", "area");
				} else {
					$j = 0;
					foreach ($sub as $k => $v) {
						$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
						if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
							continue;
						}
						$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
						$qty_minimum[] = $v["qty_minimum"];
						$qty_maximum[] = $v["qty_maximum"];
						$option_sub[$j]["id"] = $v["id"];
						$option_sub[$j]["config_id"] = $v["config_id"];
						$option_sub[$j]["qty_minimum"] = $v["qty_minimum"];
						$option_sub[$j]["qty_maximum"] = $v["qty_maximum"];
						$option_sub[$j]["option_name"] = $v["option_name"];
						$option_sub[$j]["option_name_first"] = $v["option_name_first"];
						$option_sub[$j]["pricing"] = $show_pricing1;
						$option_sub[$j]["qty_stage"] = $val["qty_stage"];
						$option_sub[$j]["show_pricing"] = $v["option_name"] . $show_pricing;
						$j++;
					}
				}
			}
			if (count($qty_minimum) > 0) {
				$config_array[$i]["qty_minimum"] = min($qty_minimum);
			}
			if (count($qty_maximum) > 0) {
				$config_array[$i]["qty_maximum"] = max($qty_maximum);
			}
			$config_array[$i]["sub"] = $option_sub;
			$i++;
		}
		return $config_array;
	}
	public function optionCyclePrice(array $prices, $currencyId, ?string $cycle, bool $discount, $discountRate)
	{
		if ($cycle === null) {
			return null;
		}

		$amount = null;
		foreach ($prices as $price) {
			if ($price["currency"] == $currencyId) {
				$amount = $price[$cycle] ?? null;
			}
		}

		return $discount && $amount !== null ? bcsub($amount, bcmul($amount, $discountRate, 2), 2) : $amount;
	}
	public function formatOptionPrice($amount, string $prefix, string $suffix): string
	{
		return $amount === null ? "" : " " . $prefix . ($amount > 0 ? $amount : "0.00") . $suffix;
	}
}
