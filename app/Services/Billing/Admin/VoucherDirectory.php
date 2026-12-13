<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Home\VoucherInvoiceReads;
use App\Services\Billing\Home\VoucherProfiles;

final class VoucherDirectory
{
	public function getList(\think\Request $request, ?array $clientIds)
	{
		$params = $request->param();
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
			return VoucherProfiles::ISSUE_TYPES[$value] ?? "";
		})->withAttr("status_zh", function ($value, $data) use($voucher_status) {
			return $voucher_status[$value];
		});
		if ($clientIds !== null) {
			$voucher->whereIn("e.id", $clientIds);
		}
		$voucher = $voucher->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("voucher")->alias("a")->leftJoin("voucher_type b", "a.type_id = b.id")->leftJoin("voucher_post c", "a.post_id = c.id")->leftJoin("express d", "a.express_id = d.id")->leftJoin("clients e", "a.uid = e.id")->leftJoin("currencies f", "f.id = e.currency")->where($where);
		if ($clientIds !== null) {
			$total->whereIn("e.id", $clientIds);
		}
		$total = $total->count();
		$subtotals = VoucherInvoiceReads::subtotals($voucher);
		foreach ($voucher as &$v) {
			$v["voucher_amount"] = $v["amount"];
			$v["amount"] = bcadd($subtotals[$v["id"]] ?? 0, 0, 2);
		}
		$data = ["voucher" => $voucher, "total" => $total];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
