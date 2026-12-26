<?php

namespace App\Services\Upstream;

use App\Services\Logic\HostUpstreamBinding;
use App\Support\ResourcePoolEndpoint;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class AdminSupplierAccounts
{
	/**
	 * @time 2020-08-03
	 * @title 添加魔方财务API
	 * @description 添加魔方财务API
	 * @url /admin/zjmf_finance_api
	 * @method POST
	 * @author huanghao
	 * @version v1
	 * @param  .name:name type:string require:1 desc:名称
	 * @param  .name:hostname type:string require:1 desc:地址(IP或者域名)
	 * @param  .name:username type:string require:1 desc:用户名
	 * @param  .name:password type:string require:1 desc:密码
	 * @param  .name:des type:string require:1 desc:备注
	 * @param  .name:type type:string require:1 desc:接口类型：zjmf_api智简魔方，manual手动
	 * @param  .name:contact_way type:string require:1 desc:联系方式
	 * @param  .name: autoreply_isopen type:string require:0 desc:自动回复开关 [on/off]
	 * @param  .name: autoreply_account type:string require:0 desc:自动回复账号
	 * @param  .name: auto_update type:tinyint require:0 desc:前台订购实时更新库存和商品,1开启默认,0关闭
	 */
	public function createApi(array $params)
	{
		if (!in_array($params["type"] ?? null, ["manual", "zjmf_api", "whmcs"], true)) {
			return jsonrule(["status" => 400, "msg" => "接口类型错误"]);
		}
		if ($params["type"] == "manual") {
			if (empty($params["name"])) {
				return jsonrule(["status" => 400, "msg" => "名称不能为空"]);
			}
			$count = ThinkDbBridge::name("zjmf_finance_api")->where("name", $params["name"])->count();
			if ($count >= 1) {
				return jsonrule(["status" => 400, "msg" => "名称已存在"]);
			}
			$insert = ["name" => $params["name"], "contact_way" => $params["contact_way"] ?? "", "des" => $params["des"] ?? "", "type" => $params["type"], "product_num" => 0];
			ThinkDbBridge::name("zjmf_finance_api")->insertGetId($insert);
		} elseif ($params["type"] == "zjmf_api") {
			$validate = new \app\admin\validate\ZjmfFinanceApiValidate();
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				return jsonrule(["status" => 406, "msg" => $validate->getError()]);
			}
			$insert = ["name" => $params["name"], "hostname" => $params["hostname"] ?? "", "des" => $params["des"] ?? "", "username" => $params["username"] ?? "", "password" => aesPasswordEncode(html_entity_decode($params["password"], ENT_QUOTES)), "create_time" => time(), "contact_way" => $params["contact_way"] ?? "", "auto_update" => 1];
			$id = ThinkDbBridge::name("zjmf_finance_api")->insertGetId($insert);
			$res = zjmfCurl($id, "/cart/all", [], 15, "GET");
			if ($res["status"] == 200) {
				ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update(["product_num" => $res["data"]["count"]]);
			}
			$data = ["id" => $id];
		} elseif ($params["type"] == "whmcs") {
			$validate = new \app\admin\validate\ZjmfFinanceApiValidate();
			$validate_result = $validate->check($params);
			if (!$validate_result) {
				return jsonrule(["status" => 406, "msg" => $validate->getError()]);
			}
			$insert = ["name" => $params["name"], "hostname" => $params["hostname"] ?? "", "des" => $params["des"] ?? "", "username" => $params["username"] ?? "", "password" => aesPasswordEncode(html_entity_decode($params["password"], ENT_QUOTES)), "create_time" => time(), "contact_way" => $params["contact_way"] ?? "", "auto_update" => 1, "type" => $params["type"]];
			ThinkDbBridge::name("zjmf_finance_api")->insertGetId($insert);
		}
		$description = sprintf("添加魔方财务API成功,名称:%s,接口地址:%s", $params["name"], $params["hostname"] ?? "");
		active_log($description);
		$result["status"] = 200;
		$result["msg"] = lang("ADD SUCCESS");
		$result["data"] = $data ?? [];
		return jsonrule($result);
	}

	/**
	 * @time 2020-05-13
	 * @title 修改魔方财务API
	 * @description 修改魔方财务API
	 * @url /admin/zjmf_finance_api
	 * @method PUT
	 * @author huanghao
	 * @version v1
	 * @param  .name:id type:int require:1 desc:id
	 * @param  .name:name type:string require:1 desc:名称
	 * @param  .name:hostname type:string require:1 desc:接口地址(IP或者域名)
	 * @param  .name:username type:string require:1 desc:用户名
	 * @param  .name:password type:string require:1 desc:密码
	 * @param  .name:type type:string require:1 desc:接口类型：zjmf_api智简魔方，manual手动
	 * @param  .name:contact_way type:string require:0 desc:联系方式
	 * @param  .name: autoreply_isopen type:string require:0 desc:自动回复开关 [on/off]
	 * @param  .name: autoreply_account type:string require:0 desc:自动回复账号
	 * @param  .name: auto_update type:tinyint require:0 desc:前台订购实时更新库存和商品,1开启默认,0关闭
	 */
	public function modifyApi(array $params)
	{
		$id = (int) ($params["id"] ?? 0);
		$api = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->find();
		if (empty($api)) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$type = $params["type"] ?? "zjmf_api";
		if (!in_array($type, ["manual", "zjmf_api", "whmcs"], true)) {
			return jsonrule(["status" => 406, "msg" => "接口类型错误"]);
		}
		$description = "修改魔方财务API成功";
		if ($type === "manual") {
			if (empty($params["name"])) {
				return jsonrule(["status" => 400, "msg" => "名称不能为空"]);
			}
			$count = ThinkDbBridge::name("zjmf_finance_api")->where("id", "<>", $id)->where("name", $params["name"])->count();
			if ($count >= 1) {
				return jsonrule(["status" => 400, "msg" => "名称已存在"]);
			}
			$update = ["name" => $params["name"], "contact_way" => $params["contact_way"] ?? "", "des" => $params["des"] ?? "",
				"type" => $type, "hostname" => "", "username" => "", "password" => "", "upstream_uid" => 0, "product_num" => 0];
		} else {
			$validate = new \app\admin\validate\ZjmfFinanceApiValidate();
			$validate_result = $validate->scene("edit")->check($params);
			if (!$validate_result) {
				return jsonrule(["status" => 406, "msg" => $validate->getError()]);
			}
			$update = [];
			if ($params["name"] != $api["name"]) {
				$exist = ThinkDbBridge::name("zjmf_finance_api")->where("id", "<>", $id)->where("is_resource", 0)->where("name", $params["name"])->find();
				if (!empty($exist)) {
					return jsonrule(["status" => 400, "msg" => "名称已存在"]);
				}
				$description .= sprintf(" - 名称由%s修改为%s", $api["name"], $params["name"]);
				$update["name"] = $params["name"];
			}
			if ($params["hostname"] != $api["hostname"]) {
				$exist = ThinkDbBridge::name("zjmf_finance_api")->where("id", "<>", $id)->where("is_resource", 0)->where("hostname", $params["hostname"])->find();
				if (!empty($exist)) {
					return jsonrule(["status" => 400, "msg" => "接口地址已存在"]);
				}
				$description .= sprintf(" - 接口地址由%s修改为%s", $api["hostname"], $params["hostname"]);
				$update["hostname"] = $params["hostname"];
			}
			if ($params["username"] != $api["username"]) {
				$description .= sprintf(" - 用户名由%s修改为%s", $api["username"], $params["username"]);
				$update["username"] = $params["username"];
			}
			$descriptionValue = $params["des"] ?? "";
			if ($descriptionValue != $api["des"]) {
				$description .= sprintf(" -描述由%s修改为%s", $api["des"], $descriptionValue);
				$update["des"] = $descriptionValue;
			}
			$password = html_entity_decode($params["password"], ENT_QUOTES);
			if ($password !== aesPasswordDecode($api["password"])) {
				$description .= " - 密码变更";
				$update["password"] = aesPasswordEncode($password);
			}
			$update["auto_update"] = 1;
			$update["contact_way"] = $params["contact_way"] ?? "";
			$update["type"] = $type;
			try {
				$update += $this->probeSupplier(array_replace($api, $update), $password);
			} catch (\DomainException $exception) {
				return jsonrule(["status" => 400, "msg" => $exception->getMessage()]);
			} catch (\Throwable $exception) {
				report($exception);
				return jsonrule(["status" => 400, "msg" => "上游接口探测失败"]);
			}
		}
		try {
			$updated = ThinkDbBridge::transaction(static function () use ($id, $api, $update): bool {
				$current = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->lock()->find();
				if ($current !== $api) {
					return false;
				}
				ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update($update);

				return true;
			});
		} catch (\Throwable $exception) {
			report($exception);
			return jsonrule(["status" => 400, "msg" => lang("UPDATE FAIL")]);
		}
		if (!$updated) {
			return jsonrule(["status" => 400, "msg" => "供应商信息已变化，请刷新后重试"]);
		}
		\think\facade\Cache::rm("zjmf_finance_jwt_" . $id);
		active_log($description);

		return jsonrule(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
	}

	private function probeSupplier(array $supplier, string $password): array
	{
		$url = rtrim($supplier["hostname"], "/");
		if (!empty($supplier["is_resource"])) {
			if ($url !== ResourcePoolEndpoint::configured()) {
				throw new \DomainException("请配置有效的 HTTPS 资源池地址并重新保存账号");
			}
			$loginPath = "/resource_login";
			$loginData = ["username" => $supplier["username"], "password" => $password, "type" => "agent"];
		} elseif ($supplier["type"] === "whmcs") {
			$check = commonCurl($url . "/modules/addons/idcsmart_api/api.php?action=/v1/check", ["apiname" => $supplier["username"], "apikey" => $password], 15);
			if ((int) ($check["status"] ?? 0) !== 200) {
				throw new \DomainException("WHMCS 接口鉴权失败");
			}

			return [];
		} else {
			$loginPath = "/zjmf_api_login";
			$loginData = ["username" => $supplier["username"], "password" => $password];
		}
		// Candidate credentials must not write to the current supplier's token cache.
		$login = commonCurl($url . $loginPath, $loginData, 15);
		if ((int) ($login["status"] ?? 0) !== 200 || !is_string($login["jwt"] ?? null) || $login["jwt"] === "") {
			throw new \DomainException("上游接口鉴权失败");
		}
		$catalog = commonCurl($url . "/cart/all", [], 15, "GET", ["Authorization: Bearer " . $login["jwt"]]);
		$count = filter_var($catalog["data"]["count"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 2147483647]]);
		if ((int) ($catalog["status"] ?? 0) !== 200 || $count === false) {
			throw new \DomainException("上游商品列表不可用");
		}

		return ["product_num" => $count];
	}

	/**
	 * 时间 2020-08-03
	 * @title 魔方财务API详情
	 * @desc 魔方财务API详情
	 * @url /admin/zjmf_finance_api/:id
	 * @method GET
	 * @author hh
	 * @version v1
	 * @return  name:名称
	 * @return  hostname:接口地址
	 * @return  username:用户名
	 * @return  password:密码
	 * @return  status:连接状态
	 * @return  product_num:可售商品总数
	 * @return  create_time:创建时间戳
	 */
	public function detail($id)
	{
		$data = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->find();
		if (empty($data)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		$data["password"] = aesPasswordDecode($data["password"]);
		$result["status"] = 200;
		$result["data"] = $data;
		return jsonrule($result);
	}

	/**
	 * 时间 2020-08-03
	 * @title 删除魔方财务API
	 * @desc 删除魔方财务API
	 * @url /admin/zjmf_finance_api/:id
	 * @method DELETE
	 * @author hh
	 * @version v1
	 */
	public function deleteApi($id)
	{
		$id = (int) $id;
		try {
			$api = ThinkDbBridge::transaction(static function () use ($id): ?array {
				$api = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->lock()->find();
				if (!$api) {
					return null;
				}
				foreach (["zjmf_api_id", "upper_reaches_id"] as $field) {
					$hosts = ThinkDbBridge::name("host")->alias("h")->leftJoin("products p", "p.id=h.productid")->field("h.id");
					if (HostUpstreamBinding::where($hosts, "h", "p", $field, [$id])->find()) {
						throw new \DomainException("有实例使用该接口,不能删除");
					}
				}
				if (ThinkDbBridge::name("products")->where("zjmf_api_id|upper_reaches_id", $id)->find()) {
					throw new \DomainException("有商品使用该接口,不能删除");
				}
				if (ThinkDbBridge::name("upper_reaches_res")->where("pid", $id)->find()) {
					throw new \DomainException("请先删除供应商下的服务器");
				}
				ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->delete();

				return $api;
			});
		} catch (\DomainException $exception) {
			return jsonrule(["status" => 400, "msg" => $exception->getMessage()]);
		}
		if (!$api) {
			return jsonrule(["status" => 406, "msg" => lang("ID_ERROR")]);
		}
		\think\facade\Cache::rm("zjmf_finance_jwt_" . $id);
		active_log("删除魔方财务API成功,接口地址:" . $api["hostname"]);

		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}

	/**
	 * 时间 2020-08-03
	 * @title 魔方财务API列表
	 * @desc 魔方财务API列表
	 * @url /admin/zjmf_finance_api
	 * @method GET
	 * @author hh
	 * @version v1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:orderby type:string require:0 desc:排序(id,name,hostname,server_num,api_status) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param   .name:search type:string require:0 desc:搜索
	 * @return  list:列表数据@
	 * @list  id:ID
	 * @list  name:名称
	 * @list  hostname:接口地址
	 * @list  username:用户名
	 * @list  password:密码
	 * @list  status:连接状态(0异常1正常)
	 * @list  product_num:可售商品数量
	 * @list  set_product_num:设置商品数量
	 * @list  active_host_num:正常产品数量
	 * @list  host_num:总产品数量
	 * @list  type_zh:接口类型：zjmf_api智简魔方，manual手动
	 * @list  contact_way:联系方式
	 * @list  autoreply_isopen:自动回复开关
	 * @list  autoreply_account:自动回复账号
	 */
	public function index()
	{
		$page = input("get.page", 1, "intval");
		$limit = input("get.limit", 10, "intval");
		$orderby = input("get.orderby", "id");
		$sort = input("get.sort", "asc");
		$search = input("get.search", "");
		$page = $page > 0 ? $page : 1;
		$limit = $limit > 0 ? $limit : 10;
		if (!in_array($orderby, ["id", "name", "hostname", "server_num", "api_status"])) {
			$orderby = "id";
		}
		if (!in_array($sort, ["asc", "desc"])) {
			$sort = "asc";
		}
		$where = function (\think\db\Query $query) {
			$query->where("a.is_resource", 0);
		};
		$count = ThinkDbBridge::name("zjmf_finance_api")->alias("a")->whereLike("a.hostname|a.username", "%{$search}%")->where($where)->count();
		$productBindings = DB::table("products")->select("id as product_id", "zjmf_api_id as supplier_id")
			->union(DB::table("products")->select("id as product_id", "upper_reaches_id as supplier_id"));
		$hostCounts = AdminSupplierHosts::upstreamHostCounts();
		$totals = DB::query()->fromSub($productBindings, "bindings")
			->leftJoinSub($hostCounts, "counts", "counts.productid", "=", "bindings.product_id")
			->select("bindings.supplier_id")
			->selectRaw("COUNT(*) AS set_product_num, SUM(host_count) AS host_num, SUM(host_active) AS active_host_num")
			->groupBy("bindings.supplier_id");
		$suppliers = ThinkDbBridge::name("zjmf_finance_api")->alias("a")
			->field("a.id,a.type,a.type as type_zh,a.contact_way,a.name,a.des,a.hostname,a.username,a.password,a.status,a.product_num")
			->whereLike("a.hostname|a.username", "%{$search}%")->where($where);
		$suppliers->getBuilder()->leftJoinSub($totals, "supplier_totals", "supplier_totals.supplier_id", "=", DB::raw("a.id"));
		$grammar = DB::connection()->getQueryGrammar();
		foreach (["set_product_num", "active_host_num", "host_num"] as $column) {
			$source = $grammar->wrap("supplier_totals.$column");
			$suppliers->fieldRaw("COALESCE($source, 0) AS $column")->withAttr($column, static fn ($value) => (int) $value);
		}
		$sortColumn = match ($orderby) {
			"server_num" => "host_num",
			"api_status" => "a.status",
			default => "a.$orderby",
		};
		$data = $suppliers->withAttr("type_zh", function ($value) {
			$type = ["zjmf_api" => "智简魔方", "manual" => "手动", "whmcs" => "WHMCS", "v10" => "V10"];
			return $type[$value] ?? (string) $value;
		})->order($sortColumn, $sort)->page($page)->limit($limit)->select()->toArray();
		$max_page = ceil($count / $limit);
		foreach ($data as $k => $v) {
			$data[$k]["password"] = aesPasswordDecode($v["password"]) ?: "";
		}
		$result["status"] = 200;
		$result["data"]["page"] = $page;
		$result["data"]["limit"] = $limit;
		$result["data"]["sum"] = $count;
		$result["data"]["max_page"] = $max_page;
		$result["data"]["orderby"] = $orderby;
		$result["data"]["sort"] = $sort;
		$result["data"]["list"] = $data;
		return jsonrule($result);
	}

	/**
	 * 时间 2020-08-03
	 * @title 刷新魔方财务API状态
	 * @desc 刷新魔方财务API状态
	 * @url /admin/zjmf_finance_api/:id/status
	 * @method GET
	 * @author hh
	 * @version v1
	 */
	public function refreshStatus($id)
	{
		session_write_close();
		$data = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->find();
		if (empty($data)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return jsonrule($result);
		}
		$url = rtrim($data["hostname"], "/");
		if ($data["is_resource"] == 1) {
			$url = $url . "/resource_login";
			$post_data = ["username" => $data["username"], "password" => aesPasswordDecode($data["password"]), "type" => "agent"];
		} else {
			if ($data["type"] == "whmcs") {
				$url = $url . "/modules/addons/idcsmart_api/api.php?action=/v1/check";
				$post_data = ["apiname" => $data["username"], "apikey" => aesPasswordDecode($data["password"])];
			} else {
				$url = $url . "/zjmf_api_login";
				$post_data = ["username" => $data["username"], "password" => aesPasswordDecode($data["password"])];
			}
		}
		$res = zjmfApiLogin($id, $url, $post_data, true);
		if ($res["status"] == 200) {
			ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update(["status" => 1]);
			$result["status"] = 200;
			$result["data"]["status"] = 1;
			$result["data"]["desc"] = "连接成功";
			$res = zjmfCurl($id, "/cart/all", [], 15, "GET");
			if ($res["status"] == 200) {
				ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update(["product_num" => $res["data"]["count"]]);
			}
		} else {
			ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->update(["status" => 0]);
			$result["status"] = 200;
			$result["data"]["status"] = 0;
			$result["data"]["desc"] = $res["msg"];
		}
		return jsonrule($result);
	}

	/**
	 * 时间 2021-07-19
	 * @title 获取余额
	 * @desc 获取余额
	 * @url /admin/zjmf_finance_api/upstreamcredit
	 * @param  .name:id type:int require:0 desc:接口ID
	 * @method GET
	 * @author wyh
	 * @return  credit:余额
	 * @return  currency:货币属性
	 */
	public function upstreamCredit(array $param)
	{
		$id = intval($param["id"] ?? 0);
		$manual = ThinkDbBridge::name("zjmf_finance_api")->where("id", $id)->value("type") === "manual";
		$result = $manual ? ["status" => 200, "data" => ["credit" => "", "currency" => ["prefix" => ""]]]
			: zjmfCurl($id, "cart/credit", [], 30, "GET");
		return (($result["status"] ?? 400) == 200)
			? jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $result["data"] ?? []])
			: jsonrule(["status" => 400, "msg" => "接口请求失败"]);
	}
}
