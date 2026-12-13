<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;
use App\Services\Logic\ProductDisplayCycle;
use App\Services\Products\StockAvailability;

final class ProductCatalogue
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 产品搜索--
	 * @description 接口说明:产品搜索--
	 * @author wyh
	 * @url /cart/global_search
	 * @method GET
	 * @param .name:keywords type:string require:0 default:0 other: desc:产品搜索关键词
	 * @return .product_groups:所有产品组信息
	 * @return .product_groups.id:产品组id
	 * @return .product_groups.name:产品组名称
	 * @return .product_groups.headline:产品组标题
	 * @return .product_groups.tagline:产品组标签
	 * @return .product_groups.order:产品组排序
	 * @return .currencies:所有货币信息
	 * @return .currencies.id:所有货币信息
	 * @return .currencies.code:符号
	 * @return .currencies.prefix:前缀
	 * @return .currencies.suffix:后缀
	 * @return .default_currency:默认选中货币
	 * @return .products:此产品组下所有产品的信息
	 * @return .products.id:产品ID
	 * @return .products.type:产品类型
	 * @return .products.gid:产品所属产品组
	 *
	 * @return .products.name:产品名称
	 * @return .products.description:产品描述
	 * @return .products.pay_method:付费方式(预付费'prepayment','后付费：postpaid'，)
	 * @return .products.tax:税率
	 * @return .products.order:产品排序
	 * @return .products.currencyid.product_price:此产品currencyid货币下的产品价格(选择周期第一个大于等于0的价格数据及相应的初装费)
	 * @return .products.currencyid.setup_fee:此产品currencyid货币下的产品初装费
	 * @return .products.currencyid.billingcycle:付费周期
	 */
	public function globalSearch()
	{
		$params = $this->context->request->param();
		$currencies = get_currency();
		$currenciesfilter = [];
		foreach ($currencies as $kk => $currencie) {
			$currenciesfilter[$kk] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $currencie);
		}
		$currency = isset($params["currencyid"]) ? intval($params["currencyid"]) : "";
		$uid = !empty($this->context->request->uid) ? $this->context->request->uid : "";
		$currency = $this->context->currencyPriority($currency, $uid);
		$currencyid = $currency["id"] ?? 0;
		if (!$currencyid) {
			return jsons(["status" => 400, "msg" => lang("NO_THIS_CURRENCY")]);
		}
		$keywords = isset($params["keywords"]) ? trim($params["keywords"]) : "";
		if (empty($keywords)) {
			return jsons(["status" => 200, "msg" => "请求成功", "count" => 0, "currencies" => $currenciesfilter, "default_currency" => $currency, "products" => []]);
		}
		$app_gid = \App\Support\ThinkDbBridge::name("product_groups")->where("order_frm_tpl", "uuid")->value("id");
		$where = function (\think\db\Query $query) use($app_gid, $keywords) {
			if ($app_gid !== null) {
				$query->where("a.gid", "<>", $app_gid);
			}
			$query->where("a.hidden", 0)->where("b.hidden", 0)->where("c.hidden", 0)->where("a.retired", 0);
			if (!empty($keywords)) {
				$query->where("a.name", "like", "%{$keywords}%");
			}
		};
		$count = \App\Support\ThinkDbBridge::name("products")->alias("a")->leftJoin("product_groups b", "a.gid = b.id")->leftJoin("product_first_groups c", "b.gid = c.id")->where($where)->count();
		$products = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("a.id,a.type,a.gid,a.name,a.description,a.pay_method,a.tax,a.order,a.pay_type,a.api_type,a.upstream_version,a.upstream_price_type,a.upstream_price_value,a.stock_control,a.qty,a.upstream_stock_control,a.upstream_qty")->leftJoin("product_groups b", "a.gid = b.id")->leftJoin("product_first_groups c", "b.gid = c.id")->where($where)->order("a.order", "asc")->select()->toArray();
		$filterproducts = [];
		foreach ($products as $kkk => $product) {
			$filterproducts[$kkk] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $product);
		}
		$newfilterproducts = [];
		$cart_logic = new Cart();
		$catalogue = $cart_logic->cataloguePricing($filterproducts, $currencyid, $uid);
		foreach ($filterproducts as $key => $v) {
			if (!empty($v)) {
				$paytype = (array) json_decode($v["pay_type"]);
				$paytype["pay_type"] ??= "";
				$pricing = $catalogue["products"][$v["id"]] ?? null;
				if (!empty($paytype["pay_ontrial_status"]) && isset($pricing["ontrial"])) {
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
					$v["ontrial"] = 1;
					$v["ontrial_cycle"] = $paytype["pay_ontrial_cycle"] ?? 0;
					$v["ontrial_cycle_type"] = ($paytype["pay_ontrial_cycle_type"] ?? "") ?: "day";
					$v["ontrial_price"] = $pricing["ontrial"];
					$v["ontrial_setup_fee"] = $pricing["ontrialfee"];
				} else {
					$v["ontrial"] = 0;
				}
				if ($paytype["pay_type"] == "free") {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "free";
					$v["billingcycle_zh"] = lang("FREE");
				} elseif ($paytype["pay_type"] == "onetime") {
					if (isset($pricing["onetime"]) && $pricing["onetime"] >= 0) {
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
					if (($pricing["annually"] ?? -1) > 0) {
						$v["product_price"] = $pricing["annually"];
						$v["setup_fee"] = $pricing["asetupfee"];
						$v["billingcycle"] = "annually";
						$v["billingcycle_zh"] = lang("ANNUALLY");
					}
				}
				$v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
				$rebate_total = 0;
				$config_total = $v["billingcycle"] !== "" ? $cart_logic->catalogueDefaultConfigPrice($catalogue, $v["id"], $currencyid, $v["billingcycle"], $rebate_total) : 0;
				$rebate_total = bcadd($v["product_price"], $rebate_total, 2);
				$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
				if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
					$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
					if ($v["ontrial"] == 1) {
						$v["ontrial_price"] = bcmul($v["ontrial_price"], $v["upstream_price_value"] / 100, 2);
						$v["ontrial_setup_fee"] = bcmul($v["ontrial_setup_fee"], $v["upstream_price_value"] / 100, 2);
					}
					$rebate_total = bcmul($rebate_total, $v["upstream_price_value"], 2) / 100;
				}
				if ($v["api_type"] == "resource") {
					$grade = resourceUserGradePercent($uid, $v["id"]);
					$v["product_price"] = bcmul($v["product_price"], $grade / 100, 2);
					if ($v["ontrial"] == 1) {
						$v["ontrial_price"] = bcmul($v["ontrial_price"], $grade / 100, 2);
						$v["ontrial_setup_fee"] = bcmul($v["ontrial_setup_fee"], $grade / 100, 2);
					}
					$rebate_total = bcmul($rebate_total, $grade / 100, 2);
				}
				$flag = $catalogue["discounts"][$v["id"]] ?? false;
				$v["sale_price"] = $v["bates"] = 0;
				if ($flag) {
					if ($flag["type"] == 1) {
						$bates = bcdiv($flag["bates"], 100, 2);
						$rebate = bcmul($rebate_total, 1 - $bates, 2) < 0 ? 0 : bcmul($rebate_total, 1 - $bates, 2);
						$v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
						$v["bates"] = bcmul($v["product_price"], 1 - $bates, 2);
					} elseif ($flag["type"] == 2) {
						$bates = $flag["bates"];
						$rebate = $rebate_total < $bates ? $rebate_total : $bates;
						$v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
						$v["bates"] = $bates;
					}
				}
			}
			$v["pay_type"] = json_decode($v["pay_type"], true);
			$v["available_stock"] = StockAvailability::quantity($v);
			unset($v["upstream_stock_control"], $v["upstream_qty"]);
			$newfilterproducts[$key] = $v;
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "count" => $count, "currencies" => $currenciesfilter, "default_currency" => $currency, "products" => $newfilterproducts ?: [], "order_page_style" => intval(configuration("order_page_style"))]);
	}

	/**
	 * @title 产品首页
	 * @description 接口说明:产品首页( gid==uuid时:官网首页)
	 * @author wyh
	 * @url /cart/index
	 * @method GET
	 * @param .name:first_gid type:int require:0 default:1 other: desc:一级分组ID
	 * @param .name:gid type:int require:0 default:1 other: desc:产品组ID(可选参数，无此参数，默认显示数据库表第一个产品组及其产品)
	 * @param .name:keywords type:string require:0 default:0 other: desc:产品搜索关键词
	 * @param .name:type type:string require:0 default:1 other: desc:官网应用商店列表uuid
	 * @param .name:currencyid type:int require:0 default:1 other: desc:货币ID（可选）
	 * @return  first_groups:一级分组信息
	 * @return .product_groups:所有产品组信息
	 * @return .product_groups.id:产品组id
	 * @return .product_groups.name:产品组名称
	 * @return .product_groups.headline:产品组标题
	 * @return .product_groups.tagline:产品组标签
	 * @return .product_groups.order:产品组排序
	 * @return .currencies:所有货币信息
	 * @return .currencies.id:所有货币信息
	 * @return .currencies.code:符号
	 * @return .currencies.prefix:前缀
	 * @return .currencies.suffix:后缀
	 * @return .default_currency:默认选中货币
	 * @return .products:此产品组下所有产品的信息
	 * @return .products.id:产品ID
	 * @return .products.type:产品类型
	 * @return .products.gid:产品所属产品组
	 * @return .products.name:产品名称
	 * @return .products.description:产品描述
	 * @return .products.pay_method:付费方式(预付费'prepayment','后付费：postpaid'，)
	 * @return .products.tax:税率
	 * @return .products.order:产品排序
	 * @return .products.product_price:产品价格
	 * @return .products.sale_price:客户折扣价格
	 * @return .products.currencyid.product_price:此产品currencyid货币下的产品价格(选择周期第一个大于等于0的价格数据及相应的初装费)
	 * @return .products.currencyid.setup_fee:此产品currencyid货币下的产品初装费
	 * @return .products.currencyid.billingcycle:付费周期
	 * @return  ontrial:1时,表示有试用周期,ontrial_cycle表示天数，ontrial_price表示产品价格,ontrial_setup_fee表示初装费；0时，不管;ontrial_cycle_type试用单位:day/hour
	 */
	public function index()
	{
		$params = $this->context->request->param();
		$products = [];
		$newfilterproducts = [];
		$currencies = get_currency();
		$currenciesfilter = [];
		foreach ($currencies as $kk => $currencie) {
			$currenciesfilter[$kk] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $currencie);
		}
		$currency = isset($params["currencyid"]) ? intval($params["currencyid"]) : "";
		$uid = !empty($this->context->request->uid) ? $this->context->request->uid : "";
		$currency = $this->context->currencyPriority($currency, $uid);
		$currencyid = $currency["id"] ?? 0;
		if (!$currencyid) {
			return jsons(["status" => 400, "msg" => lang("NO_THIS_CURRENCY")]);
		}
		$first_groups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->order("order", "asc")->order("id", "asc")->select()->toArray();
		if (isset($params["first_gid"]) && !empty($params["first_gid"])) {
			$first_gid = intval($params["first_gid"]);
			$productgroups = $this->getProductGroups($first_gid);
		} else {
			$first_gid = $first_groups[0]["id"] ?? null;
			$productgroups = $this->getProductGroups($first_gid);
		}
		if (($params["type"] ?? "") === "uuid") {
			$order = !empty($params["order"]) ? trim($params["order"]) : "id";
			$sort = !empty($params["sort"]) ? trim($params["sort"]) : "DESC";
			$gid = \App\Support\ThinkDbBridge::name("product_groups")->where("order_frm_tpl", "uuid")->value("id");
			$products = \App\Support\ThinkDbBridge::name("products")
				->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,upstream_version,upstream_price_type,upstream_price_value,stock_control,qty,upstream_stock_control,upstream_qty")
				->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->where("p_uid", ">", 0)
				->order($order, $sort)->order("order", "asc")->select()->toArray();
		} else {
			if (isset($params["gid"]) && !empty($params["gid"])) {
				$gid = intval($params["gid"]);
				$products = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,upstream_version,upstream_price_type,upstream_price_value,stock_control,qty,upstream_stock_control,upstream_qty")->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->order("order", "asc")->select()->toArray();
			} else {
				$defaultgroup = \App\Support\ThinkDbBridge::name("product_groups")->where("gid", $first_gid)->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->order("order", "asc")->order("id", "asc")->find();
				if (!empty($defaultgroup)) {
					$groupid = $defaultgroup["id"];
					$products = \App\Support\ThinkDbBridge::name("products")->field("id,type,gid,name,description,pay_method,tax,order,pay_type,api_type,upstream_version,upstream_price_type,upstream_price_value,stock_control,qty,upstream_stock_control,upstream_qty")->where("gid", $groupid)->where("hidden", 0)->where("retired", 0)->order("order", "asc")->select()->toArray();
				}
			}
		}
		$filterproducts = [];
		foreach ($products as $kkk => $product) {
			$filterproducts[$kkk] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $product);
		}
		$cart_logic = new \app\common\logic\Cart();
		$catalogue = $cart_logic->cataloguePricing($filterproducts, $currencyid, $uid);
		foreach ($filterproducts as $key => $v) {
			if (!empty($v)) {
				$paytype = (array) json_decode($v["pay_type"]);
				$paytype["pay_type"] ??= "";
				$pricing = $catalogue["products"][$v["id"]] ?? null;
				if (!empty($paytype["pay_ontrial_status"]) && isset($pricing["ontrial"])) {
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
					$v["ontrial"] = 1;
					$v["ontrial_cycle"] = $paytype["pay_ontrial_cycle"] ?? 0;
					$v["ontrial_cycle_type"] = ($paytype["pay_ontrial_cycle_type"] ?? "") ?: "day";
					$v["ontrial_price"] = $pricing["ontrial"];
					$v["ontrial_setup_fee"] = $pricing["ontrialfee"];
				} else {
					$v["ontrial"] = 0;
				}
				if ($paytype["pay_type"] == "free") {
					$v["product_price"] = 0;
					$v["setup_fee"] = 0;
					$v["billingcycle"] = "free";
					$v["billingcycle_zh"] = lang("FREE");
				} elseif ($paytype["pay_type"] == "onetime") {
					if (isset($pricing["onetime"]) && $pricing["onetime"] >= 0) {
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
					if (($pricing["annually"] ?? -1) > 0) {
						$v["product_price"] = $pricing["annually"];
						$v["setup_fee"] = $pricing["asetupfee"];
						$v["billingcycle"] = "annually";
						$v["billingcycle_zh"] = lang("ANNUALLY");
					}
				}
				$v["product_price"] = bcadd($v["setup_fee"], $v["product_price"], 2);
				$rebate_total = 0;
				$config_total = $v["billingcycle"] !== "" ? $cart_logic->catalogueDefaultConfigPrice($catalogue, $v["id"], $currencyid, $v["billingcycle"], $rebate_total) : 0;
				$rebate_total = bcadd($v["product_price"], $rebate_total, 2);
				$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
				if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
					$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"] / 100, 2);
					if ($v["ontrial"] == 1) {
						$v["ontrial_price"] = bcmul($v["ontrial_price"], $v["upstream_price_value"] / 100, 2);
						$v["ontrial_setup_fee"] = bcmul($v["ontrial_setup_fee"], $v["upstream_price_value"] / 100, 2);
					}
					$rebate_total = bcmul($rebate_total, $v["upstream_price_value"] / 100, 2);
				}
				if ($v["api_type"] == "resource") {
					$grade = resourceUserGradePercent($uid, $v["id"]);
					$v["product_price"] = bcmul($v["product_price"], $grade / 100, 2);
					if ($v["ontrial"] == 1) {
						$v["ontrial_price"] = bcmul($v["ontrial_price"], $grade / 100, 2);
						$v["ontrial_setup_fee"] = bcmul($v["ontrial_setup_fee"], $grade / 100, 2);
					}
					$rebate_total = bcmul($rebate_total, $grade / 100, 2);
				}
				$flag = $catalogue["discounts"][$v["id"]] ?? false;
				$v["sale_price"] = $v["bates"] = 0;
				$v["has_bates"] = 0;
				if ($flag) {
					if ($flag["type"] == 1) {
						$bates = bcdiv($flag["bates"], 100, 2);
						$rebate = bcmul($rebate_total, 1 - $bates, 2) < 0 ? 0 : bcmul($rebate_total, 1 - $bates, 2);
						$v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
						$v["bates"] = bcmul($v["product_price"], 1 - $bates, 2);
					} elseif ($flag["type"] == 2) {
						$bates = $flag["bates"];
						$rebate = $rebate_total < $bates ? $rebate_total : $bates;
						$v["sale_price"] = bcsub($v["product_price"], $rebate, 2) < 0 ? 0 : bcsub($v["product_price"], $rebate, 2);
						$v["bates"] = $bates;
					}
					$v["has_bates"] = 1;
				}
			}
			$v["pay_type"] = json_decode($v["pay_type"], true);
			$v["available_stock"] = StockAvailability::quantity($v);
			unset($v["upstream_stock_control"], $v["upstream_qty"]);
			$newfilterproducts[$key] = $v;
			if ($v["billingcycle"] == "") {
				unset($newfilterproducts[$key]);
			}
		}
		$newfilterproducts = array_values($newfilterproducts);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "product_groups" => $productgroups ?? [], "currencies" => $currenciesfilter, "default_currency" => $currency, "products" => $newfilterproducts, "first_groups" => $first_groups, "order_page_style" => intval(configuration("order_page_style"))]);
	}

	public function getProductGroups($first_gid = "")
	{
		$filterproductgroups = [];
		$productgroups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($first_gid) {
			if (!empty($first_gid)) {
				$query->where("gid", $first_gid);
			}
		})->order("order", "asc")->select();
		foreach ($productgroups as $key => $productgroup) {
			$filterproductgroups[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $productgroup);
		}
		return $filterproductgroups;
	}

	public function getProductFirstGroups()
	{
		$filterproductfirstgroups = [];
		$productfirstgroups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name,order")->where("hidden", 0)->order("order", "asc")->select();
		foreach ($productfirstgroups as $key => $productfirstgroup) {
			$filterproductfirstgroups[$key] = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $productfirstgroup);
		}
		return $filterproductfirstgroups;
	}

	/**
	 * @time 2021-12-09
	 * @title 购物车商品列表(拉取缓存)
	 * @description 购物车商品列表(拉取缓存)
	 * @url cart/prolist
	 * @method  GET
	 * @author wyh
	 * @return fgs:商品信息@
	 */
	public function proList()
	{
		$uid = $this->context->request->uid;
		$logic = new \app\common\logic\Product();
		$lists = $logic->getListCache();
		if (empty($lists)) {
			$logic->updateListCache();
			$lists = $logic->getListCache();
		}
		$lists = is_array($lists) ? $lists : [];
		$gid = 0;
		if ($uid) {
			$gid = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("groupid");
		}
		$fgs = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->order("order", "asc")->order("id", "asc")->select()->toArray();
		foreach ($fgs as &$fg) {
			$gs = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name,headline,tagline,order,gid,order_frm_tpl,tpl_type")->where("hidden", 0)->where("order_frm_tpl", "<>", "uuid")->where(function (\think\db\Query $query) use($fg) {
				$query->where("gid", $fg["id"]);
			})->order("order", "asc")->select()->toArray();
			foreach ($gs as &$g) {
				$tmp = array_filter($lists, function ($v) use($g) {
					if ($v["gid"] != $g["id"]) {
						return false;
					}
					return true;
				});
				$filter = [];
				foreach ($tmp as $v) {
					if ($v["gid"] = $g["id"]) {
						if ($gid && isset($v["cgs"][$gid])) {
							$v["sale_price"] = $v["cgs"][$gid]["sale_price"];
							$v["bates"] = $v["cgs"][$gid]["bates"];
						}
						unset($v["cgs"]);
						$filter[] = $v;
					}
				}
				$g["products"] = $filter;
			}
			$fg["group"] = $gs;
		}
		$data = ["fgs" => $fgs];
		return json(["status" => 200, "msg" => "请求成功", "data" => $data]);
	}
}
