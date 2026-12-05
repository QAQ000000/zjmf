<?php

namespace App\Services\Upgrades;

use App\Services\Logic\Currencies;
use App\Services\Logic\UpgradeOrderWriter;
use App\Services\Logic\UpgradeQuoteCalculator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ConfigurationUpgrade
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function configLabel(string $name): string
	{
		return (explode("|", $name)[1] ?? "") ?: $name;
	}
	public function withUpgradeOptionPricing(Builder $query, $currencyId, string $cycle): Builder
	{
		if ($cycle === "free") {
			return $query;
		}
		return $query->leftJoin("pricing as p", function ($join) use ($currencyId) {
			$join->on("p.relid", "=", "pcos.id")->where("p.type", "configoptions")->where("p.currency", $currencyId);
		});
	}
	public function upgradeConfigCommon($hid, $configoptions, $currencyid, $admin = false, $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		$gateways = array_column(gateway_list(), "name");
		if (!in_array($payment, $gateways)) {
			$payment = $gateways[0] ?? null;
		}
		$data = [];
		$currency = $currencyid ? (new Currencies())->displayCurrency($currencyid) : null;
		if (!$currency || !is_array($configoptions)) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hostQuery = DB::table("host as h")
			->select("p.name as pname", "h.uid", "h.regdate", "h.billingcycle", "h.flag", "p.pay_type", "h.firstpaymentamount",
				"h.amount", "h.domain", "h.nextduedate", "h.payment", "p.id as pid", "p.down_configoption_refund", "p.api_type",
				"p.upstream_price_type", "p.upstream_price_value", "p.upstream_pid")
			->leftJoin("products as p", "h.productid", "=", "p.id")->leftJoin("product_groups as pg", "pg.id", "=", "p.gid")
			->where("h.id", $hid);
		$host = UpgradeQueryResults::firstRow(UpgradeQueryResults::selectPlanLabel($hostQuery, "name"));
		if (!$host || !$host["pid"] || (!$admin && (int) request()->uid !== (int) $host["uid"])) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		if ($host["api_type"] == "zjmf_api" && $host["upstream_pid"] > 0 && $host["upstream_price_type"] == "percent") {
			$is_zjmf_api = true;
		} else {
			$is_zjmf_api = false;
		}
		$uid = $host["uid"];
		$regdate = $host["regdate"];
		$old_paytype = json_decode($host["pay_type"] ?? "", true);
		$old_paytype = is_array($old_paytype) ? $old_paytype : [];
		$billingcycle = $host["billingcycle"];
		$product_name = $host["pname"];
		$pid = $host["pid"];
		$duetime = $host["nextduedate"];
		$surplustime = $duetime - $this->context->time();
		$payType = $old_paytype["pay_type"] ?? $billingcycle;
		if ($checkout && $payType != "free" && $payType != "onetime") {
			if ($surplustime < 0) {
				$surplustime = 0;
			}
		}
		$proration = null;
		if ($billingcycle !== "free" && $billingcycle !== "onetime") {
			$duration = $this->context->cycleToTime($billingcycle, $old_paytype["pay_{$billingcycle}_cycle"] ?? 0, $regdate, $old_paytype["pay_ontrial_cycle_type"] ?? "day");
			if ($duration <= 0) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$proration = bcdiv($surplustime, $duration, 20);
		}
		$isResource = $host["api_type"] == "resource" && function_exists("resourceUserGradePercent");
		if ($isResource) {
			$old_grade = DB::table("host")->where("id", $hid)->value("agent_grade");
			$old_grade = bcdiv($old_grade, 100, 20);
			$grade = resourceUserGradePercent($uid, $pid);
			$grade = bcdiv($grade, 100, 20);
		}
		$base_configoptions = $configoptions;
		$configoptions = $this->context->filterConfigOptions($pid, $configoptions);
		$diff_configoptions = array_keys(array_diff($configoptions, $base_configoptions));
		$diff_configoptions_yes = array_keys($base_configoptions);
		$configoptions = $this->context->filterDelConfigOptions($base_configoptions, $configoptions, $hid);
		$calculator = app(UpgradeQuoteCalculator::class);
		bcscale(20);
		$alloption = [];
		$diff_pricing = 0;
		$product_pricing = "0.00";
		if ($billingcycle !== "free") {
			$product_pricings = UpgradeQueryResults::firstRow(DB::table("pricing")->where("type", "product")->where("currency", $currencyid)->where("relid", $pid));
			$setupFeeField = config("price_type")[$billingcycle][1] ?? null;
			if (!is_numeric($product_pricings[$billingcycle] ?? null) || $product_pricings[$billingcycle] < 0
				|| !is_numeric($product_pricings[$setupFeeField] ?? null)) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$product_pricing = bcadd($product_pricings[$billingcycle], $product_pricings[$setupFeeField], 2);
		}
		$old_option_total = $new_option_total = $product_pricing > 0 ? $product_pricing : 0;
		$priceColumns = $billingcycle === "free" ? [] : ["p.*"];
		foreach ($configoptions as $k => $v) {
			$options1 = UpgradeQueryResults::firstRow(DB::table("product_config_options")->where("id", $k));
			if (!$options1) {
				continue;
			}
			$option_type = $options1["option_type"];
			$old_sub = UpgradeQueryResults::firstRow(DB::table("host_config_options")->select("optionid", "qty")->where("relid", $hid)->where("configid", $k));
			$old_subid = $old_sub["optionid"] ?? "";
			$old_sub_option = $old_subid ? (DB::table("product_config_options_sub")->where("id", $old_subid)->value("option_name") ?? "") : "";
			$old_sub_pricing = 0;
			$old_pricing_base = 0;
			$qty = $old_sub["qty"] ?? 0;
			$is_yes = false;
			$optionQuery = $this->withUpgradeOptionPricing(DB::table("product_config_options_sub as pcos")
				->join("product_config_options as pco", "pco.id", "=", "pcos.config_id")
				->where("pcos.config_id", $k)->where("pcos.hidden", 0)->where("pco.hidden", 0)->where("pco.upgrade", 1),
				$currencyid, $billingcycle);
			if (judgeQuantity($option_type)) {
				if ($old_sub && $billingcycle !== "free") {
					if (judgeQuantityStage($option_type)) {
						$sum = quantityStagePrice($k, $currencyid, $qty, $billingcycle);
						$old_sub_pricing = $sum[0];
						$old_pricing_base = 0;
					} else {
						$old_pricing = UpgradeQueryResults::firstRow(DB::table("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid));
						$old_pricing_base = (float) ($old_pricing[$billingcycle] ?? 0);
						$old_sub_pricing = bcmul($old_pricing_base, $qty, 20);
					}
				}
				$options = UpgradeQueryResults::rows($optionQuery->select([
					"pco.id as oid", "pcos.id as sub_id", "pcos.option_name as suboption_name", "pcos.qty_minimum",
					"pcos.qty_maximum", "pco.option_type", "pco.option_name", "pco.qty_minimum as min",
					"pco.qty_maximum as max", "pco.is_discount", ...$priceColumns, "pco.is_rebate", "pco.qty_stage", "pco.unit",
				]));
				$option_filter = [];
				$diff_sub = $diff_sub_surplustime = 0;
				if (!empty($options[0])) {
					foreach ($options as $option) {
						$min = $option["qty_minimum"];
						$max = $option["qty_maximum"];
						if ($v >= 0 && $option["min"] <= $v && $v <= $option["max"] && $min <= $v && $v <= $max) {
							$new_sub_pricing = $billingcycle === "free" ? 0 : ($option[$billingcycle] ?? null);
							if (!is_numeric($new_sub_pricing) || $new_sub_pricing < 0) {
								if ($v == $qty && $old_subid == $option["sub_id"]) {
									continue;
								}
								return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
							}
							$new_sub_pricing = $new_sub_pricing > 0 ? $new_sub_pricing : 0;
							if (judgeQuantityStage($option["option_type"])) {
								$sum = quantityStagePrice($option["oid"], $currencyid, $v, $billingcycle);
								$new_sub_pricing_total = $sum[0];
							} else {
								if ($qty <= $v) {
									$new_sub_pricing_total = bcmul($new_sub_pricing, $v - $qty) + $old_sub_pricing;
								} else {
									$new_sub_pricing_total = bcmul($old_pricing_base, $v - $qty) + $old_sub_pricing;
								}
							}
							if ($is_zjmf_api) {
								$old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
								$new_sub_pricing_total = $new_sub_pricing_total * $host["upstream_price_value"] / 100;
							}
							if ($isResource) {
								$old_sub_pricing = $old_sub_pricing * $old_grade;
								$new_sub_pricing_total = $new_sub_pricing_total * $grade;
							}
							["recurring" => $diff_sub, "amount_due" => $diff_sub_surplustime] = $calculator->configurationDifference(
								$old_sub_pricing, $new_sub_pricing_total, $proration, 20
							);
							$old_option_total += $old_sub_pricing;
							$new_option_total += $new_sub_pricing_total;
							$option_filter["old_sub_pricing"] = $old_sub_pricing;
							$option_filter["old_sub_pricing_base"] = $old_sub_pricing;
							$option_filter["new_sub_pricing"] = $new_sub_pricing_total;
							$option_filter["new_sub_pricing_base"] = $new_sub_pricing_total;
							$option_filter["diff_sub"] = $diff_sub;
							$suboption_name = $option["suboption_name"];
							$option_name = $option["option_name"];
							$option_filter["id"] = $option["oid"];
							$option_filter["option_name"] = $this->configLabel($option_name);
							$option_filter["suboption_name"] = $this->configLabel($suboption_name);
							$option_filter["old_qty"] = $qty . $option["unit"];
							$option_filter["qty"] = $v;
							$option_filter["option_type"] = $option["option_type"];
							$option_filter["is_discount"] = $option["is_discount"];
							$option_filter["suboption_price"] = $new_sub_pricing;
							$new_suboption_id = $option["sub_id"];
							$option_filter["suboption_id"] = $new_suboption_id;
							$option_filter["diff_sub_pricing"] = $diff_sub_surplustime;
							$option_filter["old_suboption_id"] = $old_subid;
							$option_filter["is_rebate"] = $option["is_rebate"];
							$option_filter["qty_stage"] = $option["qty_stage"];
							$option_filter["unit"] = $option["unit"];
							$option_filter["oid"] = $option["oid"];
							break;
						}
					}
				}
				if (!empty($option_filter)) {
					if ($v != $qty) {
						$paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
						$upgrade_item = ["original_value" => $k . "=>" . $old_subid . ":" . $qty, "new_value" => $new_suboption_id . ":" . $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "(" . $host["domain"] . ")" . "\n" . $option_filter["option_name"] . "数量:" . $qty . " => " . $v, "upgrade_description" => $option_name . ":" . $old_sub_option . "(" . $qty . ")=>" . $suboption_name . "(" . $v . ")"];
						$option_filter["upgrade_item"] = $upgrade_item;
						$diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
						$alloption[] = $option_filter;
					} else {
						$option_filter["upgrade_item"] = [];
					}
				} elseif ($v > 0 && $v != $qty) {
					return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
				}
			} else {
				if (!$old_sub && judgeYesNo($option_type) && !array_key_exists($k, $base_configoptions)) {
					continue;
				}
				if ($old_sub && $billingcycle !== "free") {
					$old_pricing = UpgradeQueryResults::firstRow(DB::table("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $old_subid));
					$old_sub_pricing = (float) ($old_pricing[$billingcycle] ?? 0);
				}
				if (judgeYesNo($option_type) && in_array($k, $diff_configoptions_yes) && $qty == 0) {
					$old_sub_pricing = 0;
					$is_yes = true;
				}
				if ($v) {
					$option = UpgradeQueryResults::firstRow($optionQuery->where("pcos.id", $v)->select([
						"pco.id as oid", "pcos.option_name as suboption_name", "pco.option_type", "pco.option_name",
						"pcos.id as suboption_id", "pco.is_discount", ...$priceColumns, "pco.is_rebate", "pco.qty_stage", "pco.unit",
					]));
					if ($option) {
						$is_no = judgeYesNo($option_type) && in_array($k, $diff_configoptions) && $qty == 1;
						$new_sub_pricing = $billingcycle === "free" || $is_no ? 0 : ($option[$billingcycle] ?? null);
						if (!is_numeric($new_sub_pricing) || $new_sub_pricing < 0) {
							if ($v == $old_subid && !$is_yes && !$is_no) {
								continue;
							}
							return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
						}
						$new_sub_pricing = $new_sub_pricing > 0 ? $new_sub_pricing : 0;
						if ($is_zjmf_api) {
							$old_sub_pricing = $old_sub_pricing * $host["upstream_price_value"] / 100;
							$new_sub_pricing = $new_sub_pricing * $host["upstream_price_value"] / 100;
						}
						if ($isResource) {
							$old_sub_pricing = $old_sub_pricing * $old_grade;
							$new_sub_pricing = $new_sub_pricing * $grade;
						}
						["recurring" => $diff_sub, "amount_due" => $diff_sub_surplustime] = $calculator->configurationDifference(
							$old_sub_pricing, $new_sub_pricing, $proration, 2
						);
						$old_option_total += $old_sub_pricing;
						$new_option_total += $new_sub_pricing;
						$option["old_sub_pricing"] = $old_sub_pricing;
						$option["old_sub_pricing_base"] = $old_sub_pricing;
						$option["new_sub_pricing"] = $new_sub_pricing;
						$option["new_sub_pricing_base"] = $new_sub_pricing;
						$option["diff_sub"] = $diff_sub;
						$suboption_name = $option["suboption_name"];
						$suboption_name = $this->configLabel($suboption_name);
						$option["suboption_name"] = $is_no ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $suboption_name)));
						$option_name = $option["option_name"];
						$option_name = $this->configLabel($option_name);
						$option["option_name"] = implode(" ", explode("^", $option_name));
						$option["diff_sub_pricing"] = $diff_sub_surplustime;
						$option["old_suboption_id"] = $old_subid;
						$option["suboption_price"] = $new_sub_pricing;
						unset($option[$billingcycle]);
						if ($v != $old_subid || $is_no || $is_yes) {
							$paid = $diff_sub_surplustime <= 0 ? "Y" : "N";
							$upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => judgeYesNo($option_type) ? $v . ":" . ($is_yes ? 1 : 0) : $v, "recurring_change" => $diff_sub, "paid" => $paid, "amountdue" => $diff_sub_surplustime, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $suboption_name . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $suboption_name];
							$option["upgrade_item"] = $upgrade_item;
							$old_sub_option = $this->configLabel($old_sub_option);
							$option["old_suboption_name"] = $is_yes ? "否" : (judgeYesNo($option_type) ? "是" : implode(" ", explode("^", $old_sub_option)));
							$diff_pricing = bcadd($diff_pricing, $diff_sub_surplustime, 2);
						} else {
							$option["upgrade_item"] = [];
						}
						$alloption[] = $option;
					} elseif (array_key_exists($k, $base_configoptions)) {
						return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
					}
				} else {
					$diff_sub = bcsub(0, $old_sub_pricing, 2);
					if ($billingcycle == "onetime" || $billingcycle == "free") {
						$diff_sub_surplustime = $diff_sub;
					} else {
						$diff_sub_surplustime = bcmul($diff_sub, $proration);
					}
					$tmp = $options1;
					$option_name = $tmp["option_name"];
					$option_name = $this->configLabel($option_name);
					$option = [];
					$option["old_sub_pricing"] = $old_sub_pricing;
					$option["old_sub_pricing_base"] = $old_sub_pricing;
					$option["new_sub_pricing"] = 0;
					$option["new_sub_pricing_base"] = 0;
					$option["diff_sub"] = 0;
					$option["id"] = $k;
					$option["option_type"] = $tmp["option_type"];
					$option["option_name"] = implode(" ", explode("^", $option_name)) ?? "";
					$option["suboption_name"] = "";
					$option["suboption_id"] = "";
					$option["diff_sub_pricing"] = $diff_sub_surplustime;
					$option["old_suboption_id"] = $old_subid ?? "";
					$option["suboption_price"] = number_format(0, 2);
					$option["is_discount"] = $tmp["is_discount"];
					$option["is_rebate"] = $tmp["is_rebate"];
					$option["qty_stage"] = $tmp["qty_stage"];
					$option["unit"] = $tmp["unit"];
					$upgrade_item = ["original_value" => $k . "=>" . $old_subid, "new_value" => $v, "recurring_change" => 0, "paid" => "Y", "amountdue" => 0, "invoices_item_description" => lang("OPTIONS_UPGRADE") . ":" . $product_name . "\n" . $option["option_name"] . ":" . $old_sub_option . "(" . $old_subid . ") => " . $option["suboption_name"] . "(" . $v . ")", "upgrade_description" => $option_name . ":" . $old_sub_option . "=>" . $option["suboption_name"]];
					$option["upgrade_item"] = $upgrade_item;
					$option["old_suboption_name"] = $old_sub_option;
					$alloption[] = $option;
				}
			}
		}
		$flag = getSaleProductUser($host["pid"], $uid);
		$hostPromo = UpgradeQueryResults::firstRow(DB::table("host as a")->select("b.code")
			->leftJoin("promo_code as b", "a.promoid", "=", "b.id")->where("a.id", $hid));
		$oldPromo = null;
		if (!empty($hostPromo["code"])) {
			$result = $this->context->checkUpgradePromo($hostPromo["code"], $hid, "", "", "option", true);
			if ($result["status"] == 200) {
				$oldPromo = $result["data"];
			}
		}
		$newPromo = null;
		if ($promo_code) {
			$result = $this->context->checkUpgradePromo($promo_code, $hid);
			if ($result["status"] == 200 && in_array($result["data"]["type"], ["percent", "fixed"], true)) {
				$newPromo = $result["data"];
			}
		}
		$quote = $calculator->calculateConfiguration(
			$alloption, $diff_pricing, $old_option_total, $new_option_total, $flag, (bool) getEdition(),
			$proration, $oldPromo, $newPromo
		);

		[$allOptions, $changes, $downgradeDescription] = $this->projectConfigurationQuote($quote, $promo_code);
		$data["currency"] = $currency;
		$data["name"] = $host["name"] . "(" . $host["domain"] . ")";
		$data["payment"] = $host["payment"];
		$data["flag"] = $host["flag"];
		$data["gateway"] = gateway_list();
		$data["saleproducts"] = $quote["saleproducts"];
		$data["discount"] = $quote["discount"];
		$data["subtotal"] = $quote["subtotal"];
		$data["total"] = $total = $quote["total"];
		$data["promo_code"] = $promo_code ?: "";
		$data["configoptions"] = $configoptions;
		$data["alloption"] = $allOptions;
		$data["billingcycle"] = $billingcycle;
		$data["billingcycle_zh"] = config("billing_cycle")[$billingcycle] ?? $billingcycle;
		$data["has_renew"] = $this->context->renewInvoices($hid);
		if (!$checkout) {
			return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
		}
		if (!$changes) {
			return ["status" => 400, "msg" => lang("请选择配置项")];
		}
		$writer = app(UpgradeOrderWriter::class);
		try {
			$order = $writer->writeConfigurationOrder(
				$hid, $uid, $payment, $total, (string) $promo_code, $newPromo !== null, $data["name"],
				$changes, $flag ? $quote["invoice_sale_discount"] : null
			);
		} catch (\Exception $e) {
			return ["status" => 400, "msg" => lang("CHECKOUT FAIL") . $e->getMessage()];
		}

		if ($total <= 0) {
			$writer->recordConfigurationDowngrade($hid, $uid, $payment, $total, $currency, $product_name, $downgradeDescription);
			$completed = true;
			foreach ($order["upgrade_ids"] as $upgradeId) {
				$completed = $this->context->doUpgrade($upgradeId) && $completed;
			}
			return ["status" => 1001, "msg" => $completed ? lang("BUY SUCCESS") : "结算完成，模块升降级待确认", "data" => ["orderid" => $order["order_id"]]];
		}
		return ["status" => 200, "data" => ["invoiceid" => $order["invoice_id"], "orderid" => $order["order_id"]]];
	}
	public function projectConfigurationQuote(array $quote, $promoCode): array
	{
		$allOptions = [];
		$changes = [];
		$downgradeDescription = "配置项降级:";
		foreach ($quote["options"] as $index => $option) {
			if (empty($option["upgrade_item"])) {
				continue;
			}
			foreach (["old_sub_pricing", "new_sub_pricing", "old_sub_pricing_base", "new_sub_pricing_base"] as $amountField) {
				$option[$amountField] = bcsub($option[$amountField], 0, 2);
			}
			$option["qty"] = ($option["qty"] ?? "") . $option["unit"];
			if (isset($option["upgrade_item"]["item_discount"])) {
				$option["upgrade_item"]["discount_description"] = $option["option_name"] . lang("OPTIONS_UPGRADE_USE_PROMO") . ":" . $promoCode;
			}
			$allOptions[] = $option;
			$changes[] = [
				"item" => $option["upgrade_item"],
				"invoice_amount" => $quote["invoice_amounts"][$index] ?? $option["upgrade_item"]["amountdue"],
			];
			$downgradeDescription .= $option["upgrade_item"]["upgrade_description"] . "\n";
		}
		return [$allOptions, $changes, $downgradeDescription];
	}
}
