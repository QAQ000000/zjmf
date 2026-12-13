<?php

/**
 * @title 网关日志/错误日志
 * @param .name:gateway type:string default: require:0 other: desc:网关名
 * @param .name:data type:string default: require:0 other: desc:需要记录的访问数据(json)
 * @param .result:gateway type:string default: require:0 other: desc:描述/错误信息
 */
function gateway_log($gateway = "", $data = "", $result = "")
{
	$idata = ["create_time" => time(), "gateway" => $gateway, "data" => $data, "result" => $result];
	\App\Support\ThinkDbBridge::name("gateway_log")->insertGetId($idata);
}

/**
 * @title 网关支付日志
 * @author 上官🔪
 * @param .name:invoice_id type:int require:1 default:0 other: desc:支付的账单id
 * @param .name:trans_id type:int require:1 default:0 other: desc:支付的账单id
 * @param .name:payment type:string require:1 default:0 other: desc:支付网关名
 * @param .name:amount type:float require:1 default:0 other: desc:金额
 * @param .name:status type:string require:1 default:0 other: desc:状态
 * @param .name:description type:string require:0 default:0 other: desc:描述
 */
function payment_log($id, $currency, $trans_id, $payment, $amount, $status, $description = "")
{
	$log = db("pay_log")->where("invoice_id", $id)->find();
	if (empty($log)) {
		$data = ["invoice_id" => $id ?? 0, "currency" => $currency ?? "", "trans_id" => $trans_id ?? 0, "create_time" => time(), "payment" => $payment ?? "", "amount" => $amount ?? 0, "status" => $status ?? "success", "description" => $description ?? ""];
		db("pay_log")->insert($data);
	}
}

/**
 * @title 余额变动日志
 * @author 上官🔪
 * @param .name:invoice_id type:int require:1 default:0 other: desc:支付的账单id
 * @param .name:payment type:string require:1 default:0 other: desc:支付网关名
 * @param .name:amount type:float require:1 default:0 other: desc:金额
 * @param .name:rel_id type:string require:1 default:0 other: desc:关联id
 */
function _credit_log($uid, $description, $amount, $rel_id = 0, $notes = "")
{
	$data = ["uid" => $uid, "description" => $description, "amount" => $amount, "create_time" => time(), "relid" => $rel_id, "notes" => $notes ?: ""];
	return \App\Support\ThinkDbBridge::name("credit")->insert($data);
}

/**
 * @title 余额变动(增加每次约变动之后，账户所剩余额)
 * @param $data
 * @return int|string
 */
function credit_log($data)
{
	$client_credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $data["uid"])->value("credit");
	$request = ($data['wallet_request_id'] ?? '') === '' ? [] : ['wallet_request_id' => $data['wallet_request_id']];
	return \App\Support\ThinkDbBridge::name("credit")->insert(["uid" => $data["uid"], "description" => $data["desc"], "amount" => $data["amount"], "relid" => $data["relid"] ?? 0, "notes" => $data["notes"] ?? "", "balance" => $client_credit, "create_time" => time(), "aff_refund" => $data["aff_refund"] ?? 0] + app(\App\Services\Billing\Core\CreditLedger::class)->attributes($data) + $request);
}
