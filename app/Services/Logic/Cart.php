<?php

namespace App\Services\Logic;

use App\Services\Orders\AdminOrderBilling;
use Illuminate\Support\Facades\DB;

class Cart
{
	protected $recurringCycles;
	public function getRecurringCycles()
	{
		return $this->recurringCycles = array_keys(config("billing_cycle"));
	}
	public function validBillingCycle($cycle)
	{
		return in_array($cycle, $this->getRecurringCycles());
	}
	public function formatAsCurrency($amount)
	{
		if ($amount > 0) {
			$amount += 1.0E-6;
		}
		$amount = round($amount, 2);
		$amount = sprintf("%01.2f", $amount);
		return $amount;
	}
	public function getProductCycle($pid, $currencyid)
	{
		$product = \App\Support\ThinkDbBridge::name("products")->field("id,name,description,pay_type,host,password,allow_qty,stock_control,qty")->where("id", $pid)->find();
		if (!$product) {
			return [];
		}
		$product = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $product);
		$product["host"] = json_decode((string) $product["host"], true);
		$product["host"] = is_array($product["host"]) ? $product["host"] : [];
		$product["host"]["host"] = generateHostName($product["host"]["prefix"] ?? null, $product["host"]["rule"] ?? [], $product["host"]["show"] ?? 0);
		$product["password"] = json_decode((string) $product["password"], true);
		$product["password"] = is_array($product["password"]) ? $product["password"] : [];
		$product["password"]["password"] = generateHostPassword($product["password"], $product["type"] ?? "");
		$paytype = (array) json_decode($product["pay_type"]);
		$paytype["pay_type"] ??= "";
		$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $pid)->where("currency", $currencyid)->find();
		$product["cycle"] = $cycle = [];
		if (!empty($paytype["pay_ontrial_status"]) && isset($pricing["ontrial"]) && $pricing["ontrial"] >= 0) {
			$cycle["product_price"] = $pricing["ontrial"];
			$cycle["setup_fee"] = $pricing["ontrialfee"];
			$cycle["billingcycle"] = "ontrial";
			$cycle["billingcycle_zh"] = lang("ONTRIAL");
			$cycle["pay_ontrial_cycle"] = $paytype["pay_ontrial_cycle"] ?? 0;
			$product["cycle"][] = $cycle;
		}
		$price_type = config("price_type");
		$billingcycles = array_keys($price_type);
		if ($paytype["pay_type"] == "onetime" && isset($pricing["onetime"]) && $pricing["onetime"] >= 0) {
			$cycle["product_price"] = $pricing["onetime"];
			$cycle["setup_fee"] = $pricing["osetupfee"];
			$cycle["billingcycle"] = "onetime";
			$cycle["billingcycle_zh"] = lang("ONETIME");
			$product["cycle"][] = $cycle;
		} else {
			if ($paytype["pay_type"] == "free") {
				$cycle["product_price"] = number_format(0, 2);
				$cycle["setup_fee"] = number_format(0, 2);
				$cycle["billingcycle"] = "free";
				$cycle["billingcycle_zh"] = lang("FREE");
				$product["cycle"][] = $cycle;
			} elseif ($paytype["pay_type"] == "recurring") {
				foreach ($billingcycles as $billingcycle) {
					$cycle1 = [];
					if ($billingcycle != "ontrial" && $billingcycle != "onetime" && $billingcycle != "free") {
						if (isset($pricing[$billingcycle]) && $pricing[$billingcycle] >= 0) {
							$cycle1["product_price"] = $pricing[$billingcycle];
							$cycle1["setup_fee"] = $pricing[$price_type[$billingcycle][1]];
							$cycle1["billingcycle"] = $billingcycle;
							$cycle1["billingcycle_zh"] = lang(strtoupper($billingcycle));
							if ($billingcycle == "hour") {
								$cycle1["hour_cycle"] = ($paytype["pay_hour_cycle"] ?? 1);
								$cycle1["billingcycle_zh"] = ($paytype["pay_hour_cycle"] ?? 1) . $cycle1["billingcycle_zh"];
							} elseif ($billingcycle == "day") {
								$cycle1["day_cycle"] = ($paytype["pay_day_cycle"] ?? 1);
								$cycle1["billingcycle_zh"] = ($paytype["pay_day_cycle"] ?? 1) . $cycle1["billingcycle_zh"];
							}
							$product["cycle"][] = $cycle1;
						}
					}
				}
			}
		}
		unset($product["pay_type"]);
		return $product;
	}
	public function getProductPricing($pid, $currencyid, $type = null, string $requestedCycle = "")
	{
		$product = \App\Support\ThinkDbBridge::name("products")->field("id,name,description,pay_type,host,password,allow_qty")->where("id", $pid)->find();
		// 商品不存在时 find() 返回 null，后续 json_decode 会级联报错，这里直接返回空数组
		if (empty($product)) {
			return [];
		}
		$product = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $product);
		$product["host"] = json_decode((string) $product["host"], true);
		$product["host"] = is_array($product["host"]) ? $product["host"] : [];
		$product["host"]["host"] = generateHostName($product["host"]["prefix"] ?? null, $product["host"]["rule"] ?? [], $product["host"]["show"] ?? 0);
		$product["password"] = json_decode((string) $product["password"], true);
		$product["password"] = is_array($product["password"]) ? $product["password"] : [];
		$product["password"]["password"] = generateHostPassword($product["password"]);
		$product["pay_type"] = (array) json_decode((string) $product["pay_type"]);
		$product["child"] = [];
		$payType = AdminOrderBilling::payType($product["pay_type"]);
		if ($payType === null || ($type == "admin" && $currencyid != getDefaultCurrencyId())) {
			return $product;
		}
		$pricing = $requestedCycle === "free" ? [] : AdminOrderBilling::productPricing($pid, $currencyid, $payType);
		// Retain the legacy indexes for paid periods and append free as a separate entry.
		$periods = ["hour", "day", "monthly", "quarterly", "semiannually", "annually", "biennially", "triennially",
			"fourly", "fively", "sixly", "sevenly", "eightly", "ninely", "tenly", "ontrial", "onetime", "free"];
		foreach ($periods as $index => $cycle) {
			if (AdminOrderBilling::isCycleAvailable($payType, $pricing, $cycle)) {
				$columns = config("price_type")[$cycle] ?? [];
				$product["child"][$currencyid][$index] = [
					"product_price" => $cycle === "free" ? "0.00" : $pricing[$columns[0]],
					"setup_fee" => $cycle === "free" ? "0.00" : ($pricing[$columns[1]] ?? "0.00"),
					"billingcycle" => $cycle,
					"billingcycle_zh" => config("billing_cycle")[$cycle],
				];
			}
		}
		return $product;
	}
	public function changeCycleToupfee($cycle)
	{
		if ($cycle == "hour") {
			$cycle = "hsetupfee";
		} elseif ($cycle == "onetime") {
			$cycle = "osetupfee";
		} elseif ($cycle == "day") {
			$cycle = "dsetupfee";
		} elseif ($cycle == "ontrial") {
			$cycle = "ontrialfee";
		} elseif ($cycle == "monthly") {
			$cycle = "msetupfee";
		} elseif ($cycle == "quarterly") {
			$cycle = "qsetupfee";
		} elseif ($cycle == "semiannually") {
			$cycle = "ssetupfee";
		} elseif ($cycle == "annually") {
			$cycle = "asetupfee";
		} elseif ($cycle == "biennially") {
			$cycle = "bsetupfee";
		} elseif ($cycle == "triennially") {
			$cycle = "tsetupfee";
		} elseif ($cycle == "fourly") {
			$cycle = "foursetupfee";
		} elseif ($cycle == "fively") {
			$cycle = "fivesetupfee";
		} elseif ($cycle == "sixly") {
			$cycle = "sixsetupfee";
		} elseif ($cycle == "sevenly") {
			$cycle = "sevensetupfee";
		} elseif ($cycle == "eightly") {
			$cycle = "eightsetupfee";
		} elseif ($cycle == "ninely") {
			$cycle = "ninesetupfee";
		} elseif ($cycle == "tenly") {
			$cycle = "tensetupfee";
		}
		return $cycle;
	}
	public function cataloguePricing(array $products, $currency, $uid): array
	{
		if (!$products) {
			return [];
		}

		$productIds = array_unique(array_column($products, "id"));
		$catalogue = $this->defaultConfigPrices($productIds, $currency, true);

		if ($uid) {
			$discounts = \App\Support\ThinkDbBridge::name("user_product_bates")->alias("a")->field("a.type,a.bates,b.pid")
				->leftJoin("user_products b", "a.products = b.gid")->leftJoin("clients c", "a.user = c.groupid")
				->where("c.id", $uid)->whereIn("b.pid", $productIds)->select()->toArray();
			foreach ($discounts as $row) {
				$catalogue["discounts"][$row["pid"]] ??= ["type" => $row["type"], "bates" => $row["bates"]];
			}
		}
		return $catalogue;
	}

	private function defaultConfigPrices(array $productIds, $currency, bool $includeProductPrices = false): array
	{
		$options = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.*,c.pid")
			->join("product_config_groups b", "a.gid = b.id")->join("product_config_links c", "c.gid = b.id")
			->join("products d", "c.pid = d.id")->whereIn("c.pid", $productIds)
			->where("a.hidden", 0)->select()->toArray();
		$byProduct = $products = $byOption = $stagePrices = $stageIds = $roots = [];
		foreach ($options as $option) {
			$byProduct[$option["pid"]][] = $option;
			if (judgeQuantityStage($option["option_type"])) {
				$stageIds[$option["id"]] = true;
			}
			if ($option["option_type"] == 20 && $option["linkage_pid"] == 0) {
				$roots[$option["id"]] = $option;
			}
		}
		$prices = DB::table("pricing as price")->where("price.currency", $currency);
		if ($options) {
			$prices->leftJoin("product_config_options_sub as sub", function ($join) {
				$join->on("sub.id", "=", "price.relid")->where("price.type", "configoptions");
			})->select("price.*", "sub.qty_minimum", "sub.qty_maximum", "sub.hidden as sub_hidden", "sub.config_id");
			$optionIds = array_unique(array_column($options, "id"));
			$prices->where(function ($query) use ($optionIds, $stageIds, $productIds, $includeProductPrices) {
				$query->where(static fn ($option) => $option->whereIn("sub.config_id", $optionIds)->where("sub.hidden", 0));
				if ($stageIds) {
					$query->orWhereIn("sub.config_id", array_keys($stageIds));
				}
				if ($includeProductPrices) {
					$query->orWhere(static fn ($product) => $product->where("price.type", "product")->whereIn("price.relid", $productIds));
				}
			})->orderBy("sub.sort_order")->orderBy("price.relid");
		} elseif ($includeProductPrices) {
			$prices->where("price.type", "product")->whereIn("price.relid", $productIds);
		}

		if ($options || $includeProductPrices) {
			foreach ($prices->get() as $price) {
				$row = (array) $price;
				if ($row["type"] === "product") {
					$products[$row["relid"]] ??= $row;
					continue;
				}
				$optionId = $row["config_id"];
				if ($row["sub_hidden"] == 0) {
					$byOption[$optionId] ??= $row;
				}
				if (isset($stageIds[$optionId])) {
					$stagePrices[$optionId][] = $row;
				}
			}
		}
		$linkages = $roots ? (new ConfigOptions())->loadWebLinkageSelections($roots, request()->param("sub_id")) : [];

		return ["products" => $products, "options" => $byProduct, "option_prices" => $byOption, "stage_prices" => $stagePrices, "linkages" => $linkages];
	}

	public function getProductDefaultConfigPrice($pid, $currency, $billingcycle, &$rebate_total, &$setupfee_total = 0)
	{
		return $this->catalogueDefaultConfigPrice($this->defaultConfigPrices([$pid], $currency), $pid, $currency, $billingcycle, $rebate_total, $setupfee_total);
	}

	public function catalogueDefaultConfigPrice(array $catalogue, $pid, $currency, $billingcycle, &$rebate_total, &$setupfee_total = 0)
	{
		$options = $catalogue["options"][$pid] ?? [];
		if ($options) {
			$field_options = array_column($options, null, "id");
			ksort($field_options);
			$_options = $this->optionHandleLinkAgeLevel($field_options, $catalogue["linkages"] ?? null);
			$filter_ids = array_column($_options, "id");
			$options = array_filter($options, function ($v) use($filter_ids) {
				return in_array($v["id"], $filter_ids);
			});
		}
		$cyclePriceColumns = config("price_type")[$billingcycle] ?? [];
		$config_total = 0;
		$edition = getEdition();
		foreach ($options as $option) {
			$pricing = $catalogue["option_prices"][$option["id"]] ?? [];
			$qty_min = $pricing["qty_minimum"] ?? 0;
			$cyclePrice = $pricing[$cyclePriceColumns[0] ?? ""] ?? 0;
			$setupPrice = $pricing[$cyclePriceColumns[1] ?? ""] ?? 0;
			if (judgeQuantity($option["option_type"])) {
				if (judgeQuantityStage($option["option_type"])) {
					$sum = array_key_exists("stage_prices", $catalogue)
						? $this->catalogueStagePrice($catalogue["stage_prices"][$option["id"]] ?? [], $qty_min, $cyclePriceColumns)
						: quantityStagePrice($option["id"], $currency, $qty_min, $billingcycle);
					$config_total += $sum[0];
					$config_total += $sum[1];
					if ($option["is_rebate"] || !$edition) {
						$rebate_total += $sum[0];
						$rebate_total += $sum[1];
					}
					$setupfee_total += $sum[1];
				} else {
					$config_total += $cyclePrice * ($qty_min < 0 ? 0 : intval($qty_min));
					if ($option["is_rebate"] || !$edition) {
						$rebate_total += $cyclePrice * ($qty_min < 0 ? 0 : intval($qty_min));
					}
					if ($qty_min > 0) {
						$config_total += $setupPrice;
						if ($option["is_rebate"] || !$edition) {
							$rebate_total += $setupPrice;
						}
						$setupfee_total += $setupPrice;
					}
				}
			} else {
				if (judgeYesNo($option["option_type"])) {
					$config_total += 0;
					$setupfee_total += 0;
					if ($option["is_rebate"] || !$edition) {
						$rebate_total += 0;
					}
				} else {
					$config_total += $cyclePrice;
					$config_total += $setupPrice;
					if ($option["is_rebate"] || !$edition) {
						$rebate_total += $cyclePrice;
						$rebate_total += $setupPrice;
					}
					$setupfee_total += $setupPrice;
				}
			}
		}
		return $config_total;
	}
	private function catalogueStagePrice(array $prices, int $quantity, array $cycle): array
	{
		if ($quantity === 0 || !$prices || !$cycle) {
			return [0, 0];
		}
		$ranges = array_map(static fn ($price) => [
			"qty_minimum" => $price["qty_minimum"], "qty_maximum" => $price["qty_maximum"],
		], $prices);
		// The legacy range walk sorts by minimum then maximum, and charges only the final tier's setup fee.
		array_multisort($ranges, array_column($ranges, "qty_maximum"));
		usort($prices, static fn ($first, $second) => $first["relid"] <=> $second["relid"]);
		$charges = [];
		$setup = null;
		while ($quantity !== 0) {
			foreach ($ranges as $index => $range) {
				if ($range["qty_minimum"] > $quantity || $quantity > $range["qty_maximum"]) {
					continue;
				}
				$units = 0;
				foreach ($prices as $price) {
					if ($price["qty_minimum"] <= $quantity && $quantity <= $price["qty_maximum"]) {
						$minimum = $price["qty_minimum"];
						$units = $minimum == 0 ? $quantity : $quantity - $minimum + 1;
						$setup ??= (float) $price[$cycle[1]];
						$charges[] = $price[$cycle[0]] * $units;
						break;
					}
				}
				$previous = (int) ($ranges[$index - 1]["qty_maximum"] ?? 0);
				$quantity = $units > 0 && $previous < $quantity ? $previous : 0;
				continue 2;
			}
			break;
		}

		return [array_sum(array_reverse($charges)), $setup ?? 0];
	}

	public function optionHandleLinkAgeLevel($data, ?array $linkages = null)
	{
		$req = request();
		if (!$data) {
			return $data;
		}
		$data = array_column($data, null, "id");
		$configOption = new ConfigOptions();
		foreach ($data as $k => $v) {
			if ($v["option_type"] != 20 || $v["linkage_pid"] != 0) {
				continue;
			}
			$cid = $v["id"];
			if ($linkages === null) {
				$req->cid = $cid;
				$all_list = $configOption->webGetLinkAgeList($req);
				$linkAge = $configOption->webSetLinkAgeListDefaultVal($all_list, $req);
			} else {
				$linkAge = $linkages[$cid] ?? [];
			}
			$linkAge_ids = $linkAge ? array_column($linkAge, "id") : [];
			foreach ($linkAge as $val) {
				if (isset($data[$val["id"]])) {
					$data[$val["id"]]["checkSubId"] = $val["checkSubId"];
				}
			}
			$data = array_filter($data, function ($v) use($linkAge_ids, $cid) {
				if ($v["option_type"] != 20) {
					return true;
				}
				if ($v["linkage_top_pid"] != $cid) {
					return true;
				}
				if (in_array($v["id"], $linkAge_ids)) {
					return true;
				}
				return false;
			});
		}
		return $data;
	}
	public function getProductPriceArea($pid)
	{
		$v = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
		if (!$v) {
			return [];
		}
		$paytype = (array) json_decode($v["pay_type"], true);
		$paytype["pay_type"] ??= "";
		$currencyid = getDefaultCurrencyId();
		$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $v["id"])->where("currency", $currencyid)->find();
		if (!empty($paytype["pay_ontrial_status"])) {
			if (isset($pricing["ontrial"]) && $pricing["ontrial"] >= 0) {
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
		}
		if ($paytype["pay_type"] == "free") {
			$v["product_price"] = 0;
			$v["setup_fee"] = 0;
			$v["billingcycle"] = "free";
			$v["billingcycle_zh"] = lang("FREE");
		} elseif ($paytype["pay_type"] == "onetime") {
			if (isset($pricing["onetime"]) && $pricing["onetime"] >= 0) {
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
				$displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
				if ($displayPrice !== null) {
					$v = array_replace($v, $displayPrice);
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
			if (($pricing["annually"] ?? -1) > 0) {
				$v["product_price"] = $pricing["annually"];
				$v["setup_fee"] = $pricing["asetupfee"];
				$v["billingcycle"] = "annually";
				$v["billingcycle_zh"] = lang("ANNUALLY");
			}
		}
		$v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
		$cart_logic = new Cart();
		$rebate_total = 0;
		$config_total = $v["billingcycle"] !== "" ? $cart_logic->getProductDefaultConfigPrice($v["id"], $currencyid, $v["billingcycle"], $rebate_total) : 0;
		$v["product_price"] = $v["product_count"] = bcadd($v["product_price"], $config_total, 2);
		if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
			$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
		}
		$v["product_price"] = bcsub($v["product_price"], 0, 2);
		return [$v["product_price"], $v["billingcycle_zh"]];
	}
	public function getProductPriceArea1($pid)
	{
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
		if (!$product) {
			return [];
		}
		$pay_type = (array) json_decode($product["pay_type"], true);
		if (($pay_type["pay_type"] ?? "") == "free") {
			return [bcsub(0, 0, 2), bcsub(0, 0, 2)];
		}
		$currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
		$allow = $this->getProductCycle($pid, $currency);
		$cycles = $allow["cycle"] ?? [];
		if (!$cycles) {
			return [];
		}
		$price_type = config("price_type");
		$options = \App\Support\ThinkDbBridge::name("product_config_options")->alias("a")->field("a.id as cid,a.option_type,a.qty_minimum,a.is_discount,a.option_name,a.is_rebate")->leftJoin("product_config_groups b", "a.gid = b.id")->leftJoin("product_config_links c", "c.gid = b.id")->leftJoin("products d", "c.pid = d.id")->where("d.id", $pid)->where("a.hidden", 0)->select()->toArray();
		$range = [];
		foreach ($cycles as $cycle) {
			$billingcycle = $cycle["billingcycle"];
			$sub_min = $sub_max = $cycle["product_price"] ? bcadd($cycle["product_price"], $cycle["setup_fee"], 2) : 0;
			foreach ($options as $option) {
				$option_type = $option["option_type"];
				$pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.qty_minimum,b.qty_maximum")->leftJoin("product_config_options_sub b", "a.relid = b.id")->where("a.type", "configoptions")->where("a.currency", $currency)->where("b.hidden", 0)->where("b.config_id", $option["cid"])->select()->toArray();
				$area = [];
				foreach ($pricings as $pricing) {
					$sub_total = $other_sub_total = 0;
					if (judgeQuantity($option_type)) {
						$qty_min = $pricing["qty_minimum"];
						$qty_max = $pricing["qty_maximum"];
						if (judgeQuantityStage($option_type)) {
							$sum = quantityStagePrice($option["cid"], $currency, $qty_min, $billingcycle);
							$sub_total += $sum[0];
							$sub_total += $sum[1];
							$sum_max = quantityStagePrice($option["cid"], $currency, $qty_max, $billingcycle);
							$other_sub_total += $sum_max[0];
							$other_sub_total += $sum_max[1];
						} else {
							$sub_total += ($pricing[$price_type[$billingcycle][0]] ?? 0) * ($qty_min < 0 ? 0 : intval($qty_min));
							if ($qty_min > 0) {
								$sub_total += $pricing[$price_type[$billingcycle][1]] ?? 0;
							}
							$other_sub_total += ($pricing[$price_type[$billingcycle][0]] ?? 0) * ($qty_max < 0 ? 0 : intval($qty_max));
							if ($qty_max > 0) {
								$other_sub_total += $pricing[$price_type[$billingcycle][1]] ?? 0;
							}
						}
					} else {
						if (judgeYesNo($option_type)) {
							$sub_total += 0;
							$other_sub_total += $pricing[$price_type[$billingcycle][0]] ?? 0;
							$other_sub_total += $pricing[$price_type[$billingcycle][1]] ?? 0;
						} else {
							$sub_total += $pricing[$price_type[$billingcycle][0]] ?? 0;
							$sub_total += $pricing[$price_type[$billingcycle][1]] ?? 0;
							$other_sub_total += $pricing[$price_type[$billingcycle][0]] ?? 0;
							$other_sub_total += $pricing[$price_type[$billingcycle][1]] ?? 0;
						}
					}
					$area[] = $sub_total;
					$area[] = $other_sub_total;
				}
				if (!$area) {
					return [];
				}
				$sub_min += min($area);
				$sub_max += max($area);
			}
			$range[] = $sub_min;
			$range[] = $sub_max;
		}
		$min = bcsub(floatval(min($range)), 0, 2);
		$max = bcsub(floatval(max($range)), 0, 2);
		return [$min, $max];
	}
}
