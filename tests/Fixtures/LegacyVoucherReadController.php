<?php

namespace Tests\Fixtures;

// Frozen read behavior from 6568301, before batching, for full JSON compatibility checks.
final class LegacyVoucherReadController extends \App\Http\Controllers\Home\CommonController
{
    private $type = ["person" => "个人", "company" => "公司"];
    private $voucher_type = ["common" => "增值税普通发票", "dedicated" => "增值税专用发票"];

	public function getVoucherList()
	{
		$uid = request()->uid;
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "a.id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$voucher_status = config("voucher_status");
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,a.invoice_id,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,e.subtotal as amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,a.notes")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("invoices e", "a.invoice_id = e.id")->where("a.uid", $uid)->withAttr("issue_type_zh", function ($value, $data) {
			return $this->type[$value] ?? "";
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value] ?? "";
		})->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->where("a.uid", $uid)->count();
		foreach ($voucher as &$v) {
			$invoice_ids = \App\Support\ThinkDbBridge::name("voucher_invoices")->where("voucher_id", $v["id"])->column("invoice_id");
			$invoice_ids = array_unique($invoice_ids);
			$invoices_subtotal = \App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->where("uid", $uid)->where("delete_time", 0)->sum("subtotal");
			$v["invoices_subtotal"] = $invoices_subtotal;
		}
		$data = ["voucher" => $voucher, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherDetail()
	{
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$uid = request()->uid;
		$type = config("invoice_type");
		unset($type["recharge"]);
		unset($type["combine"]);
		unset($type["voucher"]);
		unset($type["express"]);
		$type = array_keys($type);
		$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
		$voucher_status = config("voucher_status");
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,a.amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,a.notes,d.price")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->withAttr("issue_type_zh", function ($value, $data) {
			return $this->type[$value] ?? "";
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
		$voucher_amount = 0;
		foreach ($invoices as &$invoice) {
			$voucher_amount += $invoice["taxed_amount"];
			$invoice["taxed_amount"] = round($invoice["taxed_amount"], 2);
			$items = \App\Support\ThinkDbBridge::name("invoice_items")->field("id,description")->where("invoice_id", $invoice["id"])->whereIn("type", $type)->select()->toArray();
			$invoice["items"] = $items;
		}
		$data = ["voucher" => $voucher, "invoices" => $invoices, "voucher_amount" => bcsub($voucher_amount, 0, 2)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherRequest()
	{
		$uid = request()->uid;
		$params = $this->request->param();
		$keywords = $params["keywords"] ?? "";
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$type = $this->voucherInvoiceTypes();
		$where = function (\think\db\Query $query) use($uid, $type, $keywords) {
			$query->where("uid", $uid)->where("delete_time", 0)->where("status", "Paid")->whereIn("type", array_keys($type));
			if ($keywords) {
				$query->where("id", $keywords);
			}
		};
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,subtotal,type,type as type_zh,paid_time")->withAttr("type_zh", function ($value, $data) use($type) {
			return $type[$value];
		})->where($where)->order($order, $sort)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("invoices")->where($where)->count();
		$invoice_filter = [];
		$i = 0;
		foreach ($invoices as $invoice) {
			$voucher_ids = \App\Support\ThinkDbBridge::name("voucher_invoices")->where("invoice_id", $invoice["id"])->column("voucher_id");
			$count = \App\Support\ThinkDbBridge::name("voucher")->whereIn("id", $voucher_ids)->where("status", "<>", "Reject")->find();
			if (!empty($count)) {
				$i++;
			} else {
				$invoice_filter[] = $invoice;
			}
		}
		$invoice_filter = array_slice($invoice_filter, ($page - 1) * $limit, $limit);
		$data = ["invoices" => $invoice_filter, "total" => $total - $i];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getIssueVoucher()
	{
		$param = $this->request->param();
		$uid = request()->uid;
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
		$voucher_amount = 0;
		foreach ($invoices as &$invoice) {
			$voucher_amount += $invoice["taxed_amount"];
			$invoice["taxed_amount"] = round($invoice["taxed_amount"], 2);
			$items = \App\Support\ThinkDbBridge::name("invoice_items")->field("id,description")->where("invoice_id", $invoice["id"])->whereIn("type", $type)->withAttr("description", function ($value) {
				return str_replace("|", " ", $value);
			})->select()->toArray();
			$invoice["items"] = $items;
		}
		$data = ["type" => $this->type, "express" => $express, "post" => $post, "title" => $title_filter, "invoices" => $invoices, "voucher_amount" => bcsub($voucher_amount, 0, 2)];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	private function voucherInvoiceTypes(): array
	{
		$types = config("invoice_type_all");
		unset($types["recharge"], $types["combine"], $types["voucher"]);
		return $types;
	}
}
