<?php

namespace Tests\Fixtures;

/** Frozen before batching; money, filtering and pagination reference for isolated MySQL. */
final class AffiliateReadBeforeBatch
{
    public static function getLadder($uid, $uids)
{
	$user = \App\Support\ThinkDbBridge::name("clients")->alias("c")->field("cu.suffix")->join("currencies cu", "cu.id = c.currency")->where("c.id", $uid)->find();
	$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->join("currencies cu", "cu.id = c.currency")->field("i.id as invoiceid")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.id", "in", $uids)->select()->toArray();
	$rows1 = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("invoice_items ii", "ii.invoice_id=i.id")->join("host h", "h.id=ii.rel_id")->join("clients c", "i.uid=c.id")->field("i.id,ii.amount")->where("i.status", "=", "Paid")->whereTime("i.paid_time", "month")->where("c.id", "in", $uids)->select()->toArray();
	$sum = 0;
	foreach ($rows1 as $key => $val) {
		$sum = bcadd($sum, $val["amount"], 2);
	}
	foreach ($rows as $key => $val) {
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_in,amount_out,refund")->where("invoice_id", $val["invoiceid"])->where("refund", ">", 0)->select()->toArray();
		foreach ($accounts as $key1 => $val1) {
			$sum = bcsub($sum, $val1["amount_out"], 2);
		}
	}
	$sale_ladder = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", "<=", $sum)->order("turnover", DESC)->find();
	$sale_ladder1 = \App\Support\ThinkDbBridge::name("affiliate_ladder")->field("id,turnover,bates")->where("turnover", ">", $sum)->order("turnover", ASC)->find();
	if (empty($sale_ladder)) {
		$sale_ladder = ["id" => null, "turnover" => null, "bates" => null];
	}
	if (empty($sale_ladder1)) {
		$sale_ladder1 = ["id" => null, "turnover" => null, "bates" => null];
	}
	$data = ["total" => floatval($sum), "turnover" => $sale_ladder, "last" => $sale_ladder1, "suffix" => $user["suffix"]];
	return $data;
}
}

class AdminAffiliateReadBeforeBatch extends \App\Http\Controllers\Admin\AffiliateController
{
	public function useraffibuyrecord(\think\Request $request)
	{
		$param = $request->param();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order") ?? "i.id";
		$sort = input("sort") ?? "desc";
		$where = [];
		$start_time = is_array($param["start_time"] ?? null) ? $param["start_time"] : [];
		if (!empty($start_time[0])) {
			$where[] = ["i.paid_time", "egt", $start_time[0]];
		}
		if (!empty($start_time[1])) {
			$where[] = ["i.paid_time", "elt", $start_time[1]];
		}
		$id = (int) ($this->request->id ?? 0);
		if ($id < 1) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->mayAccessClientId($id)) {
			return jsons(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		if (!\App\Support\ThinkDbBridge::name("affiliates")->where("uid", $id)->value("id")) {
			return jsons(["status" => 200, "data" => [], "msg" => lang("SUCCESS MESSAGE"), "total" => 0]);
		}
		$uids = getids($id);
		$ladder = getLadder($id, $uids);
		$total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.status,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,i.create_time,i.id as invoiceid,cu.prefix,cu.suffix,i.is_aff,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type")->where("i.delete_time", 0)->where("i.status", "=", "Paid")->where("c.id", "in", $uids)->select()->toArray();
		$total = dealCommissionaffs($total, $ladder, $id);
		$total = $this->getr($total);
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("o.invoiceid,i.status,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,i.create_time,i.id as invoiceid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff,c.companyname")->where("i.delete_time", 0)->where("i.status", "=", "Paid")->where("c.id", "in", $uids)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$rows = dealCommissionaffs($rows, $ladder, $id);
		foreach ($rows as $k => $value) {
			if ($rows[$k]["is_aff"] == 1 && $value["paid_time"] + configuration("affiliate_delay_commission") * 24 * 60 * 60 <= time()) {
				$rows[$k]["paid_status"] = "已确认";
			} else {
				$rows[$k]["paid_status"] = "延迟期内";
			}
			if ($rows[$k]["is_aff"] == 1) {
				$rows[$k]["commission"] = $rows[$k]["aff_commission"];
				$rows[$k]["commission_bates"] = $rows[$k]["aff_commmission_bates"];
				$rows[$k]["commission_bates_type"] = $rows[$k]["aff_commmission_bates_type"];
			}
			foreach ((array) ($value["child"] ?: []) as $key => $val) {
				if ($val["is_aff"] == 1) {
					$rows[$k]["child"][$key]["commission"] = $rows[$k]["child"][$key]["aff_commission"];
					$rows[$k]["child"][$key]["commission_bates"] = $rows[$k]["child"][$key]["aff_commmission_bates"];
					$rows[$k]["child"][$key]["commission_bates_type"] = $rows[$k]["child"][$key]["aff_commmission_bates_type"];
				}
			}
			$rows[$k]["child_name"] = $rows[$k]["child"][0]["name"] ?? "";
			if ($value["type"] == "renew") {
				$rows[$k]["type"] = "续费";
			} elseif ($value["type"] == "product") {
				$rows[$k]["type"] = "新订购";
			} elseif ($value["type"] == "product2") {
				$rows[$k]["type"] = "二次订购";
			} elseif ($value["type"] == "upgrade") {
				$rows[$k]["type"] = "升降级";
			} elseif ($value["type"] == "zjmf_flow_packet") {
				$rows[$k]["type"] = "流量包订购";
			} elseif ($value["type"] == "zjmf_reinstall_times") {
				$rows[$k]["type"] = "重装次数";
			}
		}
		foreach ($rows as $k => $value) {
			$rows[$k]["commission"] = sprintf("%.2f", $rows[$k]["commission"]);
			if ($rows[$k]["commission_bates"] == "0.00" || $rows[$k]["commission_bates"] == 0 || $rows[$k]["commission_bates"] == "") {
				unset($rows[$k]);
			}
		}
		$rows = array_values($rows);
		return jsons(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => count($total)]);
	}
}

class HomeAffiliateReadBeforeBatch extends \App\Http\Controllers\Home\UserAffiliateController
{
	public function affbuyrecord(\think\Request $request)
	{
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order") ?? "i.id";
		$sort = input("sort") ?? "desc";
		if (!!input("order")) {
			$order = "i." . input("order");
		} else {
			$order = "i.id";
		}
		$param = $request->param();
		$id = $request->uid;
		$uids = getids($id);
		$ladder = getLadder($id, $uids);
		$this->updateCommission($id, $uids, $ladder);
		$total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->where(function (\think\db\Query $q) use($search_desc) {
					$q->where("c.username", "like", "%{$search_desc}%")->whereOr("i.subtotal", "like", "%{$search_desc}%")->whereOr("i.create_time", "like", "%{$search_desc}%");
				});
			}
			if (!empty($param["type"])) {
				$query->where("i.type", $param["type"]);
			}
		})->order($order, $sort)->select()->toArray();
		$total = $this->getCommission($total, $ladder, $id);
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where(function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->where(function (\think\db\Query $q) use($search_desc) {
					$q->where("c.username", "like", "%{$search_desc}%")->whereOr("i.subtotal", "like", "%{$search_desc}%")->whereOr("i.create_time", "like", "%{$search_desc}%");
				});
			}
			if (!empty($param["type"])) {
				$query->where("i.type", $param["type"]);
			}
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$rows = $this->getCommission($rows, $ladder, $id);
		$rows = array_values($rows);
		return jsons(["status" => 200, "data" => $rows, "msg" => lang("SUCCESS MESSAGE"), "total" => count($total)]);
	}
}

class OpenApiAffiliateReadBeforeBatch extends \App\Http\Controllers\OpenApi\AffiliateController
{
	public function affiliateRecord(\think\Request $request)
	{
		$page = max(1, intval(input("page") ?? config("page")));
		$limit = min(50, max(1, intval(input("limit") ?? config("limit"))));
		$order_fields = ["id" => "i.id", "i.id" => "i.id", "invoiceid" => "i.id", "status" => "i.status", "create_time" => "i.create_time", "type" => "i.type", "subtotal" => "i.subtotal", "amount" => "i.subtotal", "paid_time" => "i.paid_time", "username" => "c.username", "confirm_time" => "i.aff_sure_time"];
		$order_param = (string) (input("order") ?? "id");
		$order = $order_fields[$order_param] ?? "i.id";
		$sort = strtolower((string) (input("sort") ?? "desc"));
		if (!in_array($sort, ["asc", "desc"], true)) {
			$sort = "desc";
		}
		$param = $request->param();
		$id = $request->uid;
		$uids = getids($id);
		$ladder = getLadder($id, $uids);
		$this->updateCommission($id, $uids, $ladder);
		$filters = function (\think\db\Query $query) use($param) {
			if (!empty($param["keywords"])) {
				$search_desc = $param["keywords"];
				$query->where(function (\think\db\Query $q) use($search_desc) {
					$q->where("c.username", "like", "%{$search_desc}%")->whereOr("i.subtotal", "like", "%{$search_desc}%")->whereOr("i.create_time", "like", "%{$search_desc}%");
				});
			}
			if (!empty($param["type"])) {
				$query->where("i.type", $param["type"]);
			}
		};
		$total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,o.id,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time,i.aff_commission,i.aff_commmission_bates,i.aff_commmission_bates_type,i.is_aff")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where($filters)->select()->toArray();
		$total = $this->getCommission($total, $ladder, $id);
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->join("clients c", "i.uid=c.id")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("orders o", "i.id=o.invoiceid")->field("o.id,i.id as invoiceid,i.is_aff,i.aff_commmission_bates_type,i.aff_commission,i.aff_commmission_bates,i.status,i.create_time,i.type,i.subtotal,i.paid_time,c.username,c.id as uid,cu.prefix,cu.suffix,i.aff_sure_time")->where("i.delete_time", 0)->where("i.status", "in", "Paid,Refunded")->where("c.id", "in", $uids)->where($filters)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$rows = $this->getCommission($rows, $ladder, $id);
		$rows = array_values($rows);
		foreach ($rows as $k => $v) {
			$rows[$k]["invoice_id"] = $v["invoiceid"];
			$rows[$k]["confirm_status"] = $v["is_aff"];
			$rows[$k]["amount"] = $v["subtotal"];
			$rows[$k]["confirm_time"] = \intval($v["aff_sure_time"]);
			unset($rows[$k]["invoiceid"]);
			unset($rows[$k]["is_aff"]);
			unset($rows[$k]["subtotal"]);
			unset($rows[$k]["aff_sure_time"]);
		}
		$data = ["record" => $rows, "total" => count($total)];
		return json(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
	}
}
