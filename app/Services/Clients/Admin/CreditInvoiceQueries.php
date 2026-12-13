<?php

namespace App\Services\Clients\Admin;

use think\Request;

final class CreditInvoiceQueries
{
	public function list(Request $request, callable $searchFilters)
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$params = $request->param();
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$order = input("get.order", "id");
		$sort = input("get.sort", "DESC");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
			$order = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$where = $searchFilters($params);
		$count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.payment,i.status,cu.prefix,cu.suffix,i.type")->where($where)->where("i.use_credit_limit", 1)->count();
		$type_arr = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "产品升降级", "credit_limit" => "信用额"];
		$gateways = gateway_list();
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.subtotal as sub,i.total,i.credit,i.payment,i.status,cu.prefix,cu.suffix,i.type,i.use_credit_limit,c.username,i.uid")->where($where)->where("i.use_credit_limit", 1)->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $value) {
						return $v["title"];
					}
				}
			}
		})->withAttr("paid_time", function ($value, $data) {
			if ($data["status"] == "Unpaid" || $data["status"] == "Cancelled") {
				return "";
			} else {
				return $value;
			}
		})->withAttr("subtotal", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("type", function ($value) use($type_arr) {
			return $type_arr[$value];
		})->order($order, $sort)->page($page)->limit($limit)->group("i.id")->select()->toArray();
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->alias("t")->field("p.name,t.type,t.invoice_id,t.id,t.description")->leftJoin("host h", "t.rel_id = h.id")->leftJoin("products p", "p.id = h.productid")->whereIn("invoice_id", array_column($invoices, "id"))->where("t.delete_time", 0)->select()->toArray();
		$items = [];
		$type_arr = config("invoice_type_all");
		$type_arr["host"] = "新购";
		$type_arr["product"] = "新购";
		foreach ($invoice_items as $key => $value) {
			$desc = isset($type_arr[$value["type"]]) && !is_null($value["name"]) ? "【" . $type_arr[$value["type"]] . "】" . $value["name"] : $value["description"];
			$items[$value["invoice_id"]][] = $desc;
		}
		foreach ($invoices as $key => &$value) {
			$value["name"] = implode(", ", $items[$value["id"]]);
		}
		$status = config("invoice_payment_status");
		$gateway = gateway_list();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invoices" => $invoices, "invoice_status" => $status]);
	}

	public function userInvoice(Request $request, callable $searchFilters)
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$params = $request->param();
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$order = input("get.order", "id");
		$sort = input("get.sort", "DESC");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status", "paid_amount"], true)) {
			$order = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$where = $searchFilters($params);
		$count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.payment,i.status,cu.prefix,cu.suffix,i.type")->where($where)->where("i.type", "credit_limit")->count();
		$type_arr = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "产品升降级", "credit_limit" => "信用额"];
		$gateways = gateway_list();
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.subtotal as sub,i.total,i.credit,i.payment,i.status,cu.prefix,cu.suffix,i.type,i.use_credit_limit,c.username,i.uid,i.credit_limit_prepayment")->where($where)->where("i.type", "credit_limit")->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $value) {
						return $v["title"];
					}
				}
			}
		})->withAttr("paid_time", function ($value, $data) {
			if ($data["status"] == "Unpaid" || $data["status"] == "Cancelled") {
				return "";
			} else {
				return $value;
			}
		})->withAttr("subtotal", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("type", function ($value) use($type_arr) {
			return $type_arr[$value];
		});
		if ($order === "paid_amount") {
			$invoices->orderRaw("CASE WHEN i.status = 'Paid' THEN i.subtotal ELSE 0 END " . $sort)
				->order("i.id", $sort);
		} else {
			$invoices->order("i." . $order, $sort);
		}
		$invoices = $invoices->page($page)->limit($limit)->select()->toArray();
		$time = time();
		foreach ($invoices as $key => &$value) {
			$value["due_days"] = 0;
			$value["paid_amount"] = $value["status"] === "Paid" ? $value["sub"] : "0.00";
			if ($value["status"] == "Paid" && $value["credit_limit_prepayment"] == 1) {
				$value["payment_status"] = "Prepayment";
			} elseif ($value["status"] == "Paid") {
				$value["payment_status"] = "Paid";
			} elseif ($time <= $value["due_time"]) {
				$value["payment_status"] = "Unpaid";
			} else {
				$value["due_days"] = ceil(($time - $value["due_time"]) / 86400);
				$value["payment_status"] = "Overdue";
			}
		}
		$status = config("credit_limit_invoice_payment_status");
		$gateway = gateway_list();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invoices" => $invoices, "invoice_status" => config("invoice_payment_status"), "credit_limit_invoice_status" => $status]);
	}

	public function creditLimitInvoice(Request $request, callable $searchFilters)
	{
		if (!getEdition()) {
			return jsonrule(["status" => 400, "msg" => "请购买专业版本"]);
		}
		$params = $request->param();
		$invoice_id = isset($params["invoice_id"]) ? intval($params["invoice_id"]) : "";
		if (!$invoice_id) {
			return jsonrule(["status" => 400, "msg" => "ID_ERROR"]);
		}
		unset($params["invoice_id"]);
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$order = input("get.order", "id");
		$sort = input("get.sort", "DESC");
		$page = $page >= 1 ? $page : config("page");
		$limit = $limit >= 1 ? $limit : config("limit");
		if (!in_array($order, ["id", "create_time", "due_time", "paid_time", "subtotal", "payment", "status"])) {
			$order = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$where = $searchFilters($params);
		$count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.payment,i.status,cu.prefix,cu.suffix,i.type")->where($where)->where("i.invoice_id", $invoice_id)->count();
		$type_arr = ["renew" => "续费", "product" => "产品", "recharge" => "充值", "setup" => "初装费", "upgrade" => "产品升降级", "credit_limit" => "信用额"];
		$gateways = gateway_list();
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("invoice_items t", "t.invoice_id = i.id")->leftJoin("host h", "t.rel_id = h.id")->leftJoin("products p", "p.id = h.productid")->field("i.id,i.create_time,i.due_time,i.paid_time,i.subtotal,i.subtotal as sub,i.total,i.credit,i.payment,i.status,cu.prefix,cu.suffix,i.type,i.use_credit_limit,p.name")->where($where)->where("i.invoice_id", $invoice_id)->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $value) {
						return $v["title"];
					}
				}
			}
		})->withAttr("paid_time", function ($value, $data) {
			if ($data["status"] == "Unpaid" || $data["status"] == "Cancelled") {
				return "";
			} else {
				return $value;
			}
		})->withAttr("subtotal", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("type", function ($value) use($type_arr) {
			return $type_arr[$value];
		})->order($order, $sort)->page($page)->limit($limit)->group("i.id")->select()->toArray();
		$status = config("invoice_payment_status");
		$gateway = gateway_list();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "invoices" => $invoices, "invoice_status" => $status]);
	}

	public function searchFilters($param)
	{
		$where = [["i.is_delete", "=", 0], ["i.delete_time", "=", 0]];
		if (isset($param["uid"]) && $param["uid"] > 0) {
			$where[] = ["i.uid", "=", $param["uid"]];
		}
		if (isset($param["hid"]) && $param["hid"] > 0) {
			$where[] = ["h.id", "=", $param["hid"]];
		}
		if (!empty($param["payment"])) {
			$where[] = ["i.payment", "=", $param["payment"]];
		}
		if (!empty($param["payment_status"])) {
			if ($param["payment_status"] == "Prepayment") {
				$where[] = ["i.status", "=", "Paid"];
				$where[] = ["i.credit_limit_prepayment", "=", 1];
			} elseif ($param["payment_status"] == "Paid") {
				$where[] = ["i.status", "=", "Paid"];
				$where[] = ["i.credit_limit_prepayment", "=", 0];
			} elseif ($param["payment_status"] == "Unpaid") {
				$time = time();
				$where[] = ["i.status", "=", "Unpaid"];
				$where[] = ["i.due_time", ">", $time];
			} elseif ($param["payment_status"] == "Overdue") {
				$time = time();
				$where[] = ["i.status", "=", "Unpaid"];
				$where[] = ["i.due_time", "<=", $time];
			}
		}
		if (!empty($param["status"])) {
			$where[] = ["i.status", "=", $param["status"]];
		}
		if (!empty($param["hostid"])) {
			$where[] = ["t.rel_id", "=", $param["hostid"]];
		}
		$this->appendDateRange($where, "i.create_time", $param["create_time"] ?? null);
		$this->appendDateRange($where, "i.due_time", $param["due_time"] ?? null);
		if (is_scalar($param["date"] ?? null)) {
			$date = explode("-", (string) $param["date"]);
			$date[0] = \intval($date[0]);
			$date[1] = \intval($date[1] ?? 0);
			$start = mktime(0, 0, 0, $date[1], 1, $date[0]);
			$end = mktime(0, 0, 0, $date[1] + 1 > 12 ? 1 : $date[1] + 1, 1, $date[1] + 1 > 12 ? $date[0] + 1 : $date[0]) - 1;
			$where[] = ["i.due_time", ">=", $start];
			$where[] = ["i.due_time", "<=", $end];
		}
		$this->appendDateRange($where, "i.paid_time", $param["paid_time"] ?? null);
		if (isset($param["type"]) && $param["type"]) {
			$type = $param["type"];
			$where[] = ["i.type", "=", $type];
		}
		if (!empty($param["invoice_id"])) {
			$invoice_id = $param["invoice_id"];
			$where[] = ["i.id", "like", "%{$invoice_id}%"];
		}
		if (is_numeric($param["subtotal_small"] ?? null)) {
			$where[] = ["i.subtotal", ">=", $param["subtotal_small"]];
		}
		if (is_numeric($param["subtotal_big"] ?? null)) {
			$where[] = ["i.subtotal", "<=", $param["subtotal_big"]];
		}
		return $where;
	}

	private function appendDateRange(array &$where, string $field, mixed $range): void
	{
		if (!is_array($range)) {
			return;
		}
		if (isset($range[0])) {
			$where[] = [$field, ">=", $range[0]];
		}
		if (isset($range[1])) {
			$where[] = [$field, "<=", $range[1]];
		}
	}
}
