<?php

namespace App\Services\Upstream;

use App\Services\Logic\ProductDisplayCycle;
use App\Http\Requests\Admin\ProductCreateRequest;
use App\Services\Logic\AdminProductWriter;
use App\Services\Logic\Cart;
use App\Services\Logic\Currencies;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class AdminSupplierCatalog
{
	/**
	 * 时间 2021-05-27
	 * @title 商品列表
	 * @desc 商品列表
	 * @url /admin/zjmf_finance_api/products
	 * @param  .name:id type:int require:0 desc:API id
	 * @param  .name:keyword type:mixed require:0 desc:关键字搜索
	 * @method GET
	 * @author wyh
	 * @return products:列表@
	 * @products id:
	 * @products name：产品名称
	 * @products gname:分类名称
	 * @products qty:本地 库存
	 * @products upstream_qty:上游 库存
	 * @products host_count:数量 总
	 * @products host_active:激活
	 * @products type_zh：类型
	 * @products billingcycle_zh:周期
	 * @products product_price：价格
	 * @products product_shopping_url：链接 本地
	 * @products upstream_product_shopping_url：链接 上游
	 * @return  product_count:产品 总数
	 * @return  local_qty:本地 库存 总
	 * @return  upstream_qty:上游 库存 总
	 * @return  host_total:数量 总
	 * @return  host_active:激活 总
	 */
	public function apiProducts(array $param)
	{
		$where = function (\think\db\Query $query) use($param) {
			if (!empty($param["keyword"])) {
				$query->where("b.name|c.name", "like", "%{$param["keyword"]}%");
			}
			if (!empty($param["id"])) {
				$query->where("a.zjmf_api_id|b.zjfm_api_id|c.zjmf_api_id|c.upper_reaches_id", $param["id"]);
			} else {
				$query->where(function (\think\db\Query $query) use($param) {
					$query->where("a.is_upstream", 1)->whereOr("b.is_upstream", 1)->whereOr("c.zjmf_api_id|c.upper_reaches_id", ">", 0);
				});
			}
		};
		$products = ThinkDbBridge::name("product_first_groups")->alias("a")
			->leftJoin("product_groups b", "a.id=b.gid")->leftJoin("products c", "b.id=c.gid")
			->leftJoin("zjmf_finance_api d", "c.zjmf_api_id=d.id AND d.id>0")
			->leftJoin("zjmf_finance_api m", "c.upper_reaches_id=m.id AND m.id>0")
			->where("d.id|m.id", ">", 0)->where($where)
			->field("c.id,c.name,b.name as gname,b.id as gid,a.id as fgid,a.name as fgname,c.qty,c.upstream_qty,c.product_shopping_url,c.upstream_product_shopping_url,c.type,c.pay_type,c.api_type,c.upstream_version,c.upstream_price_type,c.upstream_price_value")
			->fieldRaw("CASE WHEN d.id = ? THEN d.id WHEN m.id = ? THEN m.id
				WHEN c.api_type = 'manual' THEN COALESCE(m.id, d.id) ELSE COALESCE(d.id, m.id) END AS zjmf_api_id",
				[(int) ($param["id"] ?? 0), (int) ($param["id"] ?? 0)])
			->select()->toArray();
		$currency = app(Currencies::class)->findDefault();
		$currencyid = $currency["id"] ?? null;
		$prefix = $currency["prefix"] ?? null;
		$cart = app(Cart::class);
		$catalogue = $cart->cataloguePricing($products, $currencyid, null);
		$hostCounts = AdminSupplierHosts::upstreamHostCounts()->whereIn("productid", array_column($products, "id"))->get()->keyBy("productid");
		$supplierNames = DB::table("zjmf_finance_api")->whereIn("id", array_unique(array_column($products, "zjmf_api_id")))
			->pluck("name", "id");
		$product_count = count($products);
		$local_qty = $upstream_qty = $host_total = $host_active = 0;
		foreach ($products as &$v) {
			array_map(function ($value) {
				return is_string($value) ? htmlspecialchars_decode($value, ENT_QUOTES) : $value;
			}, $v);
			$v["type_zh"] = config("product_type")[$v["type"]];
			$paytype = (array) json_decode($v["pay_type"]);
			// 老站部分商品 pay_type 为空（[]），缺 pay_type 键会在下面的判断里抛 Undefined array key
			$paytype["pay_type"] = $paytype["pay_type"] ?? "";
			$pricing = $catalogue["products"][$v["id"]] ?? [];
			if (!empty($paytype["pay_ontrial_status"])) {
				if ($pricing["ontrial"] >= 0) {
					$v["product_price"] = $pricing["ontrial"];
					$v["setup_fee"] = $pricing["ontrialfee"];
					$v["billingcycle"] = "ontrial";
					$v["billingcycle_zh"] = lang("ONTRIAL");
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			}
			if ($paytype["pay_type"] == "free") {
				$v["product_price"] = 0;
				$v["setup_fee"] = 0;
				$v["billingcycle"] = "free";
				$v["billingcycle_zh"] = lang("FREE");
			} elseif ($paytype["pay_type"] == "onetime") {
				if ($pricing["onetime"] >= 0) {
					$v["product_price"] = $pricing["onetime"];
					$v["setup_fee"] = $pricing["osetupfee"];
					$v["billingcycle"] = "onetime";
					$v["billingcycle_zh"] = lang("ONETIME");
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			} else {
				if (!empty($pricing) && $paytype["pay_type"] == "recurring") {
					$displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
					if ($displayPrice !== null) {
						$v = array_replace($v, $displayPrice);
					} else {
						$v["product_price"] = 0;
						$v["setup_fee"] = 0;
						$v["billingcycle"] = "";
						$v["billingcycle_zh"] = lang("PRICE_CONFIG_ERROR");
					}
				} else {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			}
			if ($paytype["pay_type"] == "recurring" && in_array($v["type"], array_keys(config("developer_app_product_type")))) {
				if ($pricing["annually"] > 0) {
					$v["product_price"] = $pricing["annually"];
					$v["setup_fee"] = $pricing["asetupfee"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = lang("ANNUALLY");
				}
			}
			$v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
			$rebate_total = 0;
			$config_total = $cart->catalogueDefaultConfigPrice($catalogue, $v["id"], $currencyid, $v["billingcycle"], $rebate_total);
			$v["product_price"] = $v["product_count"] = bcadd($v["product_price"], $config_total, 2);
			if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
				$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
			}
			$v["product_price"] = bcsub($v["product_price"], 0, 2);
			if ($v["api_type"] == "manual") {
				$v["profit"] = "-";
				$v["product_count"] = "-";
			} else {
				$v["profit"] = bcsub($v["product_price"], $v["product_count"], 2);
			}
			$v["host_count"] = (int) ($hostCounts[$v["id"]]->host_count ?? 0);
			$v["host_active"] = (int) ($hostCounts[$v["id"]]->host_active ?? 0);
			$v["upstream_product_shopping_url"] = $v["upstream_product_shopping_url"] ?? "";
			$v["server_name"] = $supplierNames[$v["zjmf_api_id"]] ?? null;
			$local_qty += $v["qty"];
			$upstream_qty += $v["upstream_qty"];
			$host_total += $v["host_count"];
			$host_active += $v["host_active"];
		}
		$products_filter = [];
		foreach ($products as $vv) {
			if (!isset($products_filter[$vv["fgname"]])) {
				$products_filter[$vv["fgname"]] = [];
			}
			$products_filter[$vv["fgname"]][] = $vv;
		}
		$filter = [];
		foreach ($products_filter as $k3 => $vvv) {
			foreach ($vvv as $v4) {
				if (!isset($filter[$k3][$v4["gname"]])) {
					$filter[$k3][$v4["gname"]] = [];
				}
				$v4 = array_map(function ($v) {
					return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
				}, $v4);
				if (empty($v4["gid"])) {
					$filter[$k3] = [];
				}
				if (!empty($v4["id"])) {
					$filter[$k3][$v4["gname"]][] = $v4;
				}
			}
		}
		$data = ["products" => $filter, "product_count" => $product_count, "local_qty" => $local_qty, "upstream_qty" => $upstream_qty, "host_count" => $host_total, "host_active" => $host_active, "prefix" => $prefix];
		return jsonrule(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 产品添加页面
	 * @description 接口说明:产品添加页面
	 * @url /admin/zjmf_finance_api/addpage
	 * @author wyh
	 * @method GET
	 * @return groupdata:产品组数据@
	 * @groupdata  id:组ID
	 * @groupdata  name:组名称
	 */
	public function addPage()
	{
		$groupdata = ThinkDbBridge::name("product_groups")->field("id,name")->order("order", "asc")->select()->toArray();
		$apis = ThinkDbBridge::name("zjmf_finance_api")->field("id,name")->select()->toArray();
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		$re["data"]["groupdata"] = $groupdata;
		$re["data"]["apis"] = $apis;
		$re["data"]["ptype"] = $this->getProductType();
		return jsonrule($re);
	}

	private function getProductType($pid = 0)
	{
		$list = (new \app\common\logic\Menu())->getOneNavs("client", null);
		$p_list = array_filter($list, function ($v) {
			return $v["nav_type"] == 2;
		});
		if ($pid) {
			foreach ($p_list as $key => $val) {
				$p_list[$key]["is_active"] = 0;
				if (in_array($pid, explode(",", $val["relid"]))) {
					$p_list[$key]["is_active"] = 1;
				}
			}
		}
		return array_values($p_list);
	}

	/**
	 * @title 导入商品
	 * @description 接口说明:导入商品
	 * @url /admin/zjmf_finance_api/inputproduct
	 * @author wyh
	 * @method POST
	 * @param .name:gid  type:number require:1  default: other: desc:组ID
	 * @param .name:productnames[upstream_pid] type:string require:1  default: other: desc:值为产品名称,键为上游产品ID(数组,这里就是上游商品的名称)
	 * @param .name:upstream_price_value type:string require:0  default: other: desc:利润百分比
	 * @param .name:ptype type:string require:0  default: other: desc:导航类型
	 * @param .name:zjmf_finance_api_id type:int  require:1  default: other: desc:魔方财务api ID
	 * @param name:rate type:float  require:0  default: other: desc:汇率(上下游汇率不一样时,需要传此值)
	 */
	public function inputProduct(\think\Request $request, AdminProductWriter $products, $productLabel)
	{
		$param = $request->param();
		if (!is_array($param["productnames"])) {
			return jsonrule(["status" => 400, "msg" => "参数错误"]);
		}
		$productnames = is_array($param["productnames"]) ? $param["productnames"] : [];
		ThinkDbBridge::startTrans();
		try {
			foreach ($productnames as $k => $v) {
				$validator = (new ProductCreateRequest())->importValidator(array_replace($param, [
					"type" => "hostingaccount",
					"productname" => $v,
				]));
				if ($validator->fails()) {
					ThinkDbBridge::rollback();
					return jsonrule(["status" => 400, "msg" => $validator->errors()->first()]);
				}
				$res = $products->create($validator->validated(), $request->domain(), $productLabel);
				if ($res["status"] != 200) {
					ThinkDbBridge::rollback();
					return jsonrule(["status" => 400, "msg" => $res["msg"]]);
				}
				$res1 = $products->syncProductInfo(array_replace($param, [
					"pid" => $res["id"],
					"upstream_pid" => $k,
					"api_type" => "zjmf_api",
				]));
				if ($res1["status"] != 200) {
					ThinkDbBridge::rollback();
					return jsonrule(["status" => 400, "msg" => $res1["msg"]]);
				}
			}
			ThinkDbBridge::commit();
		} catch (\Exception $e) {
			ThinkDbBridge::rollback();
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
		return jsonrule(["status" => 200, "msg" => "导入成功"]);
	}
}
