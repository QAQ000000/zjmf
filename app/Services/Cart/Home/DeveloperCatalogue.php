<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\ProductDisplayCycle;
use App\Services\Logic\Cart;

final class DeveloperCatalogue
{
    public function __construct(private readonly HomeCartContext $context) {}

	public function indexAppHome()
	{
		$params = $this->context->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$keywords = isset($params["keywords"]) ? trim($params["keywords"]) : "";
		$gid = \App\Support\ThinkDbBridge::name("product_groups")->where("order_frm_tpl", "uuid")->value("id");
		$url = request()->domain() . config("app_file_url");
		$count = \App\Support\ThinkDbBridge::name("products")->field("id,info,name,description,pay_type,icon,version_description,app_version")->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->where("p_uid", ">", 0)->where(function (\think\db\Query $query) use($keywords) {
			if (!empty($keywords)) {
				$query->where("info", "like", "%{$keywords}%")->whereOr("name", "like", "%{$keywords}%");
			}
		})->count();
		$products = \App\Support\ThinkDbBridge::name("products")->field("id,info,name,description,pay_type,icon,version_description,app_version")->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->where("p_uid", ">", 0)->where(function (\think\db\Query $query) use($keywords) {
			if (!empty($keywords)) {
				$query->where("info", "like", "%{$keywords}%")->whereOr("name", "like", "%{$keywords}%");
			}
		})->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("order", "desc")->page($page)->limit($limit)->select()->toArray();
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,suffix,prefix")->where("default", 1)->find();
		$currencyid = $currency["id"];
		foreach ($products as &$v) {
			$v = array_map(function ($vvv) {
				return is_string($vvv) ? htmlspecialchars_decode($vvv, ENT_QUOTES) : $vvv;
			}, $v);
			$paytype = (array) json_decode($v["pay_type"]);
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $v["id"])->where("currency", $currencyid)->find();
			if (!empty($paytype["pay_ontrial_status"])) {
				if ($pricing["ontrial"] >= 0) {
					$v["product_price"] = $pricing["ontrial"];
					$v["setup_fee"] = $pricing["ontrialfee"];
					$v["billingcycle"] = "ontrial";
					$v["billingcycle_zh"] = lang("ONTRIAL");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			}
			if ($paytype["pay_type"] == "free") {
				$v["product_price"] = number_format(0, 2);
				$v["setup_fee"] = number_format(0, 2);
				$v["billingcycle"] = "free";
				$v["billingcycle_zh"] = lang("FREE");
			} elseif ($paytype["pay_type"] == "onetime") {
				if ($pricing["onetime"] >= 0) {
					$v["product_price"] = $pricing["onetime"];
					$v["setup_fee"] = $pricing["osetupfee"];
					$v["billingcycle"] = "onetime";
					$v["billingcycle_zh"] = lang("ONETIME");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			} else {
				if (!empty($pricing) && $paytype["pay_type"] == "recurring") {
					$displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: true);
					if ($displayPrice !== null) {
						$v = array_replace($v, $displayPrice);
					} else {
						$v["product_price"] = number_format(0, 2);
						$v["setup_fee"] = number_format(0, 2);
						$v["billingcycle"] = "";
						$v["billingcycle_zh"] = lang("PRICE_CONFIG_ERROR");
					}
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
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
			$v["product_price"] += $v["setup_fee"];
			$cart_logic = new \app\common\logic\Cart();
			$rebate_total = 0;
			$config_total = $cart_logic->getProductDefaultConfigPrice($v["id"], $currencyid, $v["billingcycle"], $rebate_total);
			$rebate_total = bcadd($v["product_price"], $rebate_total, 2);
			$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
			if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
				$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
				$rebate_total = bcmul($rebate_total, $v["upstream_price_value"], 2) / 100;
			}
			$flag = getSaleProductUser($v["id"], $uid);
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
			unset($v["pay_type"]);
		}
		$data = ["products" => $products, "count" => $count, "currency" => $currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 官网 应用列表
	 * @description 接口说明:官网 应用列表 --分页
	 * @author wyh
	 * @url /cart/index_app
	 * @method GET
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @param .name:keywords type:int require:0  other: desc:关键字搜索
	 * @return .products:此产品组下所有产品的信息@
	 * @products  id:应用ID
	 * @products  info:简述
	 * @products  name:名称
	 * @products  description:描述
	 * @products  icon:图标
	 * @products  product_price:产品价格
	 * @products  billingcycle:周期
	 * @products  billingcycle_zh:周期
	 */
	public function indexAppHomeOrigin()
	{
		$params = $this->context->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$keywords = isset($params["keywords"]) ? trim($params["keywords"]) : "";
		$gid = \App\Support\ThinkDbBridge::name("product_groups")->where("order_frm_tpl", "uuid")->value("id");
		$url = request()->domain() . config("app_file_url");
		$count = \App\Support\ThinkDbBridge::name("products")->field("id,info,name,description,pay_type,icon,version_description,app_version")->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->where("p_uid", ">", 0)->where(function (\think\db\Query $query) use($keywords) {
			if (!empty($keywords)) {
				$query->where("info", "like", "%{$keywords}%")->whereOr("name", "like", "%{$keywords}%");
			}
		})->count();
		$products = \App\Support\ThinkDbBridge::name("products")->field("id,info,name,description,pay_type,icon,version_description,app_version")->where("gid", $gid)->where("hidden", 0)->where("retired", 0)->where("p_uid", ">", 0)->where(function (\think\db\Query $query) use($keywords) {
			if (!empty($keywords)) {
				$query->where("info", "like", "%{$keywords}%")->whereOr("name", "like", "%{$keywords}%");
			}
		})->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("order", "desc")->page($page)->limit($limit)->select()->toArray();
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,suffix,prefix")->where("default", 1)->find();
		$currencyid = $currency["id"];
		foreach ($products as &$v) {
			$v = array_map(function ($vvv) {
				return is_string($vvv) ? htmlspecialchars_decode($vvv, ENT_QUOTES) : $vvv;
			}, $v);
			$paytype = (array) json_decode($v["pay_type"]);
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->where("type", "product")->where("relid", $v["id"])->where("currency", $currencyid)->find();
			if (!empty($paytype["pay_ontrial_status"])) {
				if ($pricing["ontrial"] >= 0) {
					$v["product_price"] = $pricing["ontrial"];
					$v["setup_fee"] = $pricing["ontrialfee"];
					$v["billingcycle"] = "ontrial";
					$v["billingcycle_zh"] = lang("ONTRIAL");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			}
			if ($paytype["pay_type"] == "free") {
				$v["product_price"] = number_format(0, 2);
				$v["setup_fee"] = number_format(0, 2);
				$v["billingcycle"] = "free";
				$v["billingcycle_zh"] = lang("FREE");
			} elseif ($paytype["pay_type"] == "hour") {
				if ($pricing["hour"] >= 0) {
					$v["product_price"] = $pricing["hour"];
					$v["setup_fee"] = $pricing["hsetupfee"];
					$v["billingcycle"] = "hour";
					$v["billingcycle_zh"] = lang("HOUR");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			} elseif ($paytype["pay_type"] == "day") {
				if ($pricing["day"] >= 0) {
					$v["product_price"] = $pricing["day"];
					$v["setup_fee"] = $pricing["dsetupfee"];
					$v["billingcycle"] = "day";
					$v["billingcycle_zh"] = lang("DAY");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			} elseif ($paytype["pay_type"] == "onetime") {
				if ($pricing["onetime"] >= 0) {
					$v["product_price"] = $pricing["onetime"];
					$v["setup_fee"] = $pricing["osetupfee"];
					$v["billingcycle"] = "onetime";
					$v["billingcycle_zh"] = lang("ONETIME");
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
				}
			} elseif (!empty($pricing) && $paytype["pay_type"] == "recurring") {
				$displayPrice = ProductDisplayCycle::select($pricing, includeShortCycles: false);
				if ($displayPrice !== null) {
					$v = array_replace($v, $displayPrice);
				} else {
					$v["product_price"] = number_format(0, 2);
					$v["setup_fee"] = number_format(0, 2);
					$v["billingcycle"] = "";
					$v["billingcycle_zh"] = lang("PRICE_CONFIG_ERROR");
				}
			} else {
				$v["product_price"] = number_format(0, 2);
				$v["setup_fee"] = number_format(0, 2);
				$v["billingcycle"] = "";
				$v["billingcycle_zh"] = lang("PRICE_NO_CONFIG");
			}
			if ($paytype["pay_type"] == "recurring" && in_array($v["type"], array_keys(config("developer_app_product_type")))) {
				if ($pricing["annually"] > 0) {
					$v["product_price"] = $pricing["annually"];
					$v["setup_fee"] = $pricing["asetupfee"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = lang("ANNUALLY");
				}
			}
			$v["product_price"] += $v["setup_fee"];
			$uid = \request()->uid;
			$cart_logic = new \app\common\logic\Cart();
			$rebate_total = 0;
			$config_total = $cart_logic->getProductDefaultConfigPrice($v["id"], $currencyid, $v["billingcycle"], $rebate_total);
			$rebate_total = bcadd($v["product_price"], $rebate_total, 2);
			$v["product_price"] = bcadd($v["product_price"], $config_total, 2);
			if ($v["api_type"] == "zjmf_api" && $v["upstream_version"] > 0 && $v["upstream_price_type"] == "percent") {
				$v["product_price"] = bcmul($v["product_price"], $v["upstream_price_value"], 2) / 100;
				$rebate_total = bcmul($rebate_total, $v["upstream_price_value"], 2) / 100;
			}
			$flag = getSaleProductUser($v["id"], $uid);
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
			unset($v["pay_type"]);
		}
		$data = ["products" => $products, "count" => $count, "currency" => $currency];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 应用商店维护提示
	 * @url cart/market_app
	 * @method get
	 */
	public function getMarketApp($type = "", $app_type = "")
	{
		return json(["status" => 400, "msg" => "应用商店升级中，预计5月升级完成"]);
	}

	/**
	 * @title 应用排行榜
	 * @description 接口说明:应用排行榜
	 * @param .name:page type:int require:0  other: desc:页码
	 * @param .name:limit type:int require:0  other: desc:长度
	 * @author xj
	 * @url cart/app_ranking_list
	 * @method get
	 */
	public function appRankingList()
	{
		return json(["status" => 400, "msg" => "应用商店升级中，预计5月升级完成"]);
		$params = $this->context->request->param();
		$page = !empty($params["page"]) ? intval($params["page"]) : config("page");
		$limit = !empty($params["limit"]) ? intval($params["limit"]) : config("limit");
		$type = isset($params["type"]) ? trim($params["type"]) : "";
		$url = request()->domain() . config("app_file_url");
		$product_paytype = config("product_paytype");
		$total = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("b.id as uid,a.id,a.uuid,c.name as nickname,a.name,a.type,a.info,a.description,a.pay_type,a.icon,a.app_score,a.app_type,a.version_description,a.app_version,a.unretired_time,b.currency")->leftJoin("clients b", "a.p_uid = b.id")->leftJoin("developer c", "b.id = c.uid")->where("a.p_uid", ">", 0)->where("a.app_status", 1)->where("a.retired", 0)->where("a.hidden", 0)->where(function (\think\db\Query $query) use($type) {
			if (!empty($type)) {
				$query->where("a.type", $type);
			}
		})->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("a.app_hot_heat", "desc")->page($page)->limit($limit)->select()->toArray();
		foreach ($total as &$v) {
			$v["app_score"] = \floatval($v["app_score"]);
			$v["pay_type"] = json_decode($v["pay_type"], true)["pay_type"] ?? "";
			$v["pay_type_zh"] = $product_paytype[$v["pay_type"]] ?? "";
			if ($v["pay_type"] == "onetime") {
				$billingcycle = "onetime";
			} elseif ($v["pay_type"] == "recurring") {
				$billingcycle = "monthly,annually";
			}
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->field($billingcycle)->where("type", "product")->where("currency", $v["currency"])->where("relid", $v["id"])->find();
			if ($v["pay_type"] == "onetime") {
				$v["product_price"] = $pricing["onetime"];
				$v["billingcycle"] = "onetime";
				$v["billingcycle_zh"] = lang("ONETIME");
			} elseif ($v["pay_type"] == "recurring") {
				if ($pricing["annually"] >= 0) {
					$v["product_price"] = $pricing["annually"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = lang("ANNUALLY");
				} elseif ($pricing["monthly"] >= 0) {
					$v["product_price"] = $pricing["monthly"];
					$v["billingcycle"] = "monthly";
					$v["billingcycle_zh"] = lang("MONTHLY");
				}
			}
			$v["currency"] = getUserCurrency($v["uid"]);
		}
		$charge = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("b.id as uid,a.id,a.uuid,c.name as nickname,a.name,a.type,a.info,a.description,a.pay_type,a.icon,a.app_score,a.app_type,a.version_description,a.app_version,a.unretired_time,b.currency")->leftJoin("clients b", "a.p_uid = b.id")->leftJoin("developer c", "b.id = c.uid")->where("a.p_uid", ">", 0)->where("a.app_status", 1)->where("a.retired", 0)->where("a.hidden", 0)->where("a.app_pay_type", 0)->where(function (\think\db\Query $query) use($type) {
			if (!empty($type)) {
				$query->where("a.type", $type);
			}
		})->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("a.app_hot_heat", "desc")->page($page)->limit($limit)->select()->toArray();
		foreach ($charge as &$v) {
			$v["app_score"] = \floatval($v["app_score"]);
			$v["pay_type"] = json_decode($v["pay_type"], true)["pay_type"] ?? "";
			$v["pay_type_zh"] = $product_paytype[$v["pay_type"]] ?? "";
			if ($v["pay_type"] == "onetime") {
				$billingcycle = "onetime";
			} elseif ($v["pay_type"] == "recurring") {
				$billingcycle = "monthly,annually";
			}
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->field($billingcycle)->where("type", "product")->where("currency", $v["currency"])->where("relid", $v["id"])->find();
			if ($v["pay_type"] == "onetime") {
				$v["product_price"] = $pricing["onetime"];
				$v["billingcycle"] = "onetime";
				$v["billingcycle_zh"] = lang("ONETIME");
			} elseif ($v["pay_type"] == "recurring") {
				if ($pricing["annually"] >= 0) {
					$v["product_price"] = $pricing["annually"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = lang("ANNUALLY");
				} elseif ($pricing["monthly"] >= 0) {
					$v["product_price"] = $pricing["monthly"];
					$v["billingcycle"] = "monthly";
					$v["billingcycle_zh"] = lang("MONTHLY");
				}
			}
			$v["currency"] = getUserCurrency($v["uid"]);
		}
		$free = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("b.id as uid,a.id,a.uuid,c.name as nickname,a.name,a.type,a.info,a.description,a.pay_type,a.icon,a.app_score,a.app_type,a.version_description,a.app_version,a.unretired_time,b.currency")->leftJoin("clients b", "a.p_uid = b.id")->leftJoin("developer c", "b.id = c.uid")->where("a.p_uid", ">", 0)->where("a.app_status", 1)->where("a.retired", 0)->where("a.hidden", 0)->where("a.app_pay_type", 1)->where(function (\think\db\Query $query) use($type) {
			if (!empty($type)) {
				$query->where("a.type", $type);
			}
		})->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("a.app_hot_heat", "desc")->page($page)->limit($limit)->select()->toArray();
		foreach ($free as &$v) {
			$v["app_score"] = \floatval($v["app_score"]);
			$v["pay_type"] = json_decode($v["pay_type"], true)["pay_type"] ?? "";
			$v["pay_type_zh"] = $product_paytype[$v["pay_type"]] ?? "";
			if ($v["pay_type"] == "onetime") {
				$billingcycle = "onetime";
			} elseif ($v["pay_type"] == "recurring") {
				$billingcycle = "monthly,annually";
			}
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->field($billingcycle)->where("type", "product")->where("currency", $v["currency"])->where("relid", $v["id"])->find();
			if ($v["pay_type"] == "onetime") {
				$v["product_price"] = $pricing["onetime"];
				$v["billingcycle"] = "onetime";
				$v["billingcycle_zh"] = lang("ONETIME");
			} elseif ($v["pay_type"] == "recurring") {
				if ($pricing["annually"] >= 0) {
					$v["product_price"] = $pricing["annually"];
					$v["billingcycle"] = "annually";
					$v["billingcycle_zh"] = lang("ANNUALLY");
				} elseif ($pricing["monthly"] >= 0) {
					$v["product_price"] = $pricing["monthly"];
					$v["billingcycle"] = "monthly";
					$v["billingcycle_zh"] = lang("MONTHLY");
				}
			}
			$v["currency"] = getUserCurrency($v["uid"]);
		}
		$data = ["total" => $total, "charge" => $charge, "free" => $free];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
