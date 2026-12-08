<?php

namespace App\Services\Billing\Home;

use App\Support\ThinkDbBridge;

final class Recharge
{
    public function __construct(private readonly HomePaymentContext $context) {}

	/**
	 * @title
	 * 充值中心页面
	 * @description 接口说明:充值中心页面
	 * @author wyh
	 * @url /recharge_page
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:size type:int require:0  other: desc:长度
	 * @param .name:order type:string require:0  other: desc:排序字段(trans_id,amount_in,pay_time,type,gateway)
	 * @param .name:sort type:string require:0  other: desc:排序规则(asc/desc)
	 * @param .name:keywords type:string require:0  other: desc:关键字搜索(trans_id,amount_in)
	 * @method get
	 * @return trans_id:流水单号
	 * @return amount_in:金额
	 * @return pay_time:交易日期
	 * @return type:来源
	 * @return gateway:支付方式
	 */
	public function rechargePage()
	{
		$uid = request()->uid;
		$params = $this->context->request->only(["limit", "page", "order", "sort", "keywords"]);
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "trans_id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$keywords = isset($params["keywords"]) && !empty($params["keywords"]) ? $params["keywords"] : "";
		if (!in_array($order, ["trans_id", "amount_in", "pay_time", "type", "gateway"])) {
			return jsons(["status" => 400, "msg" => lang("排序字段错误")]);
		}
		$data = [];
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$currency_id = priorityCurrency($uid);
		$matchedGateways = [];
		if (isset($keywords[0])) {
			foreach (gateway_list() as $v) {
				if (strpos($v["title"], $keywords) !== false) {
					$matchedGateways[] = $v["name"];
				}
			}
		}
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,prefix,suffix,code")->where("id", $currency_id)->find();
		$data["currency"] = $currency;
		if (!!$this->checkEnabled()) {
			$data["allow_recharge"] = 1;
			$data["credit"] = $credit;
			$data["currency"] = $currency;
			$data["gateways"] = gateway_list();
		} else {
			$data["allow_recharge"] = 0;
		}
		$count = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.trans_id,a.amount_in,a.pay_time,a.gateway")->where("a.uid", $uid)->where("a.delete_time", 0)->count();
		$accounts = \App\Support\ThinkDbBridge::name("accounts")->alias("a")->field("a.trans_id,a.amount_in,a.pay_time,a.gateway,a.amount_out,a.invoice_id,a.description")->withAttr("amount_in", function ($value, $data) use($currency) {
			if ($data["amount_out"] > 0) {
				return "-" . $data["amount_out"] . $currency["suffix"];
			} else {
				return $value . $currency["suffix"];
			}
		})->withAttr("gateway", function ($value) {
			foreach (gateway_list() as $v) {
				if ($v["name"] == $value) {
					return $v["title"];
				}
			}
		})->where(function (\think\db\Query $query) use($keywords, $matchedGateways) {
			if (isset($keywords[0])) {
				if (!empty($matchedGateways)) {
					$query->whereIn("a.gateway", $matchedGateways);
					$query->whereOr("a.trans_id", "like", "%{$keywords}%");
				} else {
					$query->where("a.trans_id", "like", "%{$keywords}%");
				}
				$query->whereOr("a.amount_in", "like", "%{$keywords}%");
			}
		})->where("a.uid", $uid)->where("a.delete_time", 0)->limit($limit)->page($page)->order($order, $sort)->select()->toArray();
		$accounts_filter = [];
		foreach ($accounts as $key => $account) {
			$invoice_id = $account["invoice_id"];
			if (!empty($invoice_id)) {
				$type = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoice_id)->value("type");
				if ($account["amount_out"] > 0) {
					$type_zh = "产品退款";
				} elseif ($type == "renew") {
					$type_zh = "续费";
				} elseif ($type == "product") {
					$type_zh = "产品";
				} elseif ($type == "recharge") {
					$type_zh = "充值";
				} else {
					$type_zh = "";
				}
			} else {
				if ($account["description"] == "推介计划佣金提现") {
					$type_zh = "推介计划佣金提现";
				} else {
					$type_zh = "退款至余额入账";
				}
			}
			$accounts[$key]["type"] = $type_zh;
		}
		$data["count"] = $count;
		$data["invoices"] = $accounts;
		$currencyId = priorityCurrency($uid);
		$user_rate = \App\Support\ThinkDbBridge::name("currencies")->where("id", $currencyId)->value("rate");
		$default_rate = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("rate");
		$rate = bcdiv($user_rate, $default_rate, 2);
		$data["addfunds_minimum"] = bcmul(configuration("addfunds_minimum"), $rate, 2);
		$data["addfunds_maximum"] = bcmul(configuration("addfunds_maximum"), $rate, 2);
		$data["addfunds_maximum_balance"] = bcmul(configuration("addfunds_maximum_balance"), $rate, 2);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 余额充值
	 * @description 接口说明
	 * @author 上官🔪
	 * @url /recharge
	 * @method post
	 * @param .name:payment type:string require:1  other: desc:网关名(如WxPay)
	 * @param .name:amount type:decimal require:1  other: desc:金额
	 * @return
	 * @throws
	 * @route('recharge','get')
	 */
	public function recharge()
	{
		if ($this->checkEnabled() != 1) {
			return jsons(["status" => 400, "msg" => "充值未开放"]);
		}
		$uid = $this->context->request->uid;
		$param = $this->context->request->param();
		// The legacy float rule accepts exponent notation, which BC Math cannot read.
		if (!is_numeric($param["amount"] ?? null) || !preg_match('/^\+?(?:\d+(?:\.\d*)?|\.\d+)$/D', (string) $param["amount"])) {
			return jsons(["status" => 400, "msg" => "充值金额格式错误"]);
		}
		$validate = new \app\home\validate\RechargeValidate();
		if (!$validate->check($param)) {
			return jsons(["status" => 400, "msg" => $validate->getError()]);
		}
		if (!$this->context->gatewayEnabled($param["payment"])) {
			return jsons(["status" => 400, "msg" => " 不存在的网关！"]);
		}
		$currencyId = priorityCurrency($uid);
		$user_rate = \App\Support\ThinkDbBridge::name("currencies")->where("id", $currencyId)->value("rate");
		$default_rate = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("rate");
		if (!is_numeric($user_rate) || !is_numeric($default_rate) || $user_rate <= 0 || $default_rate <= 0) {
			return jsons(["status" => 400, "msg" => "充值货币汇率无效"]);
		}
		$rate = bcdiv($user_rate, $default_rate, 2);
		$data = ["uid" => $uid, "create_time" => time(), "due_time" => time(), "subtotal" => $param["amount"], "total" => $param["amount"], "status" => "Unpaid", "payment" => $param["payment"], "type" => "recharge"];
		$data2 = ["uid" => $uid, "type" => "recharge", "description" => "用户充值", "amount" => $param["amount"], "due_time" => strtotime("+365 day")];
		$credit = db("clients")->where(["id" => $uid])->value("credit");
		$userMinRecharge = configuration("addfunds_minimum") * $rate;
		if ($param["amount"] < $userMinRecharge) {
			$tmp_userMinRecharge = ceil($userMinRecharge * 100) / 100;
			return jsons(["msg" => "最小充值金额:{$tmp_userMinRecharge}", "status" => 400]);
		}
		$userMaxRecharge = configuration("addfunds_maximum") * $rate;
		if ($userMaxRecharge < $param["amount"]) {
			return jsons(["msg" => "最大充值金额:{$userMaxRecharge}", "status" => 400]);
		}
		$userMaxCredit = configuration("addfunds_maximum_balance") * $rate;
		// $credit is a decimal string; adding it to the amount as floats turned
		// "999999.90" + "0.10" into 1000000 and could reject or admit the wrong amount.
		if (bccomp((string) $userMaxCredit, bcadd((string) $credit, (string) $param["amount"], 2), 2) < 0) {
			return jsons(["msg" => "超出允许的余额上限:{$userMaxCredit}", "status" => 400]);
		}
		if (!$this->checkActivate($uid)) {
			return jsons(["msg" => "你需要有激活的订单后方可充值", "status" => 400]);
		}
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$res = ThinkDbBridge::name("invoices")->where(["uid" => $uid, "status" => "Unpaid", "type" => "recharge", "delete_time" => 0, "is_delete" => 0])
				->where("payment_status", "<>", "Paid")->lock()->find();
			if (!empty($res)) {
				if ($res["credit"] > 0) {
					\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->setInc("credit", $res["credit"]);
				}
				$accounts = ThinkDbBridge::name("accounts")->where("uid", $uid)->where("invoice_id", $res["id"])->where("delete_time", 0)->select()->toArray();
				$amount_in = $amount_out = 0;
				foreach ($accounts as $account) {
					$amount_in += $account["amount_in"];
					$amount_out += $account["amount_out"];
				}
				$credit = $amount_in - $amount_out;
				if ($credit > 0) {
					\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->setInc("credit", $credit);
					ThinkDbBridge::name("invoices")->where("id", $res["id"])->update(["status" => "Paid", "payment_status" => "Paid"]);
				}
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $res["id"])->update(["is_delete" => 1]);
			}
			$invoice_id = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($data);
			$url = "viewbilling?id=" . $invoice_id;
			\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoice_id)->update(["url" => $url]);
			$data2["invoice_id"] = $invoice_id;
			ThinkDbBridge::name("invoice_items")->insertGetId($data2);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Throwable $e) {
			ThinkDbBridge::rollback();
			report($e);
			return jsons(["status" => 400, "msg" => "天!!! 启动支付失败了..."]);
		}

		app(\App\Services\Bots\BotNotifications::class)->invoiceCreated((int) $invoice_id);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["invoice_id" => $invoice_id]]);
	}
	public function checkActivate($uid)
	{
		$status = configuration("addfunds_require_order");
		if ($status == 1) {
			$res = db("orders")->where("uid", $uid)->where("delete_time", 0)->where("status", "Active")->value("id");
			if (empty($res)) {
				return false;
			}
		}
		return true;
	}
	public function checkEnabled()
	{
		return configuration("addfunds_enabled");
	}
}
