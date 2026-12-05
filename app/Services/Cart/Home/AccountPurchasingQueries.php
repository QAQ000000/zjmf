<?php

namespace App\Services\Cart\Home;

use Illuminate\Support\Facades\DB;

final class AccountPurchasingQueries
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 购物车支付，信用接口
	 * @description 接口说明: 购物车支付，信用接口
	 * @author wyh
	 * @url  /cartgateway
	 * @method GET
	 * @return gateways: 支付方式
	 * @return client:客户@
	 * @client credit:余额
	 * @client is_open_credit_limit:1开启信用额支付
	 * @client credit_limit_balance:信用额
	 */
	public function getGateway()
	{
		$client = DB::table("clients")->where("id", request()->uid)->first(["credit", "credit_limit", "is_open_credit_limit", "currency"]);
		$client = $client === null ? null : (array) $client;
		$client["is_open_credit_limit"] = configuration("credit_limit") == 1 ? $client["is_open_credit_limit"] : 0;
		// Legacy aggregate return types converted decimal strings to numbers for the response.
		$client["amount_to_be_settled"] = DB::table("invoices")->where("status", "Paid")->where("use_credit_limit", 1)->where("invoice_id", 0)->where("is_delete", 0)->where("uid", request()->uid)->sum("total") + 0;
		$unpaid = DB::table("invoices")->where("type", "credit_limit")->where("status", "Unpaid")->where("is_delete", 0)->where("uid", request()->uid)->sum("total") + 0;
		$client["credit_limit_used"] = round($client["amount_to_be_settled"] + $unpaid, 2);
		$client["credit_limit_balance"] = round($client["credit_limit"] - $client["credit_limit_used"] > 0 ? $client["credit_limit"] - $client["credit_limit_used"] : 0, 2);
		$data = ["gateways" => gateway_list(), "client" => $client];
		return jsons(["status" => 200, "msg" => "请求成功", "data" => $data]);
	}

	public function getCredit()
	{
		$uid = $this->context->request->uid;
		$credit = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("credit");
		$currency = getUserCurrency($uid);
		$data = ["credit" => $credit, "currency" => $currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function getQty()
	{
		$param = $this->context->request->param();
		$pid = intval($param["pid"] ?? 0);
		$product = \App\Support\ThinkDbBridge::name("products")->field("qty,stock_control,hidden")->where("id", $pid)->find();
		$data = ["product" => $product];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * 时间 2021-06-23
	 * @title 批量拉取产品信息的前台会员中心接口
	 * @desc 批量拉取产品信息的前台会员中心接口
	 * @url /cart/hostinfo
	 * @param  .name:hostid[] type:int require:1 desc:产品ID，数组
	 * @param  .name:all type:int require:0 desc:当all=1时，表示需要配置数据
	 * @method GET
	 * @author wyh
	 * @return  hosts:基础数据@
	 * @hosts domain:主机
	 * @hosts dedicatedip:ip
	 * @hosts assignedips：附加ip
	 * @hosts create_time：购买时间
	 * @hosts nextduedate：到期时间
	 * @hosts billingcycle：周期
	 * @hosts billingcycle_zh
	 * @hosts firstpaymentamount：首付金额
	 * @hosts amount：续费金额
	 * @hosts port：端口
	 * @hosts username：用户名
	 * @hosts password：密码
	 * @hosts initiative_renew：自动续费
	 * @hosts domainstatus：状态
	 * @hosts domainstatus_zh
	 */
	public function hostInfo()
	{
		$param = $this->context->request->param();
		$uid = request()->uid;
		$hids = is_array($param["hostid"] ?? null) ? $param["hostid"] : [];
		$hosts = \App\Support\ThinkDbBridge::name("host")->field("id,productid,domain,dedicatedip,assignedips,create_time,nextduedate,billingcycle,billingcycle as billingcycle_zh,firstpaymentamount,amount,port,username,password,initiative_renew,domainstatus,domainstatus as domainstatus_zh")->where("uid", $uid)->whereIn("id", $hids)->withAttr("billingcycle_zh", function ($value, $data) {
			return config("billing_cycle")[$value] ?? "";
		})->withAttr("domainstatus_zh", function ($value, $data) {
			return config("public.domainstatus")[$value] ?? "";
		})->withAttr("assignedips", function ($value) {
			return explode(",", $value ?? "");
		})->withAttr("password", function ($value) {
			return cmf_decrypt($value);
		})->order("id", "desc")->select()->toArray();
		$user_currcy = getUserCurrency($uid);
		if ($param["all"] ?? false) {
			$user_currcy_id = $user_currcy["id"];
			foreach ($hosts as $host) {
				$hostid = $host["id"];
				$productid = $host["productid"];
				$billingcycle = $host["billingcycle"];
				$host_option_config = \App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $hostid)->select()->toArray();
				$returndata["host_option_config"] = $host_option_config;
				$config_option_logic = new \app\common\logic\ConfigOptions();
				$configInfo = $config_option_logic->getConfigInfo($productid, true);
				$config_array = $config_option_logic->configShow($configInfo, $user_currcy_id, $billingcycle);
				$host["config_array"] = $config_array;
			}
		}
		$data = ["hosts" => $hosts, "currency" => $user_currcy["prefix"]];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	public function ontrialAndMax()
	{
		$uid = \request()->uid;
		$param = $this->context->request->param();
		$pid = intval($param["pid"] ?? 0);
		$pro = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->find();
		if (!$pro) {
			return jsons(["status" => 400, "msg" => "商品不存在"]);
		}
		if ($pro["api_type"] == "resource") {
			return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["product" => $pro]]);
		}
		$pro = \App\Support\ThinkDbBridge::name("api_user_product")->field("ontrial,qty")->where("uid", $uid)->where("pid", $pid)->find();
		$pro = $pro ?: [];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["product" => $pro]]);
	}

	/**
	 * 时间 2021-05-27
	 * @title API概览
	 * @desc API概览,上游管理下游
	 * @url /cart/summary
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @method GET
	 * @author wyh
	 * @return  client:基础数据@
	 * @client api_password:api密钥
	 * @client api_create_time:开通时间
	 * @client agent_count:代理商品数量
	 * @client host_count:API产品数量 总量
	 * @client active_count:API产品数量 已激活
	 * @client api_count:昨日api请求次数
	 * @client ratio:日环比
	 * @client up:1上升，0下降
	 * @return form_api:最近7天每天的api请求次数
	 * @return free_products:豁免产品@
	 * @free_products id:
	 * @free_products name:名称
	 * @free_products ontrial:试用数量
	 * @free_products qty:最大购买数量
	 */
	public function summary()
	{
		if ((int) request()->contactid > 0) {
			return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
		}
		$uid = request()->uid;
		$client = \App\Support\ThinkDbBridge::name("clients")->field("api_password,api_create_time,api_open,lock_reason,api_lock_time")->where("id", $uid)->find();
		if (configuration("allow_resource_api") == 0 || $client["api_open"] == 0) {
			return jsons(["status" => 400, "msg" => "暂未开通API功能"]);
		}
		$client["api_password"] = aesPasswordDecode($client["api_password"]);
		$agent_pids = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->where("pid", "<>", 0)->field("pid")->distinct(true)->column("pid");
		$host_count = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $agent_pids)->where("uid", $uid)->where("stream_info", "like", "%downstream_url%")->count();
		$active_count = \App\Support\ThinkDbBridge::name("host")->where("domainstatus", "Active")->whereIn("productid", $agent_pids)->where("uid", $uid)->where("stream_info", "like", "%downstream_url%")->count();
		$client["agent_count"] = count($agent_pids);
		$client["host_count"] = $host_count;
		$client["active_count"] = $active_count;
		$yesterday_start = strtotime($this->context->date("Y-m-d", time()));
		$yesterday_end = $yesterday_start + 86400;
		$api_count = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $yesterday_start, $yesterday_end)->count();
		$client["api_count"] = $api_count;
		$before_yesterday_start = strtotime($this->context->date("Y-m-d", strtotime("-1 days")));
		$before_yesterday_end = $before_yesterday_start + 86400;
		$api_count2 = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $before_yesterday_start, $before_yesterday_end)->count();
		$ratio1 = bcdiv($api_count, $api_count2, 2) * 100;
		$client["ratio"] = $ratio1 . "%";
		$before_yesterday_start2 = strtotime($this->context->date("Y-m-d", strtotime("-2 days")));
		$before_yesterday_end2 = $before_yesterday_start2 + 86400;
		$api_count3 = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $before_yesterday_start2, $before_yesterday_end2)->count();
		$ratio2 = bcdiv($api_count3, $api_count2, 2) * 100;
		$client["up"] = 0;
		if ($ratio2 <= $ratio1) {
			$client["up"] = 1;
		}
		$form_api = $this->getEveryDayTotal(strtotime($this->context->date("Y-m-d", strtotime("-6 days"))));
		$free_products = \App\Support\ThinkDbBridge::name("api_user_product")->field("a.id,b.name,a.ontrial,a.qty")->alias("a")->leftJoin("products b", "a.pid = b.id")->where("uid", $uid)->select()->toArray();
		$data = ["client" => $client, "form_api" => $form_api, "free_products" => $free_products];
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
		return jsons($result);
	}

	public function getEveryDayTotal($month_start)
	{
		$days = 7;
		$month_every_day_total = [];
		for ($i = 0; $i <= $days - 1; $i++) {
			${$i + 1 . "_start"} = strtotime("+" . $i . " days", $month_start);
			${$i + 1 . "_end"} = strtotime("+" . ($i + 1) . " days -1 seconds", $month_start);
			${$i + 1 . "_total"} = $this->getTotalSummary(${$i + 1 . "_start"}, ${$i + 1 . "_end"});
			array_push($month_every_day_total, ${$i + 1 . "_total"});
		}
		return $month_every_day_total;
	}

	public function getTotalSummary($start, $end)
	{
		$total = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", request()->uid)->whereBetweenTime("create_time", $start, $end)->count();
		return intval($total);
	}
}
