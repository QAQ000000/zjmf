<?php

namespace Tests\Fixtures;

// Frozen admin voucher list and detail readers before batching.
final class AdminVoucherBeforeBatch extends \App\Http\Controllers\Admin\VoucherController
{
	private $type = ["person" => "个人", "company" => "公司"];

	public function getVoucherList()
	{
		$params = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$status = isset($params["status"]) ? $params["status"] : "";
		$voucher_status = config("voucher_status");
		$where = function (\think\db\Query $query) use($status) {
			if (!empty($status)) {
				$query->where("a.status", $status);
			}
		};
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,e.username,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,a.amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,a.notes,a.check_time,f.prefix,f.suffix")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("clients e", "a.uid = e.id")->leftJoin("currencies f", "f.id = e.currency")->where($where)->withAttr("issue_type_zh", function ($value, $data) {
			return $this->type[$value];
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value];
		});
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$voucher->whereIn("e.id", $this->str);
		}
		$voucher = $voucher->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("clients e", "a.uid = e.id")->leftJoin("currencies f", "f.id = e.currency")->where($where);
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$total->whereIn("e.id", $this->str);
		}
		$total = $total->count();
		$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
		foreach ($voucher as $k => &$v) {
			$invoice_ids = \App\Support\ThinkDbBridge::name("voucher_invoices")->where("voucher_id", $v["id"])->column("invoice_id");
			$invoice_ids = array_unique($invoice_ids);
			$subtotal = \App\Support\ThinkDbBridge::name("invoices")->field("id,tax as taxed,subtotal,subtotal as taxed_amount")->whereIn("id", $invoice_ids)->where("delete_time", 0)->sum("subtotal");
			$v["voucher_amount"] = $v["amount"];
			$v["amount"] = bcadd($subtotal, 0, 2);
		}
		$data = ["voucher" => $voucher, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getVoucherDetail()
	{
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		$tmp = \App\Support\ThinkDbBridge::name("voucher")->where("id", $id)->find();
		if (empty($tmp)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$id = intval($param["id"]);
		$type = config("invoice_type");
		unset($type["recharge"]);
		unset($type["combine"]);
		unset($type["voucher"]);
		unset($type["express"]);
		$type = array_keys($type);
		$taxed = configuration("voucher_rate") > 0 ? floatval(configuration("voucher_rate")) : 0;
		$voucher_status = config("voucher_status");
		$voucher = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->field("a.id,a.invoice_id,a.create_time,b.title,b.issue_type,b.issue_type as issue_type_zh,
            e.subtotal as amount,a.status,a.status as status_zh,c.province,c.city,c.region,c.detail,d.name,
            a.notes,d.price,g.prefix,g.suffix,b.bank,b.account,b.address,b.tax_id,b.phone,b.voucher_type,b.voucher_type as voucher_type_zh")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("invoices e", "a.invoice_id = e.id")->leftJoin("clients f", "a.uid = f.id")->leftJoin("currencies g", "g.id = f.currency")->withAttr("issue_type_zh", function ($value, $data) {
			return $this->type[$value];
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value];
		})->withAttr("voucher_type_zh", function ($value) {
			$voucher_type = ["common" => "增值税普通发票", "dedicated" => "增值税专用发票"];
			return $voucher_type[$value];
		})->where("a.id", $id)->find();
		$invoice_ids = \App\Support\ThinkDbBridge::name("voucher_invoices")->where("voucher_id", $id)->column("invoice_id");
		$invoice_ids = array_unique($invoice_ids);
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("id,tax as taxed,subtotal,subtotal as taxed_amount")->withAttr("taxed", function ($value, $data) use($taxed) {
			return $taxed . "%";
		})->withAttr("taxed_amount", function ($value, $data) use($taxed) {
			return bcmul($data["subtotal"], $taxed / 100, 2);
		})->whereIn("id", $invoice_ids)->where("delete_time", 0)->select()->toArray();
		$voucher_amount = 0;
		foreach ($invoices as &$invoice) {
			$voucher_amount += $invoice["taxed_amount"];
			$items = \App\Support\ThinkDbBridge::name("invoice_items")->field("id,description")->where("invoice_id", $invoice["id"])->whereIn("type", $type)->withAttr("description", function ($value) {
				return str_replace("|", " ", $value);
			})->select()->toArray();
			$invoice["items"] = $items;
		}
		$invoice_id = $voucher["invoice_id"];
		$status = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoice_id)->value("status");
		$data = ["voucher" => $voucher, "invoices" => $invoices, "voucher_amount" => $voucher_amount, "invoice_id" => $invoice_id, "uid" => $tmp["uid"], "status" => $status, "status_zh" => config("invoice_payment_status")[$status]];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
