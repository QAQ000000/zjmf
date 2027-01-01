<?php

namespace App\Services\Billing\Home;

use App\Support\ContactPermissions;
use Illuminate\Support\Facades\DB;

final class VoucherApplications
{
	public function __construct(private readonly \think\Request $request) {}
	public function getAreaList()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$areas = \App\Support\ThinkDbBridge::name("areas")->field("area_id,pid,name")->where("show", 1)->where("data_flag", 1)->select()->toArray();
		$areas = getStructuredTree($areas);
		$data = ["areas" => $areas];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getCurrency()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$data = ["currency" => getUserCurrency($uid)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherList()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$voucher_status = config("voucher_status");
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,a.invoice_id,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,e.subtotal as amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,a.notes")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("invoices e", "a.invoice_id = e.id")->where("a.uid", $uid)->withAttr("issue_type_zh", function ($value, $data) {
			return VoucherProfiles::ISSUE_TYPES[$value] ?? "";
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value] ?? "";
		})->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->where("a.uid", $uid)->count();
		$subtotals = VoucherInvoiceReads::subtotals($voucher, (int) $uid);
		foreach ($voucher as &$v) {
			$v["invoices_subtotal"] = ($subtotals[$v["id"]] ?? 0) + 0;
		}
		$data = ["voucher" => $voucher, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherDetail()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$uid = $this->request->uid;
		$type = config("invoice_type");
		unset($type["recharge"]);
		unset($type["combine"]);
		unset($type["voucher"]);
		unset($type["express"]);
		$type = array_keys($type);
		$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
		$voucher_status = config("voucher_status");
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,a.amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,a.notes,d.price")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->withAttr("issue_type_zh", function ($value, $data) {
			return VoucherProfiles::ISSUE_TYPES[$value] ?? "";
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value] ?? "";
		})->where("a.id", $id)->where("a.uid", $uid)->find();
		if (!$voucher) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice_ids = \App\Support\ThinkDbBridge::name("voucher_invoices")->where("voucher_id", $id)->column("invoice_id");
		$invoice_ids = array_unique($invoice_ids);
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,tax as taxed,subtotal,subtotal as taxed_amount")->withAttr("taxed", function ($value, $data) use($taxed) {
			return $taxed . "%";
		})->withAttr("taxed_amount", function ($value, $data) use($taxed) {
			return $taxed / 100 * $data["subtotal"];
		})->whereIn("id", $invoice_ids)->where("uid", $uid)->where("delete_time", 0)->select()->toArray();
		$items = VoucherInvoiceReads::items($invoices, $type);
		$voucher_amount = 0;
		foreach ($invoices as &$invoice) {
			$voucher_amount += $invoice["taxed_amount"];
			$invoice["taxed_amount"] = round($invoice["taxed_amount"], 2);
			$invoice["items"] = $items[$invoice["id"]] ?? [];
		}
		$data = ["voucher" => $voucher, "invoices" => $invoices, "voucher_amount" => bcsub($voucher_amount, 0, 2)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherRequest()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$params = $this->request->param();
		$keywords = $params["keywords"] ?? "";
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$type = $this->voucherInvoiceTypes();
		$claimed = DB::table("voucher_invoices as vi")->join("voucher as v", "v.id", "=", "vi.voucher_id")
			->where("v.status", "<>", "Reject")->select("vi.invoice_id");
		$query = \App\Support\ThinkDbBridge::name("invoices")->field("id,subtotal,type,type as type_zh,paid_time")
			->withAttr("type_zh", static fn ($value) => $type[$value])->where("uid", $uid)->where("delete_time", 0)
			->where("status", "Paid")->whereIn("type", array_keys($type));
		$query->getBuilder()->whereNotIn("id", $claimed);
		if ($keywords) {
			$query->where("id", $keywords);
		}
		$total = $query->count();
		$invoices = $query->order($order, $sort)->page($page)->limit(max(1, $limit))->select()->toArray();
		$data = ["invoices" => $invoices, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getIssueVoucher()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$param = $this->request->param();
		$uid = $this->request->uid;
		$invoice_ids = $param["invoice_ids"] ?? [];
		if (!is_array($invoice_ids)) {
			$invoice_ids = [$invoice_ids];
		}
		$express = \App\Support\ThinkDbBridge::name("express")->field("id,name,price")->select()->toArray();
		$post = \App\Support\ThinkDbBridge::name("voucher_post")->field("id,province,city,region,default")->where("uid", $uid)->select()->toArray();
		$title = \App\Support\ThinkDbBridge::name("voucher_type")->field("id,title,issue_type")->where("uid", $uid)->select()->toArray();
		$title_filter = [];
		foreach ($title as $v) {
			$title_filter[$v["issue_type"]][] = $v;
		}
		$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,tax as taxed,subtotal,subtotal as taxed_amount,type")->withAttr("taxed", function ($value, $data) use($taxed) {
			return $taxed . "%";
		})->withAttr("taxed_amount", function ($value, $data) use($taxed) {
			return $taxed / 100 * $data["subtotal"];
		})->whereIn("id", $invoice_ids)->where("uid", $uid)->where("delete_time", 0)->select()->toArray();
		$type = config("invoice_type");
		unset($type["recharge"]);
		unset($type["combine"]);
		unset($type["voucher"]);
		unset($type["express"]);
		$type = array_keys($type);
		$items = VoucherInvoiceReads::items($invoices, $type, true);
		$voucher_amount = 0;
		foreach ($invoices as &$invoice) {
			$voucher_amount += $invoice["taxed_amount"];
			$invoice["taxed_amount"] = round($invoice["taxed_amount"], 2);
			$invoice["items"] = $items[$invoice["id"]] ?? [];
		}
		$data = ["type" => VoucherProfiles::ISSUE_TYPES, "express" => $express, "post" => $post, "title" => $title_filter, "invoices" => $invoices, "voucher_amount" => bcsub($voucher_amount, 0, 2)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function postIssueVoucher()
	{
		ContactPermissions::require($this->request->laravelRequest(), 'invoices');
		$uid = $this->request->uid;
		$param = $this->request->param();
		$type_id = intval($param["type_id"] ?? 0);
		$tmp1 = \App\Support\ThinkDbBridge::name("voucher_type")->where("uid", $uid)->where("id", $type_id)->find();
		if (empty($tmp1)) {
			return jsons(["status" => 400, "msg" => "抬头信息错误"]);
		}
		$post_id = intval($param["post_id"] ?? 0);
		$tmp2 = \App\Support\ThinkDbBridge::name("voucher_post")->where("uid", $uid)->where("id", $post_id)->find();
		if (empty($tmp2)) {
			return jsons(["status" => 400, "msg" => "邮寄地址错误"]);
		}
		$express_id = intval($param["express_id"] ?? 0);
		$tmp3 = \App\Support\ThinkDbBridge::name("express")->where("id", $express_id)->find();
		if (empty($tmp3)) {
			return jsons(["status" => 400, "msg" => "快递信息错误"]);
		}
		$invoice_ids = (array) ($param["invoice_ids"] ?? []);
		foreach ($invoice_ids as $invoice_id) {
			if ((!is_int($invoice_id) && !is_string($invoice_id)) || !ctype_digit((string) $invoice_id) || (int) $invoice_id <= 0) {
				return jsons(["status" => 400, "msg" => "请选择有效的可开票账单"]);
			}
		}
		$invoice_ids = array_values(array_unique(array_map("intval", $invoice_ids)));
		if (!$invoice_ids) {
			return jsons(["status" => 400, "msg" => "请选择有效的可开票账单"]);
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,subtotal")
				->whereIn("id", $invoice_ids)->where("uid", $uid)->where("delete_time", 0)
				->where("status", "Paid")->whereIn("type", array_keys($this->voucherInvoiceTypes()))
				->order("id", "asc")->lock()->select()->toArray();
			if (count($invoices) !== count($invoice_ids) || \App\Support\ThinkDbBridge::name("voucher_invoices")
				->alias("vi")->join("voucher v", "vi.voucher_id = v.id")->field("vi.invoice_id")
				->whereIn("vi.invoice_id", $invoice_ids)->where("v.status", "<>", "Reject")->find()) {
				\App\Support\ThinkDbBridge::rollback();
				return jsons(["status" => 400, "msg" => "请选择有效的可开票账单"]);
			}
			$total = 0;
			$invoice_items = [];
			$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
			$payment = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
			$amount = array_sum(array_column($invoices, "subtotal"));
			$voucher_price = $amount * $taxed / 100;
			$total += $voucher_price;
			$total += $tmp3["price"];
			$total = $total > 0 ? floatval($total) : 0;
			$invoice_data = ["uid" => $uid, "create_time" => time(), "subtotal" => $total, "credit" => 0, "total" => $total, "status" => "Unpaid", "payment" => $payment, "type" => "voucher", "url" => "invoicelist"];
			$fulfillment = null;
			if ($total == 0) {
				$invoice_data["status"] = "Paid";
				$invoice_data["payment_status"] = "Paid";
				$invoice_data["paid_time"] = $invoice_data["update_time"] = time();
				$fulfillment = new \App\Services\Logic\Invoices();
			}
			$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoice_data);
			$voucher_data = ["uid" => $uid, "invoice_id" => $invoice_id, "post_id" => $post_id, "type_id" => $type_id, "express_id" => $express_id, "amount" => $total, "create_time" => time(), "check_time" => 0, "update_time" => 0, "status" => "Unpaid", "notes" => ""];
			$voucher_id = \App\Support\ThinkDbBridge::name("voucher")->insertGetId($voucher_data);
			$links = [];
			foreach ($invoice_ids as $v) {
				$links[] = ["voucher_id" => $voucher_id, "invoice_id" => $v];
			}
			\App\Support\ThinkDbBridge::name("voucher_invoices")->insertAll($links);
			$invoice_items[] = ["uid" => $uid, "type" => "voucher", "rel_id" => $voucher_id, "description" => "开具发票税费", "amount" => $voucher_price, "payment" => $payment];
			$invoice_items[] = ["uid" => $uid, "type" => "express", "rel_id" => $voucher_id, "description" => "发票快递费", "amount" => $tmp3["price"], "payment" => $payment];
			foreach ($invoice_items as &$vvv) {
				$vvv["invoice_id"] = $invoice_id;
			}
			\App\Support\ThinkDbBridge::name("invoice_items")->insertAll($invoice_items);
			$fulfillment?->recordPaidInvoiceDispatch($invoice_id);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsons(["status" => 400, "msg" => lang("FAIL MESSAGE") . $e->getMessage()]);
		}
		$data = ["invoice_id" => $invoice_id];
		if ($fulfillment !== null) {
			try {
				$fulfillment->processPaidInvoice($invoice_id);
			} catch (\Throwable $error) {
				report($error);
			}
			return jsons(["status" => 1001, "msg" => lang("BUY_SUCCESS")]);
		} else {
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
		}
	}

	private function voucherInvoiceTypes(): array
	{
		$types = config("invoice_type_all");
		unset($types["recharge"], $types["combine"], $types["voucher"]);
		return $types;
	}
}
