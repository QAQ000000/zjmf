<?php

namespace App\Services\Renewals\OpenApi;

use App\Services\Logic\OpenApiBatchRenewalPreview;

final class HostRenewal
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	public function renewPage()
	{
		$data = [];
		$param = $this->request->param();
		$hid = $param["id"] ?? null;
		if (empty($hid)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.initiative_renew,a.productid,a.uid,a.firstpaymentamount,a.amount,a.create_time,a.nextduedate,a.billingcycle,a.productid,c.status,c.id,a.domainstatus,a.regdate,a.flag,a.promoid")->leftJoin("orders b", "b.id = a.orderid")->leftJoin("invoices c", "b.invoiceid = c.id")->where("a.id", $hid)->where("a.uid", intval($this->request->uid))->find();
		if (empty($host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if ($host["billingcycle"] != "onetime" && $host["billingcycle"] != "free" && $host["billingcycle"] != "hour" && $host["billingcycle"] != "day") {
			if ($host["nextduedate"] - $host["regdate"] < 3600) {
				if ($host["status"] == "Cancelled") {
					$host["status"] = "Paid";
				} else {
					$host["status"] = "Unpaid";
				}
			} else {
				$host["status"] = "Paid";
			}
		}
		$host["billingcycle_zh"] = config("billing_cycle", [])[$host["billingcycle"]] ?? "";
		$uid = $this->request->uid;
		$currency = getUserCurrency($uid);
		$currency_id = $currency["id"] ?? null;
		$rawPayType = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->value("pay_type");
		if ($currency_id === null || $rawPayType === null) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$pay_type = json_decode((string) $rawPayType, true);
		$renew = new \app\common\logic\Renew();
		$host["pay_type"] = $rawPayType;
		$data["currency"] = $currency;
		$product_model = new \app\common\model\ProductModel();
		$cycle = $product_model->getProductCycle($host["productid"], $currency_id, $hid, $host["billingcycle"], $host["amount"], "", "", "", $host["flag"]);
		$cycles = [];
		foreach ($cycle as $k => $v) {
			if (!in_array($v["billingcycle"], ["free", "ontrial"], true)
				&& $renew->renewalEndTime($host, $v["billingcycle"]) !== null) {
				$cycles[] = $v;
			}
		}
		$flag = getSaleProductUser($host["productid"], $host["uid"]);
		if (!$flag) {
			if ($renew->unchangePrice($hid, $host["billingcycle"], $currency_id) != -1 && round($renew->calculatedPrice($hid, $host["billingcycle"]), 2) != round($host["amount"], 2) && $host["promoid"] == 0) {
				$cycles = [];
			}
			if (\App\Services\Logic\Renew::isBatchRenewalCycle($host["billingcycle"])
				&& $renew->renewalEndTime($host, $host["billingcycle"]) !== null
				&& !in_array($host["billingcycle"], array_column($cycles, "billingcycle"))) {
				$cycles[] = ["billingcycle" => $host["billingcycle"], "billingcycle_zh" => $host["billingcycle_zh"], "setup_fee" => 0, "price" => 0, "amount" => $host["amount"], "saleproducts" => 0];
			}
		}
		$exposedHost = $renew->previewCyclePrice($host, $param["billingcycle"] ?? null, $cycles, (int) $hid, $currency_id);
		if ($exposedHost === null) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$data["host"] = $exposedHost;
		$data["cycle"] = $renew->previewResourceCycles($cycles, (int) $hid, (int) $host["flag"]);
		$data["pay_type"] = $pay_type;
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function renew()
	{
		$param = $this->request->param();
		$hid = $param["id"] ?? 0;
		$billingcycle = $param["billingcycle"] ?? "";
		if (!is_string($billingcycle) || !isset(config("billing_cycle", [])[$billingcycle])) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$uid = intval($this->request->uid);
		$owned_host = \App\Support\ThinkDbBridge::name("host")->field("id,payment")->where("id", $hid)->where("uid", $uid)->find();
		if (empty($owned_host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$renew = new \app\common\logic\Renew();
		$res = $renew->renew($hid, $billingcycle);
		$payment = $owned_host["payment"];
		$gateway_list = gateway_list("gateways");
		$payment_name_list = array_column($gateway_list, "name");
		$payment = $payment ?: ($payment_name_list[0] ?? "");
		if ($res["status"] == 200 || $res["status"] == 1001) {
			$data["invoiceid"] = $res["data"]["invoice_id"] ?? 0;
			$data["payment"] = $payment;
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
		} else {
			return json($res);
		}
	}

	public function renewAuto()
	{
		$uid = intval(request()->uid);
		$param = $this->request->param();
		$hid = $param["id"] ?? 0;
		$initiative_renew = $param["initiative_renew"] ?? null;
		if (!in_array($initiative_renew, [0, 1, "0", "1"], true)) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$initiative_renew = intval($initiative_renew);
		$owned_host = \App\Support\ThinkDbBridge::name("host")->field("id")->where("id", $hid)->where("uid", $uid)->find();
		if (empty($owned_host)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		\App\Support\ThinkDbBridge::name("host")->where("id", $hid)->where("uid", $uid)->update(["initiative_renew" => $initiative_renew]);
		$text = ["关闭", "开启"];
		active_log_final("设置产品-Host ID:{$hid} 的自动续费功能为: {$text[$initiative_renew]}", $uid, 2, $hid, 2);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}

	public function renewBatchPage()
	{
		return json((new OpenApiBatchRenewalPreview())->quote(request()));
	}

	public function renewBatch()
	{
		$param = $this->request->param();
		$host_ids = $param["ids"] ?? [];
		$billincycles = $param["billingcycles"] ?? [];
		$uid = intval($this->request->uid);
		$check_ids = is_array($host_ids) ? $host_ids : [$host_ids];
		foreach ($check_ids as $id) {
			if ((!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || intval($id) <= 0) {
				return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
		}
		$check_ids = array_values(array_unique(array_map("intval", $check_ids)));
		if (empty($check_ids) || \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->whereIn("id", $check_ids)->count() !== count($check_ids)) {
			return json(["status" => 400, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!is_array($billincycles)) {
			return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		foreach ($check_ids as $id) {
			if (!is_string($billincycles[$id] ?? null) || !isset(config("billing_cycle", [])[$billincycles[$id]])) {
				return json(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
		}
		$renew_logci = new \app\common\logic\Renew();
		$res = $renew_logci->batchRenew($check_ids, $billincycles);
		if ($res["status"] == 200 || $res["status"] == 1001) {
			$uid = request()->uid;
			$payment = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
			if (!$payment) {
				$gateway_list = gateway_list("gateways");
				$payment_name_list = array_column($gateway_list, "name");
				$payment = $payment_name_list[0] ?? "";
			}
			$res["data"]["payment"] = $payment;
		}
		return json($res);
	}
}
