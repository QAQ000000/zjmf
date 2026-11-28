<?php

namespace App\Http\Controllers\Admin;

/**
 * @title 后台订单管理
 */
class OrderController extends GetUserController
{
	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "jpg";
	public function initialize()
	{
		parent::initialize();
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}
	/**
	 * @title 搜索页面
	 * @description 接口说明:
	 * @author wyh
	 * @url admin/order/search_page
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 */
	public function searchPage()
	{
		session_write_close();
		$pay_status = config("invoice_payment_status");
		if ($this->user["id"] != 1) {
			$sessionAdminId = session("ADMIN_ID");
			$list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->where("id", $sessionAdminId)->select()->toArray();
			$users = [];
		} else {
			$list = [];
			$users = [];
			$list = \App\Support\ThinkDbBridge::name("user")->field("id,user_nickname")->where("is_sale", 1)->select()->toArray();
		}
		$order_status = [];
		foreach (config("order_status") as $k => $v) {
			$order_status[$k] = $v["name"];
		}
		$gateway = gateway_list1();
		$other_pay = [["id" => 0, "name" => "creditPay", "title" => "余额支付", "status" => 1], ["id" => -1, "name" => "creditLimitPay", "title" => "信用额支付", "status" => 1]];
		array_unshift($pay_status, lang("NO_INVOICE"));
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "gateway" => array_merge($gateway, $other_pay), "user" => $users, "type" => $order_status, "pay_status" => $pay_status, "list" => $list]);
	}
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
	 * @param .name:product_name type:string require:0  other: desc:按产品名称搜索,精确搜索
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
	public function index()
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
			if (isset($params["username"])) {
				$user = $params["username"];
				$query->where("c.username", "like", "%{$user}%");
			}
			if (isset($params["ordernum"])) {
				$ordernum = $params["ordernum"];
				$query->where("o.ordernum", "like", "%{$ordernum}%");
			}
			if (isset($params["status"])) {
				$status = $params["status"];
				$query->where("o.status", "like", "%{$status}%");
			}
			if (isset($params["product_name"]) && !empty($params["product_name"])) {
				$pro_ids = \App\Support\ThinkDbBridge::name("products")->where("name", $params["product_name"])->column("id");
				$_host_id = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $pro_ids)->column("orderid");
				$query->whereIn("o.id", $_host_id);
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
			if (strlen($params["pay_status"]) >= 1) {
				if ($params["pay_status"] == 0 && strlen($params["pay_status"]) == 1) {
					$query->where("o.invoiceid", "");
				} else {
					$query->where("i.status", $params["pay_status"]);
				}
			}
		};
		$price_total = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("o.amount")->where($fun)->where("o.create_time", ">=", $start_time)->where("o.create_time", "<=", $end_time)->sum("o.amount");
		$gateways = gateway_list1("gateways", 0);
		$rows = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->leftJoin("upgrades up", "up.order_id = o.id")->field("o.notes as order_notes")->field("up.id as upid,i.type,i.subtotal,c.username,c.companyname,c.notes,o.id,o.uid,c.sale_id,o.status,o.ordernum,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,o.create_time,o.invoiceid,o.amount,o.amount as am,o.payment,cu.prefix,cu.suffix,u.user_nickname,i.delete_time,i.payment as i_payment")->withAttr("payment", function ($value, $data) use($gateways) {
			$i_value = $data["i_payment"] ?: $value;
			if ($data["i_status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额支付";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $i_value) {
						return $v["title"];
					}
				}
			}
		})->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->where($fun)->where("o.create_time", ">=", $start_time)->where("o.create_time", "<=", $end_time)->page($page)->limit($limit)->order($order, $sort)->group("o.id")->select()->toArray();
		$billingcycle = config("billing_cycle");
		$order_status = config("order_status");
		$invoice_payment_status = config("invoice_payment_status");
		$price_total_page = 0;
		$rows_filter = [];
		foreach ($rows as $k => $row) {
			$row["order_notes"] = $row["order_notes"] ?: "";
			if (!isset($rows_filter[$row["id"]])) {
				$price_total_page = bcadd($row["am"], $price_total_page, 2);
				$invoice_status = $row["i_status"];
				$invoice_type = $row["type"];
				if (!empty($row["upid"])) {
					$invoice_type = "upgrade";
				}
				$hosts = [];
				if ($invoice_type == "zjmf_flow_packet") {
					$hosts[] = ["hostid" => 0, "name" => "流量包", "firstpaymentamount" => $row["prefix"] . $row["subtotal"] . $row["suffix"], "billingcycle" => " -"];
				} elseif ($invoice_type == "zjmf_reinstall_times") {
					$hosts[] = ["hostid" => 0, "name" => "重装次数", "firstpaymentamount" => $row["prefix"] . $row["subtotal"] . $row["suffix"], "billingcycle" => " -"];
				} else {
					$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("upgrades u", "u.relid = a.id")->leftJoin("cancel_requests cr", "cr.relid = a.id")->field("a.uid,a.initiative_renew,a.id as hostid,b.id as invoice_type,b.name,a.domain,a.dedicatedip,a.billingcycle,a.firstpaymentamount,a.productid")->distinct(true)->where(function (\think\db\Query $query) use($row) {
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
				$row["hosts"] = $hosts;
				$row["order_status"] = $order_status[$row["status"]];
				if (empty($row["invoiceid"]) || empty($invoice_status)) {
					$row["pay_status"] = ["name" => lang("NO_INVOICE"), "color" => "#808080"];
					$row["pay_status_tmp"] = "0";
				} else {
					if ($row["delete_time"] > 0) {
						$row["pay_status"] = ["name" => lang("账单已删除"), "color" => "#808080"];
						$row["pay_status_tmp"] = "0";
					} else {
						$row["pay_status"] = $invoice_payment_status[$invoice_status];
						$row["pay_status_tmp"] = $invoice_status;
					}
				}
				unset($rows[$k]["am"]);
				$rows_filter[$row["id"]] = $row;
			}
		}
		$rows = array_values($rows_filter);
		$count = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("c.username,o.id")->where($fun)->where("o.create_time", ">=", $start_time)->where("o.create_time", "<=", $end_time)->count();
		$arr = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows, "count" => $count, "price_total" => $price_total, "price_total_page" => $price_total_page];
		session_write_close();
		return jsonrule($arr);
	}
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
	 * @title 订单提成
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
	 * @url admin/order/order_commission
	 * @method post
	 */
	public function indexPost()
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
		$gateways = gateway_list("gateways", 0);
		$rows = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("i.status,i.type,o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount as am,i.use_credit_limit,i.invoice_id")->withAttr("payment", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
		})->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->where($where)->where("o.id", "like", "%{$id}%")->where("c.username", "like", "%{$username}%")->where("o.create_time", ">=", $start_time)->where("o.create_time", "<=", $end_time)->where("o.ordernum", "like", "%{$ordernum}%")->where("o.amount", "like", "%{$amount}%")->where("o.status", "like", "%{$status}%")->where(function (\think\db\Query $query) use($params, $str) {
			if (isset($params["payment"]) && !empty($params["payment"])) {
				if ($params["payment"] == "creditLimitPay") {
					$query->where("i.use_credit_limit", 1);
				} elseif ($params["payment"] == "creditPay") {
					$query->where("i.credit", ">", 0);
				} else {
					$query->where("o.payment", $params["payment"]);
				}
			}
			if (isset($params["sale_id"]) && !empty($params["sale_id"])) {
				$query->where("c.sale_id", $params["sale_id"]);
			}
			if ($this->user["id"] != 1 && $this->user["is_sale"]) {
				$query->where("c.id", "in", $str);
			}
			if (isset($params["product_name"]) && !empty($params["product_name"])) {
				$pro_ids = \App\Support\ThinkDbBridge::name("products")->whereLike("name", "%" . $params["product_name"] . "%")->column("id");
				$_host_id = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $pro_ids)->column("orderid");
				$query->whereIn("o.id", $_host_id);
			}
			if (strlen($params["pay_status"]) >= 1) {
				if ($params["pay_status"] == 0 && strlen($params["pay_status"]) == 1) {
					$query->where("o.invoiceid", "");
				} else {
					$query->where("i.status", $params["pay_status"]);
				}
			}
		})->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$row1 = \App\Support\ThinkDbBridge::name("orders")->alias("o")->leftjoin("clients c", "o.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("user u", "u.id = c.sale_id")->leftJoin("invoices i", "o.invoiceid = i.id")->field("o.id,c.sale_id,o.invoiceid,cu.prefix,cu.suffix,o.amount,i.use_credit_limit,i.invoice_id")->where($where)->where("o.id", "like", "%{$id}%")->where("c.username", "like", "%{$username}%")->where("o.create_time", ">=", $start_time)->where("o.create_time", "<=", $end_time)->where("o.ordernum", "like", "%{$ordernum}%")->where("o.amount", "like", "%{$amount}%")->where("o.status", "like", "%{$status}%")->where(function (\think\db\Query $query) use($params, $str) {
			if (isset($params["payment"]) && !empty($params["payment"])) {
				if ($params["payment"] == "creditLimitPay") {
					$query->where("i.use_credit_limit", 1);
				} elseif ($params["payment"] == "creditPay") {
					$query->where("i.credit", ">", 0);
				} else {
					$query->where("o.payment", $params["payment"]);
				}
			}
			if (isset($params["sale_id"]) && !empty($params["sale_id"])) {
				$query->where("c.sale_id", $params["sale_id"]);
			}
			if (isset($params["product_name"]) && !empty($params["product_name"])) {
				$pro_ids = \App\Support\ThinkDbBridge::name("products")->whereLike("name", "%" . $params["product_name"] . "%")->column("id");
				$_host_id = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $pro_ids)->column("orderid");
				$query->whereIn("o.id", $_host_id);
			}
			if ($this->user["id"] != 1 && $this->user["is_sale"]) {
				$query->where("c.id", "in", $str);
			}
			if (strlen($params["pay_status"]) >= 1) {
				if ($params["pay_status"] == 0 && strlen($params["pay_status"]) == 1) {
					$query->where("o.invoiceid", "");
				} else {
					$query->where("i.status", $params["pay_status"]);
				}
			}
		})->select()->toArray();
		$sums1 = 0;
		foreach ($row1 as $k => $row) {
			$sums1 = bcadd($row["amount"], $sums1);
		}
		$sums = 0;
		foreach ($rows as $k => &$row) {
			$sums = bcadd($row["am"], $sums);
			$invoice_status = $row["status"];
			$invoice_type = $row["type"];
			if ($invoice_type == "upgrade") {
				$hosts = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->leftJoin("upgrades u", "u.relid = a.id")->field("a.id as hostid,b.name,a.billingcycle,u.id as upid,a.firstpaymentamount,a.productid,d.bates,d.renew_bates,d.upgrade_bates,d.is_renew,d.updategrade")->distinct(true)->where(function (\think\db\Query $query) use($row) {
					$query->where("a.orderid", $row["id"]);
					$query->whereOr("u.order_id", $row["id"]);
				})->withAttr("billingcycle", function ($value) {
					return config("billing_cycle")[$value];
				})->withAttr("firstpaymentamount", function ($value) use($row) {
					return $row["prefix"] . $value . $row["suffix"];
				})->withAttr("name", function ($value, $data) use($invoice_type) {
					if ($invoice_type == "upgrade") {
						return "[升降级]" . $value;
					} else {
						return $value;
					}
				})->order("a.id", "desc")->select()->toArray();
			} else {
				$hosts = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftJoin("invoice_items im", "im.invoice_id = i.id")->leftJoin("host a", "a.id = im.rel_id")->leftJoin("products b", "a.productid = b.id")->leftJoin("sale_products c", "c.pid = b.id")->leftJoin("sales_product_groups d", "d.id = c.gid")->field("a.id as hostid,b.name,a.billingcycle,a.firstpaymentamount")->field("a.productid,d.bates,d.renew_bates,d.upgrade_bates,d.is_renew,d.updategrade")->distinct(true)->where("i.id", $row["invoiceid"])->withAttr("billingcycle", function ($value) {
					return config("billing_cycle")[$value];
				})->withAttr("firstpaymentamount", function ($value) use($row) {
					return $row["prefix"] . $value . $row["suffix"];
				})->withAttr("name", function ($value, $data) use($invoice_type) {
					if ($invoice_type == "upgrade") {
						return "[升降级]" . $value;
					} else {
						return $value;
					}
				})->order("a.id", "desc")->select()->toArray();
			}
			$sum = 0;
			$sum1 = 0;
			$refund = 0;
			$refund1 = 0;
			$wheres = [];
			$ladder = $this->getLadder($row["sale_id"]);
			$rows[$k]["ladder"] = $ladder;
			if ($invoice_status == "Paid" && ($row["use_credit_limit"] == 0 || $row["use_credit_limit"] == 1 && $row["invoice_id"] > 0)) {
				foreach ($hosts as $val) {
					$wheres[] = ["type", "neq", "renew"];
					if ($val["updategrade"] == 1 && !empty($val["upid"])) {
						$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["upid"])->where("type", "upgrade")->where($wheres)->sum("amount");
						$sum = bcadd(bcmul($val["upgrade_bates"] / 100, $nums, 4), $sum, 4);
					} else {
						if (!empty($val["upid"])) {
							$nums = 0.0;
						} else {
							$nums = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $val["hostid"])->where("invoice_id", $row["invoiceid"])->where($wheres)->sum("amount");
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
					if ($val["updategrade"] == 1 && !empty($val["upid"])) {
						if ($vals["upgrade_bates"] / 100 != 0) {
							$bates = $vals["upgrade_bates"] / 100;
							continue;
						}
					} else {
						if ($vals["bates"] / 100 != 0) {
							$bates = $vals["bates"] / 100;
							continue;
						}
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
					$rows[$k]["sum2"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
					$sum = bcadd($sum, $sum1);
					$rows[$k]["flag"] = true;
					$rows[$k]["sum"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
					$rows[$k]["sum1"] = $row["prefix"] . number_format($sum1, 2, ".", "") . $row["suffix"];
				} else {
					$rows[$k]["sum2"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
					$rows[$k]["flag"] = true;
					$rows[$k]["sum"] = $row["prefix"] . number_format($sum, 2, ".", "") . $row["suffix"];
				}
			} else {
				$rows[$k]["flag"] = false;
				$rows[$k]["sum"] = $row["prefix"] . "0.00" . $row["suffix"];
			}
		}
		session_write_close();
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows, "price" => $sums, "totalprice" => $sums1]);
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
			$sum = bcadd($row["amount"], $sum);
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
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "sum" => bcadd($sum, $sum1)]);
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
	/**
	 * @title 订单审核
	 * @description 接口说明:订单审核，单个或批量审核
	 * @author wyh
	 * @url admin/order/check
	 * @method get
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function check($uid = null)
	{
		$params = $this->request->param();
		$ids = $params["ids"];
		if (!is_array($ids)) {
			$ids = [$ids];
		}
		if (empty($ids[0])) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoiceids = \App\Support\ThinkDbBridge::name("orders")->field("invoiceid,id,uid")->where("delete_time", 0)->whereIn("id", $ids)->select()->toArray();
		$hosts = \App\Support\ThinkDbBridge::name("invoice_items")->alias("a")->field("b.id,c.auto_setup")->leftJoin("host b", "a.rel_id = b.id")->leftJoin("products c", "b.productid = c.id")->where("a.type", "host")->where("a.delete_time", 0)->whereIn("a.invoice_id", array_column($invoiceids, "invoiceid"))->select()->toArray();
		$update = \App\Support\ThinkDbBridge::name("orders")->where("delete_time", 0)->whereIn("id", $ids)->update(["status" => "Active"]);
		if ($update) {
			foreach ($hosts as $host) {
				if ($host["auto_setup"] == "on") {
					$host_logic = new \app\common\logic\Host();
					$host_logic->is_admin = true;
					$result = $host_logic->create($host["id"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $host["id"];
					$data_i["active_type_param"] = [$host["id"], ""];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 手动审核后 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 200, 1, 1);
						}
					} else {
						$data_i["description"] = " 手动审核后 - 开通 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 1, 1);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 200, 1, 1);
						}
					}
				}
			}
		}
		foreach ($invoiceids as $ids1) {
			active_log(sprintf($this->lang["Order_admin_check_success"], $ids1["uid"], $ids1["id"]), $ids1["uid"]);
			hook("order_pass_check", ["orderid" => $ids1["id"]]);
		}
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
	/**
	 * @title 取消订单
	 * @description 接口说明:取消订单，单个或批量审核
	 * @author wyh
	 * @url admin/order/cancel
	 * @method get
	 * @param .name:ids type:int require:0 default:1 other: desc:订单ID：ids或者ids[]
	 */
	public function cancel()
	{
		return $this->closeOrders(false);
	}
	/**
	 * @title 删除订单(可批量)
	 * @description 接口说明:
	 * @param .status:ids type:int require:0  other: desc:订单ID：ids或者ids[]
	 * @throws
	 * @author wyh
	 * @url /admin/orders/delete
	 * @method delete
	 */
	public function delete()
	{
		return $this->closeOrders(true);
	}

	private function closeOrders(bool $delete)
	{
		$ids = array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]), (array) $this->request->param("ids"));
		if (!$ids || in_array(false, $ids, true)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$ids = array_unique($ids);
		$invoiceIds = array_values(array_filter(\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $ids)
			->where("delete_time", 0)->column("invoiceid")));

		try {
			$orders = \App\Support\ThinkDbBridge::transaction(function () use ($ids, $invoiceIds, $delete): array {
				$invoices = \App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoiceIds)
					->where("delete_time", 0)->order("id")->lock()->select()->toArray();
				$orders = \App\Support\ThinkDbBridge::name("orders")->whereIn("id", $ids)->where("delete_time", 0)
					->order("id")->lock()->select()->toArray();
				$orderIds = array_column($orders, "id");
				$linkedInvoiceIds = array_filter(array_column($orders, "invoiceid"));
				if (array_diff($linkedInvoiceIds, $invoiceIds)) {
					throw new \DomainException("订单关联账单已变化，请重试");
				}
				if (\App\Support\ThinkDbBridge::name("orders")->whereIn("invoiceid", $linkedInvoiceIds)
					->whereNotIn("id", $ids)->where("delete_time", 0)->find()) {
					throw new \DomainException("关联账单包含其他订单，请同时选择这些订单");
				}
				$owners = array_column($invoices, "uid", "id");
				foreach ($orders as $order) {
					if (isset($owners[$order["invoiceid"]]) && (int) $owners[$order["invoiceid"]] !== (int) $order["uid"]) {
						throw new \DomainException("订单与账单归属不一致");
					}
				}

				$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("orderid", $orderIds)->order("id")->lock()->select()->toArray();
				$hostIds = array_column($hosts, "id");
				$activeHosts = array_filter($hosts, static fn (array $host): bool => !in_array($host["domainstatus"], ["Cancelled", "Deleted"], true));
				$stockHosts = array_filter($activeHosts, static fn (array $host): bool => in_array($host["domainstatus"], ["Pending", "Active", "Suspended"], true));
				$quantities = array_count_values(array_column($stockHosts, "productid"));
				$cancelledInvoices = [];
				$now = time();
				foreach ($invoices as $invoice) {
					$invoiceId = $invoice["id"];
					if (!in_array($invoiceId, $linkedInvoiceIds)) {
						continue;
					}
					$payable = in_array($invoice["status"], \App\Services\Logic\InvoiceBalance::PAYABLE_STATUSES, true) && $invoice["payment_status"] !== "Paid";
					if ($payable && $invoice["credit"] > 0 && !(new \App\Services\Logic\InvoiceBalance())->remove($invoice)) {
						throw new \RuntimeException("未付款账单余额退回失败");
					}
					if ($delete) {
						// Keep ledger references available for reconciliation after removing the order from active views.
						\App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)->where("delete_time", 0)->update(["delete_time" => $now]);
						\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["delete_time" => $now]);
					} elseif (!in_array($invoice["status"], ["Paid", "Refunded", "Cancelled"], true) && $invoice["payment_status"] !== "Paid") {
						\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update(["status" => "Cancelled", "update_time" => $now]);
						$cancelledInvoices[$invoiceId] = true;
					}
				}

				if ($delete) {
					$fieldIds = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")
						->whereIn("relid", array_column($hosts, "productid"))->column("id");
					\App\Support\ThinkDbBridge::name("customfieldsvalues")->whereIn("fieldid", $fieldIds)->whereIn("relid", $hostIds)->delete();
					\App\Support\ThinkDbBridge::name("host_config_options")->whereIn("relid", $hostIds)->delete();
					\App\Support\ThinkDbBridge::name("host")->whereIn("id", $hostIds)->delete();
					\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->update(["delete_time" => $now]);
				} else {
					\App\Support\ThinkDbBridge::name("orders")->whereIn("id", $orderIds)->where("status", "<>", "Cancelled")
						->update(["status" => "Cancelled", "update_time" => $now]);
					\App\Support\ThinkDbBridge::name("host")->whereIn("id", array_column($activeHosts, "id"))->update(["domainstatus" => "Cancelled"]);
				}
				ksort($quantities);
				foreach ($quantities as $productId => $quantity) {
					\App\Support\ThinkDbBridge::name("products")->where("id", $productId)->where("stock_control", 1)->setInc("qty", $quantity);
				}
				if ($delete) {
					return $orders;
				}
				$cancelledHostOrders = array_fill_keys(array_column($activeHosts, "orderid"), true);
				return array_filter($orders, static fn (array $order): bool => $order["status"] !== "Cancelled"
					|| isset($cancelledInvoices[$order["invoiceid"]]) || isset($cancelledHostOrders[$order["id"]]));
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		} catch (\Throwable $e) {
			report($e);
			return jsonrule(["status" => 400, "msg" => lang($delete ? "DELETE FAIL" : "取消失败")]);
		}
		$logKey = $delete ? "Order_admin_delete_success" : "Order_admin_cancel_success";
		foreach ($orders as $order) {
			$message = sprintf($this->lang[$logKey], $order["uid"], $order["id"]);
			active_log($message, $order["uid"]);
			active_log($message, $order["uid"], "", 2);
			hook($delete ? "order_delete" : "order_cancel", ["orderid" => $order["id"]]);
		}
		return jsonrule(["status" => 200, "msg" => lang($delete ? "DELETE SUCCESS" : "取消成功")]);
	}

	/**
	 * @title 获取创建订单的基本展示数据
	 * @param .name:uid type:int require:1 default:1 other: desc:用户ID
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:flag type:int require:1 default:1 other: desc:获取周期
	 * @return users:用户组@
	 * @users id:用户id name:用户名
	 * @return payment:支付方式
	 * @return promo_code: 优惠码
	 * @return group:产品组@
	 * @group id:组id name:组名 product:产品@
	 * @product id:产品id type:类型 gid:组id name:产品名 description:描述 pay_method:付款类型 tax:税
	 * @return cycle:可选周期(free免费.onetime一次性,hour小时,day天,ontrial试用...
	 * @author 上官🔪
	 * @url /admin/order/create_page
	 * @method get
	 * @description 接口说明:
	 */
	public function createPage()
	{
		session_write_close();
		$params = $this->request->param();
		if ($params["flag"] == 1) {
			$cycle = config("billing_cycle");
			$currency_id = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("id");
			$pid = $params["pid"];
			$product_info = \App\Support\ThinkDbBridge::name("products")->field("pay_type")->where("id", $pid)->find();
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("currency", $currency_id)->where("relid", $pid)->find();
			$pay_type = json_decode($product_info["pay_type"], true);
			$product["cycle"] = [];
			if ($pay_type["pay_type"] == "free") {
				$cycle_show = ["value" => "free", "label" => $cycle["free"]];
				$product["cycle"][] = $cycle_show;
			} elseif ($pay_type["pay_type"] == "onetime") {
				if ($pricing["onetime"] >= 0) {
					$cycle_show = ["value" => "onetime", "label" => $cycle["onetime"]];
					$product["cycle"][] = $cycle_show;
				}
			} elseif ($pay_type["pay_type"] == "recurring") {
				if ($pricing["hour"] >= 0) {
					$cycle_show = ["value" => "hour", "label" => $cycle["hour"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["day"] >= 0) {
					$cycle_show = ["value" => "day", "label" => $cycle["day"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["monthly"] >= 0) {
					$cycle_show = ["value" => "monthly", "label" => $cycle["monthly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["quarterly"] >= 0) {
					$cycle_show = ["value" => "quarterly", "label" => $cycle["quarterly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["semiannually"] >= 0) {
					$cycle_show = ["value" => "semiannually", "label" => $cycle["semiannually"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["annually"] >= 0) {
					$cycle_show = ["value" => "annually", "label" => $cycle["annually"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["biennially"] >= 0) {
					$cycle_show = ["value" => "biennially", "label" => $cycle["biennially"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["triennially"] >= 0) {
					$cycle_show = ["value" => "triennially", "label" => $cycle["triennially"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["fourly"] >= 0) {
					$cycle_show = ["value" => "fourly", "label" => $cycle["fourly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["fively"] >= 0) {
					$cycle_show = ["value" => "fively", "label" => $cycle["fively"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["sixly"] >= 0) {
					$cycle_show = ["value" => "sixly", "label" => $cycle["sixly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["sevenly"] >= 0) {
					$cycle_show = ["value" => "sevenly", "label" => $cycle["sevenly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["eightly"] >= 0) {
					$cycle_show = ["value" => "eightly", "label" => $cycle["eightly"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["ninely"] >= 0) {
					$cycle_show = ["value" => "ninely", "label" => $cycle["ninely"]];
					$product["cycle"][] = $cycle_show;
				}
				if ($pricing["tenly"] >= 0) {
					$cycle_show = ["value" => "tenly", "label" => $cycle["tenly"]];
					$product["cycle"][] = $cycle_show;
				}
			}
			if (!empty($pay_type["pay_ontrial_status"])) {
				$product["cycle"][] = ["value" => "ontrial", "label" => $cycle["ontrial"]];
			}
			$data = ["product" => $product];
			return jsonrule(["data" => $data, "msg" => lang("SUCCESS MESSAGE")], 200);
		}
		if (isset($params["uid"]) && !empty($params["uid"])) {
			$sessionAdminId = session("ADMIN_ID");
			if ($sessionAdminId != 1 && $this->user["is_sale"] == 1) {
				if (!in_array($params["uid"], $this->str)) {
					return jsonrule(["status" => 400, "msg" => "此销售员没有这个客户，无法添加"]);
				}
			}
		}
		$users = [];
		$data = ["users" => $users, "default" => $default ?? []];
		return jsonrule(["data" => $data, "msg" => lang("SUCCESS MESSAGE")], 200);
	}
	/**
	 * @title 选择配置页面
	 * @description 接口说明:选择配置页面
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @param .name:billingcycle type:int require:1 default:1 other: desc:所选周期
	 * @author wyh
	 * @url /admin/orders/set_config
	 * @method get
	 */
	public function setConfig()
	{
		$data = $this->request->param();
		$pid = intval($data["pid"]);
		$billingcycle = $data["billingcycle"] ?? "monthly";
		$defaultcurrency = db("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
		$currencyid = $defaultcurrency["id"];
		$fields = (new \app\common\logic\Customfields())->getCartCustomField($pid, 1);
		$product = (new \app\common\logic\Cart())->getProductPricing($pid, $currencyid);
		$alloption = controller("home/Cart")->getOptions($pid, $currencyid, true);
		return jsonrule(["status" => 200, "msg" => "请求成功", "product" => $product, "option" => $alloption, "custom_fields" => $fields]);
	}
	/**
	 * @title 多产品--异步请求计算总价
	 * @description 接口说明:多产品--异步请求计算总价
	 * @param .name:pid[] type:string require:1 default: other: desc:产品id（数组）所有参数必传,值可以为空
	 * @param .name:billingcycle[] type:string require: default:1 other: desc:周期名称(比如：day、one time、ontrial、monthly)
	 * @param .name:configoption[0][配置项ID] type:string require: default:1 other: desc:配置子项ID(或者数量)后端根据配置项ID的类型判断是子项ID还是数量！
	 * @param .name:price_override[] type:int require: default:1 other: desc:内部价格(首付价格)
	 * @param .name:price_override_renew[] type:int require: default:1 other: desc:内部价格(续费价格)
	 * @param .name:qty[] type:int require: default:1 other: desc:产品数量
	 * @param .name:uid type:int require:0 default: other: desc:用户id
	 * @param .name:customfield[0][自定义字段ID] type:int require:0 default: other: desc:值
	 * @param .name:code type:int require:0 default: other: desc:优惠码（非必传参数,选了传code字符串）
	 * @return currency:货币信息
	 * @return credit:客户余额
	 * @return products:产品信息@
	 * @products  name:名称
	 * @products  billingcycle:周期
	 * @products  product_setup_fee:产品初装费
	 * @products  product_price:产品价格
	 * @products  product_price_total_recurring:循环周期价格
	 * @products  child:配置项+子项+价格@
	 * @child  option_name:配置项名称
	 * @child  suboption_name:子项名称
	 * @child  suboption_setup_fee:子项初装费
	 * @child  suboption_price:子项价格
	 * @child  suboption_price_total:子项总价
	 * @child  qty:数量(拉条的数量，前端需要判断是否有此值)
	 * @return subtotal:小计
	 * @return discount:优惠折扣
	 * @return total:总计
	 * @author wyh
	 * @url /admin/get_total
	 * @method POST
	 */
	public function getMultiTotal()
	{
		$params = $this->request->only(["pid", "billingcycle", "configoption", "price_override", "price_override_renew", "qty", "uid", "customfield", "code"]);
		$cart = new \app\common\logic\Cart();
		$res = [];
		$res["status"] = 200;
		$res["msg"] = lang("SUCCESS MESSAGE");
		$uid = intval($params["uid"] ?? 0);
		$client = \App\Support\ThinkDbBridge::name("clients")->field("credit")->where("id", $uid)->find();
		if (!$client) {
			return jsonrule(["status" => 400, "msg" => lang("用户不存在")]);
		}
		$credit = $client["credit"];
		if ($credit > 0) {
			$res["credit"] = $credit;
		}
		$currencyid = priorityCurrency($uid);
		$currency_client = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix,rate")->where("id", $currencyid)->find();
		$res["currency"] = $currency_client;
		$rate = 1;
		$pids = $params["pid"] ?? [];
		// qs omits empty arrays and unfilled prices; keep the original product indexes.
		$billingcycles = is_array($params["billingcycle"] ?? null) ? $params["billingcycle"] : [];
		$price_overrides = is_array($params["price_override"] ?? null) ? $params["price_override"] : [];
		$price_override_renews = is_array($params["price_override_renew"] ?? null) ? $params["price_override_renew"] : [];
		$configoption = is_array($params["configoption"] ?? null) ? $params["configoption"] : [];
		$qtys = is_array($params["qty"] ?? null) ? $params["qty"] : [];
		$promo_code = trim((string) ($params["code"] ?? ""));
		$billing_cycle = config("billing_cycle");
		$total = $discount = $saleproduct = $subtotal = 0;
		$one_time = false;
		$promo = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $promo_code)->find();
		bcscale(2);
		if (!is_array($pids) || empty($pids)) {
			return jsonrule(["status" => 400, "msg" => lang("参数错误")]);
		}
		foreach ($pids as $kp => $pid) {
			$price_override = is_numeric($price_overrides[$kp] ?? null) ? $price_overrides[$kp] : null;
			$price_override_renew = is_numeric($price_override_renews[$kp] ?? null) ? $price_override_renews[$kp] : null;
			$products = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->select()->toArray();
			if (empty($products)) {
				return jsonrule(["status" => 400, "msg" => lang("产品不存在")]);
			}
			$current_product_price_total = 0;
			$billingcycle = $billingcycles[$kp] ?? "";
			$qty = ($qtys[$kp] ?? 0) ?: 1;
			// Custom fields are persisted against the new host ID in save(), not while quoting.
			$all_option = $product_filter = [];
			$format_zero = number_format(0, 2);
			if (!is_string($billingcycle) || !array_key_exists($billingcycle, $billing_cycle)) {
				return jsonrule(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
			}
			$setupfeecycle = $cart->changeCycleToupfee($billingcycle);
			$product = $billingcycle == "free" ? $products[0] : \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.name,a.pay_type,b.*,a.api_type,a.upstream_version,a.upstream_price_type,a.upstream_price_value")->leftJoin("pricing b", "a.id = b.relid")->where("a.id", $pid)->where("b.type", "product")->where("b.currency", $currencyid)->find();
			if ($billingcycle != "free" && (!isset($product[$billingcycle]) || $product[$billingcycle] < 0)) {
				return jsonrule(["status" => 400, "msg" => "请配置产品'" . $products[0]["name"] . "'在货币'" . $currency_client["code"] . "'下的价格"]);
			}
			$product_filter["name"] = $product["name"];
			$product_filter["billingcycle"] = $billingcycle;
			$product_filter["billingcycle_zh"] = $billing_cycle[$billingcycle];
			$product_filter["qty"] = $qty;
			$price_setup = $price_override > 0 ? $format_zero : bcsub($billingcycle == "free" ? number_format(0, 2) : ($product[$setupfeecycle] > 0 ? $product[$setupfeecycle] * $rate : number_format(0, 2)), 0, 2);
			$price_cycle = $price_override > 0 ? bcsub($price_override, 0, 2) * $rate : bcsub($billingcycle == "free" ? number_format(0, 2) : ($product[$billingcycle] > 0 ? $product[$billingcycle] * $rate : number_format(0, 2)), 0, 2);
			if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
				$price_setup = bcmul($price_setup, $product["upstream_price_value"]) / 100;
				$price_cycle = bcmul($price_cycle, $product["upstream_price_value"]) / 100;
			}
			$product_filter["product_setup_fee"] = $price_setup;
			$product_filter["product_price"] = $price_cycle;
			$product_base_sale = bcadd($price_setup, $price_cycle);
			$product_base_sale_setupfee = $price_setup;
			$product_base_sale_price = $price_cycle;
			$product_rebate_price = $price_cycle;
			$product_rebate_setupfee = $price_setup;
			$edition = getEdition();
			$configoptions_base_sale = [];
			$config_base_sale_setupfee = 0;
			foreach ($configoption as $k => $v) {
				if ($k == $kp) {
					foreach (is_array($v) ? $v : [] as $kk => $vv) {
						$option_types = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $kk)->field("option_type,is_discount")->find();
						$option_type = $option_types["option_type"];
						if ($option_type) {
							$option_filter = [];
							if (!judgeQuantity($option_type)) {
								$config_base_sale = 0;
								$config_base_sale_setupfee = 0;
								$option = \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("pcos")->field("pcos.id,pcos.option_name as suboption_name,pco.option_type,pco.option_name as option_name,pco.is_discount,pco.id as oid,pco.is_rebate")->leftJoin("product_config_options pco", "pco.id = pcos.config_id")->where("pcos.id", $vv)->where("pcos.config_id", $kk)->find();
								if (!$option) {
									active_log(sprintf($this->lang["Order_admin_getMultiTotal_fail"], $uid, lang("ERROR_OPERATE")), $uid);
									return jsonrule(["status" => 400, "msg" => lang("ERROR_OPERATE")]);
								} else {
									$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $option["id"])->find();
									if ($billingcycle != "free" && !isset($pricing[$billingcycle])) {
										return jsonrule(["status" => 400, "msg" => "请配置配置项'" . $option["suboption_name"] . "'在货币'" . $currency_client["code"] . "'下的价格"]);
									}
									$optionname = $option["option_name"];
									$optionprice = $billingcycle == "free" || $pricing[$billingcycle] <= 0 ? 0 : $pricing[$billingcycle];
									$optionupfee = $billingcycle == "free" || $pricing[$setupfeecycle] <= 0 ? 0 : $pricing[$setupfeecycle];
									if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
										$optionprice = bcmul($optionprice, $product["upstream_price_value"]) / 100;
										$optionupfee = bcmul($optionupfee, $product["upstream_price_value"]) / 100;
									}
									$suboptionname = $option["suboption_name"];
									$option_filter["option_name"] = (explode("|", $optionname)[1] ?? "") ?: $optionname;
									$option_filter["suboption_name"] = $suboptionname_deal = (explode("|", $suboptionname)[1] ?? "") ?: $suboptionname;
									if (in_array($suboptionname_deal, $this->allowSystem)) {
										$option_filter["suboption_name"] = implode(" ", explode("^", $suboptionname_deal));
									}
									$option_filter["suboption_setup_fee"] = $optionupfee = is_numeric($price_override) && $price_override >= 0 ? $format_zero : bcsub($optionupfee, 0, 2) * $rate;
									$option_filter["suboption_price"] = $optionprice = is_numeric($price_override) && $price_override >= 0 ? $format_zero : bcsub($optionprice, 0, 2) * $rate;
									$all_option[] = $option_filter;
									$price_setup = bcadd($price_setup, $optionupfee);
									$price_cycle = bcadd($price_cycle, $optionprice);
									$config_base_sale += $optionupfee + $optionprice;
									$config_base_sale_setupfee = $optionupfee > 0 ? $optionupfee : 0;
									$configoptions_base_sale[] = ["config_base_sale" => $config_base_sale, "config_base_sale_setupfee" => $config_base_sale_setupfee, "is_discount" => $option["is_discount"], "id" => $option["oid"], "is_rebate" => $option["is_rebate"]];
								}
							} else {
								$options = \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("pcos")->field("pco.id as oid,pcos.id,pcos.option_name as suboption_name,pcos.qty_minimum,pcos.qty_maximum,pco.option_type,pco.option_name as option_name,pco.qty_minimum as min,pco.qty_maximum as max,pco.is_discount,pco.is_rebate")->leftJoin("product_config_options pco", "pco.id = pcos.config_id")->where("pcos.config_id", $kk)->select()->toArray();
								if (!empty($options[0])) {
									foreach ($options as $option) {
										$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("currency", $currencyid)->where("relid", $option["id"])->find();
										$min = $option["qty_minimum"];
										$max = $option["qty_maximum"];
										if ($vv > 0 && $option["min"] <= $vv && $vv <= $option["max"] && $min <= $vv && $vv <= $max) {
											if ($billingcycle != "free" && !isset($pricing[$billingcycle])) {
												return jsonrule(["status" => 400, "msg" => "请配置配置项'" . $option["suboption_name"] . "'在货币'" . $currency_client["code"] . "'下的价格"]);
											}
											$optionprice = $billingcycle == "free" || $pricing[$billingcycle] <= 0 ? 0 : $pricing[$billingcycle] * $vv;
											$optionupfee = $billingcycle == "free" || $pricing[$setupfeecycle] <= 0 ? 0 : $pricing[$setupfeecycle];
											if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
												$optionprice = bcmul($optionprice, $product["upstream_price_value"]) / 100;
												$optionupfee = bcmul($optionupfee, $product["upstream_price_value"]) / 100;
											}
											if ($billingcycle != "free" && judgeQuantityStage($option_type)) {
												$sum = quantityStagePrice($kk, $currencyid, $vv, $billingcycle);
												$optionprice = $sum[0];
												$optionupfee = $sum[1];
											}
											$suboptionname = $option["suboption_name"];
											$optionname = $option["option_name"];
											$option_filter["option_name"] = (explode("|", $optionname)[1] ?? "") ?: $optionname;
											$option_filter["suboption_name"] = (explode("|", $suboptionname)[1] ?? "") ?: $suboptionname;
											$option_filter["suboption_setup_fee"] = $optionupfee = is_numeric($price_override) && $price_override >= 0 ? $format_zero : bcsub($optionupfee, 0, 2) * $rate;
											$option_filter["suboption_price"] = $optionprice = is_numeric($price_override) && $price_override >= 0 ? $format_zero : bcsub($optionprice, 0, 2) * $rate;
											$option_filter["qty"] = $vv;
											$all_option[] = $option_filter;
											if (judgeQuantityStage($option_type)) {
												$price_cycle = bcadd($price_cycle, $optionprice);
												$price_setup = bcadd($price_setup, $optionupfee);
												$config_base_sale = $optionprice + $optionupfee;
												$config_base_sale_setupfee = $optionupfee;
											} else {
												$price_setup = bcadd($price_setup, $optionupfee);
												$price_cycle = bcadd($price_cycle, bcmul($optionprice, 1));
												$config_base_sale = $optionupfee + bcmul($optionprice, 1);
												$config_base_sale_setupfee = $optionupfee;
											}
											$configoptions_base_sale[] = ["config_base_sale" => $config_base_sale, "config_base_sale_setupfee" => $config_base_sale_setupfee, "is_discount" => $option["is_discount"], "id" => $option["oid"], "is_rebate" => $option["is_rebate"]];
											break;
										}
									}
								} else {
									active_log(sprintf($this->lang["Order_admin_getMultiTotal_fail"], $uid, lang("ERROR_OPERATE")), $uid);
									return jsonrule(["status" => 400, "msg" => lang("ERROR_OPERATE")]);
								}
							}
						}
					}
				}
			}
			if ($product["api_type"] == "zjmf_api" && $product["upstream_version"] > 0 && $product["upstream_price_type"] == "percent") {
				$product_base_sale = bcmul($product_base_sale, $product["upstream_price_value"]) / 100;
				$config_base_sale_setupfee = bcmul($config_base_sale_setupfee, $product["upstream_price_value"]) / 100;
				$product_base_sale_price = $product_base_sale - $config_base_sale_setupfee;
				foreach ($configoptions_base_sale as &$m) {
					$m["config_base_sale"] = bcmul($m["config_base_sale"], $product["upstream_price_value"]) / 100;
					$m["config_base_sale_setupfee"] = bcmul($m["config_base_sale_setupfee"], $product["upstream_price_value"]) / 100;
				}
				$product_rebate_price = bcmul($product_rebate_price, $product["upstream_price_value"]) / 100;
				$product_rebate_setupfee = bcmul($product_rebate_setupfee, $product["upstream_price_value"]) / 100;
			}
			$product_total_price = bcadd($price_setup, $price_cycle);
			if ($product_total_price < 0) {
				$product_total_price = 0;
			}
			$flag = getSaleProductUser($pid, $uid);
			if ($flag && $price_override <= 0 && $product_total_price > 0) {
				$config_total = 0;
				$config_total_setupfee = 0;
				$config_total_price = 0;
				$fixed_discount = null;
				if ($flag["type"] == 1) {
					$bates = $flag["bates"];
					$product_base_sale = bcmul($bates / 100, $product_base_sale);
					$product_base_sale_setupfee = bcmul($bates / 100, $product_base_sale_setupfee);
					$product_base_sale_price = $product_base_sale - $product_base_sale_setupfee;
					foreach ($configoptions_base_sale as &$mm) {
						if ($mm["is_rebate"] || !$edition) {
							$mm["config_base_sale"] = bcmul($bates / 100, $mm["config_base_sale"]);
							$mm["config_base_sale_setupfee"] = bcmul($bates / 100, $mm["config_base_sale_setupfee"]);
						}
						$config_total += $mm["config_base_sale"];
						$config_total_setupfee += $mm["config_base_sale_setupfee"];
						$config_total_price += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
					}
				} elseif ($flag["type"] == 2) {
					[$fixed_discount, $remaining_fraction] = $this->fixedClientDiscount($flag["bates"], $product_total_price, $configoptions_base_sale, $edition);
					$product_base_sale *= $remaining_fraction;
					$product_base_sale_setupfee *= $remaining_fraction;
					$product_base_sale_price = $product_base_sale - $product_base_sale_setupfee;
					foreach ($configoptions_base_sale as &$mm) {
						if ($mm["is_rebate"] || !$edition) {
							$mm["config_base_sale"] *= $remaining_fraction;
							$mm["config_base_sale_setupfee"] *= $remaining_fraction;
						}
						$config_total += $mm["config_base_sale"];
						$config_total_setupfee += $mm["config_base_sale_setupfee"];
						$config_total_price += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
					}
				}
				$product_total_price_sale = $fixed_discount === null
					? bcadd($product_base_sale, $config_total)
					: bcsub($product_total_price, $fixed_discount, 2);
				$product_total_price_sale_setupfee = bcadd($product_base_sale_setupfee, $config_total_setupfee);
				$product_total_price_sale_price = bcadd($product_base_sale_price, $config_total_price);
				$total = $total + $product_total_price_sale * $qty;
			} else {
				$product_total_price_sale = $product_total_price;
				$product_total_price_sale_setupfee = $price_setup;
				$product_total_price_sale_price = $price_cycle;
				$total = bcadd($total, $product_total_price_sale * $qty);
			}
			if (is_numeric($price_override_renew) && $price_override_renew >= 0) {
				$current_product_price_total += $price_override_renew;
			} else {
				$current_product_price_total += $product_total_price_sale_price * $rate;
			}
			if (!empty($promo) && $product_total_price_sale > 0 && $price_override <= 0 && !$one_time) {
				$discount_recurring = 0;
				if ($promo["type"] == "percent") {
					$promo_value = $promo["value"] > 100 ? 100 : ($promo["value"] > 0 ? $promo["value"] : 0);
					$discount_pricing = $discount_recurring = 0;
					$discount_pricing += $product_base_sale * (1 - $promo_value / 100);
					$discount_recurring += $product_base_sale_price * (1 - $promo_value / 100);
					foreach ($configoptions_base_sale as $h) {
						if ($h["is_discount"] == 1) {
							$discount_pricing += $h["config_base_sale"] * (1 - $promo_value / 100);
							$discount_recurring += ($h["config_base_sale"] - $h["config_base_sale_setupfee"]) * (1 - $promo_value / 100);
						}
					}
				} elseif ($promo["type"] == "fixed") {
					$discount_pricing = $product_total_price_sale < $promo["value"] ? $product_total_price_sale : $promo["value"];
				} elseif ($promo["type"] == "override") {
					if ($product_total_price_sale < $promo["value"]) {
						$discount_pricing = $product_total_price_sale;
					} else {
						$discount_pricing = $product_total_price_sale - $promo["value"];
					}
				} elseif ($promo["type"] == "free") {
					$discount_pricing = $product_total_price_sale_setupfee;
				} else {
					$discount_pricing = 0;
				}
				$discount_pricing = $this->discountAmount($discount_pricing, $product_total_price_sale);
				if ($discount_pricing > 0) {
					if ($discount_recurring > 0 && $promo["recurring"] > 0) {
						$current_product_price_total = bcsub($current_product_price_total, $this->discountAmount($discount_recurring, $current_product_price_total), 2);
					}
					$one_time = $promo["one_time"] == 1;
					$line_discount = bcmul($discount_pricing, $one_time ? 1 : $qty, 2);
					$discount = bcadd($discount, $line_discount, 2);
					$total = bcsub($total, $line_discount, 2);
				}
			}
			$product_filter["product_price_total_recurring"] = bcsub($current_product_price_total * $rate, 0, 2);
			$product_filter["child"] = $all_option;
			$res["products"][] = $product_filter;
			$subtotal += $product_total_price * $qty * $rate;
			$saleproduct += ($product_total_price - $product_total_price_sale) * $qty;
		}
		$res["subtotal"] = $subtotal > 0 ? bcsub($subtotal, 0, 2) : bcsub(0, 0, 2);
		$res["discount"] = $discount > 0 ? bcsub($discount, 0, 2) : bcsub(0, 0, 2);
		$res["saleproducts"] = $saleproduct > 0 ? bcsub($saleproduct, 0, 2) : bcsub(0, 0, 2);
		$res["total"] = $total > 0 ? bcsub($total, 0, 2) : bcsub(0, 0, 2);
		return jsonrule($res);
	}

	private function discountAmount(int|float|string $amount, int|float|string $maximum): string
	{
		$limited = max(0, min($amount, $maximum));
		return bcadd(is_float($limited) ? sprintf("%.10F", $limited) : $limited, 0, 2);
	}

	private function fixedClientDiscount(int|float|string $amount, string $total, array $options, bool $edition): array
	{
		$eligible = $total;
		foreach ($options as $option) {
			if ($edition && !$option["is_rebate"]) {
				$eligible = bcsub($eligible, $option["config_base_sale"], 2);
			}
		}
		$discount = $this->discountAmount($amount, $eligible);
		$remaining_fraction = $eligible > 0 ? bcsub($eligible, $discount, 2) / $eligible : 1;
		return [$discount, $remaining_fraction];
	}
	/**
	 * @title 获取用户
	 * @description 接口说明:获取用户
	 * @param .name:username type:int require:0  other: desc:用户名
	 * @throws
	 * @author lgd
	 * @url /admin/order/getclients
	 * @method get
	 */
	public function getClients()
	{
		$params = $this->request->param();
		$username = $params["username"];
		$where = [];
		if ($this->user["id"] != 1 && $this->user["is_sale"]) {
			$where[] = ["id", "in", $this->str];
		}
		$clents = (new \app\common\model\ClientModel())->checkclient($username, $where);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $clents]);
	}
	/**
	 * @title 提交订单
	 * @description 接口说明:前端json格式传递数据
	 * @param .name:uid type:int require:1  other: desc:用户id
	 * @param .name:payment type:string require:1  other: desc:支付方式
	 * @param .name:promo_code type:string require:0  other: desc:优惠码
	 * @param .name:status type:string require:0  other: desc:订单状态
	 * @param .name:adminorderconf type:string require:0  other: desc:确认订单
	 * @param .name:admingenerateinvoice type:string require:0  other: desc:生成账单
	 * @param .name:adminsendinvoice type:string require:0  other: desc:发送邮件
	 * @param .name:use_credit type:int require:0  other: desc:使用余额(1or0)
	 *
	 * @param .name:ops{} type:string require:1  other: desc:产品配置
	 * @param .name:pid type:string require:1  other: desc:产品ID
	 * @param .name:billingcycle type:string require:1  other: desc:付款周期
	 * @param .name:qty type:int require:0  other: desc:产品数量
	 * @param .name:interior_price type:int require:0  other: desc:内部价格(首付价格)
	 * @param .name:interior_price_renew type:int require:0  other: desc:内部价格(续费价格)
	 * @param .name:configoptions type:int require:0  other: desc:配置项+子项ID或数量的json对象
	 * @return .status:
	 * @throws
	 * @author 上官
	 * @url admin/order/create
	 * @method post
	 */
	public function save()
	{
		$param = request()->only(["ops", "uid", "promo_code", "payment", "use_credit", "status", "adminorderconf", "admingenerateinvoice", "adminsendinvoice"]);
		$uid = $param["uid"];
		$user_info = db("clients")->where("id", $uid)->find();
		if (!$user_info) {
			return jsonrule(["status" => 400, "msg" => lang("用户不存在")]);
		}
		$payment = $param["payment"];
		if (!in_array($payment, array_column(gateway_list(), "name"))) {
			return jsonrule(["status" => 400, "msg" => lang("支付方式无效")]);
		}
		if (!empty($param["promo_code"])) {
			$promo = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $param["promo_code"])->find();
			if (empty($promo)) {
				return jsonrule(["status" => 400, "msg" => lang("优惠码不存在")]);
			}
		}
		$status = $param["status"];
		if (!in_array($status, array_keys(config("domainstatus")))) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态错误")]);
		}
		$reserveStock = in_array($status, ["Pending", "Active", "Suspended"], true);
		if (empty($param["ops"][0])) {
			return jsonrule(["status" => 400, "msg" => lang("未选择产品")]);
		}
		$currency = priorityCurrency($uid);
		$total = 0;
		$promo_used = 0;
		$one_time = false;
		$price_type = config("price_type");
		bcscale(2);
		$all_product_pay_type = [];
		foreach ($param["ops"] as $k => $v) {
			$checkProcut = (new \app\common\model\ProductModel())->checkProductPrice($v["pid"], $v["billingcycle"], $currency);
			if (!$checkProcut) {
				return jsonrule(["status" => 400, "msg" => lang("错误的购买周期")]);
			}
			$qty = filter_var($v["qty"] ?: 1, FILTER_VALIDATE_INT);
			if (!$qty || $qty < 0) {
				return jsonrule(["status" => 400, "msg" => "产品数量必须为正整数"]);
			}
			if ($v["billingcycle"] == "free") {
				$product = db("products")->where("id", $v["pid"])->find();
			} else {
				$product_price_type = $price_type[$v["billingcycle"]];
				if (empty($product_price_type)) {
					$result["status"] = 400;
					$result["msg"] = "错误的购买周期";
					return jsonrule($result);
				}
				$product_price_field = "b." . implode(",b.", $product_price_type);
				$product = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.*," . $product_price_field)->leftJoin("pricing b", "b.type=\"product\" and a.id=b.relid and currency=" . $currency)->where("a.id", $v["pid"])->find();
			}
			if (empty($product)) {
				$result["status"] = 400;
				$result["msg"] = lang("产品不存在");
				return jsonrule($result);
			}
			if (!judgeOntrialNum($v["pid"], $uid, $qty, true) && $v["billingcycle"] == "ontrial") {
				return jsonrule(["status" => 400, "msg" => lang("CART_ONTRIAL_NUM", [$product["name"]])]);
			}
			$pay_type = json_decode($product["pay_type"], true);
			if (!empty($pay_type["pay_ontrial_condition"]) && $v["billingcycle"] == "ontrial") {
				$one_error = $this->checkProduct($pay_type["pay_ontrial_condition"], $uid) ?? [];
				if (!empty($one_error)) {
					$product_error[] = "产品" . $product["name"] . ",试用需要" . implode(",", $one_error);
				}
			}
			if (!empty($product_error)) {
				continue;
			}
			if (!empty($product["retired"])) {
				$result["status"] = 400;
				$result["msg"] = "产品" . $product["name"] . "已下架";
				return jsonrule($result);
			}
			if ($reserveStock && !empty($product["stock_control"]) && $product["qty"] < $qty) {
				$result["status"] = 400;
				$result["msg"] = "产品" . $product["name"] . "库存不足";
				return jsonrule($result);
			}
			$nextduedate = time();
			$customfields = db("customfields")->where("relid", $v["pid"])->where("type", "product")->order("sortorder", "asc")->select()->toArray();
			$_products = \App\Support\ThinkDbBridge::name("products")->field("server_group as gid")->where("id", $v["pid"])->find();
			$server = [];
			if ($_products) {
				$server = getServesId($_products["gid"]);
			}
			$serverid = $server["id"] ?: 0;
			$all_product_pay_type[] = $pay_type["pay_type"];
			$item_desc = [];
			if ($pay_type["pay_type"] == "free") {
				$v["billingcycle"] = "free";
				$product_item = ["uid" => $uid, "productid" => $v["pid"], "serverid" => $serverid ?? 0, "regdate" => time(), "payment" => $payment, "firstpaymentamount" => 0, "amount" => 0, "billingcycle" => $v["billingcycle"], "domainstatus" => $status, "create_time" => time(), "qty" => $qty, "auto_terminate_reason" => "", "product_config" => [], "customfields" => [], "dcim_os" => array_keys($v["os"] ?? [])[0] ?? 0, "os" => array_values($v["os"] ?? [])[0] ?? "", "host" => $v["host"] ?? "", "password" => $v["password"] ?? ""];
				$item_desc[] = $product["name"] . " (" . date("Y-m-d H", time()) . " - ) ";
				foreach ($customfields as $ck => $cv) {
					if (isset($v["customfield"][$cv["id"]])) {
						$product_item["customfields"][] = ["fieldid" => $cv["id"], "value" => $v["customfield"][$cv["id"]]];
					}
				}
				$config_price = model("Product")->getConfigOptionsPrice($v["pid"], $currency, $product_price_type);
				if (!empty($v["configoptions"])) {
					foreach ($config_price as $kkk => $vvv) {
						if (isset($v["configoptions"][$vvv["id"]])) {
							if (judgeOs($vvv["option_type"])) {
								$configoptions_logic = new \app\common\logic\ConfigOptions();
								$os = $configoptions_logic->getOs($vvv["id"], $v["configoptions"][$vvv["id"]]);
								$product_item["os"] = $os["os"] ?? "";
								$product_item["os_url"] = $os["os_url"] ?? "";
							}
							if (judgeQuantity($vvv["option_type"])) {
								if ($v["configoptions"][$vvv["id"]] < $vvv["qty_minimum"]) {
									$v["configoptions"][$vvv["id"]] = $vvv["qty_minimum"];
								}
								if ($v["configoptions"][$vvv["id"]] > $vvv["qty_maximum"]) {
									$v["configoptions"][$vvv["id"]] = $vvv["qty_minimum"];
								}
								$sub_id = 0;
								foreach ($vvv["sub"] as $kkkk => $vvvv) {
									if ($sub_id == 0) {
										$sub_id = $kkkk;
									}
									if ($v["configoptions"][$vvv["id"]] >= $vvvv["qty_minimum"] && $v["configoptions"][$vvv["id"]] <= $vvvv["qty_maximum"]) {
										$sub_id = $kkkk;
										break;
									}
								}
								if ($sub_id > 0) {
									$product_item["product_config"][] = ["configid" => $vvv["id"], "optionid" => $sub_id, "qty" => $v["configoptions"][$vvv["id"]]];
								}
							} else {
								if (isset($vvv["sub"][$v["configoptions"][$vvv["id"]]])) {
									$product_item["product_config"][] = ["configid" => $vvv["id"], "optionid" => $v["configoptions"][$vvv["id"]], "qty" => 0];
								}
							}
						}
					}
				}
				$product_items[] = $product_item;
			} else {
				if (is_numeric($product[$v["billingcycle"]]) && $product[$v["billingcycle"]] == -1) {
					$result["status"] = 400;
					$result["msg"] = "错误的购买周期";
					return jsonrule($result);
				}
				$product_item = ["uid" => $uid, "productid" => $v["pid"], "serverid" => $serverid ?? 0, "regdate" => time(), "payment" => $payment, "billingcycle" => $v["billingcycle"], "nextduedate" => $nextduedate, "nextinvoicedate" => $nextduedate, "domainstatus" => $status, "create_time" => time(), "qty" => $qty, "auto_terminate_reason" => "", "invoices_items" => [], "product_config" => [], "customfields" => [], "dcim_os" => array_keys($v["os"] ?? [])[0] ?? 0, "os" => array_values($v["os"] ?? [])[0] ?? "", "host" => $v["host"] ?? "", "password" => $v["password"] ?? ""];
				$item_desc = $item_desc_home = [];
				if ($pay_type["pay_type"] == "onetime") {
					$item_desc[] = $item_desc_home[] = $product["name"];
				} else {
					$next_time = getNextTime($v["billingcycle"], $pay_type["pay_" . $v["billingcycle"] . "_cycle"], 0, $pay_type["pay_ontrial_cycle_type"] ?: "day");
					$item_desc[] = $item_desc_home[] = $product["name"] . " (" . date("Y-m-d H", time()) . " - " . date("Y-m-d H", $next_time) . ") ";
				}
				foreach ($customfields as $ck => $cv) {
					if (isset($v["customfield"][$cv["id"]])) {
						$product_item["customfields"][] = ["fieldid" => $cv["id"], "value" => $v["customfield"][$cv["id"]]];
					}
				}
				$price_setup = $product[$product_price_type[1]];
				$price_cycle = $product[$product_price_type[0]];
				$product_base_sale = $product[$product_price_type[1]] + $product[$product_price_type[0]];
				$product_base_sale_setupfee = $product[$product_price_type[1]];
				$product_base_sale_price = $product[$product_price_type[0]];
				$product_rebate_price = $product[$product_price_type[0]];
				$product_rebate_setupfee = $product[$product_price_type[1]];
				$edition = getEdition();
				$config_price = model("Product")->getConfigOptionsPrice($v["pid"], $currency, $product_price_type);
				$configoptions_base_sale = [];
				if (!empty($v["configoptions"])) {
					foreach ($config_price as $kkk => $vvv) {
						if (isset($v["configoptions"][$vvv["id"]])) {
							if (judgeOs($vvv["option_type"])) {
								$configoptions_logic = new \app\common\logic\ConfigOptions();
								$os = $configoptions_logic->getOs($vvv["id"], $v["configoptions"][$vvv["id"]]);
								$product_item["os"] = $os["os"] ?? "";
								$product_item["os_url"] = $os["os_url"] ?? "";
							}
							if (strpos($vvv["option_name"], "|") !== false) {
								$item_desc_name = substr($vvv["option_name"], strpos($vvv["option_name"], "|"));
							} else {
								$item_desc_name = $vvv["option_name"];
							}
							if (judgeQuantity($vvv["option_type"])) {
								if ($v["configoptions"][$vvv["id"]] < $vvv["qty_minimum"]) {
									$v["configoptions"][$vvv["id"]] = $vvv["qty_minimum"];
								}
								if ($v["configoptions"][$vvv["id"]] > $vvv["qty_maximum"]) {
									$v["configoptions"][$vvv["id"]] = $vvv["qty_minimum"];
								}
								$sub_price_setup = 0;
								$sub_price_cycle = 0;
								$config_base_sale = 0;
								$config_base_sale_setupfee = 0;
								$sub_id = 0;
								foreach ($vvv["sub"] as $kkkk => $vvvv) {
									if ($sub_price_setup === "") {
										$sub_id = $kkkk;
										$sub_price_setup = $vvvv["price_setup"];
										$sub_price_cycle = $vvvv["price_cycle"];
									}
									if ($v["configoptions"][$vvv["id"]] >= $vvvv["qty_minimum"] && $v["configoptions"][$vvv["id"]] <= $vvvv["qty_maximum"]) {
										$sub_price_setup = $vvvv["price_setup"];
										$sub_price_cycle = $vvvv["price_cycle"];
										$sub_id = $kkkk;
										break;
									}
								}
								if ($sub_id > 0) {
									$item_desc_name .= ": " . $v["configoptions"][$vvv["id"]];
									$sub_price_setup = $sub_price_setup < 0 ? 0 : $sub_price_setup;
									$sub_price_cycle = $sub_price_cycle < 0 ? 0 : $sub_price_cycle;
									if ($vvv["hidden"] != 1) {
										if (judgeQuantityStage($vvv["option_type"])) {
											$sum = quantityStagePrice($vvv["id"], $currency, $v["configoptions"][$vvv["id"]], $v["billingcycle"]);
											$price_cycle = bcadd($price_cycle, $sum[0]);
											$price_setup = bcadd($price_setup, $sum[1]);
											$config_base_sale = $sum[0] + $sum[1];
											$config_base_sale_setupfee = $sum[1];
										} else {
											if (intval($v["configoptions"][$vvv["id"]]) > 0) {
												$price_setup = bcadd($price_setup, $sub_price_setup);
											}
											$price_cycle = bcadd($price_cycle, bcmul($sub_price_cycle, $v["configoptions"][$vvv["id"]]));
											$config_base_sale = (intval($v["configoptions"][$vvv["id"]]) > 0 ? $sub_price_setup : 0) + bcmul($sub_price_cycle, $v["configoptions"][$vvv["id"]]);
											$config_base_sale_setupfee = intval($v["configoptions"][$vvv["id"]]) > 0 ? $sub_price_setup : 0;
										}
									}
									$product_item["product_config"][] = ["configid" => $vvv["id"], "optionid" => $sub_id, "qty" => $v["configoptions"][$vvv["id"]]];
								}
								$configoptions_base_sale[] = ["config_base_sale" => $config_base_sale, "config_base_sale_setupfee" => $config_base_sale_setupfee, "is_discount" => $vvv["is_discount"], "id" => $vvv["id"], "is_rebate" => $vvv["is_rebate"]];
							} else {
								$config_base_sale = 0;
								$config_base_sale_setupfee = 0;
								if (isset($vvv["sub"][$v["configoptions"][$vvv["id"]]])) {
									if ($vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_setup"] > 0 && $vvv["hidden"] != 1) {
										$price_setup = bcadd($price_setup, $vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_setup"]);
										$config_base_sale += $vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_setup"];
										$config_base_sale_setupfee = $vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_setup"];
									}
									if ($vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_cycle"] > 0 && $vvv["hidden"] != 1) {
										$price_cycle = bcadd($price_cycle, $vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_cycle"]);
										$config_base_sale += $vvv["sub"][$v["configoptions"][$vvv["id"]]]["price_cycle"];
									}
									if (strpos($vvv["sub"][$v["configoptions"][$vvv["id"]]]["option_name"], "|") !== false) {
										$item_desc_name .= ": " . substr($vvv["sub"][$v["configoptions"][$vvv["id"]]]["option_name"], strpos($vvv["sub"][$v["configoptions"][$vvv["id"]]]["option_name"], "|"));
									} else {
										$item_desc_name .= $vvv["sub"][$v["configoptions"][$vvv["id"]]]["option_name"];
									}
									$product_item["product_config"][] = ["configid" => $vvv["id"], "optionid" => $v["configoptions"][$vvv["id"]], "qty" => 0];
									$configoptions_base_sale[] = ["config_base_sale" => $config_base_sale, "config_base_sale_setupfee" => $config_base_sale_setupfee, "is_discount" => $vvv["is_discount"], "id" => $vvv["id"], "is_rebate" => $vvv["is_rebate"]];
								}
							}
							$item_desc_name = str_replace("|", " ", $item_desc_name);
							if (empty($vvv["hidden"])) {
								$item_desc_home[] = $item_desc_name;
							}
							$item_desc[] = $item_desc_name;
						}
					}
				}
				if ($product["api_type"] == "zjmf_api" && $product["upstream_pid"] > 0 && $product["upstream_price_type"] == "percent") {
					$price_setup = bcmul($price_setup, $product["upstream_price_value"]) / 100;
					$price_cycle = bcmul($price_cycle, $product["upstream_price_value"]) / 100;
					$product_base_sale = bcmul($product_base_sale, $product["upstream_price_value"]) / 100;
					$config_base_sale_setupfee = bcmul($config_base_sale_setupfee, $product["upstream_price_value"]) / 100;
					$product_base_sale_price = $product_base_sale - $config_base_sale_setupfee;
					foreach ($configoptions_base_sale as &$m) {
						$m["config_base_sale"] = bcmul($m["config_base_sale"], $product["upstream_price_value"]) / 100;
						$m["config_base_sale_setupfee"] = bcmul($m["config_base_sale_setupfee"], $product["upstream_price_value"]) / 100;
					}
					$product_rebate_price = bcmul($product_rebate_price, $product["upstream_price_value"]) / 100;
					$product_rebate_setupfee = bcmul($product_rebate_setupfee, $product["upstream_price_value"]) / 100;
				}
				$product_total_price = bcadd($price_setup, $price_cycle);
				if ($product_total_price < 0) {
					$product_total_price = 0;
				}
				$is_interior_price = isset($v["interior_price"]) && is_numeric($v["interior_price"]) && $v["interior_price"] >= 0 ? true : false;
				if ($price_setup > 0) {
					if (!$is_interior_price) {
						$product_item["invoices_items"][] = ["uid" => $uid, "type" => "setup", "description" => "初装费", "description2" => "初装费", "amount" => $price_setup, "due_time" => $nextduedate, "payment" => $payment];
					}
				}
				$product_item["invoices_items"][] = ["uid" => $uid, "type" => "host", "description" => implode("\n", $item_desc), "description2" => implode("\n", $item_desc_home) ?? "", "amount" => $is_interior_price ? $v["interior_price"] : $price_cycle, "due_time" => $nextduedate, "payment" => $payment];
				$flag = getSaleProductUser($v["pid"], $uid);
				if ($flag && !$is_interior_price && $product_total_price > 0) {
					$config_total = 0;
					$config_total_setupfee = 0;
					$config_total_price = 0;
					$userdiscount = 0;
					$fixed_discount = null;
					if ($flag["type"] == 1) {
						$bates = $flag["bates"];
						$userdiscount += (1 - $bates / 100) * ($product_rebate_price + $product_rebate_setupfee);
						foreach ($configoptions_base_sale as &$mm) {
							if ($mm["is_rebate"] || !$edition) {
								$userdiscount += (1 - $bates / 100) * $mm["config_base_sale"];
								$mm["config_base_sale"] = bcmul($bates / 100, $mm["config_base_sale"]);
								$mm["config_base_sale_setupfee"] = bcmul($bates / 100, $mm["config_base_sale_setupfee"]);
							}
							$config_total += $mm["config_base_sale"];
							$config_total_setupfee += $mm["config_base_sale_setupfee"];
							$config_total_price += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
						}
						$product_base_sale = bcmul($bates / 100, $product_base_sale);
						$product_base_sale_setupfee = bcmul($bates / 100, $product_base_sale_setupfee);
						$product_base_sale_price = $product_base_sale - $product_base_sale_setupfee;
					} elseif ($flag["type"] == 2) {
						[$fixed_discount, $remaining_fraction] = $this->fixedClientDiscount($flag["bates"], $product_total_price, $configoptions_base_sale, $edition);
						$userdiscount = $fixed_discount;
						$product_base_sale *= $remaining_fraction;
						$product_base_sale_setupfee *= $remaining_fraction;
						$product_base_sale_price = $product_base_sale - $product_base_sale_setupfee;
						foreach ($configoptions_base_sale as &$mm) {
							if ($mm["is_rebate"] || !$edition) {
								$mm["config_base_sale"] *= $remaining_fraction;
								$mm["config_base_sale_setupfee"] *= $remaining_fraction;
							}
							$config_total += $mm["config_base_sale"];
							$config_total_setupfee += $mm["config_base_sale_setupfee"];
							$config_total_price += $mm["config_base_sale"] - $mm["config_base_sale_setupfee"];
						}
					}
					$userdiscount = $userdiscount > 0 ? $userdiscount : 0;
					$product_item["invoices_items"][] = ["uid" => $uid, "type" => "discount", "description" => "客戶折扣", "description2" => "客戶折扣", "amount" => "-" . $userdiscount, "due_time" => $nextduedate, "payment" => $payment];
					$product_item["flag"] = 1;
					$product_item["flag_cycle"] = $v["billingcycle"];
					$product_total_price_sale = $fixed_discount === null
						? bcadd($product_base_sale, $config_total)
						: bcsub($product_total_price, $fixed_discount, 2);
					$product_total_price_sale_setupfee = bcadd($product_base_sale_setupfee, $config_total_setupfee);
					$product_total_price_sale_price = bcadd($product_base_sale_price, $config_total_price);
					$total = $total + $product_total_price_sale * $qty;
				} else {
					if ($is_interior_price) {
						$product_total_price = $v["interior_price"];
					}
					$product_item["flag"] = 0;
					$product_item["flag_cycle"] = $v["billingcycle"];
					$product_total_price_sale = $product_total_price;
					$product_total_price_sale_setupfee = $price_setup;
					$product_total_price_sale_price = $price_cycle;
					$total = bcadd($total, $product_total_price * $qty);
				}
				$discount_pricing = 0;
				$product_item["promoid"] = 0;
				$renewal_override = isset($v["interior_price_renew"]) && floatval($v["interior_price_renew"]) >= 0;
				if (!empty($promo) && $product_total_price_sale > 0 && !$is_interior_price && !$one_time) {
					$discount_recurring = 0;
					if ($promo["type"] == "percent") {
						$promo_value = $promo["value"] > 100 ? 100 : ($promo["value"] > 0 ? $promo["value"] : 0);
						$discount_pricing = $discount_recurring = 0;
						$discount_pricing += $product_base_sale * (1 - $promo_value / 100);
						$discount_recurring += $product_base_sale_price * (1 - $promo_value / 100);
						foreach ($configoptions_base_sale as $h) {
							if ($h["is_discount"] == 1) {
								$discount_pricing += $h["config_base_sale"] * (1 - $promo_value / 100);
								$discount_recurring += ($h["config_base_sale"] - $h["config_base_sale_setupfee"]) * (1 - $promo_value / 100);
							}
						}
					} elseif ($promo["type"] == "fixed") {
						$discount_pricing = $product_total_price_sale < $promo["value"] ? $product_total_price_sale : $promo["value"];
					} elseif ($promo["type"] == "override") {
						if ($product_total_price_sale < $promo["value"]) {
							$discount_pricing = $product_total_price_sale;
						} else {
							$discount_pricing = $product_total_price_sale - $promo["value"];
						}
					} elseif ($promo["type"] == "free") {
						$discount_pricing = $product_total_price_sale_setupfee;
					} else {
						$discount_pricing = 0;
					}
					$discount_pricing = $this->discountAmount($discount_pricing, $product_total_price_sale);
					if ($discount_pricing > 0) {
						$one_time = $promo["one_time"] == 1;
						$uses = $one_time ? 1 : $qty;
						$promo_used += $uses;
						$total = bcsub($total, bcmul($discount_pricing, $uses, 2), 2);
						$description = promoCodeDesc($promo);
						$promo_item = ["uid" => $uid, "type" => "promo", "description" => $description, "description2" => $description, "amount" => "-" . $discount_pricing, "due_time" => $nextduedate, "payment" => $payment];
						if ($one_time) {
							$promo_item["one_time"] = 1;
							$product_item["one_time_promo_remainder"] = [
								"promoid" => 0,
								"firstpaymentamount" => $product_total_price_sale,
								"amount" => $renewal_override ? $v["interior_price_renew"] : max(0, $product_total_price_sale_price),
							];
						}
						if ($discount_recurring > 0 && $promo["recurring"] > 0) {
							$product_total_price_sale_price = bcsub($product_total_price_sale_price, $this->discountAmount($discount_recurring, $product_total_price_sale_price), 2);
						}
						$product_item["invoices_items"][] = $promo_item;
						$product_item["promoid"] = $promo["id"];
					}
				}
				if ($is_interior_price) {
					$product_item["firstpaymentamount"] = floatval($v["interior_price"]);
				} else {
					$product_item["firstpaymentamount"] = bcsub($product_total_price_sale, $discount_pricing, 2) > 0 ? bcsub($product_total_price_sale, $discount_pricing, 2) : 0;
				}
				if ($renewal_override) {
					$product_item["amount"] = $v["interior_price_renew"];
				} else {
					$product_item["amount"] = $product_total_price_sale_price > 0 ? $product_total_price_sale_price : 0;
				}
				$product_items[] = $product_item;
			}
		}
		if (!empty($product_error)) {
			$result["status"] = 400;
			$result["msg"] = implode("\n", $product_error);
			return jsonrule($result);
		}
		$total = $total > 0 ? $total : 0;
		$subtotal = $total;
		$order_data = ["uid" => $uid, "ordernum" => cmf_get_order_sn(), "status" => $status, "create_time" => time(), "update_time" => 0, "amount" => $total, "payment" => $payment];
		if ($promo_used > 0) {
			$order_data["promo_code"] = $promo["code"];
			$order_data["promo_type"] = $promo["type"];
			$order_data["promo_value"] = $promo["value"];
		}
		$create_after_order = [];
		$create_after_pay = [];
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$pay_type_count = array_unique($all_product_pay_type);
			if (!empty($param["admingenerateinvoice"]) && (count($pay_type_count) != 1 || !in_array("free", $pay_type_count))) {
				$credit = empty($param["use_credit"]) ? 0 : min($subtotal, max(0, $user_info["credit"]));
				$total = bcsub($subtotal, $credit, 2);
				$invoices_data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "paid_time" => 0, "last_capture_attempt" => 0, "subtotal" => $subtotal, "credit" => $credit, "tax" => 0, "tax2" => 0, "total" => $total, "taxrate" => 0, "taxrate2" => 0, "status" => "Unpaid", "payment" => $payment, "notes" => "", "type" => "product"];
				if ($total == 0) {
					$invoices_data["status"] = $invoices_data["payment_status"] = "Paid";
					$invoices_data["paid_time"] = time();
				}
				$invoiceid = db("invoices")->insertGetId($invoices_data);
				if (empty($invoiceid)) {
					throw new \Exception("账单生成失败");
				}
				if ($credit > 0) {
					$debited = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->where("credit", ">=", $credit)->setDec("credit", $credit);
					if ($debited !== 1) {
						throw new \RuntimeException("支付失败:余额不足");
					}
					credit_log(["uid" => $uid, "desc" => "Credit Applied to Invoice #" . $invoiceid, "amount" => $credit, "relid" => $invoiceid]);
				}
			} else {
				$invoiceid = 0;
			}
			if (($param["adminorderconf"] ?? 0) == 1) {
			}
			$order_data["invoiceid"] = $invoiceid;
			$orderid = \App\Support\ThinkDbBridge::name("orders")->insertGetId($order_data);
			$hosts = [];
			$all_host = [];
			foreach ($product_items as $k => $v) {
				if (($param["admingenerateinvoice"] ?? 0) == 1) {
					$invoices_items = $v["invoices_items"];
				} else {
					$invoices_items = null;
				}
				$product_config = $v["product_config"];
				$customfields_over = $v["customfields"];
				$qtys = $v["qty"];
				$one_time_promo_remainder = $v["one_time_promo_remainder"] ?? [];
				unset($v["invoices_items"]);
				unset($v["product_config"]);
				unset($v["customfields"]);
				unset($v["qty"]);
				unset($v["one_time_promo_remainder"]);
				$v["orderid"] = $orderid;
				$r = db("products")->field("name,stock_control,qty,auto_setup")->where("id", $v["productid"])->find();
				$pid = $v["productid"];
				if (!$r) {
					throw new \RuntimeException("产品不存在");
				}
				if ($reserveStock && !empty($r["stock_control"]) && db("products")->where("id", $pid)->where("stock_control", 1)
					->where("qty", ">=", $qtys)->setDec("qty", $qtys) !== 1) {
					throw new \RuntimeException("产品" . $r["name"] . "库存不足");
				}
				$rule = \App\Support\ThinkDbBridge::name("products")->field("host,password,type")->where("id", $pid)->find();
				$current_rule = json_decode($rule["host"], true);
				$host_rule = $current_rule["rule"];
				$prefix = $current_rule["prefix"];
				$host_show = $current_rule["show"];
				$password_rule = json_decode($rule["password"], true);
				unset($v["host"]);
				unset($v["password"]);
				for ($i = 0; $i < $qtys; $i++) {
					if ($i === 1 && $one_time_promo_remainder) {
						$v = array_replace($v, $one_time_promo_remainder);
					}
					if ($v["billingcycle"] == "onetime") {
						$v["amount"] = 0;
						$v["nextduedate"] = 0;
					}
					$v["domain"] = generateHostName($prefix, $host_rule, $host_show);
					$v["password"] = cmf_encrypt(generateHostPassword($password_rule, $rule["type"]));
					$hostid = db("host")->insertGetId($v);
					$h = [];
					$h["hid"] = $hostid;
					$h["billingcycle"] = $v["billingcycle"];
					$hosts[] = $h;
					$all_host[] = $hostid;
					if ($r["auto_setup"] == "order") {
						$create_after_order[] = $hostid;
					} elseif ($r["auto_setup"] == "payment") {
						$create_after_pay[] = $hostid;
					}
					if (!empty($invoices_items)) {
						foreach ($invoices_items as $kk => $vv) {
							$invoices_items[$kk]["invoice_id"] = $invoiceid;
							$invoices_items[$kk]["rel_id"] = $hostid;
							if ($vv["one_time"] == 1) {
								unset($vv["one_time"]);
								$vv["invoice_id"] = $invoiceid;
								$vv["rel_id"] = $hostid;
								\App\Support\ThinkDbBridge::name("invoice_items")->insert($vv);
								unset($invoices_items[$kk]);
							}
						}
						db("invoice_items")->insertAll($invoices_items);
					}
					if (!empty($product_config)) {
						foreach ($product_config as $kk => $vv) {
							$product_config[$kk]["relid"] = $hostid;
						}
						\App\Support\ThinkDbBridge::name("host_config_options")->insertAll($product_config);
					}
					if (!empty($customfields_over)) {
						foreach ($customfields_over as $kk => $vv) {
							$customfields_over[$kk]["relid"] = $hostid;
							$customfields_over[$kk]["create_time"] = time();
						}
						\App\Support\ThinkDbBridge::name("customfieldsvalues")->insertAll($customfields_over);
					}
				}
			}
			if ($promo_used > 0) {
				db("promo_code")->where("id", $promo["id"])->setInc("used", $promo_used);
			}
			if (count($all_host) == 1) {
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->update(["url" => "servicedetail?id=" . $all_host[0]]);
			} else {
				if (count($all_host) > 1) {
					$menu = new \app\common\logic\Menu();
					$fpid = \App\Support\ThinkDbBridge::name("host")->where("id", $all_host[0])->value("productid");
					$url = $menu->proGetNavId(intval($fpid))["url"] ?: "";
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->update(["url" => $url]);
				}
			}
			active_log(sprintf($this->lang["Order_admin_save_success"], $uid, $orderid), $uid);
			active_log(sprintf($this->lang["Order_admin_save_success"], $uid, $orderid), $uid, "", 2);
			\App\Support\ThinkDbBridge::commit();
			$result["data"]["orderid"] = $orderid;
			$result["status"] = 200;
			$result["msg"] = lang("创建订单成功");
		} catch (\Throwable $e) {
			$result["status"] = 400;
			$result["msg"] = $e->getMessage();
			\App\Support\ThinkDbBridge::rollback();
		}
		if ($result["status"] != 200) {
			return jsonrule($result);
		}
		$curl_multi_data = [];
		if ($subtotal != 0) {
			foreach ($hosts as $h) {
				if ($h["billingcycle"] != "free") {
					$arr_admin = ["relid" => $h["hid"], "name" => "【管理员】新订单通知", "type" => "invoice", "sync" => true, "admin" => true, "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_admin];
					$arr_client = ["relid" => $h["hid"], "name" => "新订单通知", "type" => "invoice", "sync" => true, "admin" => false, "ip" => get_client_ip6()];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async", "data" => $arr_client];
				}
			}
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			foreach ($product_items as $k => $v) {
				$hostre = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $v["productid"])->find();
				$sms = new \app\common\logic\Sms();
				$client = check_type_is_use($message_template_type[strtolower("New_Order_Notice")], $v["uid"], $sms);
				if ($client && $v["billingcycle"] != "free") {
					$b = config("billing_cycle");
					$params = ["product_name" => $hostre["name"], "product_binlly_cycle" => $b[$v["billingcycle"]], "product_price" => $v["amount"], "order_create_time" => date("Y-m-d H:i:s", $v["create_time"])];
					$arr = ["name" => $message_template_type[strtolower("New_Order_Notice")], "phone" => $client["phone_code"] . $client["phonenumber"], "params" => json_encode($params), "sync" => false, "uid" => $v["uid"], "delay_time" => 0, "is_market" => false];
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async_sms", "data" => $arr];
				}
			}
		}
		foreach ($create_after_order as $v) {
			$host_arr = ["hid" => $v, "is_admin" => true];
			$curl_multi_data[count($curl_multi_data)] = ["url" => "async_create", "data" => $host_arr];
		}
		if ($total == 0) {
			if (!empty($invoiceid)) {
				$invoice_logic = new \app\common\logic\Invoices();
				$invoice_logic->is_admin = true;
				$invoice_logic->processPaidInvoice($invoiceid);
			} else {
				foreach ($create_after_pay as $hh) {
					$curl_multi_data[count($curl_multi_data)] = ["url" => "async_create", "data" => ["hid" => $hh]];
				}
			}
			$result["status"] = 200;
			$result["msg"] = lang("BUY_SUCCESS");
		} else {
			$result["status"] = 200;
			$result["data"]["invoiceid"] = $invoiceid;
		}
		asyncCurlMulti($curl_multi_data);
		return jsonrule($result);
	}
	/**
	 * @title 订单详情
	 * @description 接口说明:
	 * @param .name:id type:int require:0  other: desc:订单id
	 * @return .username:用户名
	 * @return .ip:用户ip
	 * @return .country:国家
	 * @return .id:订单id
	 * @return .uid:用户id
	 * @return .status:订单状态('订单状态：Pending待审核，Active已激活，Completed已完成,Suspend已暂停,Terminated被删除,Cancelled被取消,Fraud有欺诈')
	 * @return .create_time:时间
	 * @return .amount:金额
	 * @return .promo_code:优惠码
	 * @return .payment:支付方式
	 * @return .invoice_id:账单id 为0表示’无账单‘
	 * @return server:订单项目@
	 * @server id:host_id name:产品名 billingcycle:周期 amount:金额 username:用户名 password：密码 @server_group服务器 welcome_email:发送产品开通邮件
	 * @server_group id:服务id name:服务器名称
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/:id
	 * @method get
	 */
	public function read($id)
	{
		if (!intval($id)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$gateways = gateway_list("gateways", 0);
		$row = \App\Support\ThinkDbBridge::name("orders")->alias("o")->join("clients c", "c.id=o.uid")->leftJoin("currencies cu", "cu.id = c.currency")->leftJoin("invoices i", "o.invoiceid = i.id")->field("o.notes as order_notes")->field("i.subtotal,i.status as i_status,i.subtotal as sub,i.credit,i.use_credit_limit,i.payment as i_payment,c.username,c.ip,c.country,o.id,o.uid,o.status,o.create_time,o.amount,o.promo_code,o.payment,o.invoiceid,cu.prefix,cu.suffix,o.invoiceid")->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("payment", function ($value, $data) use($gateways) {
			$i_value = $data["i_payment"] ?: $value;
			if ($data["i_status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额支付";
				} else {
					if ($data["sub"] == $data["credit"]) {
						return "余额支付";
					} else {
						if ($data["sub"] > $data["credit"] && $data["credit"] > 0) {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return "部分余额支付+" . $v["title"];
								}
							}
						} else {
							foreach ($gateways as $v) {
								if ($v["name"] == $i_value) {
									return $v["title"];
								}
							}
						}
					}
				}
			} else {
				foreach ($gateways as $v) {
					if ($v["name"] == $i_value) {
						return $v["title"];
					}
				}
			}
		})->where("o.delete_time", 0)->where("o.id", $id)->find();
		if ($row["invoiceid"] == 0) {
			$row["invoiceid_zh"] = lang("NO_INVOICE");
		} else {
			$row["invoiceid_zh"] = $row["invoiceid"];
		}
		$row["order_notes"] = $row["order_notes"] ?: "";
		$row["promo_code"] = promoShow($row["promo_code"]);
		$currency = \App\Support\ThinkDbBridge::name("clients")->alias("a")->join("currencies b", "a.currency = b.id")->field("b.prefix,b.suffix")->where("a.id", $row["uid"])->find();
		$servers = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")->join("orders o", "o.id = h.orderid")->distinct(true)->field("h.id,h.billingcycle,h.firstpaymentamount as amount,h.serverid,h.username,h.password,p.type,p.name,p.description,p.welcome_email,h.domainstatus,o.invoiceid as invoice_id")->withAttr("billingcycle", function ($value) {
			return config("billing_cycle")[$value];
		})->withAttr("description", function ($value) {
			return "";
		})->where("o.id", $id)->select()->toArray();
		$upgrades_product = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id = b.id")->leftJoin("host c", "a.relid = c.id")->leftJoin("products d", "a.new_value = d.id")->distinct(true)->field("d.type,d.welcome_email,a.type as up_type,c.id,b.invoiceid as invoice_id,a.amount,a.new_cycle as billingcycle,c.serverid,c.username,c.password,d.name,a.description,a.status as domainstatus")->where("b.id", $id)->where("a.type", "product")->withAttr("name", function ($value, $data) {
			if ($data["up_type"] == "product") {
				return "升降级产品";
			} elseif ($data["up_type"] == "configoptions") {
				return "升降级可配置项";
			} else {
				return "";
			}
		})->withAttr("billingcycle", function ($value) {
			if ($value) {
				return config("billing_cycle")[$value];
			} else {
				return "";
			}
		})->select()->toArray();
		$upgrades_configoptions = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id = b.id")->leftJoin("host c", "a.relid = c.id")->leftJoin("products d", "c.productid = d.id")->distinct(true)->field("d.type,d.welcome_email,a.type as up_type,c.id,b.invoiceid as invoice_id,a.amount,a.new_cycle as billingcycle,c.serverid,c.username,c.password,d.name,a.description,a.status as domainstatus")->where("b.id", $id)->where("a.type", "configoptions")->withAttr("name", function ($value, $data) {
			if ($data["up_type"] == "product") {
				return "升降级产品";
			} elseif ($data["up_type"] == "configoptions") {
				return "升降级可配置项";
			} else {
				return "";
			}
		})->withAttr("billingcycle", function ($value) {
			if ($value) {
				return config("billing_cycle")[$value];
			} else {
				return "";
			}
		})->select()->toArray();
		if (!empty($upgrades_product[0]) || !empty($upgrades_configoptions[0])) {
			$servers = !empty($upgrades_product[0]) ? $upgrades_product : $upgrades_configoptions;
		}
		$total = 0;
		foreach ($servers as $k => $v) {
			$total = bcadd($total, $v["amount"], 2);
			if ($v["invoice_id"] == 0) {
				$servers[$k]["invoice_id"] = ["name" => lang("NO_INVOICE"), "color" => "#000000"];
			} else {
				$status = \App\Support\ThinkDbBridge::name("invoices")->where("id", $v["invoice_id"])->value("status");
				$servers[$k]["invoice_id"] = config("invoice_payment_status")[$status];
			}
			$servers[$k]["amount"] = $currency["prefix"] . $v["amount"] . $currency["suffix"];
			$servers[$k]["password"] = cmf_decrypt($servers[$k]["password"]);
			$upgrad_status = ["Pending" => "待核验", "Completed" => "已完成"];
			$servers[$k]["domainstatus"] = config("domainstatus")[$servers[$k]["domainstatus"]] ?? $upgrad_status[$servers[$k]["domainstatus"]];
			$servers[$k]["runcreate"] = false;
			$servers[$k]["sendwolcome"] = false;
			if (empty($v["serverid"])) {
				$servers[$k]["server_group"] = "";
			} else {
				$gid = \App\Support\ThinkDbBridge::name("servers")->where("id", $v["serverid"])->value("gid");
				$servers[$k]["server_group"] = db("servers")->field("id,name")->where("gid", $gid)->select();
			}
		}
		$row["server"] = $servers;
		$row["total"] = $currency["prefix"] . $total . $currency["suffix"];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $row, "currency" => $currency, "order_status" => config("order_status")]);
	}
	/**
	 * @title 添加备注
	 * @description 接口说明:添加备注
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @param .name:notes type:string require:0  other: desc:备注
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/notes
	 * @method post
	 */
	public function notes()
	{
		$params = $this->request->param();
		$id = intval($params["id"]);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$validate = new \app\admin\validate\OrderValidate();
		if (!$validate->check($params)) {
			return jsonrule($validate->getError(), 400);
		}
		$res = \App\Support\ThinkDbBridge::name("orders")->field("notes,uid")->where("id", $id)->where("delete_time", 0)->find();
		if (!$res) {
			return jsonrule(["status" => 400, "msg" => lang("订单不存在")]);
		}
		\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->update(["notes" => $params["notes"]]);
		active_log(sprintf($this->lang["Order_admin_notes"], $id, $res["notes"], $params["notes"]), $res["uid"]);
		active_log(sprintf($this->lang["Order_admin_notes"], $id, $res["notes"], $params["notes"]), $res["uid"], "", 2);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "notes" => $params["notes"]]);
	}
	/**
	 * @title 审核通过
	 * @description 接口说明: 审核通过
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @throws
	 * @author 上官🔪
	 * @url /admin/orders/active
	 * @method post
	 */
	public function active()
	{
		$params = $this->request->param();
		$order_status = $params["status"];
		if (!in_array($order_status, array_keys(config("domainstatus")))) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态有误")]);
		}
		$id = intval($params["id"]);
		$hosts = $params["host"] ?? [];
		if (!is_array($hosts)) {
			return jsonrule(["status" => 400, "msg" => "实例参数错误"]);
		}
		try {
			[$order, $hostsToCreate] = \App\Support\ThinkDbBridge::transaction(function () use ($id, $hosts): array {
				$order = \App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->lock()->find();
				if (!$order) {
					throw new \DomainException(lang("订单不存在"));
				}
				$hostsToCreate = [];
				foreach ($hosts as $host) {
					$hostId = is_array($host) ? filter_var($host["id"] ?? null, FILTER_VALIDATE_INT) : false;
					if (!$hostId || $hostId < 0) {
						throw new \DomainException("实例参数错误");
					}
					$ownership = ["id" => $hostId, "orderid" => $id, "uid" => $order["uid"]];
					$hostData = \App\Support\ThinkDbBridge::name("host")->where($ownership)->lock()->find();
					if (!$hostData) {
						throw new \DomainException("实例不属于该订单");
					}
					\App\Support\ThinkDbBridge::name("host")->where($ownership)->update(["username" => $host["username"], "password" => cmf_encrypt($host["password"]), "serverid" => $host["server"]]);
					if (!empty($host["runcreate"]) && \App\Support\ThinkDbBridge::name("products")->where("id", $hostData["productid"])->value("auto_setup") === "on") {
						$hostsToCreate[$hostId] = $hostId;
					}
				}
				\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->update(["status" => "Active", "update_time" => time()]);
				return [$order, $hostsToCreate];
			});
		} catch (\DomainException $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
		$st = config("order_status");
		active_log(sprintf($this->lang["Order_admin_active"], $id, $order["uid"], $st["Active"]["name"]), $order["uid"]);
		active_log(sprintf($this->lang["Order_admin_active"], $id, $order["uid"], $st["Active"]["name"]), $order["uid"], "", 2);
		foreach ($hostsToCreate as $hostId) {
			$host_model = new \app\common\logic\Host();
			$result = $host_model->create($hostId);
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = ["host_id" => $hostId, "active_type_param" => [$hostId, ""]];
			$is_zjmf = $model_host->isZjmfApi($hostId);
			if ($result["status"] == 200) {
				$data_i["description"] = " 手动审核后 - 开通 Host ID:{$hostId}的产品成功";
				$logic_run_map->saveMap($data_i, 1, $is_zjmf ? 400 : 200, 1, 1);
			} else {
				$data_i["description"] = " 手动审核后 - 开通 Host ID:{$hostId}的产品失败：{$result["msg"]}";
				$logic_run_map->saveMap($data_i, 0, $is_zjmf ? 400 : 200, 1, 1);
			}
		}
		return jsonrule(["status" => 200, "msg" => lang("审核通过")]);
	}
	/**
	 * @title 修改订单状态
	 * @description 接口说明: 修改订单状态
	 * @param .name:id type:int require:0  other: desc:订单ID
	 * @param .name:status type:int require:0  other: desc:产品状态
	 * @throws
	 * @author wyh
	 * @url /admin/orders/change_status
	 * @method post
	 */
	public function changeStatus()
	{
		$params = $this->request->param();
		$id = intval($params["id"]);
		if (!$id) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$orderss = \App\Support\ThinkDbBridge::name("orders")->field("uid,status,update_time")->where("id", $id)->where("delete_time", 0)->find();
		if (!$orderss) {
			return jsonrule(["status" => 400, "msg" => lang("订单不存在")]);
		}
		$status = $params["status"];
		$st = config("order_status");
		if (!isset(config("order_status")[$status])) {
			return jsonrule(["status" => 400, "msg" => lang("订单状态错误")]);
		}
		\App\Support\ThinkDbBridge::name("orders")->where("id", $id)->where("delete_time", 0)->update(["status" => $status, "update_time" => time()]);
		active_log(sprintf($this->lang["Order_admin_ordersttaus"], $id, $orderss["uid"], $st[$status]["name"]), $orderss["uid"]);
		active_log(sprintf($this->lang["Order_admin_ordersttaus"], $id, $orderss["uid"], $st[$status]["name"]), $orderss["uid"], "", 2);
		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}
	/**
	 * @title 创建定制优惠码页面
	 * @description 创建定制优惠码页面
	 * @author wyh
	 * @url         admin/order/promo_code_page
	 * @method      GET
	 * @time        2020-05-02
	 */
	public function customPromoPage()
	{
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "type" => config("promo_code_type")]);
	}
	/**
	 * @title 创建定制优惠码
	 * @description 编辑优惠码
	 * @param       .name:code type:string require:1 default: other: desc:优惠码
	 * @param       .name:type type:string require:0 default: other: desc:percent百分比,fixed固定金额,override置换价格,free免费安装
	 * @param       .name:recurring type:int require:0 default: other: desc:是否循环优惠 0不是 1是
	 * @param       .name:recurfor type:int require:0 default: other: desc:循环优惠重复执行次数
	 * @param       .name:value type:float require:0 default: other: desc:价值
	 * @author wyh
	 * @url         admin/order/save_promo_code
	 * @method      POST
	 * @time        2020-05-02
	 */
	public function customPromo()
	{
		if ($this->request->isPost()) {
			$params = $this->request->only(["code", "type", "recurring", "recurfor", "value"]);
			$rule = ["code" => "require|max:10", "type" => "in:percent,fixed,override,free", "value" => "float", "recurring" => "in:0,1", "recurfor" => "number"];
			$msg = ["code.require" => lang("PROMO_CODE_REQUIRE"), "type.in" => lang("PROMO_CODE_TYPE_ERROR"), "value.float" => lang("PROMO_CODE_VALUE_ERROR"), "recurfor.number" => lang("PROMO_CODE_CYCLE_TIMES_ERROR")];
			$validate = new \think\Validate($rule, $msg);
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], $validate->getError()));
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			$code_exist = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $params["code"])->find();
			if (!empty($code_exist)) {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], lang("PROMO_CODE_ALLREADY_EXIST")));
				$result["status"] = 400;
				$result["msg"] = lang("PROMO_CODE_ALLREADY_EXIST");
				return jsonrule($result);
			}
			$r = \App\Support\ThinkDbBridge::name("promo_code")->insertGetId($params);
			if ($r) {
				active_log(lang("PROMO_CODE_ADD_SUCCESS", [$params["code"], $r]));
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], $r));
				$result["status"] = 200;
				$result["msg"] = lang("ADD SUCCESS");
				return jsonrule($result);
			} else {
				active_log(sprintf($this->lang["Order_admin_create_customPromo_success"], lang("ADD FAIL")));
				return jsonrule(["status" => 400, "msg" => lang("ADD FAIL")]);
			}
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	public function checkProduct($payontrial_condition, $uid)
	{
		$user_info = \App\Support\ThinkDbBridge::name("clients")->field("email,phonenumber,wechat_id")->where("id", $uid)->find();
		foreach ($payontrial_condition as $vv) {
			if ($vv == "realname" && !checkCertify($uid)) {
				$one_error[] = "实名认证";
			}
			if ($vv == "email" && empty($user_info["email"])) {
				$one_error[] = "邮箱验证";
			}
			if ($vv == "phone" && empty($user_info["phonenumber"])) {
				$one_error[] = "手机验证";
			}
			if ($vv == "wechat" && empty($user_info["wechat_id"])) {
				$one_error[] = "微信验证";
			}
		}
		return $one_error;
	}

	/**
	 * @title 订单金额汇总
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function getTotal()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（订单金额汇总）"]);
	}


	/**
	 * @title 订单搜索
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function search()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（订单搜索）"]);
	}

}
