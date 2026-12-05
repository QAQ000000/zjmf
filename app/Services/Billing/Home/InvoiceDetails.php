<?php

namespace App\Services\Billing\Home;


final class InvoiceDetails
{
    public function __construct(private readonly mixed $request) {}

	/**
	 * 显示创建资源表单页.
	 * @return \think\Response
	 */
	public function create()
	{
		$uid = intval(request()->uid);
		$size = input("size/d") ?? config("page_size");
		$page = input("page/d") ?? config("page_num");
		$field = input("page", "", "htmlspecialchars");
		$sort = input("page/d", "", "htmlspecialchars");
		$status = input("status", "", "htmlspecialchars");
		$data = ["page" => $page, "size" => $size, "field" => $field, "sort" => $sort, "status" => $status];
		$validate = new \app\home\validate\UserInvoiceValidate();
		if (!$validate->check($data)) {
			return jsons($validate->getError(), 400);
		}
		$where = ["uid" => $uid];
		if (input("?status")) {
			$where["i.status"] = input("status", "", "htmlspecialchars");
		}
		$rows = db("invoice_items")->where($where)->field("id,create_time,due_time,description,amount,type,rel_id,")->withAttr("type", function ($value, $data) {
			if ($value == "recharge") {
				return "充值";
			} elseif ($value == "product") {
				return "购买产品";
			} elseif ($value == "renew") {
				return "续费产品";
			}
		})->page($page, $size)->order($field, $sort)->select();
		$count = $rows->count();
		$page = ["page" => $page, "size" => $size, "total" => $count, "total_page" => ceil($count / $size)];
		return jsons(["data" => $rows, "page" => $page, "status" => 200, "msg" => "ok"]);
	}
	/**
	 * @title 用户账单详情
	 * @description 接口说明:
	 * @param .name:id type:int require:1  other: desc:账单id
	 * @return invoices:账单@
	 * @invoices id:账单id  uid:用户id subtotal:总计 status:支付状态 payment:支付方式 .username:用户名
	 * @return host:账单项目@
	 * @host num:产品id@ type:类型 description:描述 amount:金额
	 * @throws
	 * @author 上官磨刀
	 * @url /invoices/:id
	 * @method get
	 */
	public function read($id)
	{
		$uid = intval(request()->uid);
		$where = ["i.uid" => $uid, "i.id" => $id];
		$row = db("invoices")->alias("i")->join("clients c", "c.id=i.uid")->field("i.id,i.uid,c.username,i.create_time,i.due_time,i.payment,i.credit,i.subtotal,i.status,i.payment,c.username,c.country,c.province,c.city")->where($where)->find();
		if (empty($row)) {
			return jsons(["status" => 400, "msg" => "不存在的订单!"], 400);
		}
		$host = db("invoice_items")->field("id,rel_id,type,description,amount")->where("invoice_id", $row["id"])->select();
		$hosts = [];
		foreach ($host as $k => $v) {
			if (isset($hosts[$v["rel_id"]])) {
				array_push($hosts[$v["rel_id"]], $v);
			} else {
				$hosts[$v["rel_id"]][] = $v;
			}
		}
		$rows = ["invoices" => $row, "host" => $hosts];
		return jsons(["data" => $rows, "status" => 200, "msg" => "ok"]);
	}
	/**
	 * @title 账单详情
	 * @description 接口说明:账单详情
	 * @param .name:id type:int require:1  other: desc:账单ID
	 * @return  payee:收款人
	 * @return  detail:账单详情@
	 * @detail  username:用户名
	 * @detail  companyname:公司名
	 * @detail  status:支付状态
	 * @detail  paid_time:支付时间
	 * @detail  payment:支付方式
	 * @detail  subtotal:总计
	 * @detail  total:小计
	 * @detail  credit:余额
	 * @return  invoice_items:账单子项@
	 * @invoice_items  type:类型
	 * @invoice_items  description:描述
	 * @invoice_items  amount:金额
	 * @throws
	 * @author wyh
	 * @time 2020-11-26
	 * @url /get_invoices_detail
	 * @method GET
	 */
	public function getInvoicesDetail()
	{
		$items = config("invoice_type");
		$uid = request()->uid;
		$params = $this->request->param();
		$id = intval($params["id"] ?? 0);
		if ($id <= 0) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$tmp = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("id", $id)->where("delete_time", 0)->where("is_delete", 0)->find();
		if (empty($tmp)) {
			return jsons(["status" => 400, "msg" => "账单不存在"]);
		}
		$invoice_payment_status = config("invoice_payment_status");
		$gateways = gateway_list();
		$detail = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("b.username,b.companyname,a.status,a.status as status_zh,a.paid_time,a.payment,a.payment as payment_zh,a.subtotal,a.total,a.credit,a.id,a.url,b.phonenumber,a.create_time,a.use_credit_limit")->leftJoin("clients b", "a.uid = b.id")->where("a.id", $id)->where("a.uid", $uid)->withAttr("status_zh", function ($value, $data) use($invoice_payment_status) {
			return ($invoice_payment_status[$data["status"]] ?? "") ?: "";
		})->withAttr("payment_zh", function ($value, $data) use($gateways) {
			foreach ($gateways as $v) {
				if ($v["name"] == $data["payment"]) {
					return $v["title"];
				}
				if ($data["subtotal"] == $data["credit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "余额支付";
				}
				if (1 == $data["use_credit_limit"] && ($data["status"] == "Paid" || $data["status"] == "Refunded")) {
					return "信用额支付";
				}
			}
			return "";
		})->withAttr("credit", function ($value, $data) {
			return bcsub($data["subtotal"], $data["total"], 2);
		})->find();
		$invoice_items = \App\Support\ThinkDbBridge::name("invoice_items")->field("type,description,description2,amount,type as type_zh,rel_id")->where("invoice_id", $id)->where("uid", $uid)->withAttr("type_zh", function ($value, $data) use($items) {
			return ($items[$data["type"]] ?? "") ?: "";
		})->order("rel_id", "desc")->select()->toArray();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.id,a.pay_time,a.gateway,a.trans_id,a.amount_in,a.amount_out,a.fees")->withAttr("gateway", function ($value) use($gateways) {
			foreach ($gateways as $v) {
				if ($value == $v["name"]) {
					return $v["title"];
				}
			}
			return $value;
		})->where("a.invoice_id", $id)->where("a.delete_time", 0)->select()->toArray();
		$credit_log_uses = \App\Support\ThinkDbBridge::name("credit")->field("id,create_time as pay_time,amount as amount_in,description as gateway")->withAttr("gateway", function ($value) use($id) {
			if ($value == "Credit Applied to Invoice #{$id}") {
				return lang("余额支付");
			}
			if ($value == "Credit Removed from Invoice #{$id}") {
				return lang("已移除余额");
			}
			if ($value == "Credit Applied to Renew Invoice #{$id}") {
				return lang("余额支付");
			}
		})->where("description", "like", "%Credit Applied to Invoice #{$id}")->whereOr("description", "like", "%Credit Removed from Invoice #{$id}")->whereOr("description", "like", "%Credit Applied to Renew Invoice #{$id}")->select()->toArray();
		foreach ($credit_log_uses as $k => $v) {
			$v["id"] = "";
			$v["trans_id"] = "";
			$v["fees"] = "";
			array_push($accounts, $v);
		}
		if (1 == $detail["use_credit_limit"] && ($detail["status"] == "Paid" || $detail["status"] == "Refunded")) {
			$credit_limit["id"] = "";
			$credit_limit["trans_id"] = "";
			$credit_limit["fees"] = "";
			$credit_limit["amount_in"] = $detail["subtotal"];
			$credit_limit["gateway"] = "信用额支付";
			$credit_limit["pay_time"] = $detail["paid_time"];
			array_push($accounts, $credit_limit);
		}
		foreach ($invoice_items as &$invoice_item) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.groupid,a.productid")->leftJoin("products b", "a.productid = b.id")->where("a.id", $invoice_item["rel_id"])->find();
			$nav_val = (new \app\common\logic\Menu())->proGetNavId($host["productid"] ?? null);
			$invoice_item["groupid"] = ($nav_val["id"] ?? null) ?: 1;
			$invoice_item["hid"] = ($host["id"] ?? null) ?: 0;
			if ($invoice_item["type"] == "host") {
				$customfields = $host ? \App\Support\ThinkDbBridge::name("customfields")->where(["relid" => $host["productid"], "type" => "product"])->select()->toArray() : [];
				$tmp_arr = [];
				if (!empty($customfields[0])) {
					foreach ($customfields as $v) {
						if ($v["showorder"]) {
							$customfieldsvalues = \App\Support\ThinkDbBridge::name("customfieldsvalues")->where([["fieldid", "=", $v["id"]], ["relid", "=", $host["id"]]])->value("value");
							$tmp_arr[] = "{$v["fieldname"]}={$customfieldsvalues}";
						}
					}
				}
				if (!empty($invoice_item["description2"])) {
					$invoice_item["description"] = $invoice_item["description2"] . "\n" . implode("\n", $tmp_arr);
				} else {
					$invoice_item["description"] .= "\n" . implode("\n", $tmp_arr);
				}
			}
		}
		if ($invoice_items) {
			$host_ids_arr = array_filter($invoice_items, function ($v) {
				return $v["type"] == "host" ? true : false;
			});
			if ($host_ids_arr) {
				$host_ids = array_filter(array_column($host_ids_arr, "rel_id", "id"));
				$host_data = \App\Support\ThinkDbBridge::name("host")->whereIn("id", $host_ids)->select()->toArray();
				if ($host_data) {
					$host_data = array_column($host_data, null, "id");
					foreach ($invoice_items as $key => $m) {
						if ($m["type"] == "host" && isset($host_data[$m["rel_id"]])) {
							$new_des = explode("\n", $m["description"]);
							$new_des_0 = explode("(", $new_des[0]);
							$new_des[0] = $new_des_0[0] . "-" . $host_data[$m["rel_id"]]["domain"];
							$new_des[0] .= $host_data[$m["rel_id"]]["dedicatedip"] ? "(" . $host_data[$m["rel_id"]]["dedicatedip"] . ")" : "";
							if (!empty($new_des_0[1])) {
								$new_des[0] .= "(" . $new_des_0[1];
							}
							$new_des = implode("\n", $new_des);
							$invoice_items[$key]["description"] = $new_des;
						}
					}
				}
			}
		}
		$client_currency = getUserCurrency($uid);
		$data = ["payee" => configuration("company_name"), "detail" => $detail, "invoice_items" => $invoice_items, "currency" => $client_currency, "accounts" => $accounts ?? []];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
