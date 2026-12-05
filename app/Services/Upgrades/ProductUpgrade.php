<?php

namespace App\Services\Upgrades;

use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Upgrade;
use App\Services\Logic\UpgradeOrderWriter;
use App\Services\Logic\UpgradeQuoteCalculator;
use Illuminate\Support\Facades\DB;

final class ProductUpgrade
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function upgradeProductCommon($hid, $new_pid, $new_billingcycle, $currency = "", $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		$gateways = array_column(gateway_list(), "name");
		if (!in_array($payment, $gateways)) {
			$payment = $gateways[0] ?? null;
		}
		$re = $data = [];
		$cart = new Cart();
		$uid = request()->uid;
		$currency_id = priorityCurrency($uid, $currency);
		$currency = $currency_id ? (new Currencies())->displayCurrency($currency_id) : null;
		if (!$currency) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hostQuery = DB::table("product_groups as pg")
			->select("h.regdate", "h.flag", "h.uid", "h.domain", "p.description", "p.id as pid", "p.name as pname",
				"h.firstpaymentamount", "h.amount", "h.billingcycle", "h.nextduedate", "p.pay_type")
			->leftJoin("products as p", "p.gid", "=", "pg.id")->leftJoin("host as h", "h.productid", "=", "p.id")
			->where("h.id", $hid);
		$old_host = UpgradeQueryResults::firstRow(UpgradeQueryResults::selectPlanLabel($hostQuery, "host"));
		if (!$old_host || intval($uid) !== intval($old_host["uid"])) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		$old_start = $old_host["regdate"];
		$old_host = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $old_host);
		$old_pid = $old_host["pid"];
		$old_billingcycle = $old_host["billingcycle"];
		$old_paytype = json_decode($old_host["pay_type"] ?? "", true);
		$old_paytype = is_array($old_paytype) ? $old_paytype : [];
		$old_product_name = $old_host["pname"];
		$old_duetime = $old_host["nextduedate"];
		$old_surplus_time = max(0, $old_duetime - $this->context->time());
		if ($old_billingcycle == "onetime") {
			$old_amount = $old_host["firstpaymentamount"];
		} else {
			$old_amount = $old_host["amount"];
		}
		$new_product = UpgradeQueryResults::firstRow(DB::table("products")->where("id", $new_pid));
		if (!$new_product) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_PRODUCT_ID")];
		}
		$new_product = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $new_product);
		$new_product_name = $new_product["name"];
		$new_paytype = json_decode($new_product["pay_type"] ?? "", true);
		if (!is_array($new_paytype)) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		$new_stock_control = $new_product["stock_control"];
		$new_stock_qty = $new_product["qty"];
		$product_model = new \app\common\model\ProductModel();
		if (!$cart->validBillingCycle($new_billingcycle) || !$product_model->checkProductPrice($new_pid, $new_billingcycle, $currency_id)) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		if (!in_array($new_pid, $this->context->allowUpgradeProducts($old_pid))) {
			return ["status" => 400, "msg" => lang("PRODUCT_OUT_OF_OLD_PRODUCT_UPGRADE")];
		}
		$binding = HostUpstreamBinding::forHost((int) $hid);
		if (!$binding || (int) $binding["productid"] !== (int) $old_pid || !Upgrade::canChangeProductBinding($binding, $new_product)) {
			return ["status" => 400, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
		}
		if ($new_stock_control && $new_stock_qty <= 0 && $old_pid != $new_pid) {
			return ["status" => 400, "msg" => lang("PRODUCT_OUT_OF_STOCK")];
		}
		$oldRecurring = $old_billingcycle !== "onetime" && $old_billingcycle !== "free";
		$newRecurring = $new_billingcycle !== "onetime" && $new_billingcycle !== "free";
		$oldDuration = $newDuration = null;
		if ($oldRecurring) {
			$oldDuration = $this->context->cycleToTime($old_billingcycle, $old_paytype["pay_{$old_billingcycle}_cycle"] ?? 0, $old_start, $old_paytype["pay_ontrial_cycle_type"] ?? "day", $newRecurring);
			if ($oldDuration <= 0) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
		}
		if ($newRecurring) {
			$newDuration = $this->context->cycleToTime($new_billingcycle, $new_paytype["pay_{$new_billingcycle}_cycle"] ?? 0, $old_start, $new_paytype["pay_ontrial_cycle_type"] ?? "day", true);
			if ($newDuration <= 0) {
				return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
			}
		}

		$saleproducts = 0;
		$flag = getSaleProductUser($new_pid, $uid);
		$flagType = $flag["type"] ?? null;
		$is_zjmf_pai = false;
		if ($new_product["api_type"] == "zjmf_api" && $new_product["upstream_pid"] > 0 && ($new_product["upstream_price_type"] ?? "") == "percent") {
			$is_zjmf_pai = true;
		}
		if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$grade = resourceUserGradePercent($uid, $new_pid);
			$grade = bcdiv($grade, 100, 20);
		}
		$new_option_prices = $this->context->getProductUpgradeConfig($hid, $new_pid, $new_billingcycle, $currency_id);
		$config_amount = 0;
		foreach ($new_option_prices as $new_option_price) {
			if ($new_option_price["hidden"] == 0) {
				if ($new_option_price["selrecurring"] === null) {
					return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
				}
				if ($new_option_price["selsubid"] === null) {
					continue;
				}
				if ($is_zjmf_pai) {
					$new_option_price["selrecurring"] = $new_option_price["selrecurring"] * $new_product["upstream_price_value"] / 100;
				}
				if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
					$new_option_price["selrecurring"] = $new_option_price["selrecurring"] * $grade;
				}
				if ($new_option_price["is_rebate"]) {
					if ($flagType == 1) {
						$bates = $flag["bates"] / 100;
						$saleproducts += (1 - $bates) * $new_option_price["selrecurring"];
						$new_option_price["selrecurring"] = $bates * $new_option_price["selrecurring"];
					}
				}
				$config_amount = bcadd($config_amount, $new_option_price["selrecurring"], 20);
			}
		}
		if ($new_billingcycle == "free") {
			$new_price = 0;
		} else {
			$pricing = UpgradeQueryResults::firstRow(DB::table("pricing")->select($new_billingcycle)->where("type", "product")->where("currency", $currency_id)->where("relid", $new_pid));
			$new_price = $pricing[$new_billingcycle] ?? null;
		}
		if (!is_numeric($new_price) || $new_price < 0) {
			return ["status" => 400, "msg" => lang("INVALID_NEW_BILLING_CYCLE")];
		}
		if ($is_zjmf_pai) {
			$new_price = $new_price * $new_product["upstream_price_value"] / 100;
		}
		if ($new_product["api_type"] == "resource" && function_exists("resourceUserGradePercent")) {
			$new_price = $new_price * $grade;
		}
		if ($flagType == 1) {
			$bates = $flag["bates"] / 100;
			$saleproducts += (1 - $bates) * $new_price;
			$new_amount = $bates * $new_price + $config_amount;
			$data["type"] = ["type" => $flag["type"], "bates" => $flag["bates"] / 10];
		} elseif ($flagType == 2) {
			$bates = $flag["bates"];
			$new_amount = $config_amount + $new_price;
			$discountedAmount = bcsub($new_amount, $bates, 20);
			$saleproducts = $discountedAmount > 0 ? $bates : $new_amount;
			$new_amount = $discountedAmount > 0 ? $discountedAmount : 0;
			$data["type"] = ["type" => $flag["type"], "bates" => number_format($flag["bates"], 2)];
		} else {
			$new_amount = $new_price + $config_amount;
		}
		$calculator = new UpgradeQuoteCalculator();
		["amount_due" => $amountdue, "recurring_change" => $difference] = $calculator->productDifference(
			$old_amount, $new_amount, $old_surplus_time, $oldDuration, $newDuration
		);
		if (!$promo_code) {
			$host_promo = UpgradeQueryResults::firstRow(DB::table("host as a")->select("b.code")->leftJoin("promo_code as b", "a.promoid", "=", "b.id")->where("a.id", $hid));
			$promo_code = $host_promo["code"] ?: "";
		}
		$promo = $promo_code ? $this->context->checkUpgradePromo($promo_code, $hid, $new_pid, $new_billingcycle, "product") : [];
		$promoqualifies = $promo_code && $amountdue > 0;
		[
			"group_discount" => $saleproducts, "subtotal" => $amount_show,
			"promo_discount" => $discount, "total" => $amount_total,
		] = $calculator->productTotals($amountdue, $saleproducts, $promo["data"]["type"] ?? null, $promo["data"]["value"] ?? null);
		if ($checkout) {
			$upgradeData = [
				"original_value" => $old_pid, "new_value" => $new_pid, "new_cycle" => $new_billingcycle,
				"amount" => $amountdue, "recurring_change" => $difference, "new_recurring_amount" => $new_amount,
				"description" => $old_host["host"] . "=>" . $new_product_name . "\n" . $old_host["domain"],
			];
			$invoiceItems = [];
			if ($amount_total > 0) {
				$period = "(" . $this->context->date("Y-m-d") . "-" . $this->context->date("Y-m-d", $old_duetime) . ")";
				$invoiceItems[] = [
					"type" => "upgrade", "amount" => $amount_show,
					"description" => lang("UPGRADE_OR_DOWNGRADE_PRODUCT") . ": " . $old_product_name . "\n"
						. $old_product_name . "=>" . $new_product_name . " " . $period,
				];
				if ($flag) {
					$invoiceItems[] = ["type" => "discount", "description" => "客戶折扣", "amount" => bcsub(0, $saleproducts, 2)];
				}
				if ($discount > 0) {
					$invoiceItems[] = [
						"type" => "promo", "amount" => bcsub(0, $discount, 2),
						"description" => lang("UPGRADE_OR_DOWNGRADE_PRODUCT_PROMO") . $promo_code,
					];
				}
			}
			$writer = new UpgradeOrderWriter();
			$result = $writer->writeProductOrder($hid, $uid, $payment, $amount_total, $promo_code, $promoqualifies, $upgradeData, $invoiceItems);
			if ($result["status"] != 200) {
				return $result;
			}
			if ($amount_total <= 0) {
				$creditRefund = configuration("upgrade_down_product_config") ? -$amountdue : 0;
				$writer->recordProductDowngrade($hid, $uid, $result["upgradeid"], $payment, $currency, $creditRefund, $old_product_name, $new_product_name);
				$completed = $this->context->doUpgrade($result["upgradeid"]);
				return ["status" => 1001, "msg" => $completed ? lang("BUY SUCCESS") : "结算完成，模块升降级待确认", "data" => ["orderid" => $result["orderid"]]];
			}
			return [
				"status" => 200, "msg" => lang("SUCCESS MESSAGE"),
				"data" => ["invoiceid" => $result["invoiceid"], "orderid" => $result["orderid"]],
			];
		}
		$data["old_host"] = ["id" => $hid, "host" => $old_host["host"], "domain" => $old_host["domain"], "flag" => $old_host["flag"]];
		$data["des"] = $new_product_name;
		$data["name"] = $new_product_name;
		$data["saleproducts"] = $saleproducts;
		$data["amount"] = !configuration("upgrade_down_product_config") && $amount_show < 0 ? number_format(0, 2) : $amount_show;
		$data["discount"] = $discount;
		$data["amount_total"] = !configuration("upgrade_down_product_config") && $amount_total < 0 ? number_format(0, 2) : $amount_total;
		$data["currency"] = $currency;
		$data["promo_code"] = $promo_code ?: "";
		$data["billingcycle"] = $new_billingcycle;
		$data["billingcycle_zh"] = config("billing_cycle")[$new_billingcycle];
		$data["flag"] = !empty($flag) ? 1 : 0;
		$data["has_renew"] = $this->context->renewInvoices($hid);
		$data["new_pid"] = $new_pid;
		$re["data"] = $data;
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return $re;
	}
}
