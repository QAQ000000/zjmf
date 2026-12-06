<?php

namespace Tests\Fixtures;

class AdminCreditClientsBeforeBatch extends \App\Http\Controllers\Admin\CreditLimitController
{
	public function clientList()
	{
		$params = $data = $this->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		if ($order != "payment_status" && $order != "amount_to_be_settled" && $order != "credit_limit_unpaid" && $order != "credit_limit_balance") {
			$order = "a." . $order;
		}
		$keywords = !empty($params["keywords"]) ? trim($params["keywords"]) : "";
		$payment_status = !empty($params["payment_status"]) ? trim($params["payment_status"]) : "";
		$uid = [];
		if (!empty($payment_status)) {
			if ($payment_status == "Prepayment") {
				$uid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("status", "Paid")->where("credit_limit_prepayment", 1)->order("create_time", "desc")->group("uid")->column("uid");
			} elseif ($payment_status == "Paid") {
				$uid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("status", "Paid")->where("credit_limit_prepayment", 0)->order("create_time", "desc")->group("uid")->column("uid");
			} elseif ($payment_status == "Unpaid") {
				$time = time();
				$uid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("status", "Unpaid")->where("due_time", ">", $time)->order("create_time", "desc")->group("uid")->column("uid");
			} elseif ($payment_status == "Overdue") {
				$time = time();
				$uid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("status", "Unpaid")->where("due_time", "<=", $time)->order("create_time", "desc")->group("uid")->column("uid");
			}
		}
		$fun = function (\think\db\Query $query) use($keywords, $uid, $payment_status) {
			$query->where("a.is_open_credit_limit", 1);
			if (!empty($keywords)) {
				$query->where("a.username|a.email|a.phonenumber", "like", "%" . $keywords . "%");
			}
			if (!empty($payment_status)) {
				$query->whereIn("a.id", $uid);
			}
		};
		$total = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("a.id")->leftJoin("currencies b", "a.currency = b.id")->where($fun)->count();
		if ($order != "payment_status" && $order != "amount_to_be_settled" && $order != "credit_limit_unpaid" && $order != "credit_limit_balance") {
			$list = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("a.id,a.username,a.phonenumber,a.email,a.is_open_credit_limit,a.credit_limit,b.prefix,b.suffix")->leftJoin("currencies b", "a.currency = b.id")->where($fun)->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		} else {
			$list = \App\Support\ThinkDbBridge::name("clients")->alias("a")->field("a.id,a.username,a.phonenumber,a.email,a.is_open_credit_limit,a.credit_limit,b.prefix,b.suffix")->leftJoin("currencies b", "a.currency = b.id")->where($fun)->select()->toArray();
		}
		foreach ($list as $key => &$value) {
			$value["amount_to_be_settled"] = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $value["id"])->sum("total");
			$value["amount_to_be_settled"] = number_format($value["amount_to_be_settled"], 2, ".", "");
			$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $value["id"])->sum("total");
			$value["credit_limit_unpaid"] = number_format($unpaid, 2, ".", "");
			$value["credit_limit_used"] = number_format($value["amount_to_be_settled"] + $unpaid, 2, ".", "");
			$value["credit_limit_balance"] = number_format($value["credit_limit"] - $value["credit_limit_used"] > 0 ? $value["credit_limit"] - $value["credit_limit_used"] : 0, 2, ".", "");
			$this_month_bill = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("create_time", ">=", strtotime(date("Y-m")))->where("is_delete", 0)->where("uid", $value["id"])->order("create_time", "desc")->find();
			if (empty($this_month_bill)) {
				$value["payment_status"] = "";
			} else {
				$time = time();
				if ($this_month_bill["status"] == "Paid" && $this_month_bill["credit_limit_prepayment"] == 1) {
					$value["payment_status"] = "Prepayment";
				} elseif ($this_month_bill["status"] == "Paid") {
					$value["payment_status"] = "Paid";
				} elseif ($time < $this_month_bill["due_time"]) {
					$value["payment_status"] = "Unpaid";
				} elseif ($this_month_bill["due_time"] < $time) {
					$value["payment_status"] = "Overdue";
				}
			}
		}
		if ($order != "payment_status" && $order != "amount_to_be_settled" && $order != "credit_limit_unpaid" && $order != "credit_limit_balance") {
		} else {
			array_multisort(array_column($list, $order), $sort == "desc" ? SORT_DESC : SORT_ASC, $list);
			$offset = ($page - 1) * $limit;
			$list = array_slice($list, $offset, $limit);
		}
		$status = config("credit_limit_invoice_payment_status");
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "total" => $total, "list" => $list, "credit_limit_invoice_status" => $status]);
	}
}
