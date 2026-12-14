<?php

namespace App\Services\Billing\Admin;

use App\Services\Billing\Core\InvoiceRefundDisplay;

final class InvoiceDirectory
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * @title 搜索页面invoice/paid
	 * @description 接口说明:
	 * @author wyh
	 * @url admin/invoice/search_page
	 * @method get
	 * @param .name:uid type:int require:0 default:1 other: desc:可选参数,用户ID
	 */
	public function searchPage()
	{
		$users = [];
		$list = \App\Support\ThinkDbBridge::name("user")->field("id as value,user_nickname as label")->where("is_sale", 1)->select()->toArray();
		$salelist = $list;
		$type_arr = config("invoice_type_all");
		$arr = [];
		foreach ($type_arr as $k => $v) {
			$arr[$k] = $v;
		}
		$other_pay = [["id" => 0, "name" => "creditPay", "title" => "余额支付", "status" => 1], ["id" => -1, "name" => "creditLimitPay", "title" => "信用额支付", "status" => 1]];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "gateway" => array_merge(gateway_list1(), $other_pay), "invoice_payment_status" => config("invoice_payment_status"), "user" => $users, "type_arr" => $arr, "salelist" => $salelist]);
	}

	/**
	 * @title 账单列表
	 * @description 接口说明:
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:uid type:string require:0  other: desc:客户名
	 * @param .name:description type:string require:0  other: desc:描述
	 * @param .name:payment type:string require:0  other: desc:支付方式
	 * @param .name:status type:int require:0  other: desc:状态
	 * @param .name:total_small type:int require:0  other: desc:总计小值
	 * @param .name:total_big type:int require:0  other: desc:总计大值
	 * @param .name:create_time type:int require:0  other: desc:账单生成日
	 * @param .name:due_time type:int require:0  other: desc:账单逾期日
	 * @param .name:paid_time type:int require:0  other: desc:账单支付日
	 * @param .name:total type:float require:0  other: desc:金额
	 * @param .name:last_capture_attempt type:int require:0  other: desc:last_capture_attempt
	 * @param .name:sale_id type:int require:0 default:1 other: desc:销售ID
	 * @return .username:用户名
	 * @return .invoice_num:账单#
	 * @return .create_time:
	 * @return .due_time:到期时间
	 * @return .subtotal:总计
	 * @return .payment:付款方式
	 * @return .status:状态
	 * @return .credit:使用余额
	 * @return email:邮件信息@!
	 * @email id:邮件模板id name:模板名
	 * @throws
	 * @author wyh
	 * @url admin/invoice/index
	 * @method get
	 */
	public function index()
	{
		session_write_close();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order");
		$sort = input("sort") ?? "desc";
		$params = $this->context->request()->param();
		$data = ["page" => $page, "size" => $limit, "order" => $order, "sort" => $sort];
		$validate = new \app\admin\validate\InvoiceValidate();
		if (!$validate->check($data)) {
			return jsonrule($validate->getError(), 400);
		}
		$where = [];
		if ($this->context->user()["id"] != 1 && $this->context->user()["is_sale"]) {
			$where[] = ["i.uid", "in", $this->context->str()];
		}
		$fun = function (\think\db\Query $query) use($params) {
			$query->where("i.delete_time", 0)->where("i.is_delete", 0);
			if (isset($params["total_small"])) {
				$total_small = floatval($params["total_small"]);
				if (isset($params["total_big"])) {
					$total_big = floatval($params["total_big"]);
					$query->whereBetween("i.subtotal", [$total_small, $total_big]);
				} else {
					$query->where("i.subtotal", ">=", $total_small);
				}
			} elseif (isset($params["total_big"])) {
				$total_big = floatval($params["total_big"]);
				$query->whereBetween("i.subtotal", [0, $total_big]);
			}
			if (isset($params["total"])) {
				$username = $params["total"];
				$query->where("i.subtotal", "like", "%{$username}%");
			}
			if (isset($params["uid"]) && !empty($params["uid"])) {
				$username = $params["uid"];
				$query->where("c.id", $username);
			}
			if (isset($params["payment"])) {
				$payment = $params["payment"];
				if (!empty($payment)) {
					if ($payment == "creditLimitPay") {
						$query->where("i.use_credit_limit", 1);
					} elseif ($payment == "creditPay") {
						$query->where("i.credit", ">", 0);
					} else {
						$query->where("i.payment", $payment)->where("i.credit", 0)->where("i.use_credit_limit", 0);
					}
				}
			}
			if (isset($params["status"]) && $params["status"] != "All") {
				$status = $params["status"];
				if (!empty($status)) {
					if ($status == "Overdue") {
						$query->where("i.due_time", "<=", strtotime($this->context->date("Y-m-d")));
					} else {
						$query->where("i.status", $status);
					}
				}
			}
			if (isset($params["create_time"])) {
				$create_time = is_string($params["create_time"]) ? strtotime($params["create_time"]) : $params["create_time"];
				$query->where("i.create_time", ">=", $create_time[0])->where("i.create_time", "<=", $create_time[1]);
			}
			if (isset($params["due_time"])) {
				$due_time = is_string($params["due_time"]) ? strtotime($params["due_time"]) : $params["due_time"];
				$query->where("i.due_time", ">=", $due_time[0])->where("i.due_time", "<=", $due_time[1]);
			}
			if (isset($params["paid_time"])) {
				$paid_time = is_string($params["paid_time"]) ? strtotime($params["paid_time"]) : $params["paid_time"];
				$query->where("i.paid_time", ">=", $paid_time[0])->where("i.paid_time", "<=", $paid_time[1]);
			}
			if (isset($params["type"]) && $params["type"]) {
				$type = $params["type"];
				$query->where("i.type", $type);
			}
			if (isset($params["sale_id"]) && $params["sale_id"]) {
				$type = $params["sale_id"];
				$query->where("c.sale_id", $type);
			}
			if (!empty($params["lineitem_desc"])) {
				$matchingItems = \Illuminate\Support\Facades\DB::table("invoice_items")->where("description", "like", "%" . $params["lineitem_desc"] . "%")
					->select("invoice_id");
				$query->getBuilder()->whereIn(\Illuminate\Support\Facades\DB::raw("`i`.`id`"), $matchingItems);
			}
			if (isset($params["invoice_id"]) && $params["invoice_id"] !== "") {
				$query->where("i.id", "like", "%" . $params["invoice_id"] . "%");
			}
		};
		$rows = $this->getInvoice($fun, $where, $page, $limit, $order, $sort);
		$sums1 = 0;
		foreach ($rows as $key => $value) {
			$sums1 = bcadd($value["sub"], $sums1, 2);
		}
		$totals = $this->getInvoiceTotals($fun, $where);
		$sums2 = $totals["price"] === null ? 0 : bcadd((string) $totals["price"], "0", 2);
		$pages = ["total" => (int) $totals["row_count"]];
		session_write_close();
		return jsonrule(["data" => $rows, "page" => $pages, "status" => 200, "price" => $sums1, "totalprice" => $sums2, "msg" => lang("SUCCESS MESSAGE")]);
	}

	public function getInvoiceTotals($fun, $where)
	{
		return \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftJoin("clients c", "c.id=i.uid")
			->where($fun)->where($where)
			->fieldRaw("COUNT(*) AS row_count, SUM(CASE WHEN i.type <> ? THEN i.subtotal END) AS price", ["upgrade"])
			->find();
	}

	public function getInvoice($fun, $where, $page, $limit, $order, $sort)
	{
		$type_arr = config("invoice_type_all");
		$gateways = gateway_list("gateways", 0);
		$invoice_payment_status = config("invoice_payment_status");
		$sale = array_column(get_sale(), "user_nickname", "id");
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->field("c.companyname,c.username,c.sale_id,i.id,i.uid,i.invoice_num,i.paid_time,
            i.create_time,i.due_time,i.subtotal,i.subtotal as sub,i.total,cu.prefix,cu.suffix,
            i.status,i.status as status_code,i.payment,i.credit,i.type,i.use_credit_limit")->leftjoin("clients c", "c.id=i.uid")->leftJoin("currencies cu", "cu.id = c.currency")->group("i.id")->withAttr("subtotal", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->withAttr("payment", function ($value, $data) use($gateways) {
			if ($data["status"] == "Paid") {
				if ($data["use_credit_limit"] == 1) {
					return "信用额支付";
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
		})->withAttr("status", function ($value) use($invoice_payment_status) {
			return $invoice_payment_status[$value] ?? ["name" => "未知！", "color" => "#f56c6c"];
		})->withAttr("type", function ($value) use($type_arr) {
			return $type_arr[$value] ?? $value;
		})->withAttr("sale_id", function ($value) use($sale) {
			return $sale[$value];
		})->where($where)->where($fun)->page($page)->limit($limit)->order($order ?? "i.id", $sort)->select()->toArray();
		$rows = app(InvoiceRefundDisplay::class)->append($rows);
		foreach ($rows as &$row) {
			unset($row["status_code"]);
		}
		return $rows;
	}

	/**
	 * @title 续费订单列表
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
	 * @param .name:sale_id type:int require:0  other: desc:1,
	 * @return  list:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  ordernum：订单号
	 * @list  create_time:
	 * @list  username:
	 * @list  payment:付款方式
	 * @list  amount:总计
	 * @list  status:状态
	 * @author 上官🔪
	 * @url admin/invoice/renew
	 * @method get
	 */
	public function renew()
	{
		session_write_close();
		$page = input("page") ?? config("page");
		$limit = input("limit") ?? config("limit");
		$order = input("order");
		$sort = input("sort") ?? "desc";
		$params = $this->context->request()->param();
		$data = ["page" => $page, "size" => $limit, "order" => $order, "sort" => $sort];
		$validate = new \app\admin\validate\InvoiceValidate();
		if (!$validate->check($data)) {
			return jsonrule($validate->getError(), 400);
		}
		$start_time = $params["start_time"] ?? 0;
		$end_time = $params["end_time"] ?? $this->context->time();
		$fun = function (\think\db\Query $query) use($params) {
			$query->where("p.id", ">", 0);
			if (isset($params["uid"])) {
				$username = $params["uid"];
				$query->where("c.id", $username);
			}
			if (isset($params["amount"])) {
				$amount = $params["amount"];
				$query->where("ii.amount", "like", "%{$amount}%");
			}
			if (isset($params["payment"]) && !empty($params["payment"])) {
				if ($params["payment"] == "creditLimitPay") {
					$query->where("i.use_credit_limit", 1);
				} elseif ($params["payment"] == "creditPay") {
					$query->where("i.credit", ">", 0);
				} else {
					$query->where("i.payment", $params["payment"]);
				}
			}
		};
		$price_total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("invoice_items ii", "ii.invoice_id = i.id")->leftJoin("host h", "ii.rel_id = h.id")->leftJoin("products p", "h.productid = p.id")->field("ii.amount")->where($fun)->where("i.paid_time", ">=", $start_time)->where("i.paid_time", "<=", $end_time)->where("ii.type", "renew")->where("i.status", "Paid");
		if ($this->context->user()["id"] != 1 && $this->context->user()["is_sale"]) {
			$price_total->whereIn("c.id", $this->context->str());
		}
		$price_total = $price_total->sum("ii.amount");
		$gateways = gateway_list1("gateways", 0);
		$rows = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->leftjoin("currencies cu", "cu.id = c.currency")->leftJoin("invoice_items ii", "ii.invoice_id = i.id")->leftJoin("host h", "ii.rel_id = h.id")->leftJoin("products p", "h.productid = p.id")->field("i.type,i.subtotal,c.username,c.companyname,i.id,i.uid,i.status,i.subtotal as sub,i.credit,i.use_credit_limit,i.paid_time,ii.amount,ii.amount as am,i.payment,cu.prefix,cu.suffix,i.delete_time,h.id as hostid,p.name,h.domain,h.dedicatedip,h.productid")->withAttr("payment", function ($value, $data) use($gateways) {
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
		})->withAttr("amount", function ($value, $data) {
			return $data["prefix"] . $value . $data["suffix"];
		})->where($fun)->where("i.paid_time", ">=", $start_time)->where("i.paid_time", "<=", $end_time)->where("ii.type", "renew")->where("i.status", "Paid");
		if ($this->context->user()["id"] != 1 && $this->context->user()["is_sale"]) {
			$rows->whereIn("c.id", $this->context->str());
		}
		$rows = $rows->page($page)->limit($limit)->order($order, $sort)->select()->toArray();
		$invoice_payment_status = config("invoice_payment_status");
		$price_total_page = 0;
		foreach ($rows as $k => $row) {
			$price_total_page = bcadd($row["am"], $price_total_page, 2);
		}
		$count = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->leftJoin("invoice_items ii", "ii.invoice_id = i.id")->leftJoin("host h", "ii.rel_id = h.id")->leftJoin("products p", "h.productid = p.id")->field("c.username,i.id")->where($fun)->where("i.paid_time", ">=", $start_time)->where("i.paid_time", "<=", $end_time)->where("ii.type", "renew")->where("i.status", "Paid");
		if ($this->context->user()["id"] != 1 && $this->context->user()["is_sale"]) {
			$count->whereIn("c.id", $this->context->str());
		}
		$count = $count->count();
		$arr = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "list" => $rows, "count" => $count, "price_total" => $price_total, "price_total_page" => $price_total_page];
		session_write_close();
		return jsonrule($arr);
	}

	/**
	 * 获取收入数据
	 * @return array
	 */
	public function getInvoiceIncome()
	{
		$currency = getCurrencies();
		$arr = [];
		$start_time = strtotime($this->context->date("Y-m-d"));
		$end_time = strtotime("+1 days", $start_time);
		foreach ($currency as $v) {
			$paid_total = db("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->where("c.currency", $v["id"])->where("i.delete_time", 0)->where("i.status", "Paid")->sum("subtotal");
			$arr[$v["code"]]["Paid"] = $v["prefix"] . bcsub($paid_total, 0, 2) . $v["suffix"];
			$unpaid_total = \App\Support\ThinkDbBridge::name("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->whereBetweenTime("i.create_time", $start_time, $end_time)->where("c.currency", $v["id"])->where("i.delete_time", 0)->where("i.status", "Unpaid")->sum("subtotal");
			$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->leftjoin("clients c", "a.uid=c.id")->whereBetweenTime("a.pay_time", $start_time, $end_time)->where("a.delete_time", 0)->where("b.delete_time", 0)->where("c.currency", $v["id"])->where("b.status", "Unpaid")->select()->toArray();
			$amount_in = $amount_out = 0;
			foreach ($accounts as $account) {
				$amount_in += $account["amount_in"];
				$amount_out += $account["amount_out"];
			}
			$unpaid_total = $unpaid_total - $amount_in - $amount_out;
			$arr[$v["code"]]["Unpaid"] = $v["prefix"] . bcsub($unpaid_total, 0, 2) . $v["suffix"];
			$overdue_total = db("invoices")->alias("i")->leftjoin("clients c", "i.uid=c.id")->where("i.due_time", "<=", $start_time)->where("c.currency", $v["id"])->where("i.delete_time", 0)->where("i.status", "Unpaid")->sum("subtotal");
			$accounts_overdue = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->leftJoin("invoices b", "a.invoice_id = b.id")->leftjoin("clients c", "a.uid=c.id")->where("a.pay_time", "<=", $start_time)->where("b.due_time", "<=", $start_time)->where("c.currency", $v["id"])->where("a.delete_time", 0)->where("b.delete_time", 0)->where("b.status", "Unpaid")->select()->toArray();
			$amount_in_overdue = $amount_out_overdue = 0;
			foreach ($accounts_overdue as $value) {
				$amount_in_overdue += $value["amount_in"];
				$amount_out_overdue += $value["amount_out"];
			}
			$overdue_total = $overdue_total - $amount_in_overdue + $amount_out_overdue;
			$arr[$v["code"]]["Overdue"] = $v["prefix"] . bcsub($overdue_total, 0, 2) . $v["suffix"];
		}
		return $arr;
	}

	/**
	 * @title 账单内页日志
	 * @description 接口说明:
	 * @param .name:invoice_id type:int require:0  other: desc:账单号
	 * @param .name:uid type:int require:0  other: desc:用户id
	 * @url admin/invoice/invoiceLog
	 * @return  data:列表@
	 * @list  id:编号
	 * @list  uid:用户id
	 * @list  user：操作人
	 * @list  create_time:
	 * @list  ipaddr:ip地址
	 * @list  new_desc:描述
	 * @list  port:端口号
	 * @method get
	 */
	public function invoiceLog()
	{
		$id = (int) $this->context->request()->param("invoice_id/d");
		$uid = \App\Support\ThinkDbBridge::name("invoices")->where("id", $id)->where("delete_time", 0)->value("uid");
		if (!$uid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!$this->context->mayAccessClientId((int) $uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$list = \App\Support\ThinkDbBridge::name("activity_log")->field("create_time,id,ipaddr,description as new_desc,uid,user,port")
			->where("type", 6)->where("uid", $uid)->where("type_data_id", $id)->withAttr("ipaddr", function ($value, $data) {
			if (empty($data["port"])) {
				return $value;
			} else {
				return $value .= ":" . $data["port"];
			}
		})->withAttr("create_time", function ($value) {
			return $this->context->date("Y-m-d H:i:s", $value);
		})->order("create_time", "desc")->select()->toArray();
		return jsonrule(["data" => \App\Support\AdminLogDescription::rows($list, "new_desc", entities: []), "status" => 200]);
	}

}
