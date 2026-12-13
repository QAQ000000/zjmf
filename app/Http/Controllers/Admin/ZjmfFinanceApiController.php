<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\OrderHostsRequest;
use App\Services\Logic\AdminProductWriter;
use App\Services\Orders\AdminOrderHosts;
use App\Support\AdminLogDescription;
use App\Support\ApiLogUser;
use App\Services\Upstream\AdminSupplierAccounts;
use App\Services\Upstream\AdminSupplierCatalog;
use App\Services\Upstream\AdminSupplierHosts;
use App\Services\Upstream\AdminSupplierOrders;

/**
 * @title 魔方财务接口管理
 * @description 接口说明
 */
class ZjmfFinanceApiController extends GetUserController
{
	public function createApi()
	{
		return app(AdminSupplierAccounts::class)->createApi(input("post."));
	}
	public function modifyApi()
	{
		return app(AdminSupplierAccounts::class)->modifyApi(input("post."));
	}

	public function detail($id)
	{
		return app(AdminSupplierAccounts::class)->detail($id);
	}
	public function deleteApi($id)
	{
		return app(AdminSupplierAccounts::class)->deleteApi($id);
	}
	public function index()
	{
		return app(AdminSupplierAccounts::class)->index();
	}
	public function refreshStatus($id)
	{
		return app(AdminSupplierAccounts::class)->refreshStatus($id);
	}
	/**
	 * 时间 2021-05-27
	 * @title API概览
	 * @desc API概览,上游管理下游
	 * @url /admin/zjmf_finance_api/summary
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
	 * @client lock_reason:锁定原因
	 * @client api_lock_time:锁定时间
	 * @return form_api:最近7天每天的api请求次数
	 * @return free_products:豁免产品@
	 * @free_products id:
	 * @free_products name:名称
	 * @free_products ontrial:试用数量
	 * @free_products qty:最大购买数量
	 */
	public function summary()
	{
		$uid = $this->request->param("uid/d", (int) request()->uid);
		if (!$this->mayAccessClientId($uid)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("api_password,api_create_time,api_open,lock_reason,api_lock_time")->where("id", $uid)->find();
		if (empty($client) || configuration("allow_resource_api") == 0 || $client["api_open"] == 0) {
			return jsons(["status" => 400, "msg" => "暂未开通API功能"]);
		}
		$client["api_password"] = aesPasswordDecode($client["api_password"]);
		$agent_pids = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->where("pid", "<>", 0)->field("pid")->distinct(true)->column("pid");
		$host_count = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $agent_pids)->where("uid", $uid)->where("stream_info", "like", "%downstream_url%")->count();
		$active_count = \App\Support\ThinkDbBridge::name("host")->where("domainstatus", "Active")->whereIn("productid", $agent_pids)->where("uid", $uid)->where("stream_info", "like", "%downstream_url%")->count();
		$client["agent_count"] = count($agent_pids);
		$client["host_count"] = $host_count;
		$client["active_count"] = $active_count;
		$yesterday_start = strtotime(date("Y-m-d", time()));
		$yesterday_end = $yesterday_start + 86400;
		$api_count = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $yesterday_start, $yesterday_end)->count();
		$client["api_count"] = $api_count;
		$before_yesterday_start = strtotime(date("Y-m-d", strtotime("-1 days")));
		$before_yesterday_end = $before_yesterday_start + 86400;
		$api_count2 = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $before_yesterday_start, $before_yesterday_end)->count();
		$ratio1 = $api_count2 > 0 ? bcdiv($api_count, $api_count2, 2) * 100 : ($api_count > 0 ? 100 : 0);
		$client["ratio"] = $ratio1 . "%";
		$before_yesterday_start2 = strtotime(date("Y-m-d", strtotime("-2 days")));
		$before_yesterday_end2 = $before_yesterday_start2 + 86400;
		$api_count3 = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", $before_yesterday_start2, $before_yesterday_end2)->count();
		$ratio2 = $api_count2 > 0 ? bcdiv($api_count3, $api_count2, 2) * 100 : ($api_count3 > 0 ? 100 : 0);
		$client["up"] = 0;
		if ($api_count2 > 0 ? $ratio2 <= $ratio1 : $api_count >= $api_count3) {
			$client["up"] = 1;
		}
		$form_api = $this->getEveryDayTotal(strtotime(date("Y-m-d", strtotime("-6 days"))), $uid);
		$free_products = \App\Support\ThinkDbBridge::name("api_user_product")->field("a.id,b.name,a.ontrial,a.qty")->alias("a")->leftJoin("products b", "a.pid = b.id")->where("uid", $uid)->select()->toArray();
		$data = ["client" => $client, "form_api" => $form_api, "free_products" => $free_products];
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
		return jsonrule($result);
	}
	/**
	 * 时间 2021-05-27
	 * @title 开启/关闭API功能
	 * @desc 开启/关闭API功能
	 * @url admin/zjmf_finance_api/open
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @param  .name:api_open type:int require:1 desc:1开启 0关闭
	 * @method POST
	 * @author wyh
	 */
	public function apiOpen()
	{
		if (!configuration("allow_resource_api")) {
			return jsons(["status" => 400, "msg" => "暂未开启API功能"]);
		}
		$param = $this->request->param();
		$uid = request()->uid;
		$up = ["api_open" => intval($param["api_open"])];
		if ($param["api_open"] == 1) {
			$up["api_create_time"] = time();
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update($up);
		if ($param["api_open"] == 1) {
			return jsonrule(["status" => 200, "msg" => "开启成功"]);
		} else {
			return jsonrule(["status" => 200, "msg" => "关闭成功"]);
		}
	}
	private function getEveryDayTotal($month_start, int $uid)
	{
		$days = 7;
		$month_every_day_total = [];
		for ($i = 0; $i <= $days - 1; $i++) {
			${$i + 1 . "_start"} = strtotime("+" . $i . " days", $month_start);
			${$i + 1 . "_end"} = strtotime("+" . ($i + 1) . " days -1 seconds", $month_start);
			${$i + 1 . "_total"} = \App\Support\ThinkDbBridge::name("api_resource_log")->where("uid", $uid)->whereBetweenTime("create_time", ${$i + 1 . "_start"}, ${$i + 1 . "_end"})->count();
			array_push($month_every_day_total, ${$i + 1 . "_total"});
		}
		return $month_every_day_total;
	}
	/**
	 * 时间 2021-05-27
	 * @title 重置秘钥
	 * @desc 重置秘钥
	 * @url /admin/zjmf_finance_api/reset
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @method POST
	 * @author wyh
	 */
	public function resetApiPwd()
	{
		$param = $this->request->param();
		$uid = intval($param["uid"]);
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["api_password" => aesPasswordEncode(randStrToPass(12, 0))]);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * 时间 2021-05-27
	 * @title api锁定
	 * @desc api锁定
	 * @url /admin/zjmf_finance_api/toggle
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @param  .name:api_open type:int require:1 desc:1开启,0关闭,2锁定
	 * @param  .name:lock_reason type:int require:1 desc:1开启,0关闭,2锁定
	 * @method POST
	 * @author wyh
	 */
	public function apiToggle()
	{
		$param = $this->request->param();
		$uid = intval($param["uid"]);
		$api_open = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("api_open");
		if ($api_open == $param["api_open"]) {
			return jsonrule(["status" => 400, "msg" => "不可重复操作"]);
		}
		$up["api_open"] = intval($param["api_open"]);
		if ($param["api_open"] == 2) {
			$up["lock_reason"] = trim($param["lock_reason"]);
			$up["api_lock_time"] = time();
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update($up);
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * 时间 2021-05-27
	 * @title 新增,编辑豁免产品页面
	 * @desc 新增,编辑豁免产品页面
	 * @url /admin/zjmf_finance_api/freepage
	 * @param  .name:id type:int require:0 desc:豁免产品ID(编辑时需要此参数)
	 * @method GET
	 * @author wyh
	 * @return groups:产品组@
	 * @groups products:产品
	 * @return free_product:豁免产品信息@
	 * @free_product id:
	 * @free_product ontrial:试用数量
	 * @free_product qty:最大购买数量
	 */
	public function apiFreePage()
	{
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		$freeProduct = \App\Support\ThinkDbBridge::name("api_user_product")->where("id", $id)->find();
		$groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->where("hidden", 0)->select()->toArray();
		foreach ($groups as &$group) {
			$products = \App\Support\ThinkDbBridge::name("products")->field("id,type,name,description")->where("gid", $group["id"])->where("hidden", 0)->where("retired", 0)->select()->toArray();
			$group["products"] = $products;
		}
		$data = ["free_product" => $freeProduct ?: [], "groups" => $groups];
		$result = ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
		return jsonrule($result);
	}
	/**
	 * 时间 2021-05-27
	 * @title 新增,编辑豁免产品
	 * @desc 新增,编辑豁免产品
	 * @url /admin/zjmf_finance_api/freepage
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @param  .name:id type:int require:0 desc:豁免产品ID(编辑时需要此参数)
	 * @param  .name:pids[] type:array require:0 desc:产品ID (编辑时不能更改，不传此值) 传数组(20210709改)
	 * @param  .name:ontrial type:int require:0 desc:试用数量
	 * @param  .name:qty type:int require:0 desc:最大购买数量
	 * @method POST
	 * @author wyh
	 */
	public function apiFreePost()
	{
		$param = $this->request->param();
		if (!\is_profession()) {
			return jsonrule(["status" => 400, "msg" => "免费版该功能不可用"]);
		}
		if ($param["id"]) {
			$up = ["ontrial" => intval($param["ontrial"]), "qty" => intval($param["qty"])];
			\App\Support\ThinkDbBridge::name("api_user_product")->where("id", $param["id"])->update($up);
		} else {
			if (!is_array($param["pids"])) {
				$pids = [$param["pids"]];
			} else {
				$pids = $param["pids"];
			}
			$insertAll = [];
			foreach ($pids as $pid) {
				$count = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->count();
				if ($count < 1) {
					return jsonrule(["status" => 400, "msg" => "产品不存在"]);
				}
				$insert = ["ontrial" => intval($param["ontrial"]), "qty" => intval($param["qty"]), "uid" => intval($param["uid"]), "pid" => $pid];
				$insertAll[] = $insert;
			}
			\App\Support\ThinkDbBridge::name("api_user_product")->insertAll($insertAll);
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * 时间 2021-05-27
	 * @title 删除豁免产品
	 * @desc 删除豁免产品
	 * @url /admin/zjmf_finance_api/freepage
	 * @param  .name:id type:int require:0 desc:豁免产品ID(编辑时需要此参数)
	 * @method DELETE
	 * @author wyh
	 */
	public function apiFreeDelete()
	{
		$param = $this->request->param();
		if (!\is_profession()) {
			return jsonrule(["status" => 400, "msg" => "免费版该功能不可用"]);
		}
		$id = intval($param["id"]);
		\App\Support\ThinkDbBridge::name("api_user_product")->where("id", $id)->delete();
		return jsonrule(["status" => 200, "msg" => lang("DELETE MESSAGE")]);
	}
	public function apiProducts()
	{
		return app(AdminSupplierCatalog::class)->apiProducts($this->request->param());
	}

	public function apiOrder()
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
		return app(AdminSupplierOrders::class)->apiOrder($params, $page, $limit, $order, $sort, $this->user["id"] != 1 && $this->user["is_sale"] ? $this->str : null, $this->restrictsClientScope() ? $this->str : null);
	}

	public function apiOrderHosts(OrderHostsRequest $request, AdminOrderHosts $hosts)
	{
		return app(AdminSupplierOrders::class)->apiOrderHosts($request, $hosts, $this->user["id"] != 1 && $this->user["is_sale"] ? $this->str : null, $this->restrictsClientScope() ? $this->str : null);
	}
	public function apiOrderCom()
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
		return app(AdminSupplierOrders::class)->apiOrderCom($params, $page, $limit, $order, $sort, $this->user["id"] != 1 && $this->user["is_sale"] ? $this->str : null, $this->getLadder(...));
	}

	public function apiHost()
	{
		return app(AdminSupplierHosts::class)->apiHost($this->request->param(), $this->restrictsClientScope() ? $this->str : null);
	}
	public function upstreamHost()
	{
		return app(AdminSupplierHosts::class)->upstreamHost($this->request->param("id"), $this->request->param("hostid"), $this->restrictsClientScope() ? $this->str : null);
	}

	/**
	 * 时间 2021-05-27
	 * @title API概览
	 * @desc API概览,下游管理上游,需要调取上游接口
	 * @url /admin/zjmf_finance_api/downstream_summary
	 * @param  .name:id type:int require:1 desc:API ID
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
	public function downstreamSummary()
	{
		$param = $this->request->param();
		$id = intval($param["id"] ?? 0);
		$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->find();
		if (!$api) {
			return jsonrule(["status" => 400, "msg" => "接口请求失败"]);
		}
		if ($api["type"] == "manual") {
			$client = [];
			$client["host_count"] = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->where("b.upper_reaches_id", $id)->count();
			$client["active_count"] = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->where("b.upper_reaches_id", $id)->where("a.domainstatus", "Active")->count();
			$client["agent_count"] = \App\Support\ThinkDbBridge::name("products")->where("upper_reaches_id", $id)->count();
			$data = ["client" => $client];
			return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
		} else {
			$result = zjmfCurl($id, "cart/summary", [], 30, "GET");
			if (($result["status"] ?? 400) == 200) {
				return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $result["data"] ?? []]);
			} else {
				return jsonrule(["status" => 400, "msg" => "接口请求失败"]);
			}
		}
	}
	/**
	 * 时间 2021-06-03
	 * @title API日志
	 * @desc API日志
	 * @url /admin/zjmf_finance_api/logs
	 * @method GET
	 * @author wyh
	 * @version v1
	 * @param   .name:uid type:int require:0 desc:客户ID，单个客户日志需要传 default:1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:order type:string require:0 desc:排序(id,name,hostname,server_num,api_status) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
	 * @param name:search_desc type:string  require:0  default: other: desc:通过描述查询
	 * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
	 * @return  logs:日志@
	 * @list  id:ID
	 * @list  create_time:
	 * @list  description:
	 * @list  ip:
	 * @list  username:
	 */
	public function apiLog()
	{
		$param = $this->request->param();
		$page = !empty($param["page"]) ? intval($param["page"]) : config("page");
		$limit = !empty($param["limit"]) ? intval($param["limit"]) : config("limit");
		$order = !empty($param["order"]) ? trim($param["order"]) : "a.id";
		$sort = !empty($param["sort"]) ? trim($param["sort"]) : "DESC";
		$where = function (\think\db\Query $query) use($param) {
			if (isset($param["uid"]) && $param["uid"] !== "") {
				$query->where("a.uid", $param["uid"]);
			}
			if (!empty($param["search_time"])) {
				$start_time = strtotime(date("Y-m-d", $param["search_time"]));
				$end_time = strtotime(date("Y-m-d", $param["search_time"])) + 86400;
				$query->where("a.create_time", "<=", $end_time);
				$query->where("a.create_time", ">=", $start_time);
			}
			if (!empty($param["search_desc"])) {
				$search_desc = $param["search_desc"];
				$query->where("a.description", "like", "%{$search_desc}%");
			}
			if (!empty($param["search_ip"])) {
				$search_ip = $param["search_ip"];
				$query->where("a.ip", "like", "%{$search_ip}%");
			}
		};
		$logs = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->field("a.id,a.uid,a.create_time,a.description,a.ip,b.username,a.port")->leftJoin("clients b", "a.uid = b.id")->where($where)->withAttr("username", static function ($value, $data) {
			return ApiLogUser::label($data["uid"], $value);
		})->withAttr("ip", function ($value, $data) {
			if (empty($data["port"])) {
				return $value;
			} else {
				return $value .= ":" . $data["port"];
			}
		})->order($order, $sort)->page($page)->limit($limit)->select()->toArray();
		$count = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->leftJoin("clients b", "a.uid = b.id")->where($where)->count();
		$user_list = \App\Support\ThinkDbBridge::name("api_resource_log")->alias("a")->leftJoin("clients b", "a.uid = b.id")->field("a.uid,b.username")->group("a.uid")->withAttr("username", static function ($value, $data) {
			return ApiLogUser::label($data["uid"], $value);
		})->select()->toArray();
		$data = ["logs" => AdminLogDescription::rows($logs, "description"), "count" => $count, "user_list" => $user_list];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function addPage()
	{
		return app(AdminSupplierCatalog::class)->addPage();
	}

	public function inputProduct(\think\Request $request, AdminProductWriter $products)
	{
		return app(AdminSupplierCatalog::class)->inputProduct($request, $products, $this->lang["Product_admin_create"]);
	}
	public function getManualHost()
	{
		return app(AdminSupplierHosts::class)->getManualHost($this->request->param("hostid"), $this->restrictsClientScope() ? $this->str : null);
	}
	public function postManualHost()
	{
		return app(AdminSupplierHosts::class)->postManualHost($this->request->param(), $this->mayAccessClientId(...));
	}

	public function upstreamCredit()
	{
		return app(AdminSupplierAccounts::class)->upstreamCredit($this->request->param());
	}
	public function getRenew()
	{
		return app(AdminSupplierOrders::class)->getRenew($this->request->param(), $this->restrictsClientScope() ? $this->str : null);
	}
}
