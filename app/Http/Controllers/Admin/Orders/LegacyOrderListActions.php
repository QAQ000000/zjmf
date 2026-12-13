<?php

namespace App\Http\Controllers\Admin\Orders;

trait LegacyOrderListActions
{
	/**
	 * @title 订单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:uid type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @param .name:sale_id type:int require:0  other: desc:1,
	 * @return  list:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  ordernum：订单号
	 * @list  create_time:
	 * @list  username:
	 * @list  payment:付款方式
	 * @list  amount:总计
	 * @list  pay_status:付款状态
	 * @list  status:状态
	 * @author 上官🔪
	 * @url admin/order/search
	 * @method get
	 */
	public function index11()
	{
		session_write_close();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order");
		$sort = input("sort") ?? "desc";
		$params = $this->request->param();
		$result = $this->validate(["page" => $page, "limit" => $limit, "order" => $order, "sort" => $sort], "app\\admin\\validate\\OrderValidate");
		if ($result !== true) {
			return jsonrule($result, 400);
		}
		$start_time = $params["start_time"] ?? 0;
		$end_time = $params["end_time"] ?? time();
		$fun = function (\think\db\Query $query) use($params) {
			$str = $this->str;
			$query->where("o.delete_time", 0);
			if (isset($params["id"])) {
				$id = $params["id"];
				$query->where("o.id", "like", "%{$id}%");
			}
			if (isset($params["uid"])) {
				$username = $params["uid"];
				$query->where("c.id", $username);
			}
			if (isset($params["amount"])) {
				$amount = $params["amount"];
				$query->where("o.amount", "like", "%{$amount}%");
			}
			if (isset($params["ordernum"])) {
				$ordernum = $params["ordernum"];
				$query->where("o.ordernum", "like", "%{$ordernum}%");
			}
			if (isset($params["status"])) {
				$status = $params["status"];
				$query->where("o.status", "like", "%{$status}%");
			}
			if (isset($params["payment"]) && !empty($params["payment"])) {
				if ($params["payment"] == "creditLimitPay") {
					$query->where("i.use_credit_limit", 1);
				} elseif ($params["payment"] == "creditPay") {
					$query->where("i.credit", ">", 0);
				} else {
					$query->where("o.payment", $params["payment"]);
				}
			}
			$sale_id = isset($params["sale_id"]) ? $params["sale_id"] : "";
			if (!empty($sale_id)) {
				$query->where("c.sale_id", "=", $sale_id);
			}
			if ($this->user["id"] != 1 && $this->user["is_sale"]) {
				$query->where("c.id", "in", $str);
			}
		};
		$price_total = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount")->where($fun)->whereBetweenTime("o.create_time", $start_time, $end_time)->sum("o.amount");
		$gateways = gateway_list("gateways", 0);
		$rows = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("c.username,c.companyname,o.id,o.uid,c.sale_id,o.status,o.ordernum,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,o.create_time,o.invoiceid,o.amount,o.amount as am,o.payment,cu.prefix,cu.suffix,u.user_nickname")->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["i_status"] == "Paid") {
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
		})->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->where($fun)->whereBetweenTime("o.create_time", $start_time, $end_time)->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$billingcycle = config("billing_cycle");
		$order_status = config("order_status");
		$invoice_payment_status = config("invoice_payment_status");
		$price_total_page = 0;
		foreach ($rows as $k => $row) {
			$price_total_page = bcadd($row["am"], $price_total_page, 2);
			$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("status,type,subtotal")->where("id", $row["invoiceid"])->where("delete_time", 0)->find();
			$invoice_status = $invoices["status"];
			$invoice_type = $invoices["type"];
			$exist_upgrade_order = \App\Support\ThinkDbBridge::name("upgrades")->where("order_id", $row["id"])->find();
			if (!empty($exist_upgrade_order)) {
				$invoice_type = "upgrade";
			}
			$hosts = [];
			if ($invoice_type == "zjmf_flow_packet") {
				$hosts[] = ["hostid" => 0, "name" => "流量包", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
			} elseif ($invoice_type == "zjmf_reinstall_times") {
				$hosts[] = ["hostid" => 0, "name" => "重装次数", "firstpaymentamount" => $row["prefix"] . $invoices["subtotal"] . $row["suffix"], "billingcycle" => " -"];
			} else {
				$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("upgrades u", "u.relid = a.id")->leftJoin("cancel_requests cr", "cr.relid = a.id")->field("cr.type,cr.reason,a.initiative_renew,a.id as hostid,b.id as invoice_type,b.name,a.domain,a.dedicatedip,a.billingcycle,a.firstpaymentamount,a.productid")->distinct(true)->where(function (\think\db\Query $query) use($row) {
					$query->where("a.orderid", $row["id"]);
					$query->whereOr("u.order_id", $row["id"]);
				})->withAttr("billingcycle", function ($value) use($billingcycle) {
					return $billingcycle[$value];
				})->withAttr("firstpaymentamount", function ($value) use($row) {
					return $row["prefix"] . $value . $row["suffix"];
				})->withAttr("invoice_type", function ($value, $data) use($invoice_type) {
					if ($invoice_type == "upgrade") {
						return "upgrade";
					} else {
						return "";
					}
				})->order("a.id", "desc")->select()->toArray();
				foreach ($hosts as $k1 => $v1) {
					if (!empty($v1["type"])) {
						if ($v1["type"] == "Immediate") {
							$v1["type"] = "立即停用";
						} else {
							$v1["type"] = "到期时停用";
						}
						$hosts[$k1]["cancel_list"] = ["type" => $v1["type"], "reason" => $v1["reason"]];
					}
				}
			}
			$rows[$k]["hosts"] = $hosts;
			$rows[$k]["order_status"] = $order_status[$row["status"]];
			if (empty($row["invoiceid"]) || empty($invoice_status)) {
				$rows[$k]["pay_status"] = ["name" => lang("NO_INVOICE"), "color" => "#2F4F4F"];
				$rows[$k]["pay_status_tmp"] = "0";
			} else {
				$rows[$k]["pay_status"] = $invoice_payment_status[$invoice_status];
				$rows[$k]["pay_status_tmp"] = $invoice_status;
			}
		}
		$count = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->field("c.username,o.id")->where($fun)->whereBetweenTime("o.create_time", $start_time, $end_time)->count();
		if (isset($params["pay_status"]) && $params["pay_status"]) {
			$i = 0;
			$row_filter = [];
			foreach ($rows as $row) {
				if ($params["pay_status"] === $row["pay_status_tmp"]) {
					$row_filter[] = $row;
					$i++;
				}
			}
			$count = $i;
			$rows = $row_filter;
		}
		session_write_close();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows, "count" => $count, "price_total" => $price_total, "price_total_page" => $price_total_page]);
	}

	/**
	 * @title 总提成
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:status type:string require:0  other: desc:状态(Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈)
	 * @param .name:ordernum type:int require:0  other: desc:订单号
	 * @param .name:start_time type:int require:0  other: desc:开始时间
	 * @param .name:end_time type:int require:0  other: desc:结束时间
	 * @param .name:amount type:int require:0  other: desc:金额
	 * @param .name:username type:int require:0  other: desc:用户
	 * @param .name:payment type:int require:0  other: desc:支付方式
	 * @param .name:pay_status type:int require:0  other: desc:1,
	 * @return  rows:列表@
	 * @list  sum:提成
	 * @author 上官🔪
	 * @url admin/order/saleorder
	 * @method get
	 */
	public function indexSale()
	{
		session_write_close();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order");
		$sort = input("sort") ?? "desc";
		$params = $this->request->param();
		$str = $this->str;
		$result = $this->validate(["page" => $page, "limit" => $limit, "order" => $order, "sort" => $sort], "app\\admin\\validate\\OrderValidate");
		if ($result !== true) {
			return jsonrule($result, 400);
		}
		$where = ["o.delete_time" => 0];
		$id = isset($params["id"]) ? $params["id"] : "";
		$username = isset($params["username"]) ? $params["username"] : "";
		$start_time = $params["start_time"] ?? 0;
		$end_time = $params["end_time"] ?? time();
		$amount = isset($params["amount"]) ? $params["amount"] : "";
		$status = isset($params["status"]) ? $params["status"] : "";
		$ordernum = isset($params["ordernum"]) ? $params["ordernum"] : "";
		$rows = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "o.uid=c.id")->join("currencies cu", "cu.id = c.currency")->join("user u", "u.id = c.sale_id")->field("o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount")->where($where)->where("o.id", "like", "%{$id}%")->where("c.username", "like", "%{$username}%")->whereBetweenTime("o.create_time", $start_time, $end_time)->where("o.ordernum", "like", "%{$ordernum}%")->where("o.amount", "like", "%{$amount}%")->where("o.status", "like", "%{$status}%")->where(function (\think\db\Query $query) use($params, $str) {
			if (isset($params["payment"]) && !empty($params["payment"])) {
				$query->where("o.payment", $params["payment"]);
			}
			if ($this->user["id"] != 1 && $this->user["is_sale"]) {
				$query->where("c.id", "in", $str);
			}
		})->select()->toArray();
		$sum = 0;
		foreach ($rows as $k => $row) {
			$sum = bcadd($row["amount"], $sum, 2);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "sum" => $sum]);
		exit;
		$sum = 0;
		$sum1 = 0;
		foreach ($rows as $k => $row) {
			$invoice_status = $row["status"];
			$invoice_type = $row["type"];
			$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->leftJoin("upgrades u", "u.relid = a.id")->field("a.id as hostid,b.name,a.billingcycle,u.id as upid,a.firstpaymentamount,a.productid,d.bates,d.renew_bates,d.upgrade_bates,d.is_renew,d.updategrade")->distinct(true)->where(function (\think\db\Query $query) use($row) {
				$query->where("a.orderid", $row["id"]);
				$query->whereOr("u.order_id", $row["id"]);
			})->order("a.id", "desc")->select()->toArray();
			$refund = 0;
			$refund1 = 0;
			$wheres = [];
			$ladder = [];
			$rows[$k]["ladder"] = $ladder;
			if ($invoice_status == "Paid") {
				foreach ($hosts as $val) {
					$wheres[] = ["type", "neq", "renew"];
					if ($val["updategrade"] == 1 && !empty($val["upid"])) {
						$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["upid"])->where("type", "upgrade")->where($wheres)->sum("amount");
						$sum = bcadd(bcmul($val["upgrade_bates"] / 100, $nums, 4), $sum, 4);
					} else {
						if (!empty($val["upid"])) {
							$nums = 0.0;
						} else {
							$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["hostid"])->where($wheres)->sum("amount");
						}
						$sum = bcadd(bcmul($val["bates"] / 100, $nums, 4), $sum, 4);
					}
					if (!empty($ladder["turnover"]["turnover"])) {
						$sum1 = bcadd(bcmul($ladder["turnover"]["bates"] / 100, $nums, 4), $sum1, 4);
					}
				}
				$amount_out = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_out")->where("invoice_id", $row["invoiceid"])->where("refund", ">", 0)->sum("amount_out");
				$bates = 0;
				foreach ($hosts as $vals) {
					if ($vals["bates"] / 100 != 0) {
						$bates = $vals["bates"] / 100;
						continue;
					}
				}
				$refund = bcmul($bates, $amount_out, 4);
				if (!empty($ladder["turnover"]["turnover"])) {
					$refund1 = bcmul($ladder["turnover"]["bates"] / 100, $amount_out, 4);
				}
				$sum = round(bcsub($sum, $refund, 4), 2);
				if ($sum < 0) {
					$sum = 0;
				}
				$sum1 = round(bcsub($sum1, $refund1, 4), 2);
				if ($sum1 < 0) {
					$sum1 = 0;
				}
			}
		}
		session_write_close();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "sum" => bcadd($sum, $sum1, 2)]);
	}
	/**
	 * @title 订单提成
	 * @description 接口说明:
	 * @param .name:invoiceid type:int require:0  other: desc:账单id
	 * @param .name:prefix type:int require:0  other: desc:前缀
	 * @param .name:suffix type:int require:0  other: desc:后缀
	 * @param .name:sale_id type:int require:0  other: desc:销售id
	 * @return  rows:列表@
	 * @list  sum:提成
	 * @list  lader:阶梯
	 * @list  flag：是否有退款
	 * @author 上官🔪
	 * @url admin/order/searchpost
	 * @method post
	 */
	public function indexPostone()
	{
		session_write_close();
		$param = $this->request->param();
		$rows = [];
		$invoices = \App\Support\ThinkDbBridge::name("invoices")->field("status,type")->where("id", $param["invoiceid"])->where("delete_time", 0)->find();
		$invoice_status = $invoices["status"];
		$invoice_type = $invoices["type"];
		$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->leftJoin("upgrades u", "u.relid = a.id")->field("a.id as hostid,b.name,a.billingcycle,u.id as upid,a.firstpaymentamount,a.productid,d.bates,d.is_renew,d.updategrade")->distinct(true)->where(function (\think\db\Query $query) use($param) {
			$query->where("a.orderid", $param["id"]);
			$query->whereOr("u.order_id", $param["id"]);
		})->withAttr("billingcycle", function ($value) {
			return config("billing_cycle")[$value];
		})->withAttr("firstpaymentamount", function ($value) use($param) {
			return $param["prefix"] . $value . $param["suffix"];
		})->withAttr("name", function ($value, $data) use($invoice_type) {
			if ($invoice_type == "upgrade") {
				return "[升降级]" . $value;
			} else {
				return $value;
			}
		})->order("a.id", "desc")->select()->toArray();
		$sum = 0;
		$sum1 = 0;
		$refund = 0;
		$refund1 = 0;
		$wheres = [];
		$ladder = $this->getLadder($param["sale_id"]);
		$rows["ladder"] = $ladder;
		if ($invoice_status == "Paid") {
			foreach ($hosts as $val) {
				$wheres[] = ["type", "neq", "renew"];
				if ($val["updategrade"] == 1 && !empty($val["upid"])) {
					$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["upid"])->where("type", "upgrade")->where($wheres)->sum("amount");
				} else {
					if (!empty($val["upid"])) {
						$nums = 0.0;
					} else {
						$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["hostid"])->where($wheres)->sum("amount");
					}
				}
				$sum = bcadd(bcmul($val["bates"] / 100, $nums, 4), $sum, 4);
				if (!empty($ladder["turnover"]["turnover"])) {
					$sum1 = bcadd(bcmul($ladder["turnover"]["bates"] / 100, $nums, 4), $sum1, 4);
				}
			}
			$amount_out = \App\Support\ThinkDbBridge::name("accounts")->field("id,amount_out")->where("invoice_id", $param["invoiceid"])->where("refund", ">", 0)->sum("amount_out");
			$bates = 0;
			foreach ($hosts as $vals) {
				if ($vals["bates"] / 100 != 0) {
					$bates = $vals["bates"] / 100;
					continue;
				}
			}
			$refund = bcmul($bates, $amount_out, 4);
			if (!empty($ladder["turnover"]["turnover"])) {
				$refund1 = bcmul($ladder["turnover"]["bates"] / 100, $amount_out, 4);
			}
			$sum = round(bcsub($sum, $refund, 4), 2);
			if ($sum < 0) {
				$sum = 0;
			}
			$sum1 = round(bcsub($sum1, $refund1, 4), 2);
			if ($sum1 < 0) {
				$sum1 = 0;
			}
			if ($sum1 > 0) {
				$rows["flag"] = true;
				$rows["sum"] = number_format($sum, 2, ".", "") . " + " . number_format($sum1, 2, ".", "");
			} else {
				$rows["flag"] = false;
				$rows["sum"] = number_format($sum, 2, ".", "");
			}
		} else {
			$rows["sum"] = "0.00";
		}
		session_write_close();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows]);
	}
}
