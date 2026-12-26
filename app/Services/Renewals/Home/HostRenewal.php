<?php

namespace App\Services\Renewals\Home;

use App\Services\Logic\ClientHostDetails;
use App\Services\Renewals\RenewalPromotion;
use Illuminate\Support\Facades\DB;

final class HostRenewal
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	/**
	 * @title 产品续费--页面
	 * @description 接口说明: 产品续费--页面
	 * @author wyh
	 * @url host/renewpage
	 * @method get
	 * @param  .name:hostid type:number require:1 other: desc:主机id,可传单个值hostid
	 * @param  .name:billingcycles type:number require:0 other: desc:周期
	 * @return  host:产品数据@
	 * @host firstpaymentamount：首次订购价格
	 * @host amount：续费价格
	 * @host create_time：订购时间
	 * @host nextduedate：到期时间
	 * @host billingcycle：产品周期
	 * @return  cycle:可用周期
	 * @return  accounts:充值记录@
	 * @accounts trans_id:交易流水
	 * @accounts amount_in:金额
	 * @accounts pay_time:交易日期
	 * @accounts type:来源
	 * @accounts gateway:支付方式
	 */
	public function getRenewPage()
	{
		$data = [];
		$params = $this->request->param();
		$hid = ClientHostDetails::positiveId($params["hostid"] ?? null);
		if ($hid <= 0) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$uid = (int) $this->request->uid;
		if (!ClientHostDetails::canView(request())) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		$host = ClientHostDetails::renewalHost($hid, $uid);
		if (empty($host)) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		if ($host["billingcycle"] != "onetime" && $host["billingcycle"] != "free" && $host["billingcycle"] != "hour" && $host["billingcycle"] != "day") {
			if ($host["nextduedate"] - $host["regdate"] < 3600) {
				if ($host["status"] == "Cancelled") {
					$host["status"] = "Paid";
				} else {
					$host["status"] = "Unpaid";
				}
			} else {
				$host["status"] = "Paid";
			}
		}
		$host["billingcycle_zh"] = config("billing_cycle", [])[$host["billingcycle"]] ?? "";
		$currency = getUserCurrency($uid);
		$currency_id = $currency["id"] ?? null;
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->find();
		$rawPayType = $product["pay_type"] ?? null;
		if ($currency_id === null || $rawPayType === null) {
			return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$pay_type = json_decode((string) $rawPayType, true);
		$renew = new \app\common\logic\Renew();
		$host["pay_type"] = $rawPayType;
		$data["currency"] = $currency;
		$cycle = (new \app\common\model\ProductModel())->getProductCycle($host["productid"], $currency_id, $hid, $host["billingcycle"], $host["amount"], "", "", "", $host["flag"], 0, ["product" => $product, "currency" => $currency, "renewal" => $renew]);
		$cycles = [];
		foreach ($cycle as $k => $v) {
			if (!in_array($v["billingcycle"], ["free", "ontrial"], true)
				&& $renew->renewalEndTime($host, $v["billingcycle"]) !== null) {
				$cycles[] = $v;
			}
		}
		$flag = $renew->pricingInput((int) $hid)["discount"] ?? getSaleProductUser($host["productid"], $host["uid"]);
		if (!$flag) {
			if ($renew->unchangePrice($hid, $host["billingcycle"], $currency_id) != -1 && round($renew->calculatedPrice($hid, $host["billingcycle"]), 2) != round($host["amount"], 2) && $host["promoid"] == 0) {
				$cycles = [];
			}
			if (\App\Services\Logic\Renew::isBatchRenewalCycle($host["billingcycle"])
				&& $renew->renewalEndTime($host, $host["billingcycle"]) !== null
				&& !in_array($host["billingcycle"], array_column($cycles, "billingcycle"))) {
				$cycles[] = ["billingcycle" => $host["billingcycle"], "billingcycle_zh" => $host["billingcycle_zh"], "setup_fee" => 0, "price" => 0, "amount" => $host["amount"], "saleproducts" => 0];
			}
		}
		$exposedHost = $renew->previewCyclePrice($host, $params["billingcycles"] ?? null, $cycles, (int) $hid, $currency_id);
		if ($exposedHost === null) {
			return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$data["host"] = $exposedHost;
		foreach ($cycles as &$option) {
			$option["duration"] = $renew->renewalEndTime($host, $option["billingcycle"]) - $host["nextduedate"];
		}
		$data["cycle"] = $renew->previewResourceCycles($cycles, (int) $hid, (int) $host["flag"]);
		$data["pay_type"] = $pay_type;
		if (!ClientHostDetails::stillOwned($hid, $uid)) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 产品续费--页面(模板调用)
	 * @description 接口说明: 产品续费--页面
	 * @author wyh
	 * @url host/renewpageview
	 * @method get
	 * @param  .name:hostid type:number require:1 other: desc:主机id
	 * @return  host:产品数据@
	 * @host firstpaymentamount：首次订购价格
	 * @host amount：续费价格
	 * @host create_time：订购时间
	 * @host nextduedate：到期时间
	 * @host billingcycle：产品周期
	 * @return  cycle:可用周期
	 * @return  accounts:充值记录@
	 * @accounts trans_id:交易流水
	 * @accounts amount_in:金额
	 * @accounts pay_time:交易日期
	 * @accounts type:来源
	 * @accounts gateway:支付方式
	 */
	public function getRenewPageView()
	{
		$data = [];
		$params = $this->request->param();
		$hid = ClientHostDetails::positiveId($params["hostid"] ?? null);
		if ($hid <= 0) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$uid = (int) $this->request->uid;
		if (!ClientHostDetails::canView(request())) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		$host = ClientHostDetails::renewalHost($hid, $uid);
		if (empty($host)) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		if ($host["billingcycle"] != "onetime" && $host["billingcycle"] != "free" && $host["billingcycle"] != "hour" && $host["billingcycle"] != "day") {
			if ($host["nextduedate"] - $host["regdate"] < 3600) {
				if ($host["status"] == "Cancelled") {
					$host["status"] = "Paid";
				} else {
					$host["status"] = "Unpaid";
				}
			} else {
				$host["status"] = "Paid";
			}
		}
		$host["billingcycle_zh"] = config("billing_cycle", [])[$host["billingcycle"]] ?? "";
		$host["flags"] = $host["flag"];
		$currency = getUserCurrency($uid);
		$currency_id = $currency["id"] ?? null;
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->find();
		$rawPayType = $product["pay_type"] ?? null;
		if ($currency_id === null || $rawPayType === null) {
			return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$host["pay_type"] = $rawPayType;
		$renew = new \app\common\logic\Renew();
		if ($host["billingcycle"] !== "ontrial" && $renew->renewalEndTime($host, $host["billingcycle"]) === null) {
			return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$data["currency"] = $currency;
		$cycle = (new \app\common\model\ProductModel())->getProductCycle($host["productid"], $currency_id, $hid, $host["billingcycle"], $host["amount"], "", "", "", $host["flag"], 0, ["product" => $product, "currency" => $currency, "renewal" => $renew]);
		$cycles = [];
		foreach ($cycle as $k => $v) {
			if (!in_array($v["billingcycle"], ["free", "ontrial"], true) && $renew->renewalEndTime($host, $v["billingcycle"]) !== null) {
				$cycles[] = $v;
			}
		}
		$flag = $renew->pricingInput((int) $hid)["discount"] ?? getSaleProductUser($host["productid"], $host["uid"]);
		if (!$flag) {
			if ($renew->unchangePrice($hid, $host["billingcycle"], $currency_id) != -1 && round($renew->calculatedPrice($hid, $host["billingcycle"]), 2) != round($host["amount"], 2) && $host["promoid"] == 0) {
				$cycles = [];
			}
			if ($host["billingcycle"] != "ontrial" && $host["billingcycle"] != "onetime" && !in_array($host["billingcycle"], array_column($cycles, "billingcycle"))) {
				$cycles[] = ["billingcycle" => $host["billingcycle"], "billingcycle_zh" => $host["billingcycle_zh"], "setup_fee" => 0, "price" => 0, "amount" => $host["amount"], "saleproducts" => 0];
			}
		}
		foreach ($cycles as &$v) {
            $v["renew_end"] = date("Y-m-d H:i", $renew->renewalEndTime($host, $v["billingcycle"]));
			if ($v["billingcycle"] != $host["billingcycle"]) {
				if ((new \app\common\model\ProductModel())->checkProductPrice($host["productid"], $v["billingcycle"], $currency_id)) {
					$amount = $renew->calculatedPrice($hid, $v["billingcycle"], 1, $host["flag"]);
					$v["amount"] = bcsub($amount["price_cycle"], 0, 2);
					$v["saleproducts"] = bcsub($amount["price_sale_cycle"], 0, 2);
				} else {
					$v["amount"] = bcsub($host["amount"], 0, 2);
					$v["saleproducts"] = bcsub(0, 0, 2);
				}
			} else {
				$v["amount"] = bcsub($host["amount"], 0, 2);
				$v["saleproducts"] = bcsub(0, 0, 2);
			}
		}
		$data["cycle"] = $renew->previewResourceCycles($cycles, (int) $hid, (int) $host["flag"]);
		if ($host["billingcycle"] === "ontrial" && !$cycles) {
			return jsons(["status" => 400, "msg" => lang("CYCLE_ERROR")]);
		}
		$data["pay_type"] = json_decode((string) $rawPayType, true);
		$data["hostid"] = $params["hostid"];
		if (!ClientHostDetails::stillOwned($hid, $uid)) {
			return jsons(["status" => 400, "msg" => lang("产品不存在")]);
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 产品续费--页面=--充值记录
	 * @description 接口说明: 产品续费--页面=--充值记录
	 * @author wyh
	 * @url host/hostrecharge
	 * @method get
	 * @param .name:hostid type:int require:0  other: desc:产品ID
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @return trans_id:流水单号
	 * @return amount_in:金额
	 * @return pay_time:交易日期
	 * @return type:来源
	 * @return gateway:支付方式
	 * @return amount_out:退款金额(取负数)
	 * @return refund:当refund>0时,表示退款，展示amount_in == amout_out的数据,并取负数
	 */
	public function getHostRecharge()
	{
		$uid = (int) $this->request->uid;
		$params = $this->request->only(["limit", "page", "hostid"]);
		$hostid = ClientHostDetails::positiveId($params["hostid"] ?? null);
		if (!$hostid) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		if (!ClientHostDetails::canView(request()) || !ClientHostDetails::stillOwned($hostid, $uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$data = (new \App\Services\Billing\Home\AccountHistory($this->request))->hostRecharge($hostid, $uid, $page, $limit);
		$data["currency"] = getUserCurrency($uid);
		if (!ClientHostDetails::stillOwned($hostid, $uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 产品续费
	 * @description 接口说明: 产品续费
	 * @author wyh
	 * @url host/renew
	 * @method post
	 * @param  .name:hostid type:number require:1 other: desc:主机id,可传单个值hostid
	 * @param  .name:billingcycles type:number require:0 other: desc:周期
	 */
	public function postRenew()
	{
		$params = $this->request->param();
		$hid = $params["hostid"] ?? "";
		if (empty($hid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$billingcycle = isset($params["billingcycles"]) ? $params["billingcycles"] : "";
		$renew = new \app\common\logic\Renew();
		$res = $renew->renew($hid, $billingcycle, RenewalPromotion::fromInput($params));
		$payment = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->value("payment");
		$gateway_list = gateway_list("gateways");
		$payment_name_list = array_column($gateway_list, "name");
		$payment = $payment ?: ($payment_name_list[0] ?? "");
		if ($res["status"] == 200 || $res["status"] == 1001) {
			$data["invoiceid"] = $res["data"]["invoice_id"] ?? 0;
			$data["payment"] = $payment;
			return jsons(["status" => 200, "msg" => "续费成功", "data" => $data]);
		} else {
			return jsons($res);
		}
	}

	/**
	 * @title 产品设置自动续费
	 * @description 接口说明: 产品设置自动续费
	 * @author wyh
	 * @url host/autorenew
	 * @method post
	 * @param  .name:hostid type:number require:1 other: desc:主机id,可传单个值hostid
	 * @param  .name:initiative_renew type:number require:0 other: desc:是否自动续费
	 */
	public function postAutoRenew()
	{
		$params = $this->request->param();
		$uid = (int) $this->request->uid;
		$hid = (int) ($params["hostid"] ?? 0);
		$initiative_renew = $params["initiative_renew"] ?? 0;
		$host = DB::table("host")->where("id", $hid)->where("uid", $uid);
		if (!$hid || !$host->exists()) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if (!in_array($initiative_renew, [0, 1, "0", "1"], true)) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$host->update(["initiative_renew" => (int) $initiative_renew]);
		$text = ["关闭", "开启"];
		active_log_final("设置产品-Host ID:{$hid} 的自动续费功能为: {$text[$initiative_renew]}", $uid, 2, $hid, 2);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}

	/**
	 * @title 结算批量续费（页面）
	 * @description 接口说明:返回状态码200,没有data.invoiceid:不需要跳转支付，跳转回产品列表页。存在data.invoiceid:跳转支付页面（获取网关支付页面数据 /start_pay）
	 * @author wyh
	 * @time 2020-06-18
	 * @url host/batchrenewpage
	 * @method POST
	 * @param .name:host_ids type:array require:1 default: other: desc:批量续费的产品数组
	 * @param .name:cycles[产品ID] type:array require:0 default: other: desc:(可选参数,第一次不传,在续费页面修改周期时传递此值)批量续费的产品周期:cycles[38] = 'monthly'
	 * @return currency:货币信息
	 * @return hosts:产品信息@
	 * @hosts id:产品ID
	 * @hosts name:名称
	 * @hosts nextduedate
	 * @hosts billingcycle
	 * @hosts amount
	 * @hosts nextduedate_renew
	 * @hosts allow_billingcycle:产品所有可用周期@
	 * @allow_billingcycle billingcycle:周期
	 * @allow_billingcycle billingcycle_zh:
	 * @return total:总价
	 */
	public function postBatchRenewPage()
	{
		$params = $this->request->param();
        $uid = (int) request()->attributes->get('uid');
        $result = (new \App\Services\Logic\OpenApiBatchRenewalPreview())->quoteForHosts(
            $uid, $params['host_ids'] ?? [], $params['cycles'] ?? [],
        );
        if ($result['status'] === 200 && $this->request->isPost() && ($promo = RenewalPromotion::fromInput($params))) {
            try {
                $result['data'] = $promo->preview($uid, $result['data']);
            } catch (\DomainException $e) {
                return json(['status' => 400, 'msg' => $e->getMessage(), 'data' => $result['data']]);
            }
        }
        return json($result);
	}

	/**
	 * @title 结算批量续费（下单）
	 * @description 接口说明:返回状态码200,没有data.invoiceid:不需要跳转支付，跳转回产品列表页。存在data.invoiceid:跳转支付页面（获取网关支付页面数据 /start_pay）
	 * @author wyh
	 * @time 2020-06-18
	 * @url host/batchrenew
	 * @method POST
	 * @param .name:host_ids type:array require:1 default: other: desc:批量续费的产品数组
	 * @param .name:cycles[产品ID] type:array require:1 default: other: desc:相应周期数组 change_cycle[38] = 'monthly'
	 * @return invoiceid:(跳转到网关支付页面，可不携带支付方式)
	 */
	public function postBatchRenew()
	{
		if ($this->request->isPost()) {
			$params = $this->request->param();
			$host_ids = $params["host_ids"] ?? [];
			$billincycles = $params["cycles"] ?? [];
			$renew_logci = new \app\common\logic\Renew();
			$res = $renew_logci->batchRenew($host_ids, $billincycles, RenewalPromotion::fromInput($params));
			if ($res["status"] == 200 || $res["status"] == 1001) {
				$uid = \request()->uid;
				$payment = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("defaultgateway");
				if (!$payment) {
					$gateway_list = gateway_list("gateways");
					$payment_name_list = array_column($gateway_list, "name");
					$payment = $payment_name_list[0] ?? "";
				}
				$res["data"]["payment"] = $payment;
			}
			return json($res);
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	/**
	 * @title 按小时/天的产品续费（支付本周期费用）
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/hourdayrenew
	 * @method POST
	 * @param .name:host_id type:number require:1 default: other: desc:主机id
	 * @param .name:settlement type:number require:0 default:0 other: desc:0/1, 1：结算，返回账单id，跳转通用支付页
	 * @return hostname_desc:产品描述
	 * @return domainstatus:产品状态
	 * @return expire_date:当前到期时间
	 * @return cost:费用
	 * @return cost_desc:费用
	 * @return invoiceid:当传递settlement为1，结算时返回账单id，跳转到通用账单支付页面
	 */
	public function postHourDayRenew(\think\Request $request)
	{
		$uid = $request->uid;
		$param = $request->param();
		$host_id = intval($param["host_id"] ?? 0);
		$currency = getUserCurrency($uid);
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$settlement = $param["settlement"] ?? 0;
		if (empty($host_id)) {
			return json(["status" => 406, "msg" => "产品未找到"]);
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->find($host_id);
		if (empty($host_data)) {
			return json(["status" => 406, "msg" => "产品未找到"]);
		}
		$domainstatus = $host_data["domainstatus"];
		$billingcycle = $host_data["billingcycle"];
		if (!in_array($domainstatus, ["Active", "Suspended"])) {
			return json(["status" => 406, "msg" => "产品状态需要为激活或暂停时才能操作"]);
		}
		if (!in_array($billingcycle, ["hour", "day"])) {
			return json(["status" => 406, "msg" => "产品周期需要为小时/天"]);
		}
		$productid = $host_data["productid"];
		$amount = $host_data["amount"];
		$billingcycle = $host_data["billingcycle"];
		$product_data = \App\Support\ThinkDbBridge::name("products")->find($productid);
		$returndata = [];
		if ($host_data["dedicatedip"]) {
			$returndata["hostname_desc"] = $product_data["name"] . " - " . $host_data["dedicatedip"];
		} else {
			$returndata["hostname_desc"] = $product_data["name"];
		}
		$returndata["expire_date"] = $host_data["nextduedate"];
		$returndata["domainstatus"] = $host_data["domainstatus"];
		$support_cycle = getSupportedCycles($productid, $currency["id"]);
		$settle_cycle = $support_cycle["cycle_condition"][$billingcycle]["cycle"] ?: 1;
		$unit = config("billing_cycle")["day"];
		$returndata["renewal_time"] = $settle_cycle . $unit;
		$returndata["cost"] = $amount;
		$returndata["cost_desc"] = $prefix . $amount . $suffix;
		if ($settlement) {
			$time = time();
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$exists_data = \App\Support\ThinkDbBridge::name("invoice_items")->where("uid", $uid)->where("type", "renew")->where("rel_id", $host_id)->where("delete_time", "=", 0)->find();
				if (!empty($exists_data)) {
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $exists_data["invoice_id"])->update(["delete_time" => $time]);
					\App\Support\ThinkDbBridge::name("invoice_items")->where("id", $exists_data["id"])->update(["delete_time" => $time]);
				}
				$insert_invoice_data = ["uid" => $uid, "create_time" => $time, "due_time" => strtotime("+1 hour"), "subtotal" => $amount, "total" => $amount, "status" => "Unpaid"];
				$r1 = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($insert_invoice_data);
				$insert_item_data = ["invoice_id" => $r1, "uid" => $uid, "type" => "renew", "rel_id" => $host_id, "description" => $product_data["name"] . "续费，时长：" . $returndata["renewal_time"], "amount" => $amount, "due_time" => strtotime("+1 hour")];
				$r2 = \App\Support\ThinkDbBridge::name("invoice_items")->insertGetId($insert_item_data);
				\App\Support\ThinkDbBridge::commit();
				return json(["status" => 200, "msg" => "生成订单成功", "data" => ["invoiceid" => $r1]]);
			} catch (\think\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return json(["status" => 406, "msg" => "生成订单失败"]);
			}
		}
		return json(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 试用/小时/天 转包年包月
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/cycletomonyear
	 * @method POST
	 * @param .name:host_id type:number require:1 default: other: desc:主机id
	 * @param .name:change_cycle type:string require:0 default: other: desc:相应周期数组 change_cycle = 'monthly'
	 * @param .name:settlement type:number require:0 default:0 other: desc:0/1, 1：结算，返回账单id，跳转通用支付页
	 * @return hostname_desc:产品描述
	 * @return domainstatus:产品状态
	 * @return expire_date:当前到期时间
	 * @return cycle_desc_data:支持的转换周期
	 * @return cost:费用
	 * @return cost_desc:费用
	 * @return invoiceid:当传递settlement为1，结算时返回账单id，跳转到通用账单支付页面
	 */
	public function postCycleToMonYear(\think\Request $request)
	{
		$uid = $request->uid;
		$param = $request->param();
		$host_id = intval($param["host_id"] ?? 0);
		$currency = getUserCurrency($uid);
		$prefix = $currency["prefix"];
		$suffix = $currency["suffix"];
		$settlement = intval($param["settlement"] ?? 0);
		$change_cycle = $param["change_cycle"] ?? "";
		$check_res = $this->checkHostCycle($uid, $host_id);
		if ($check_res["status"] == 200) {
			$host_data = $check_res["data"];
		} else {
			return json($check_res);
		}
		$productid = $host_data["productid"];
		$amount = $host_data["amount"];
		$billingcycle = $host_data["billingcycle"];
		$product_data = \App\Support\ThinkDbBridge::name("products")->find($productid);
		$returndata = [];
		if ($host_data["dedicatedip"]) {
			$returndata["hostname_desc"] = $product_data["name"] . " - " . $host_data["dedicatedip"];
		} else {
			$returndata["hostname_desc"] = $product_data["name"];
		}
		$returndata["expire_date"] = $host_data["nextduedate"];
		$returndata["domainstatus"] = $host_data["domainstatus"];
		$support_cycle = getSupportedCycles($productid, $currency["id"], 0);
		$returndata["cycle_desc_data"] = $support_cycle["cycle_desc_data"];
		$cost = 0;
		if (!empty($change_cycle) && in_array($change_cycle, $support_cycle["cycle_data"])) {
			if ($billingcycle == "hour" || $billingcycle == "day") {
				$cost += $amount;
			}
			$price_logic = new \app\common\logic\Pricing();
			$new_recurring_amount = $price_logic->calculatedPrice($host_id, $change_cycle);
			$cost += $new_recurring_amount;
			if ($settlement) {
				$time = time();
				\App\Support\ThinkDbBridge::startTrans();
				try {
					$exists_data = \App\Support\ThinkDbBridge::name("invoice_items")->where("rel_id", $host_id)->where("uid", $uid)->where("type", "cycle_to_mon_year")->where("delete_time", "=", 0)->find();
					if (!empty($exists_data)) {
						\App\Support\ThinkDbBridge::name("invoices")->where("id", $exists_data["invoice_id"])->where("status", "<>", "Paid")->update(["delete_time" => $time]);
						\App\Support\ThinkDbBridge::name("invoice_items")->where("id", $exists_data["id"])->update(["delete_time" => $time]);
						\App\Support\ThinkDbBridge::name("renew_cycle")->where("relid", $exists_data["id"])->where("paid", "=", "N")->update(["delete_time" => $time]);
					}
					$insert_invoice_data = ["uid" => $uid, "create_time" => $time, "due_time" => strtotime("+1 hour"), "subtotal" => $cost, "total" => $cost, "status" => "Unpaid"];
					$r1 = \App\Support\ThinkDbBridge::name("invoices")->insertGetId($insert_invoice_data);
					$insert_item_data = ["invoice_id" => $r1, "uid" => $uid, "type" => "cycle_to_mon_year", "rel_id" => $host_id, "description" => $product_data["name"] . "，付款周期转为" . config("billing_cycle")[$change_cycle], "amount" => $cost, "due_time" => strtotime("+1 hour")];
					$r2 = \App\Support\ThinkDbBridge::name("invoice_items")->insertGetId($insert_item_data);
					$renew_cycle_data = ["uid" => $uid, "type" => "cycle_to_mon_year", "relid" => $r2, "new_cycle" => $change_cycle, "new_recurring_amount" => $new_recurring_amount, "status" => "Pending", "paid" => "N", "create_time" => $time, "expire_time" => strtotime("+1 hour")];
					$r3 = \App\Support\ThinkDbBridge::name("renew_cycle")->insertGetId($renew_cycle_data);
					\App\Support\ThinkDbBridge::commit();
					return json(["status" => 200, "msg" => "下单成功，跳转支付", "data" => ["invoiceid" => $r1]]);
				} catch (\Throwable $e) {
					\App\Support\ThinkDbBridge::rollback();
					report($e);
					return json(["status" => 406, 0 => "下单失败，请检查"]);
				}
			}
		}
		$returndata["cost"] = $cost;
		$returndata["cost_desc"] = $prefix . $cost . $suffix;
		return json(["status" => 406, "data" => $returndata]);
	}

	private function checkHostCycle($uid, $host_id)
	{
		if (empty($host_id)) {
			return ["status" => 406, "msg" => "产品未找到"];
		}
		$host_data = \App\Support\ThinkDbBridge::name("host")->field("productid,payment,amount,billingcycle,nextduedate,domainstatus,dedicatedip")->where("uid", $uid)->where("id", $host_id)->find();
		if (empty($host_data)) {
			return ["status" => 406, "msg" => "产品未找到"];
		}
		if (!in_array($host_data["billingcycle"], ["ontrial", "hour", "day"])) {
			return ["status" => 406, "msg" => "产品周期需要为试用，小时，天的产品才可转为包年包月"];
		}
		if (!in_array($host_data["domainstatus"], ["Active", "Suspended"])) {
			return ["status" => 406, "msg" => "产品状态需要为激活/暂停时才可操作"];
		}
		return ["status" => 200, "data" => $host_data];
	}
}
