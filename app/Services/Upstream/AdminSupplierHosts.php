<?php

namespace App\Services\Upstream;

use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Services\Logic\HostUpstreamBinding;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class AdminSupplierHosts
{
	public static function upstreamHostCounts(): Builder
	{
		return DB::table("host")->select("productid")
			->selectRaw("COUNT(*) AS host_count, COUNT(CASE WHEN domainstatus = ? THEN 1 END) AS host_active", ["Active"])
			->groupBy("productid");
	}

	/**
	 * 时间 2021-05-27
	 * @title 产品列表
	 * @desc 产品列表
	 * @url /admin/zjmf_finance_api/host
	 * @param .name:id type:int require:0 desc:API id
	 * @param .name:page type:int require:1 default:1 other: desc:第几页
	 * @param .name:limit type:int require:1 default:10 other: desc:每页多少条
	 * @param .name:order type:string require:1 default:10 other: desc:排序字段
	 * @param .name:sort type:int require:1 default:10 other: desc:AESC,DESC
	 * @param .name:keyword type:mix require:0 default: other: desc:关键字搜索
	 * @method GET
	 * @author wyh
	 * @return products:列表@
	 * @products id:
	 * @products name：产品名称
	 * @products dedicatedip:IP
	 * @products username:用户名
	 * @products domain:主机名
	 * @products password:密码
	 * @products product_price:本地价格
	 * @products cost:成本
	 * @products profit:利润
	 * @products create_time：订购时间
	 * @products nextduedate:到期时间
	 * @products billingcycle:付款周期
	 * @products billingcycle_zh
	 * @products firstpaymentamount:首付金额
	 * @products amount:续费金额
	 * @products promo_code:优惠码
	 * @products domainstatus:状态
	 * @products domainstatus_zh:状态，包括颜色
	 * @products notes:客户备注
	 * @products remark:管理员备注
	 * @products saler:销售
	 * @products type_zh:类型
	 * @products prefix:货币单位
	 * @products initiative_renew:是否自动续费
	 * @products assignedips:其他ip
	 * @products companyname:公司名
	 */
	public function apiHost(array $params, ?array $clientIds)
	{
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$order = !empty($params["order"]) ? trim($params["order"]) : "id";
		$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
		$currencies = app(Currencies::class);
		$currency = $currencies->findDefault();
		$currencyid = $currency["id"] ?? null;
		$prefix = $currency["prefix"] ?? null;
		$currencyPrefixes = array_column($currencies->getCurrencies("id,prefix"), "prefix", "id");
		$bindings = DB::table("zjmf_finance_api")
			->where("is_resource", 0)
			->where(function (Builder $supplier) {
				$supplier->whereColumn("id", DB::raw("b.zjmf_api_id"))
					->orWhereColumn("id", DB::raw("b.upper_reaches_id"));
			});
		if (!empty($params["id"])) {
			$bindings->where("id", $params["id"]);
		}
		$query = ThinkDbBridge::name("host")->alias("a")
			->join("products b", "a.productid = b.id")->leftJoin("clients c", "a.uid = c.id")
			->where("b.zjmf_api_id|b.upper_reaches_id", ">", 0);
		$query->getBuilder()->whereExists($bindings);
		if (!empty($params["keyword"])) {
			$query->where("b.name|a.dedicatedip|c.username", "like", "%{$params["keyword"]}%");
		}
		if ($clientIds !== null) {
			$query->whereIn("a.uid", $clientIds);
		}
		$count = $query->count("a.id");
		$sortable = [
			"id" => "a.id", "name" => "b.name", "uid" => "c.id", "username" => "c.username", "companyname" => "c.companyname",
			"create_time" => "a.create_time", "nextduedate" => "a.nextduedate", "billingcycle" => "a.billingcycle",
			"domain" => "a.domain", "dedicatedip" => "a.dedicatedip", "amount" => "a.amount",
			"firstpaymentamount" => "a.firstpaymentamount", "domainstatus" => "a.domainstatus",
			"api_type" => "b.api_type", "zjmf_api_id" => "b.zjmf_api_id", "upper_reaches_id" => "b.upper_reaches_id",
			"pid" => "b.id", "sale_id" => "c.sale_id", "type" => "b.type",
			"upstream_version" => "b.upstream_version", "upstream_price_type" => "b.upstream_price_type",
			"upstream_price_value" => "b.upstream_price_value", "pay_type" => "b.pay_type",
			"dcimid" => "a.dcimid", "port" => "a.port", "initiative_renew" => "a.initiative_renew",
			"assignedips" => "a.assignedips", "notes" => "a.notes", "remark" => "a.remark", "promoid" => "a.promoid",
			"upstream_cost" => "a.upstream_cost",
		];
		$hosts = $query->field("a.id,b.name,a.dedicatedip,c.id as uid,c.username,c.companyname,a.domain,
			a.create_time,a.nextduedate,a.billingcycle,a.firstpaymentamount,a.dcimid,a.port,a.initiative_renew,a.assignedips,
			a.amount,a.domainstatus,a.notes,a.remark,b.api_type,b.upstream_version,b.upstream_price_type,b.upstream_price_value,
			b.id as pid,a.promoid,c.sale_id,b.type,b.zjmf_api_id,b.upper_reaches_id,a.upstream_cost,c.currency as client_currency")
			->order($sortable[$order] ?? "a.id", $sort)->order("a.id", $sort)
			->page($page)->limit($limit)->select()->toArray();
		$cart = app(Cart::class);
		$products = array_map(static fn ($id) => ["id" => $id], array_unique(array_column($hosts, "pid")));
		$catalogue = $cart->cataloguePricing($products, $currencyid, null);
		$supplierIds = array_unique(array_merge(array_column($hosts, "zjmf_api_id"), array_column($hosts, "upper_reaches_id")));
		$lookups = DB::table("zjmf_finance_api")->whereIn("id", $supplierIds)->select("id", "name as supplier", DB::raw("NULL AS promo"), DB::raw("NULL AS sale"))
			->unionAll(DB::table("promo_code")->whereIn("id", array_unique(array_filter(array_column($hosts, "promoid"))))
				->select("id", DB::raw("NULL"), "code", DB::raw("NULL")))
			->unionAll(DB::table("user")->whereIn("id", array_unique(array_column($hosts, "sale_id")))
				->select("id", DB::raw("NULL"), DB::raw("NULL"), "user_nickname"));
		$labels = [];
		if ($hosts) {
			foreach ($lookups->get() as $label) {
				foreach (["supplier", "promo", "sale"] as $field) {
					if ($label->$field !== null) {
						$labels[$field][$label->id] = $label->$field;
					}
				}
			}
		}
		$configPrices = [];
		foreach ($hosts as &$v) {
			$pid = $v["pid"];
			$cycle = $v["billingcycle"];
			$pricing = $catalogue["products"][$pid] ?? [];
			$setup = config("price_type")[$cycle][1] ?? "";
			$v["product_price"] = bcadd($pricing[$cycle] ?? "0", $pricing[$setup] ?? "0", 2);
			if (!isset($configPrices[$pid][$cycle])) {
				$rebate = 0;
				$configPrices[$pid][$cycle] = $cart->catalogueDefaultConfigPrice($catalogue, $pid, $currencyid, $cycle, $rebate);
			}
			$config_total = $configPrices[$pid][$cycle];
			$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
			$v["cost"] = $v["product_price"];
			if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
				$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"] / 100, 2);
			}
			if ($v["upstream_cost"] == "-") {
				$v["profit"] = "-";
			} else {
				$v["profit"] = bcsub($v["amount"], floatval($v["upstream_cost"]), 2);
			}
			$v["billingcycle_zh"] = config("billing_cycle")[$v["billingcycle"]];
			$v["promo_code"] = ($labels["promo"][$v["promoid"]] ?? "") ?: "";
			$v["domainstatus_zh"] = config("public.domainstatus")[$v["domainstatus"]];
			$supplierId = $v["api_type"] == "manual" ? $v["upper_reaches_id"] : $v["zjmf_api_id"];
			$v["server_name"] = $labels["supplier"][$supplierId] ?? null;
			$v["saler"] = $labels["sale"][$v["sale_id"]] ?? null;
			$v["type_zh"] = config("product_type")[$v["type"]];
			$v["prefix"] = $currencyPrefixes[$v["client_currency"]] ?? $prefix;
			unset($v["upstream_version"], $v["upstream_price_type"], $v["upstream_price_value"], $v["pid"], $v["client_currency"]);
		}
		$data = ["hosts" => $hosts, "total" => $count, "prefix" => $prefix];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * 时间 2021-06-23
	 * @title 批量拉取产品信息的前台会员中心接口
	 * @desc 批量拉取产品信息的前台会员中心接口
	 * @url /admin/zjmf_finance_api/upstreamhost
	 * @param  .name:id type:int require:0 desc:接口ID
	 * @param  .name:hostid[] type:int require:1 desc:产品ID，数组
	 * @method POST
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
	 * @hosts password_mismatches：按本地实例ID记录的密码差异
	 * @hosts initiative_renew：自动续费
	 * @hosts domainstatus：状态
	 * @hosts domainstatus_zh
	 * @return currency:货币单位
	 */
	public function upstreamHost(mixed $id, mixed $hostIds, ?array $clientIds)
	{
		$supplierId = filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
		$upstreamIds = $this->hostIds($hostIds);
		if (!$supplierId || $upstreamIds === []) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}

		$query = ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")
			->field("h.id,h.dcimid,h.password")->whereIn("h.dcimid", $upstreamIds);
		HostUpstreamBinding::where($query, "h", "p", "zjmf_api_id", $supplierId);
		if ($clientIds !== null) {
			$query->whereIn("h.uid", $clientIds);
		}
		$localHosts = [];
		foreach ($query->select() as $host) {
			$localHosts[(int) $host["dcimid"]][] = $host;
		}
		if (count($localHosts) !== count($upstreamIds)) {
			return jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
		}

		$result = zjmfCurl($supplierId, "cart/hostinfo", ["hostid" => $upstreamIds], 30, "GET");
		if (($result["status"] ?? 0) != 200) {
			return jsonrule(["status" => 400, "msg" => "接口请求失败"]);
		}

		$hosts = [];
		foreach (($result["data"]["hosts"] ?? []) as $remote) {
			$upstreamId = is_array($remote) ? filter_var($remote["id"] ?? null, FILTER_VALIDATE_INT) : false;
			if (!$upstreamId || empty($localHosts[$upstreamId])) {
				continue;
			}
			$mismatches = [];
			if (isset($remote["password"]) && is_string($remote["password"])) {
				foreach ($localHosts[$upstreamId] as $local) {
					$mismatches[(int) $local["id"]] = (string) cmf_decrypt($local["password"]) !== $remote["password"];
				}
			}
			unset($remote["password"]);
			$remote["password_mismatches"] = $mismatches;
			$hosts[] = $remote;
		}
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => [
			"hosts" => $hosts, "currency" => $result["data"]["currency"] ?? "",
		]]);
	}

	private function hostIds(mixed $input): array
	{
		$ids = array_map(static fn ($id) => filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]), (array) $input);
		return in_array(false, $ids, true) ? [] : array_values(array_unique($ids));
	}

	/**
	 * @title 手动资源人工记录信息
	 * @description 接口说明:手动资源人工记录信息
	 * @url /admin/zjmf_finance_api/manualhost
	 * @author wyh
	 * @method GET
	 * @param  .name:hostid[] type:int require:1 desc:产品ID，数组
	 * @return upper_manual:基础信息@
	 * @upper_manual id:
	 * @upper_manual hid:
	 * @upper_manual regate:到期时间
	 * @upper_manual amount:金额
	 * @upper_manual billingcycle:周期
	 * @upper_manual dedicatedip:ip
	 * @upper_manual assignedips:分配ip
	 * @upper_manual create_time:开通时间
	 */
	public function getManualHost(mixed $hostIds, ?array $clientIds)
	{
		$ids = $this->hostIds($hostIds);
		$query = ThinkDbBridge::name("upper_manual_info")->whereIn("hid", $ids);
		if ($clientIds !== null) {
			$allowed = ThinkDbBridge::name("host")->whereIn("id", $ids)->whereIn("uid", $clientIds)->column("id");
			$query->whereIn("hid", $allowed);
		}
		$upper_manual = $query->select()->toArray();
		$data = ["upper_manual" => $upper_manual];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 手动资源人工记录信息
	 * @description 接口说明:手动资源人工记录信息(添加、编辑)
	 * @url /admin/zjmf_finance_api/manualhost
	 * @author wyh
	 * @method POST
	 * @param  .name:id type:int require:1 desc:编辑时传
	 * @return upper_manual:基础信息@
	 * @upper_manual id:
	 * @upper_manual hid:
	 * @upper_manual regate:到期时间 (以下字段都是文本，记录信息)
	 * @upper_manual amount:金额
	 * @upper_manual billingcycle:周期
	 * @upper_manual dedicatedip:ip
	 * @upper_manual assignedips:分配ip
	 * @upper_manual create_time:开通时间
	 */
	public function postManualHost(array $param, callable $mayAccessClientId)
	{
		$ids = $this->hostIds([$param["hid"] ?? null]);
		if ($ids === []) {
			return jsonrule(["status" => 400, "msg" => "参数错误"]);
		}
		$hostId = $ids[0];
		$saved = ThinkDbBridge::transaction(function () use ($hostId, $param, $mayAccessClientId): bool {
			$host = ThinkDbBridge::name("host")->where("id", $hostId)->field("uid")->lock()->find();
			if (!$host || !$mayAccessClientId((int) $host["uid"], true)) {
				return false;
			}
			$query = ThinkDbBridge::name("upper_manual_info")->where("hid", $hostId);
			$fields = array_intersect_key($param, array_flip(["regate", "amount", "billingcycle", "dedicatedip", "assignedips", "create_time"]));
			if ($query->find()) {
				$query->update($fields);
			} else {
				ThinkDbBridge::name("upper_manual_info")->insert(["hid" => $hostId] + $fields);
			}
			return true;
		});
		return $saved
			? jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE")])
			: jsonrule(["status" => 400, "msg" => lang("NOT_USER_ID")]);
	}
}
