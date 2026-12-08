<?php

/**
 * 验证处理支付
 */
function check_pay($data)
{
	return (new \app\home\controller\OrderController())->orderPayHandle($data);
}

/**
 *验证account信息
 */
function check_account_id($id)
{
	if (!empty($id)) {
		return db("accounts")->where("trans_id", $id)->value("id");
	} else {
		return 0;
	}
}

/**
 *获取开通的host_id
 */
function get_pay_host_id($id)
{
	return db("invoice_items")->where("invoice_id", $id)->distinct(true)->column("rel_id");
}

/**
 * 时间 2020-05-26
 * @title 添加自定义订单
 * @desc 添加自定义订单
 * @author huanghao
 * @version v1
 * @param   int  $params['uid'] 用户ID
 * @param   float  $params['price'] 价格
 * @param   string  $params['type'] 账单类型(不传默认custom)
 * @param   int  $params['relid'] 子帐单关联ID
 * @param   string  $params['description'] 子帐单描述
 */
function add_custom_invoice($params = [])
{
	if (empty($params["uid"])) {
		$result["status"] = 400;
		$result["msg"] = "";
		return $result;
	}
	$payment = getGateway($params["uid"]);
	if ($params["price"] < 0.01) {
		$result["status"] = 400;
		$result["msg"] = "";
		return $result;
	}
	$type = $params["type"] ?? "custom";
	$invoices_data = ["uid" => $params["uid"], "create_time" => time(), "due_time" => time(), "paid_time" => 0, "last_capture_attempt" => 0, "subtotal" => $params["price"], "credit" => 0, "tax" => 0, "tax2" => 0, "total" => $params["price"], "taxrate" => 0, "taxrate2" => 0, "status" => "Unpaid", "payment" => $payment, "notes" => "", "type" => $type];
	$invoices_item = ["uid" => $params["uid"], "type" => $type, "rel_id" => $params["relid"], "description" => $params["description"] ?? "", "amount" => $params["price"], "notes" => "", "payment" => $payment];
	$order_data = ["uid" => $params["uid"], "ordernum" => cmf_get_order_sn(), "status" => "Pending", "create_time" => time(), "update_time" => 0, "amount" => $params["price"], "payment" => $payment];
	\App\Support\ThinkDbBridge::startTrans();
	try {
		$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($invoices_data);
		$invoices_item["invoice_id"] = $invoice_id;
		$order_data["invoiceid"] = $invoice_id;
		\App\Support\ThinkDbBridge::name("invoice_items")->insertGetId($invoices_item);
		$orderid = \App\Support\ThinkDbBridge::name("orders")->insertGetId($order_data);
		\App\Support\ThinkDbBridge::commit();
		$result["status"] = 200;
		$result["invoiceid"] = $invoice_id;
		$result["orderid"] = $orderid;
	} catch (Exception $e) {
		\App\Support\ThinkDbBridge::rollback();
		$result["status"] = 400;
		$result["msg"] = $e->getMessage();
	}
	return $result;
}

function dcim_callback($invoiceid = 0)
{
	return app(\App\Services\Logic\DcimAddOnDelivery::class)->deliver((int) $invoiceid);
}

function invoiceTypeToDescription($type, $invoiceid = null)
{
	if ($type == "product") {
		$description = "购买产品";
	} elseif ($type == "renew") {
		$description = "产品续费";
	} elseif ($type == "recharge") {
		$description = "用户充值";
	} elseif ($type == "custom") {
		$description = "自定义充值";
	} elseif ($type == "upgrade") {
		$description = "升降级";
	} elseif ($type == "combine") {
		$ids = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "combine")->column("rel_id");
		$description = "批量支付#" . implode(",#", $ids);
	} elseif ($type == "down") {
		$description = "降级";
	} else {
		$description = "";
	}
	return $description;
}

function get_order_num_by_date(int $days = 7, $status = "")
{
	$start = strtotime(date("Y-m-d", strtotime("-" . ($days - 1) . " days")));
	if (empty($status)) {
		$count = \App\Support\ThinkDbBridge::name("orders")->fieldRaw("from_unixtime(create_time, \"%Y-%m-%d\") date,count(id) count,sum(amount) amount_total")->where("create_time", ">=", $start)->where("delete_time", 0)->group("date")->select()->toArray();
	} else {
		$count = \App\Support\ThinkDbBridge::name("orders")->alias("a")->fieldRaw("from_unixtime(a.create_time, \"%Y-%m-%d\") date,count(a.id) count,sum(amount) amount_total")->leftJoin("invoices b", "a.invoiceid=b.id")->where("a.create_time", ">=", $start)->where("b.status", $status)->where("b.delete_time", 0)->where("a.delete_time", 0)->group("date")->select()->toArray();
	}
	return array_values($count);
}

function pay($invoiceid)
{
	$theme = \App\Services\Theme\ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
	$paymodal = app(\App\Services\Theme\BladeRenderer::class)->renderBlade("themes.clientarea.".$theme.".includes.paymodal", [], $theme, ["autoinclude" => false]);
	return $paymodal . "<a href=\"javascript: payamount({$invoiceid});\" class=\"text-primary mr-2\" id=\"{$invoiceid}\"><i class=\"fas fa-check-circle\"></i>支付</a>";
}
