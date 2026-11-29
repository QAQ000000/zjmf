<?php

namespace App\Http\Controllers\Home;

use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceCombination;
use App\Support\ThinkDbBridge;

/**
 * @title 支付
 * @description 接口说明
 */
class PayController extends CommonController
{
	/**
	 * @title 可用【支付】网关列表
	 * @description 接口说明
	 * @author 上官🔪
	 * @url /get_gateways/[:gateways]/
	 * @method get
	 * @param .name:gateways type:string require:1 default:gateways other: desc:模块名[gateways,addons]
	 * @return .id:id
	 * @return .name:网关名
	 * @return .title:描述
	 * @return .module:所属模块
	 */
	public function getGatewayList($module = "gateways")
	{
		$data = gateway_list($module);
		return jsons(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
	}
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
		$params = $this->request->only(["limit", "page", "order", "sort", "keywords"]);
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
		$uid = $this->request->uid;
		$param = $this->request->param();
		$validate = new \app\home\validate\RechargeValidate();
		if (!$validate->check($param)) {
			return jsons(["status" => 400, "msg" => $validate->getError()]);
		}
		if (!get_gateway_status($param["payment"])) {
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
		if ($userMaxCredit < $credit + $param["amount"]) {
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

		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["invoice_id" => $invoice_id]]);
	}
	private function checkActivate($uid)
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
	private function checkEnabled()
	{
		return configuration("addfunds_enabled");
	}
	/**
	 * @title 账单页面数据
	 * @description 接口说明:账单页面数据
	 * @author 萧十一郎
	 * @url /invoice_page
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @return invoice_subtotal:小计
	 * @return invoice_credit:账单已使用余额
	 * @return invoice_total:合计
	 * @return due_time:账单到期时间
	 * @return item_data:账单子项数据@
	 * @item_data  description:账单子项描述
	 * @item_data  type:账单子项类型
	 * @item_data  amount:账单子项金额
	 * @return gateway_list:支持的网关数据
	 * @return user_credit:用户可用余额
	 */
	public function invoicePage(\think\Request $request)
	{
		$uid = $request->uid;
		$invoiceid = input("post.invoiceid", null, "int");
		if (empty($invoiceid)) {
			return jsons(["status" => "406", "msg" => "账单id不能为空"]);
		}
		$invoice_data = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
		if ($invoice_data["status"] == "Paid" || $invoice_data["total"] == 0) {
			return jsons(["status" => "406", "msg" => "账单已支付"]);
		}
		if (empty($invoice_data) || !empty($invoice_data["delete_time"])) {
			return jsons(["status" => "406", "msg" => "账单已过期过或未找到"]);
		}
		$currency = getUserCurrency($uid);
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$returndata = [];
		$returndata["invoice_subtotal"] = $invoice_data["subtotal"];
		$returndata["invoice_credit"] = $invoice_data["credit"];
		$returndata["invoice_total"] = $invoice_data["total"];
		$returndata["due_time"] = $invoice_data["due_time"];
		$item_data = \App\Support\ThinkDbBridge::name("invoice_items")->field("amount,type,description")->where("invoice_id", $invoiceid)->select()->toArray();
		$returndata["item_data"] = $item_data;
		$returndata["gateway_list"] = gateway_list("gateways");
		$user_info = \App\Support\ThinkDbBridge::name("clients")->field("credit")->where("id", $uid)->find();
		$user_credit = $user_info["credit"];
		$returndata["user_credit"] = $user_credit;
		return jsons(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 使用余额--页面
	 * @description 接口说明:使用余额--页面
	 * @author wyh
	 * @url /use_credit_page
	 * @method GET
	 * @param .name:invoiceid type:number require:1 default: other: desc:要支付的账单id
	 * @return invoiceid:账单ID
	 * @return invoice_credit:账单已使用余额
	 * @return total:账单总额
	 * @return credit:用户余额
	 * @return amount:剩余需支付金额
	 * @return currency:货币信息
	 * @return used:是否已使用余额,1是（打钩），0否
	 */
	public function useCreditPage()
	{
		$invoiceId = $this->request->param("invoiceid");
		$uid = (int) $this->request->uid;
		$invoice = $this->canUseTemplateInvoice($this->request) ? $this->templateInvoice($uid, $invoiceId) : null;
		if (!$invoice || !$this->isTemplateInvoicePayable($invoice)) {
			return jsons(["status" => 406, "msg" => "账单未找到或不可支付"]);
		}

		$data = $this->creditPageData($invoice, $uid);
		$data["invoiceid"] = $invoiceId;
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function canUseTemplateInvoice(\think\Request $request): bool
	{
		$uid = (int) $request->uid;
		$contactId = (int) $request->contactid;
		if ($uid <= 0) {
			return false;
		}
		if ($contactId === 0) {
			return true;
		}
		$permissions = ThinkDbBridge::name("contacts")->where("id", $contactId)->where("uid", $uid)
			->where("status", 1)->value("permissions");
		return is_string($permissions) && in_array("invoices", array_map("trim", explode(",", $permissions)), true);
	}

	public function templateInvoice(int $uid, mixed $invoiceId, bool $lock = false): ?array
	{
		$id = is_scalar($invoiceId) && !is_bool($invoiceId) && !is_float($invoiceId) ? filter_var($invoiceId, FILTER_VALIDATE_INT) : false;
		if ($uid <= 0 || $id === false || $id <= 0) {
			return null;
		}
		$query = ThinkDbBridge::name("invoices")->where("id", $id)->where("uid", $uid)
			->where("delete_time", 0)->where("is_delete", 0);
		return ($lock ? $query->lock() : $query)->find();
	}

	public function isTemplateInvoicePayable(array $invoice): bool
	{
		return $invoice["status"] === "Unpaid" && $invoice["payment_status"] !== "Paid" && $invoice["total"] > 0
            && !app(InvoiceCombination::class)->isReserved($invoice);
	}

	public function creditPageData(array $invoice, int $uid): array
	{
		$client = ThinkDbBridge::name("clients")->field("credit,defaultgateway")->where("id", $uid)->find();
		$credit = $client["credit"] ?? "0.00";
		$gateways = gateway_list();
		$names = array_column($gateways, "name");
		$default = $client["defaultgateway"] ?? "";

		return [
			"invoiceid" => $invoice["id"],
			"invoice_credit" => $invoice["credit"],
			"total" => $invoice["subtotal"],
			"credit" => $credit,
			"amount" => bcsub((string) $invoice["subtotal"], (string) $credit, 2),
			"currency" => getUserCurrency($uid) ?? [],
			"used" => (int) ($invoice["subtotal"] > $invoice["total"]),
			"gateway_list" => $gateways,
			"deduction" => min($invoice["subtotal"], $credit),
			"payment" => in_array($default, $names, true) ? $default : ($names[0] ?? ""),
		];
	}

	public function creditLimitPageData(array $invoice, int $uid): array
	{
		$client = ThinkDbBridge::name("clients")->field("credit_limit,is_open_credit_limit")->where("id", $uid)->find();
		$open = configuration("credit_limit") == 1 ? ($client["is_open_credit_limit"] ?? 0) : 0;
		$invoices = ThinkDbBridge::name("invoices")->where("uid", $uid)->where("is_delete", 0)->getBuilder();
		$pending = (clone $invoices)->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->sum("total");
		$unpaid = $invoices->where("type", "credit_limit")->where("status", "Unpaid")->sum("total");
		$used = round($pending + $unpaid, 2);

		return [
			"is_open_credit_limit" => $open,
			"credit_limit_balance" => round(max(0, ($client["credit_limit"] ?? 0) - $used), 2),
			"subtotal" => $invoice["subtotal"],
			"is_open_shd_credit_limit" => configuration("shd_credit_limit"),
		];
	}

	public function templatePaymentAmounts(array $invoice, string $wallet, bool $useBalance): array
	{
		$paid = max("0.00", bcsub((string) $invoice["total"], (string) getSurplus($invoice["id"]), 2));
		$postedCredit = $useBalance ? (string) $invoice["credit"] : "0.00";
		$total = bcsub((string) $invoice["subtotal"], $postedCredit, 2);
		$remaining = max("0.00", bcsub($total, $paid, 2));
		$deduction = $useBalance ? min(max($wallet, "0.00"), $remaining) : "0.00";

		return [
			"total" => bcsub($total, $deduction, 2),
			"cash" => bcsub($remaining, $deduction, 2),
			"deduction" => $deduction,
		];
	}
	/**
	 * @title 向账单使用余额
	 * @description 接口说明:添加后需要重刷账单
	 * @author 萧十一郎
	 * @url /apply_credit
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:use_credit type:float require:1 default: other: desc:1使用余额,0不使用
	 * @param .name:enough type:int require:0 default:0 other: desc:全部够才支付
	 */
	public function applyCredit(\think\Request $request)
	{
		$uid = $request->uid;
		$param = $request->param();
		$invoiceid = intval($param["invoiceid"]);
		$use_credit = $param["use_credit"];
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return jsons($check_res);
		}
		if (!$use_credit) {
			try {
				if (!app(InvoiceBalance::class)->remove($invoice_data)) {
					return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return jsons(["status" => 400, "msg" => "支付失败"]);
			}
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["invoiceid" => $invoiceid]]);
		}
		$is_downstream = false;
		if ($request->is_api == 1) {
			$downstream_data = input("post.");
			$is_downstream = (strpos(($downstream_data["downstream_url"] ?? ""), "https://") === 0 || strpos(($downstream_data["downstream_url"] ?? ""), "http://") === 0) && strlen(($downstream_data["downstream_token"] ?? "")) == 32 && is_numeric(($downstream_data["downstream_id"] ?? null));
		}
        $balance = app(InvoiceBalance::class);
        $wallet = (string) (\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") ?? 0);
        if (bccomp($wallet, "0", 2) <= 0) {
            return jsons(["status" => 400, "msg" => "当前余额小于等于0,不可使用余额"]);
        }
        $remaining = $balance->unpaidAmount($invoice_data);
        if (bccomp($wallet, $remaining, 2) < 0 && $request->is_api == 1) {
            $result = ["status" => 400, "msg" => "余额不足：账单需{$remaining}，现余额{$wallet}"];
            if ($is_downstream) {
                $result["msg"] .= ",上游账单#" . $invoiceid . "完成支付后即可开通";
            }
            return jsons($result);
        }
        $debit = bccomp($wallet, $remaining, 2) >= 0 ? $remaining : $wallet;
        $paid_invoice_credit = bcadd((string) $invoice_data["credit"], $debit, 2);
        $paid_invoice_total = bcsub((string) $invoice_data["subtotal"], $paid_invoice_credit, 2);
        if (bccomp($debit, $remaining, 2) === 0) {
			try {
				if (!app(InvoiceBalance::class)->pay($invoice_data, (string) $paid_invoice_credit, $debit)) {
					return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
				}
			} catch (\RuntimeException $e) {
				report($e);
				return jsons(["status" => 400, "msg" => "支付失败:余额不足"]);
			}
			$result = $this->finishBalancePayment($invoice_data);
			if ($is_downstream && !empty($result["data"]["hostid"][0])) {
				$stream_info = \App\Support\ThinkDbBridge::name("host")->where("id", \intval($result["data"]["hostid"][0]))->value("stream_info");
				$stream_info = json_decode($stream_info, true) ?: [];
				$stream_info["downstream_url"] = $downstream_data["downstream_url"];
				$stream_info["downstream_token"] = $downstream_data["downstream_token"];
				$stream_info["downstream_id"] = $downstream_data["downstream_id"];
				\App\Support\ThinkDbBridge::name("host")->where("id", \intval($result["data"]["hostid"][0]))->update(["stream_info" => json_encode($stream_info)]);
			}
			return jsons($result);
		} else {
			if ($param["enough"] == 1) {
				return jsons(["status" => 400, "msg" => "余额不足"]);
			}
			if (!app(InvoiceBalance::class)->select($invoice_data, $paid_invoice_total)) {
				return jsons(["status" => 400, "msg" => "账单状态已变化，请刷新后重试"]);
			}
			return jsons(["status" => 200, "msg" => "使用余额成功", "data" => ["invoiceid" => $invoiceid, "url" => $invoice_data["url"] ?: ""]]);
		}
	}

	private function finishBalancePayment(array $invoice): array
	{
		$invoiceId = $invoice["id"];
		hook("invoice_paid", ["invoice_id" => $invoiceId]);
		(new \app\common\logic\Invoices())->processPaidInvoice($invoiceId);

		return ["status" => 1001, "msg" => "支付完成", "data" => [
			"hostid" => ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
				->where("type", "host")->where("delete_time", 0)->column("rel_id"),
			"url" => $invoice["url"] ?: "",
		]];
	}
	/**
	 * @title 向账单使用信用额
	 * @description 接口说明:向账单使用信用额
	 * @author xj
	 * @url /apply_credit_limit
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:账单id
	 * @param .name:use_credit_limit type:float require:1 default: other: desc:1使用余额,0不使用
	 * @param .name:enough type:int require:0 default:0 other: desc:全部够才支付
	 */
	public function applyCreditLimit(\think\Request $request, bool $fromTemplate = false)
	{
		$uid = $request->uid;
		$param = $request->param();
		$invoiceid = intval($param["invoiceid"]);
		$use_credit = $param["use_credit_limit"];
		$client = \App\Support\ThinkDbBridge::name("clients")->field("credit,credit_limit,is_open_credit_limit,currency")->where("id", $uid)->find();
		$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
		if ($client["is_open_credit_limit"] == 0) {
			return jsons(["status" => 400, "msg" => "系统不支持信用额支付"]);
		}
		if ($fromTemplate) {
			$invoice = $this->templateInvoice((int) $uid, $invoiceid);
			if (!$invoice || !$this->isTemplateInvoicePayable($invoice) || !$invoice["use_credit_limit"] || !$this->canUseTemplateInvoice($request)) {
				return jsons(["status" => 400, "msg" => "账单未找到或不可支付"]);
			}
		}
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
			if ($invoice_data["credit"] > 0) {
				return jsons(["status" => 400, "msg" => "当前账单使用了余额,不可使用信用额支付"]);
			}
			if ($invoice_data["type"] == "credit_limit") {
				return jsons(["status" => 400, "msg" => "信用额账单不可使用信用额支付"]);
			}
		} else {
			return jsons($check_res);
		}
		if ($fromTemplate) {
			$invoice_data["total"] = $invoice_data["subtotal"];
		}
		$credit_limit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit_limit");
		$amount_to_be_settled = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $uid)->sum("total");
		$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $uid)->sum("total");
		$credit_limit_used = number_format($amount_to_be_settled + $unpaid, 2, ".", "");
		$use_credit_limit = number_format($credit_limit - $credit_limit_used > 0 ? $credit_limit - $credit_limit_used : 0, 2, ".", "");
		if ($use_credit_limit < $invoice_data["total"]) {
			return jsons(["status" => 400, "msg" => "当前信用额余额不足,不可使用信用额支付"]);
		}
		$time = time();
		$update_invoice = ["paid_time" => $time, "status" => "Paid", "use_credit_limit" => 1, "payment_status" => "Paid"];
		if (!$fromTemplate) {
			hook("invoice_paid", ["invoice_id" => $invoiceid]);
		}
		$invoice_logic = new \app\common\logic\Invoices();
		\App\Support\ThinkDbBridge::startTrans();
		try {
            $combination = app(InvoiceCombination::class);
            $locked = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)
                ->where("delete_time", 0)->where("is_delete", 0)->whereIn("status", InvoiceBalance::PAYABLE_STATUSES)
                ->where("payment_status", "<>", "Paid")->lock()->find();
            if (!$locked || !$combination->canPay($locked)) {
                throw new \RuntimeException("Invoice is no longer payable");
            }
			$payable = ThinkDbBridge::name("invoices")->where("id", $invoiceid);
			if ($fromTemplate) {
				$update_invoice["total"] = $invoice_data["subtotal"];
				$payable->where("uid", $uid)->where("delete_time", 0)->where("is_delete", 0)
					->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
					->where("credit", 0)->where("use_credit_limit", 1)
					->where("subtotal", $invoice_data["subtotal"]);
			}
			$updated = $payable->update($update_invoice);
			if ($fromTemplate && $updated !== 1) {
				throw new \RuntimeException("账单状态已变化，请刷新后重试");
			}
			$IncoiceInfo = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("delete_time", 0)->find();
			$client_credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $IncoiceInfo["uid"])->value("credit");
			$invoice_credit = $IncoiceInfo["subtotal"] - $IncoiceInfo["total"];
			$client_credit = round($client_credit, 3);
			$invoice_credit = round($invoice_credit, 3);
			if ($invoice_credit > 0) {
				if ($invoice_credit <= $client_credit + 0.01) {
					$up_data["status"] = "Paid";
					$up_data["paid_time"] = time();
					$up_data["credit"] = $invoice_credit;
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $IncoiceInfo["id"])->update($up_data);
					if ($invoice_credit <= $client_credit) {
						\App\Support\ThinkDbBridge::name("clients")->where("id", $IncoiceInfo["uid"])->setDec("credit", $invoice_credit);
					} else {
						\App\Support\ThinkDbBridge::name("clients")->where("id", $IncoiceInfo["uid"])->setDec("credit", $client_credit);
					}
					credit_log(["uid" => $IncoiceInfo["uid"], "desc" => "Credit Applied to Invoice #" . $IncoiceInfo["id"], "amount" => $invoice_credit, "relid" => $IncoiceInfo["id"]]);
				} else {
					active_logs(sprintf("部分余额支付失败,失败原因：余额不足(可能将余额使用至另一订单) - 账单号#Invoice ID:%d - 交易单号#Transaction ID:%s", $IncoiceInfo["id"], ""), $IncoiceInfo["uid"]);
					active_logs(sprintf("部分余额支付失败,失败原因：余额不足(可能将余额使用至另一订单) - 账单号#Invoice ID:%d - 交易单号#Transaction ID:%s", $IncoiceInfo["id"], ""), $IncoiceInfo["uid"], "", 2);
					throw new \Exception("余额不足");
				}
			}
			if ($invoice_data["total"] > 0) {
				$credit_limit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit_limit");
				$amount_to_be_settled = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", $uid)->sum("total");
				$unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", $uid)->sum("total");
				$credit_limit_used = number_format($amount_to_be_settled + $unpaid - $invoice_data["total"], 2, ".", "");
				$use_credit_limit = number_format($credit_limit - $credit_limit_used > 0 ? $credit_limit - $credit_limit_used : 0, 2, ".", "");
				if ($use_credit_limit < $invoice_data["total"]) {
					active_log(sprintf($this->lang["Order_admin_clients_updatecreditlimit_fail"], $uid), $uid);
					throw new \Exception("剩余信用额不足");
				}
			}
			$invoice_logic->recordPaidInvoiceDispatch($invoiceid);
            $combination->settle($locked, $time);
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsons(["status" => 400, "msg" => "支付失败:" . $e->getMessage()]);
		}
		if ($fromTemplate) {
			hook("invoice_paid", ["invoice_id" => $invoiceid]);
		}
		$invoice_logic->processPaidInvoice($invoiceid);
		$result["status"] = 1001;
		$result["msg"] = "支付完成";
		$result["data"]["hostid"] = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceid)->where("type", "host")->where("delete_time", 0)->column("rel_id");
		$result["data"]["url"] = $invoice_data["url"] ?: "";
		if ((strpos($param["downstream_url"] ?? "", "https://") === 0 || strpos($param["downstream_url"] ?? "", "http://") === 0)
			&& strlen($param["downstream_token"] ?? "") == 32 && is_numeric($param["downstream_id"] ?? null)) {
			$stream_info = \App\Support\ThinkDbBridge::name("host")->where("id", \intval($result["data"]["hostid"][0]))->value("stream_info");
			$stream_info = json_decode($stream_info, true) ?: [];
			$stream_info["downstream_url"] = $param["downstream_url"];
			$stream_info["downstream_token"] = $param["downstream_token"];
			$stream_info["downstream_id"] = $param["downstream_id"];
			\App\Support\ThinkDbBridge::name("host")->where("id", \intval($result["data"]["hostid"][0]))->update(["stream_info" => json_encode($stream_info)]);
		}
		return jsons($result);
	}
	/**
	 * @title 获取网关支付页面数据
	 * @description 接口说明:返回相应的支付html，按钮/二维码链接(需要在前端执行一个3秒后执行该html提交动作的js,用于自动跳转到支付)
	 * @author 萧十一郎
	 * @url /start_pay
	 * @method POST
	 * @param .name:invoiceid type:number require:1 default: other: desc:要支付的账单id
	 * @param .name:payment type:string require:0 default: other: desc:支付方式
	 * @param .name:flag type:number require:0 default: other: desc:是否不调三方支付:1是
	 * @return payment:支付方式
	 * @return gateway_list:支付方式列表数据@
	 * @gateway_list name:支付方式
	 * @gateway_list title:名称
	 * @return total:金额
	 * @return total_desc:金额
	 * @return pay_html:支付html
	 */
	public function startPay(\think\Request $request)
	{
		$param = $request->param();
		$uid = $request->uid;
		$payment = $param["payment"];
		$flag = $param["flag"] ? $param["flag"] : false;
		$invoiceid = intval($param["invoiceid"]);
		$check_res = $this->checkInvoice($uid, $invoiceid);
		if ($check_res["status"] == 200) {
			$invoice_data = $check_res["data"];
		} else {
			return jsons($check_res);
		}
		$returndata = [];
		$total = $invoice_data["total"];
		$payment = $payment ?: $invoice_data["payment"];
		$currency = getUserCurrency($uid);
		$returndata["gateway_list"] = gateway_list();
		$payment_name_list = array_column($returndata["gateway_list"], "name");
		if (!in_array($payment, $payment_name_list)) {
			$payment = $payment_name_list[0] ?? "";
		}
		$returndata["payment"] = $payment;
		$returndata["total"] = $total;
		$returndata["total_desc"] = $total . ($currency["suffix"] ?? "");
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$returndata["credit"] = $credit;
		$returndata["invoiceid"] = $invoiceid;
		if (!$flag) {
			try {
				$class = cmf_get_plugin_class_shd($payment, "gateways");
				if ($payment === "" || !class_exists($class)) {
					return jsons(["status" => 406, "msg" => "支付接口配置错误!或没有可用的支付方式", "data" => $returndata]);
				}
				$pay_html = start_pay($invoiceid, $payment);
			} catch (\Throwable $e) {
				return jsons(["status" => 406, "msg" => $e->getMessage(), "data" => $returndata]);
			}
			$pluginName = $payment;
			$methods = get_class_methods($class);
			if (in_array(lcfirst($pluginName) . "idcsmartauthorize", $methods) || in_array($pluginName . "idcsmartauthorize", $methods)) {
				$res = pluginIdcsmartauthorize($pluginName);
				if ($res["status"] != 200) {
					return jsonrule($res);
				}
			}
			if (!isset($pay_html["data"][0])) {
				$error = $pay_html["error"] ?? $pay_html["msg"] ?? "";
				return jsons(["status" => 406, "msg" => "支付接口配置错误!或" . $error, "data" => $returndata]);
			}
			$returndata["pay_html"] = $pay_html;
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}
	/**
	 * 检查账单id，是否存在，未支付，并且未过期
	 */
	private function checkInvoice($uid, $invoiceid)
	{
		if (empty($invoiceid)) {
			return ["status" => "406", "msg" => "未找到支付项目"];
		}
		$invoice_data = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceid)->where("uid", $uid)->find();
		if (empty($invoice_data)) {
			return ["status" => "406", "msg" => "账单未找到"];
		}
		if ($invoice_data["status"] == "Paid" || $invoice_data["total"] == 0) {
			return ["status" => "406", "msg" => "账单已支付", "data" => ["PayStatus" => "Paid"]];
		}
		if (!empty($invoice_data["delete_time"])) {
			return ["status" => "406", "msg" => "账单已过期"];
		}
        if (app(InvoiceCombination::class)->isReserved($invoice_data)) {
            return ["status" => 400, "msg" => "请通过合并账单付款"];
        }
		if ($invoice_data["type"] == "upgrade") {
			$upgrade = \App\Support\ThinkDbBridge::name("upgrades")->alias("a")->leftJoin("orders b", "a.order_id=b.id")->leftJoin("invoices c", "c.id=b.invoiceid")->where("c.id", $invoiceid)->where("c.uid", $uid)->where("b.uid", $uid)->where("c.uid", $uid)->where("a.days_remaining", 1)->find();
			if (!empty($upgrade)) {
				return ["status" => 400, "msg" => "账单已失效,请重新升降级下单"];
			}
		}
		return ["status" => 200, "data" => $invoice_data];
	}
	/**
	 * @title 更新支付选择模式
	 * @param Request $request
	 * @url /change_paymt
	 * @method POST
	 */
	public function changePaymt(\think\Request $request)
	{
		$param = $request->param();
		$invoiceid = intval($param["invoiceid"] ?? 0);
		$paymt = $param["paymt"] ?? null;
		$uid = intval($request->uid);
		if ($uid <= 0 || $invoiceid <= 0 || !in_array($paymt, [0, 1, "0", "1"], true)) {
			return jsons(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$invoice = \App\Support\ThinkDbBridge::name("invoices")
			->where("id", $invoiceid)->where("uid", $uid)->where("delete_time", 0)
			->whereIn("status", InvoiceBalance::PAYABLE_STATUSES)->where("payment_status", "<>", "Paid");
		if ($invoice->update(["use_credit_limit" => intval($paymt)]) !== 1 && $invoice->find() === null) {
			return jsons(["status" => 400, "msg" => "账单未找到或不可修改"]);
		}
		return jsons(["status" => 200, "data" => []]);
	}

	public function confirmTemplatePayment(\think\Request $request, int $invoiceId, bool $useBalance): array
	{
		$uid = (int) $request->uid;
		$gatewayFailure = null;
		try {
			$result = ThinkDbBridge::transaction(function () use ($request, $invoiceId, $uid, $useBalance, &$gatewayFailure) {
				$invoice = $this->templateInvoice($uid, $invoiceId, true);
				if (!$invoice || !$this->isTemplateInvoicePayable($invoice) || !$this->canUseTemplateInvoice($request)) {
					return ["status" => 406, "msg" => "账单未找到或不可支付"];
				}
				$checked = $this->checkInvoice($uid, $invoiceId);
				if ($checked["status"] != 200) {
					return $checked;
				}

				$balance = app(InvoiceBalance::class);
				$wallet = (string) (ThinkDbBridge::name("clients")->where("id", $uid)->value("credit") ?? "0.00");
				$amounts = $this->templatePaymentAmounts($invoice, $wallet, $useBalance);
				if ($useBalance && bccomp($amounts["cash"], "0.00", 2) === 0 && bccomp($amounts["deduction"], "0.00", 2) > 0) {
					$usedCredit = bcadd((string) $invoice["credit"], $amounts["deduction"], 2);
					if (!$balance->pay($invoice, $usedCredit, $amounts["deduction"])) {
						return ["status" => 406, "msg" => "账单状态已变化，请刷新后重试"];
					}
					return ["status" => 1001, "invoice" => $invoice];
				}

				$newId = $invoiceId;
				if ($invoice["type"] !== "recharge") {
					if (!$useBalance && $invoice["credit"] > 0) {
						if (!$balance->remove($invoice)) {
							return ["status" => 406, "msg" => "账单状态已变化，请刷新后重试"];
						}
						$invoice = $this->templateInvoice($uid, $invoiceId, true);
					}
					if (!$balance->select($invoice, $amounts["total"])) {
						throw new \RuntimeException("账单状态已变化，请刷新后重试");
					}
					if ($invoice["type"] !== "combine") {
						$newId = $this->switchGatewayInvoice($invoice, $amounts["total"]);
						$this->recordGatewayInvoice($newId, $newId, $amounts["total"]);
					}
				}

				$request->invoiceid = $newId;
				$request->flag = false;
				$payment = $this->startPay($request);
				$payment = $payment instanceof \Illuminate\Http\JsonResponse ? $payment->getData(true) : $payment;
				if (($payment["status"] ?? 0) != 200) {
					$gatewayFailure = $payment;
					throw new \RuntimeException("启动支付失败");
				}
				return $payment;
			});
		} catch (\Throwable $error) {
			$request->invoiceid = $invoiceId;
			if ($gatewayFailure !== null) {
				return $gatewayFailure;
			}
			report($error);
			return ["status" => 406, "msg" => "启动支付失败，请刷新后重试"];
		}

		if ($result["status"] === 1001) {
			return $this->finishBalancePayment($result["invoice"]);
		}
		$newId = (int) $request->invoiceid;
		if ($result["status"] == 200 && $newId !== $invoiceId) {
			try {
				hook("product_divert_upgrade", ["id" => $invoiceId, "new_id" => $newId]);
			} catch (\Throwable $error) {
				report($error);
			}
		}
		return $result;
	}

	private function switchGatewayInvoice(array $invoice, string $total): int
	{
		$id = (int) $invoice["id"];
		hook("check_divert_invoice", ["invoice_id" => $id]);
		$mapping = ThinkDbBridge::name("invoicesid_tmp")->where("new_invoicesid", $id)->find();
		if (!$mapping || $mapping["total"] == $total
			|| ThinkDbBridge::name("accounts")->where("invoice_id", $id)->find()
			|| ThinkDbBridge::name("credit")->where("relid", $id)->find()) {
			return $id;
		}

		$newId = (int) ThinkDbBridge::name("invoicesid_tmp")->where("original_invoicesid", $mapping["original_invoicesid"])
			->where("total", $total)->value("new_invoicesid");
		if (!$newId) {
			unset($invoice["id"]);
			$newId = ThinkDbBridge::name("invoices")->insertGetId($invoice);
			ThinkDbBridge::name("invoices")->where("id", $newId)->delete();
			$this->recordGatewayInvoice($id, $newId, $total);
		}
		if ($newId === $id) {
			return $id;
		}

		ThinkDbBridge::name("invoice_items")->where("invoice_id", $id)->update(["invoice_id" => $newId]);
		ThinkDbBridge::name("orders")->where("invoiceid", $id)->update(["invoiceid" => $newId]);
		if (ThinkDbBridge::name("invoices")->where("id", $id)->where("uid", $invoice["uid"])
			->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
			->where("delete_time", 0)->where("is_delete", 0)->update(["id" => $newId]) !== 1) {
			throw new \RuntimeException("账单状态已变化，请刷新后重试");
		}
		return $newId;
	}

	private function recordGatewayInvoice(int $oldId, int $newId, string $total): void
	{
		$mapping = ThinkDbBridge::name("invoicesid_tmp")->where("new_invoicesid", $oldId)->find();
		if ((int) ($mapping["new_invoicesid"] ?? 0) === $newId) {
			return;
		}
		ThinkDbBridge::name("invoicesid_tmp")->insert([
			"original_invoicesid" => $mapping["original_invoicesid"] ?? $oldId,
			"old_invoicesid" => $oldId,
			"new_invoicesid" => $newId,
			"total" => $total,
		]);
	}
}
