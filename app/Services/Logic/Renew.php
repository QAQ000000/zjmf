<?php

namespace App\Services\Logic;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Renew
{
	public $lang;
	public $is_admin = false;
	public $uid;
	private $params = [];
	private $pay_type;
	public function __construct()
	{
	}
	public function initialize()
	{
		$this->lang = get_system_langs();
	}
	public function setOtherParams($amount)
	{
		$this->params = $amount;
		return $this;
	}
	public function getOtherParams()
	{
		return $this->params;
	}
	public function setPayType($pay_type)
	{
		$this->pay_type = $pay_type;
		return $this;
	}
	public function getPayType()
	{
		return $this->pay_type;
	}
	public static function isBatchRenewalCycle(mixed $cycle): bool
	{
		return is_string($cycle) && isset(config("price_type", [])[$cycle], config("billing_cycle", [])[$cycle])
			&& !in_array($cycle, ["onetime", "ontrial"], true);
	}
	public static function customAmount(array $amounts, int $hostId): ?string
	{
		$amount = $amounts[$hostId] ?? null;
		if ((!is_int($amount) && !is_float($amount) && !is_string($amount)) || !is_numeric($amount) || !is_finite((float) $amount)) {
			return null;
		}
		return $amount <= 0 ? "0.00" : sprintf("%.2F", $amount);
	}
	public function resourceBatchPrice(int $hostId, string $cycle, int $flag): array
	{
		$price = $this->calculatedPrice($hostId, $cycle, 1, $flag);
		$amount = $price["price_cycle"] ?? $price;

		return [
			"price_cycle" => $amount < 0 ? 0 : $amount,
			"price_sale_cycle" => $price["price_sale_cycle"] ?? 0,
		];
	}
	public function deleteRenewInvoice($hid)
	{
		$renew_invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("a.id")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.rel_id", $hid)->where("b.type", "renew")->where("a.status", "Unpaid")->select()->toArray();
		$invoice_ids = array_column($renew_invoices, "id");
		\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->delete();
	}
	public function deleteHostUnpaidUpgradeInvoice($hid)
	{
		$upgrade_invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("a.id")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.rel_id", $hid)->where("b.type", "upgrade")->where("a.status", "Unpaid")->select()->toArray();
		$invoice_ids = array_column($upgrade_invoices, "id");
		\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->delete();
		return true;
	}
	public function batchRenew($hids, $billingcycles)
	{
		if (empty($hids)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($billingcycles) || !is_array($billingcycles)) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$amount_custom = [];
		if ($this->is_admin && !empty($this->params) && is_array($this->params)) {
			$amount_custom = $this->params;
		}
		$uid = intval($this->uid ?: request()->uid);
		$hids = array_values(array_unique(array_filter(array_map("intval", (array) $hids), function ($hid) {
			return $hid > 0;
		})));
		if ($uid <= 0 || empty($hids)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		foreach ($hids as $hid) {
			if (!self::isBatchRenewalCycle($billingcycles[$hid] ?? null)) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
		}
		try {
			$owners = DB::table("host")->whereIn("id", $hids)->pluck("uid");
			if ($owners->count() !== count($hids)) {
				throw new \DomainException(lang("ID_ERROR"));
			}
			foreach ($owners as $owner) {
				if ((!$this->is_admin || $this->uid) && (int) $owner !== $uid) {
					throw new \DomainException("非法操作");
				}
			}
			$expectedInvoices = $this->latestRenewalInvoices($uid, $hids);
			$res = DB::transaction(fn () => $this->persistBatchRenewal($uid, $hids, $billingcycles, $amount_custom, $expectedInvoices), 3);
		} catch (\Throwable $e) {
			return $this->replacementError($e);
		}
		$invoice_id = $res["data"]["invoice_id"];
		DB::afterCommit(function () use ($hids, $uid, $invoice_id): void {
			foreach ($hids as $hid) {
				try {
					$this->deleteHostUnpaidUpgradeInvoice($hid);
					$description = $invoice_id
						? sprintf(" 生成续费账单成功 - User ID:%s - Host ID:%s - Invoice ID:%s ", $uid, $hid, $invoice_id)
						: sprintf(" 续费成功 - User ID:%s - Host ID:%s ", $uid, $hid);
					active_log_final($description, $uid, 2, $hid);
				} catch (\Throwable $e) {
					report($e);
				}
			}
		});
		return $res;
	}
	private function persistBatchRenewal(int $uid, array $hids, array $billingcycles, array $amount_custom, array $expectedInvoices): array
	{
		$client = DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["defaultgateway"]);
		if (!$client) {
			throw new \DomainException(lang("ID_ERROR"));
		}
		$payment = $client->defaultgateway;
		if (!$payment) {
			$payment_name_list = array_column(gateway_list("gateways"), "name");
			$payment = $payment_name_list[0] ?? "";
		}
		$invoice_items_data = $renew_items_data = $discountedHosts = [];
		$total = 0;
		foreach ($hids as $hid) {
			$billingcycle = $billingcycles[$hid];
			$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,p.pay_type,i.status,h.flag")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("orders o", "h.orderid = o.id")->leftJoin("invoices i", "o.invoiceid = i.id")->where("h.id", $hid)->where("i.delete_time", 0)->where("o.delete_time", 0)->find();
			if (!$host_data) {
				$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,p.pay_type,h.flag")->alias("h")->leftJoin("products p", "p.id=h.productid")->where("h.id", $hid)->find();
			}
			if (!$host_data) {
				throw new \DomainException(lang("ID_ERROR"));
			}
			if ((!$this->is_admin || $this->uid) && (int) $host_data["uid"] !== $uid) {
				throw new \DomainException("非法操作");
			}
			if (($host_data["status"] ?? null) === "Unpaid") {
				throw new \DomainException("产品{$hid}未支付，生成续费账单失败");
			}
			$host_data = HostUpstreamBinding::apply($host_data);
			$currency_id = getUserCurrency($uid)["id"] ?? null;
			$pid = $host_data["productid"];
			$userdiscount = 0;
			$changedCycle = $billingcycle !== $host_data["billingcycle"];
			if ($changedCycle && (!$currency_id || !(new \app\common\model\ProductModel())->checkProductPrice($pid, $billingcycle, $currency_id))) {
				throw new \DomainException(lang("CYCLE_ERROR"));
			}
			$customAmount = self::customAmount($amount_custom, $hid);
			if ($host_data["api_type"] == "resource") {
				$amount1 = $this->resourceBatchPrice($hid, $billingcycle, (int) $host_data["flag"]);
				$amount = $amount1["price_cycle"];
			} elseif ($customAmount !== null) {
				$amount = $customAmount;
			} elseif ($changedCycle) {
				$amount1 = $this->calculatedPrice($hid, $billingcycle, 1, $host_data["flag"]);
				$amount = $amount1["price_cycle"];
				$userdiscount = $amount1["price_sale_cycle"];
				if ($userdiscount > 0) {
					$invoice_items1[] = ["uid" => $uid, "type" => "discount", "rel_id" => $hid, "description" => "客戶折扣", "amount" => "-" . $userdiscount];
				}
			} else {
				$amount = $host_data["amount"];
			}
			$amount = $amount < 0 ? 0 : $amount;
			$pay_method = $host_data["pay_method"];
			$domainstatus = $host_data["domainstatus"];
			$create_time = time();
			$expire_time = $host_data["nextduedate"];
			if (!in_array($domainstatus, ["Active", "Suspended"])) {
				throw new \DomainException(lang("产品状态必须是已激活或已暂停"));
			}
			if (!in_array($billingcycle, ["free", "ontrial"], true) && $pay_method === "prepayment") {
				$total = bcadd($total, $amount, 2);
				$renewal_end = $this->renewalEndTime($host_data, $billingcycle);
				if ($renewal_end === null) {
					throw new \DomainException(lang("CYCLE_ERROR"));
				}
				$start_time = date("Y/m/d H", $host_data["nextduedate"]);
				$end_time = date("Y/m/d H", $renewal_end);
				$invoice_items = ["uid" => $uid, "type" => "renew", "rel_id" => $hid, "description" => "续费账单 - " . $host_data["productname"] . "(" . $host_data["domain"] . "),IP({$host_data["dedicatedip"]}),购买时长：" . config("coupon_cycle")[$billingcycle] . "(" . $start_time . "-" . $end_time . ")", "amount" => bcadd($amount, $userdiscount, 2)];
				$invoice_items_data[] = $invoice_items;
				$renew_items = ["uid" => $uid, "type" => "normal", "new_cycle" => $billingcycle, "new_recurring_amount" => $amount, "status" => "Pending", "paid" => "N", "create_time" => $create_time, "expire_time" => $expire_time, "hid" => $hid];
				$renew_items_data[] = $renew_items;
			} else {
				throw new \DomainException("产品{$hid}不满足续费条件");
			}
			if (getSaleProductUser($pid, $uid)) {
				$discountedHosts[] = $hid;
			}
		}
		$amount_old = $this->removeReplaceableRenewalInvoices($uid, $expectedInvoices);
		if ($discountedHosts) {
			DB::table("host")->whereIn("id", $discountedHosts)->where("flag", "<>", 1)->update(["flag" => 1]);
		}
		$menu = new Menu();
		if (count($hids) > 1) {
			$fpid = \App\Support\ThinkDbBridge::name("host")->where("id", $hids[0])->value("productid");
			$url = $menu->proGetNavId(intval($fpid))["url"] ?? "";
		} else {
			if (count($hids) == 1) {
				$url = "servicedetail?id=" . $hids[0];
			}
		}
		$insert_invoices = ["uid" => $uid, "create_time" => $create_time, "due_time" => $expire_time, "paid_time" => 0, "subtotal" => $total, "credit" => 0, "total" => $total, "status" => "Unpaid", "type" => "renew", "payment" => $payment, "url" => $url];
		if ($total > 0) {
			$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($insert_invoices);
			if (!empty($invoice_items1)) {
				foreach ($invoice_items1 as $k => $v) {
					$invoice_items1[$k]["invoice_id"] = $invoice_id;
					\App\Support\ThinkDbBridge::name("invoice_items")->insert($invoice_items1[$k]);
				}
			}
			foreach ($invoice_items_data as $k => $v) {
				$v["invoice_id"] = $invoice_id;
				$invoice_items_id = \App\Support\ThinkDbBridge::name("invoice_items")->insertGetId($v);
				$renew_items_data[$k]["relid"] = $invoice_items_id;
				unset($renew_items_data[$k]["hid"]);
			}
			\App\Support\ThinkDbBridge::name("renew_cycle")->insertAll($renew_items_data);
			if ($this->applyReplacementPayment($invoice_id, $uid, $amount_old, (string) $total)) {
				return ["status" => 1001, "msg" => lang("续费成功"), "data" => ["invoice_id" => $invoice_id]];
			}
			return ["status" => 200, "msg" => "生成续费账单成功", "data" => ["invoice_id" => $invoice_id]];
		}
		foreach ($renew_items_data as $v) {
			if (!$this->renewHandleIn($v["new_cycle"], $v["hid"])) {
				throw new \DomainException("产品状态必须是已激活或已暂停");
			}
		}
		$this->refundReplacementPayment($uid, 0, $amount_old, "已支付金额退款至余额");
		return ["status" => 1001, "msg" => "续费成功", "data" => ["invoice_id" => 0]];
	}
	public function renew($hid, $billingcycle)
	{
		if ((!is_int($hid) && !is_string($hid)) || !ctype_digit((string) $hid) || intval($hid) <= 0) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (!is_string($billingcycle) || !isset(config("billing_cycle", [])[$billingcycle])) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		$hid = (int) $hid;
		$uid = (int) DB::table("host")->where("id", $hid)->value("uid");
		if (!$uid) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ((!$this->is_admin && $uid !== (int) request()->uid) || ($this->is_admin && $this->uid && $uid !== (int) $this->uid)) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		try {
			$expectedInvoices = $this->latestRenewalInvoices($uid, [$hid]);
			return DB::transaction(fn () => $this->persistSingleRenewal($uid, $hid, $billingcycle, $expectedInvoices), 3);
		} catch (\Throwable $e) {
			return $this->replacementError($e);
		}
	}
	private function persistSingleRenewal(int $uid, int $hid, string $billingcycle, array $expectedInvoices): array
	{
		if (!DB::table("clients")->where("id", $uid)->lockForUpdate()->first(["id"])) {
			throw new \DomainException(lang("ID_ERROR"));
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,
            h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,
            p.pay_type,i.status,h.flag,p.api_type,p.upstream_price_value")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("orders o", "h.orderid = o.id")->leftJoin("invoices i", "o.invoiceid = i.id")->where("h.id", $hid)->where("i.delete_time", 0)->where("o.delete_time", 0)->find();
		if (empty($host_data)) {
			$host_data = \App\Support\ThinkDbBridge::name("host")->field("h.id,h.uid,h.orderid,h.productid,h.domain,h.amount,h.promoid,h.payment,h.billingcycle,
                h.nextduedate,h.nextinvoicedate,h.domainstatus,h.dedicatedip,p.name as productname,p.pay_method,
                p.pay_type,h.flag,p.api_type,p.upstream_price_value")->alias("h")->leftJoin("products p", "p.id=h.productid")->where("h.id", $hid)->find();
		}
		if (empty($host_data)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ((int) $host_data["uid"] !== $uid) {
			return ["status" => 400, "msg" => "非法操作"];
		}
		$host_data = HostUpstreamBinding::apply($host_data);
		if (isset($host_data["status"]) && $host_data["status"] == "Unpaid") {
			return ["status" => 400, "msg" => lang("产品未支付，生成续费账单失败")];
		}
		if ($host_data["billingcycle"] == "ontrial" && $billingcycle == "ontrial") {
			return ["status" => 400, "msg" => lang("续费周期无效")];
		}
		$currency_id = getUserCurrency($uid)["id"] ?? null;
		$pid = $host_data["productid"];
		$changedCycle = $billingcycle !== $host_data["billingcycle"];
		if ($changedCycle && (!$currency_id || !(new \app\common\model\ProductModel())->checkProductPrice($pid, $billingcycle, $currency_id))) {
			return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
		}
		if ($host_data["api_type"] == "resource") {
			$amount1 = $this->calculatedPrice($hid, $billingcycle, 1, $host_data["flag"]);
			$amount = $amount1["price_cycle"];
			$userdiscount = 0;
		} elseif ($changedCycle) {
			$amount1 = $this->calculatedPrice($hid, $billingcycle, 1, $host_data["flag"]);
			$amount = $amount1["price_cycle"];
			$userdiscount = floatval($amount1["price_sale_cycle"]);
		} else {
			$amount = $host_data["amount"];
			$userdiscount = 0;
		}
		$invoice_items1 = [];
		if ($userdiscount > 0) {
			$invoice_items1 = ["uid" => $uid, "type" => "discount", "description" => "客戶折扣", "amount" => "-" . $userdiscount, "rel_id" => $hid];
		}
		$amount = $amount < 0 ? 0 : $amount;
		$pay_method = $host_data["pay_method"];
		$domainstatus = $host_data["domainstatus"];
		$create_time = time();
		$expire_time = $host_data["nextduedate"];
		$billing_cycle = config("coupon_cycle");
		if (!in_array($domainstatus, ["Active", "Suspended"])) {
			return ["status" => 400, "msg" => lang("产品状态必须是已激活或已暂停")];
		}
		if ($amount >= 0 && !in_array($billingcycle, ["free", "ontrial"]) && $pay_method == "prepayment" && in_array($domainstatus, ["Active", "Suspended"])) {
			$renewal_end = $this->renewalEndTime($host_data, $billingcycle);
			if ($renewal_end === null) {
				return ["status" => 400, "msg" => lang("CYCLE_ERROR")];
			}
			$start_time = date("Y/m/d H", $host_data["nextduedate"]);
			$end_time = date("Y/m/d H", $renewal_end);
			$invoice_items = ["uid" => $uid, "type" => "renew", "rel_id" => $hid, "description" => "续费账单 - " . $host_data["productname"] . "(" . $host_data["domain"] . "),IP({$host_data["dedicatedip"]}),购买时长：" . $billing_cycle[$billingcycle] . "(" . $start_time . "-" . $end_time . ")", "amount" => bcadd($amount, $userdiscount, 2)];
			$renew_items = ["uid" => $uid, "type" => "normal", "new_cycle" => $billingcycle, "new_recurring_amount" => $amount, "status" => "Pending", "paid" => "N", "create_time" => $create_time, "expire_time" => $expire_time];
			$insert_invoices = ["uid" => $uid, "create_time" => $create_time, "due_time" => $expire_time, "paid_time" => 0, "subtotal" => $amount, "credit" => 0, "total" => $amount, "status" => "Unpaid", "type" => "renew", "payment" => $host_data["payment"], "url" => "servicedetail?id=" . $hid];
			if ($host_data["api_type"] == "resource") {
				$price_type = \App\Support\ThinkDbBridge::name("res_products")->where("productid", $host_data["productid"])->value("price_type");
				if ($price_type == "handling") {
					$insert_invoices["handling"] = floatval(configuration("shd_resource_handling_model"));
				}
			}
			$amount_old = $this->removeReplaceableRenewalInvoices($uid, $expectedInvoices);
			if ($amount <= 0) {
				if (!$this->renewHandleIn($billingcycle, $hid)) {
					throw new \DomainException(lang("产品状态必须是已激活或已暂停"));
				}
				$this->refundReplacementPayment($uid, 0, $amount_old, "已支付金额退款至余额");
				return ["status" => 200, "msg" => "续费成功"];
			}
			if (getSaleProductUser($pid, $uid)) {
				DB::table("host")->where("id", $hid)->where("flag", "<>", 1)->update(["flag" => 1]);
			}
			$invoice_id = ThinkDbBridge::name("invoices")->insertGetId($insert_invoices);
			$invoice_items_id = ThinkDbBridge::name("invoice_items")->insertGetId($invoice_items + ["invoice_id" => $invoice_id]);
			if ($invoice_items1) {
				ThinkDbBridge::name("invoice_items")->insert($invoice_items1 + ["invoice_id" => $invoice_id]);
			}
			ThinkDbBridge::name("renew_cycle")->insert($renew_items + ["relid" => $invoice_items_id]);
			if ($amount_old === null) {
				$this->deleteHostUnpaidUpgradeInvoice($hid);
			}
			$paid = $this->applyReplacementPayment($invoice_id, $uid, $amount_old, (string) $amount);
			DB::afterCommit(static function () use ($uid, $hid, $invoice_id): void {
				try {
					active_log_final(sprintf(" 生成续费账单成功 - User ID:%s - Host ID:%s - Invoice ID:%s ", $uid, $hid, $invoice_id), $uid, 2, $hid);
				} catch (\Throwable $e) {
					report($e);
				}
			});
			$message = $amount_old === null ? "生成续费账单成功" : "未支付账单已删除,并生成新续费账单成功";
			return ["status" => $paid ? 1001 : 200, "msg" => $paid ? "续费成功" : $message, "data" => ["invoice_id" => $invoice_id]];
		} else {
			return ["status" => 400, "msg" => lang("不满足续费条件")];
		}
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
			return time();
		}
		$timing = BillingCycleTiming::forProduct($payType, $cycle);
		if ($timing === null) {
			return null;
		}
		$start = (int) $host["nextduedate"];
		$end = getNextTime($cycle, $timing["number"], $start, $timing["unit"]);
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
			|| $this->renewalEndTime($host, $target) === null) {
			return null;
		}
		if ($target !== $current) {
			if ($target === "ontrial"
				|| !(new \app\common\model\ProductModel())->checkProductPrice($host["productid"], $target, $currencyId)) {
				return null;
			}
			$prices = $this->calculatedPrice($hostId, $target, 1, $host["flag"]);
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
	private function latestRenewalInvoices(int $uid, array $hostIds, bool $lock = false): array
	{
		$invoices = [];
		foreach ($hostIds as $hostId) {
			$query = DB::table("invoice_items as item")->join("invoices as i", "item.invoice_id", "=", "i.id")
				->where("item.uid", $uid)->where("item.type", "renew")->where("item.rel_id", $hostId)
				->where("item.delete_time", 0)->where("i.uid", $uid)->where("i.delete_time", 0)
				->orderByDesc("i.id");
			$invoices[$hostId] = $lock
				? $query->lockForUpdate()->first(["i.*"])
				: $query->first(["i.id", "i.status"]);
		}
		return $invoices;
	}
	// Check the snapshot taken before waiting for the customer lock so a duplicate request cannot replace a freshly issued invoice.
	private function removeReplaceableRenewalInvoices(int $uid, array $expectedInvoices): ?string
	{
		$hostIds = array_keys($expectedInvoices);
		$invoices = [];
		foreach ($this->latestRenewalInvoices($uid, $hostIds, lock: true) as $hostId => $invoice) {
			$expected = $expectedInvoices[$hostId];
			if ($invoice?->id !== $expected?->id || $invoice?->status !== $expected?->status) {
				throw new \DomainException("续费账单已变化，请刷新后重试");
			}
			if ($invoice && $invoice->status !== "Paid") {
				$invoices[$invoice->id] = $invoice;
			}
		}

		$amount = null;
		$balance = app(InvoiceBalance::class);
		$renewalItemIds = [];
		foreach ($invoices as $invoice) {
			if ($invoice->status !== "Unpaid" || $invoice->payment_status === "Paid" || (int) ($invoice->is_delete ?? 0) !== 0) {
				throw new \DomainException("现有续费账单状态不允许替换，请使用原账单");
			}
			if ((int) ($invoice->invoice_id ?? 0) > 0
				|| $this->hasLiveCombination($uid, (int) $invoice->id, (int) ($invoice->combined_into ?? 0))) {
				throw new \DomainException("续费账单已被合并，无法替换");
			}

			$items = DB::table("invoice_items")->where("invoice_id", $invoice->id)->orderBy("id")->lockForUpdate()
				->get(["id", "uid", "type", "rel_id"]);
			foreach ($items as $item) {
				if ((int) $item->uid !== $uid || !in_array($item->type, ["renew", "discount"], true)
					|| !in_array((int) $item->rel_id, $hostIds, true)) {
					throw new \DomainException("续费账单包含其他产品或不可替换的明细");
				}
			}

			$credit = (string) $invoice->credit;
			$received = $balance->netReceipts((int) $invoice->id, lock: true);
			$amount = bcadd($amount ?? "0.00", $received, 2);
			if (bccomp($credit, "0", 2) > 0) {
				$amount = bcadd($amount, $credit, 2);
			}

			$renewalItemIds = array_merge($renewalItemIds, $items->where("type", "renew")->pluck("id")->all());
			if (DB::table("invoice_items")->where("invoice_id", $invoice->id)->delete() !== $items->count()) {
				throw new \RuntimeException("Renewal invoice items changed during replacement");
			}
			$deleted = DB::table("invoices")->where("id", $invoice->id)->where("uid", $uid)
				->where("status", "Unpaid")->where("delete_time", 0)->delete();
			if ($deleted !== 1) {
				throw new \RuntimeException("Renewal invoice changed during replacement");
			}
		}
		if ($renewalItemIds) {
			// Legacy schemas have no relid index. Delete by primary key to avoid locking unrelated cycles.
			$cycleIds = DB::table("renew_cycle")->whereIn("relid", $renewalItemIds)->pluck("id");
			if ($cycleIds->isNotEmpty()) {
				DB::table("renew_cycle")->whereIn("id", $cycleIds)->delete();
			}
		}
		return $amount;
	}
	private function hasLiveCombination(int $uid, int $invoiceId, int $parentId): bool
	{
		$parents = DB::table("invoices as parent")->where("parent.uid", $uid)->where("parent.type", "combine")
			->where("parent.delete_time", 0)->where("parent.is_delete", 0)
			->whereIn("parent.status", [...InvoiceBalance::PAYABLE_STATUSES, "Paid", "Refunded"])
			->lockForUpdate();
		if ($parentId > 0 && (clone $parents)->where("parent.id", $parentId)->first(["parent.id"])) {
			return true;
		}
		return $parents->join("invoice_items as item", "parent.id", "=", "item.invoice_id")
			->where("item.uid", $uid)->where("item.type", "combine")->where("item.rel_id", $invoiceId)
			->where("item.delete_time", 0)->first(["item.id"]) !== null;
	}
	private function refundReplacementPayment(int $uid, int $invoiceId, ?string $amount, string $description): void
	{
		if ($amount === null || bccomp($amount, "0", 2) <= 0) {
			return;
		}
		if (DB::table("clients")->where("id", $uid)->increment("credit", $amount) !== 1) {
			throw new \RuntimeException("Renewal customer balance could not be restored");
		}
		if (!credit_log(["uid" => $uid, "desc" => $description, "amount" => $amount, "relid" => $invoiceId])) {
			throw new \RuntimeException("Renewal refund could not be recorded");
		}
	}
	private function applyReplacementPayment(int $invoiceId, int $uid, ?string $amountOld, string $total): bool
	{
		if ($amountOld === null) {
			return false;
		}
		if (bccomp($amountOld, $total, 2) < 0) {
			$this->refundReplacementPayment($uid, $invoiceId, $amountOld, "已支付金额小于新账单续费金额,退款至余额");
			return false;
		}
		$this->refundReplacementPayment($uid, $invoiceId, bcsub($amountOld, $total, 2), "已支付金额大于新账单续费金额,退款多余金额至余额");
		$updated = DB::table("invoices")->where("id", $invoiceId)->where("uid", $uid)->where("status", "Unpaid")
			->where("delete_time", 0)->where("payment_status", "<>", "Paid")->update([
				"status" => "Paid", "payment_status" => "Paid", "paid_time" => time(),
			]);
		if ($updated !== 1) {
			throw new \RuntimeException("Replacement renewal invoice was changed");
		}
		$fulfillment = new Invoices();
		$fulfillment->is_admin = $this->is_admin;
		$fulfillment->recordPaidInvoiceDispatch($invoiceId);
		DB::afterCommit(static function () use ($invoiceId, $fulfillment): void {
			try {
				$fulfillment->processPaidInvoice($invoiceId);
			} catch (\Throwable $error) {
				report($error);
			}
		});
		return true;
	}
	private function replacementError(\Throwable $error): array
	{
		if ($error instanceof \DomainException) {
			return ["status" => 400, "msg" => $error->getMessage()];
		}
		report($error);
		return ["status" => 400, "msg" => "生成续费账单失败"];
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
		$currency = getUserCurrency($uid);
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
			$flag = getSaleProductUser($host_data["productid"], $host_data["uid"]);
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
						if (judgeQuantity($option_type)) {
							if (judgeQuantityStage($option_type)) {
								$sum = quantityStagePrice($option["id"], $currency, $qty, $billingcycle);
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
						if (judgeQuantity($option_type)) {
							if (judgeQuantityStage($option_type)) {
								$sum = quantityStagePrice($option["id"], $currency, $qty, $billingcycle);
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
			$percent_value = resourceUserGradePercent($uid, $pid);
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
	protected function renewHandleIn($billingcycle, $hid)
	{
		$renewal = ThinkDbBridge::transaction(function () use ($billingcycle, $hid) {
			$res = ThinkDbBridge::name("host")->field("id as hostid,uid,productid,nextduedate,domainstatus,dedicatedip,port")
				->where("id", $hid)->lock()->find();
			if (!$res || !in_array($res["domainstatus"], ["Active", "Suspended"], true)) {
				return null;
			}
			$product = ThinkDbBridge::name("products")->field("name,pay_type")->where("id", $res["productid"])->find();
			$res["name"] = $product["name"] ?? "";
			$nextTime = $billingcycle === "onetime" ? 0
				: $this->renewalEndTime($res + ["pay_type" => $product["pay_type"] ?? ""], $billingcycle);
			if ($nextTime === null) {
				return null;
			}
			$up = ThinkDbBridge::name("host")->where("id", $res["hostid"])->update([
				"nextduedate" => $nextTime, "nextinvoicedate" => $nextTime, "update_time" => time(),
				"amount" => 0, "billingcycle" => $billingcycle,
			]);
			return [$res, $nextTime, $up];
		});
		if (!$renewal) {
			return false;
		}
		[$res, $next_time, $up] = $renewal;
		DB::afterCommit(function () use ($res, $next_time, $up): void {
			$Host = new Host();
			$Host->is_admin = $this->is_admin;
			try {
				if ($res["domainstatus"] == "Suspended" && !!configuration("cron_host_unsuspend")) {
					$result = $Host->unsuspend($res["hostid"], configuration("cron_host_unsuspend_send") ?? 0);
					$logic_run_map = new RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $res["hostid"];
					$data_i["active_type_param"] = [$res["hostid"], configuration("cron_host_unsuspend_send") ?? 0, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 300, 3);
						}
					} else {
						$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 300, 3);
						}
					}
				} else {
					$email = new Email();
					$email->sendEmailBase($res["hostid"], "Service_Unsuspension_Notification", "product", true);
				}
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				$message_template_type = array_column((array) config("message_template_type"), "id", "name");
				$template = $message_template_type["service_unsuspension_notification"] ?? null;
				$sms = new Sms();
				$client = $template ? check_type_is_use($template, $res["uid"], $sms) : null;
				if ($client) {
					$params = ["product_name" => $res["name"], "product_terminate_time" => date("Y-m-d H:i:s", $next_time), "product_mainip" => $res["dedicatedip"]];
					$params["product_mainip"] .= $res["port"] ? ":" . $res["port"] : "";
					$sms->sendSms($template, $client["phone_code"] . $client["phonenumber"], $params, false, $res["uid"]);
				}
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				if ($up) {
					$description = "产品续费成功 - Host ID:" . $res["hostid"] . "，到期时间修改为：" . date("Y-m-d H:i:s", $next_time);
					trace("wyh测试使用--续费操作2:" . $description, "info_ali_notice_log");
				} else {
					$description = "产品续费失败 - Host ID:" . $res["hostid"];
				}
				active_log_final($description, $res["uid"], 2, $res["hostid"]);
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				$result = $Host->renew($res["hostid"]);
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $res["hostid"];
				$data_i["active_type_param"] = [$res["hostid"]];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 账单支付成功 - 进行续费 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 5);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 300, 5);
					}
				} else {
					$data_i["description"] = " 账单支付成功 - 进行续费 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 5);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 300, 5);
					}
				}
			} catch (\Throwable $error) {
				report($error);
			}
		});
		return true;
	}
	/**
	 * 产品续费更新(外部调用) =》 加代码记得将上面内部调用一起处理
	 * @param $id 账单子项ID
	 * @throws \think\Exception
	 * @throws \think\db\exception\DataNotFoundException
	 * @throws \think\db\exception\ModelNotFoundException
	 * @throws \think\exception\DbException
	 * @throws \think\exception\PDOException
	 */
	public function renewHandle($id, bool $retryUpstream = false)
	{
		$itemId = (int) $id;
		$item = ThinkDbBridge::name("invoice_items")->field("invoice_id,rel_id")->where("id", $itemId)
			->where("type", "renew")->where("delete_time", 0)->find();
		if (!$item) {
			return;
		}
		$hostId = ThinkDbBridge::transaction(function () use ($itemId, $item) {
			$invoice = ThinkDbBridge::name("invoices")->field("id")->where("id", $item["invoice_id"])
				->where("status", "Paid")->where("delete_time", 0)->lock()->find();
			if (!$invoice) {
				return null;
			}
			$host = ThinkDbBridge::name("host")->field("id,domainstatus")->where("id", $item["rel_id"])->lock()->find();
			if (!$host) {
				return null;
			}
			$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $itemId)->where("delete_time", 0)->lock()->find();
			if (!$cycle || $cycle["paid"] === "Y" || $cycle["status"] === "Completed") {
				return null;
			}
			$renewal = $this->renewalHost($itemId)->where("i.id", $invoice["id"])->where("b.id", $host["id"])->lock()->find();
			if (!$renewal) {
				return null;
			}
			if (!in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
				if (!$this->recordRenewal($itemId, $renewal, false, "已付款，产品状态已变化，请核查续费")) {
					throw new \RuntimeException("Unable to record blocked paid renewal");
				}
				return null;
			}
			$host = $renewal;
			$billingcycle = $cycle["new_cycle"];
			$nextDue = in_array($billingcycle, ["onetime", "free"], true)
				? 0
				: $this->renewalEndTime($host, $billingcycle);
			if ($nextDue === null) {
				if (!$this->recordRenewal($itemId, $host, false, "已付款，产品续费周期配置无效，请核查续费")) {
					throw new \RuntimeException("Unable to record invalid paid renewal cycle");
				}
				return null;
			}
			$hostId = (int) $host["hostid"];
			ThinkDbBridge::name("host")->where("id", $hostId)->update([
				"nextduedate" => $nextDue, "nextinvoicedate" => $nextDue, "update_time" => time(),
				"amount" => $cycle["new_recurring_amount"], "billingcycle" => $billingcycle,
			]);
			ThinkDbBridge::name("upgrades")->where("type", "configoptions")->where("relid", $hostId)
				->where("uid", $host["uid"])->where("status", "Pending")->where("paid", "N")->update(["days_remaining" => 1]);
			ThinkDbBridge::name("renew_cycle")->where("id", $cycle["id"])->update(["paid" => "Y"]);
			if (PaidUpstreamRenewal::tracks($host)) {
				$binding = HostUpstreamBinding::forHost($hostId);
				app(PaidUpstreamRenewal::class)->prepare($itemId, $binding, $billingcycle, $nextDue - $host["nextduedate"]);
			}
			if (!$this->recordRenewal($itemId, $host, false, "已付款，等待模块续期")) {
				throw new \RuntimeException("Unable to record paid renewal");
			}
			return $hostId;
		});
		if ($hostId !== null) {
			$this->completePaidRenewal($itemId, $hostId);
		} elseif ($retryUpstream && PaidUpstreamRenewal::tracks(HostUpstreamBinding::forHost((int) $item["rel_id"]) ?? [])) {
			$this->completePaidRenewal($itemId, (int) $item["rel_id"]);
		}
	}

	public function completePaidRenewal(int $itemId, int $hostId): array
	{
		$lock = Cache::lock("zjmf:paid-renewal:" . $itemId, 300);
		if (!$lock->get()) {
			return ["status" => 409, "msg" => "产品续费正在处理"];
		}
		try {
			$cycle = ThinkDbBridge::name("renew_cycle")->where("relid", $itemId)->where("delete_time", 0)->find();
			$host = $this->renewalHost($itemId)->where("b.id", $hostId)->find();
			if (!$cycle || !$host) {
				return ["status" => 400, "msg" => "续费记录不存在或未付款"];
			}
			if ($cycle["paid"] === "Y" && $cycle["status"] === "Completed") {
				return ["status" => 200, "msg" => "续费已完成"];
			}
			if (!in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
				return ["status" => 400, "msg" => "已付款，产品状态已变化，请核查续费"];
			}
			if ($cycle["paid"] !== "Y") {
				return ["status" => 409, "msg" => "续费本地期限尚未更新"];
			}

			$module = app(Host::class);
			$module->is_admin = $this->is_admin;
			try {
				$result = PaidUpstreamRenewal::tracks($host)
					? $module->renew($hostId, $itemId, $cycle["new_cycle"])
					: $module->renew($hostId);
			} catch (\Throwable $e) {
				report($e);
				$result = ["status" => 400, "msg" => "模块结果待确认"];
			}
			$completed = ($result["status"] ?? 400) == 200;
			DB::transaction(function () use ($itemId, $host, $cycle, $completed, $result) {
				if ($completed) {
					ThinkDbBridge::name("renew_cycle")->where("id", $cycle["id"])->update(["status" => "Completed"]);
				}
				if (!$this->recordRenewal($itemId, $host, $completed, $completed
					? "账单支付成功 - 模块续期完成"
					: "已付款，模块续期待处理：" . ($result["msg"] ?? ""))) {
					throw new \RuntimeException("Unable to record paid renewal result");
				}
			});
			if ($completed) {
				DB::afterCommit(function () use ($module, $host) {
					try {
						$this->notifyRenewal($module, $host);
					} catch (\Throwable $error) {
						report($error);
					}
				});
			}
			return $result;
		} finally {
			$lock->release();
		}
	}

	private function renewalHost(int $itemId): \App\Support\ThinkQueryBuilder
	{
		$query = ThinkDbBridge::name("invoice_items")->alias("a")
			->field("a.uid,b.id as hostid,c.pay_type,b.nextduedate,b.domainstatus,c.name,b.dedicatedip,b.domain,b.port")
			->join("invoices i", "i.id = a.invoice_id")->join("host b", "a.rel_id = b.id")->leftJoin("products c", "b.productid = c.id")
			->where("i.status", "Paid")->where("i.delete_time", 0)
			->where("a.type", "renew")->where("a.delete_time", 0)->where("a.id", $itemId);
		return HostUpstreamBinding::project($query, "b", "c", ["api_type"]);
	}

	private function recordRenewal(int $itemId, array $host, bool $completed, string $description): bool
	{
		$hostId = (int) $host["hostid"];
		return (new RunMap())->saveMap([
			"host_id" => $hostId, "paid_operation_id" => $itemId, "active_type_param" => [],
			"description" => $description . " Host ID:" . $hostId,
		], $completed ? 1 : 0, $host["api_type"] === "zjmf_api" ? 400 : 300, 5);
	}

	private function notifyRenewal(Host $Host, array $res): void
	{
		$hostId = (int) $res["hostid"];
		$next_time = $res["nextduedate"];
		if ($res["domainstatus"] == "Suspended" && !!configuration("cron_host_unsuspend")) {
			$result = $Host->unsuspend($res["hostid"], configuration("cron_host_unsuspend_send") ?? 0);
			$logic_run_map = new RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $res["hostid"];
			$data_i["active_type_param"] = [$res["hostid"], configuration("cron_host_unsuspend_send") ?? 0, "", 0];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($result["status"] == 200) {
				$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 400, 3);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 300, 3);
				}
			} else {
				$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 400, 3);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 300, 3);
				}
			}
		} else {
			if (configuration("shd_allow_email_send")) {
				$email = new Email();
				$email->sendEmailBase($res["hostid"], "Service_Unsuspension_Notification", "product", true);
			}
		}
		$message_template_type = array_column(config("message_template_type"), "id", "name");
		$sms = new Sms();
		$client = check_type_is_use($message_template_type[strtolower("Service_Unsuspension_Notification")], $res["uid"], $sms);
		if ($client) {
			$params = ["product_name" => $res["name"], "product_end_time" => date("Y-m-d H:i:s", $next_time), "product_mainip" => $res["dedicatedip"], "hostname" => $res["domain"]];
			$params["product_mainip"] .= $res["port"] ? ":" . $res["port"] : "";
			$sms->sendSms($message_template_type[strtolower("Service_Unsuspension_Notification")], $client["phone_code"] . $client["phonenumber"], $params, false, $res["uid"]);
		}
		active_log_final("产品续费成功 - Host ID:" . $hostId . "，到期时间修改为：" . date("Y-m-d H:i:s", $next_time), $res["uid"], 2, $hostId);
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
