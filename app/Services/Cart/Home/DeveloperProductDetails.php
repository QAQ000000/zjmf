<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class DeveloperProductDetails
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 官网应用详情页，版本不要，版本不要，版本不要，版本不要，版本不要，版本不要！！！！！！！！！！
	 * @description 接口说明:官网应用详情页,版本不要，版本不要，版本不要，版本不要，版本不要，版本不要！！！！！！！！！！
	 * @author wyh
	 * @url /cart/app_detail
	 * @method GET
	 * @param  .name:id type:int require:1 default: desc:应用ID
	 * @return product:应用信息(编辑时才有)@
	 * @product name:应用名称
	 * @product info:应用简述
	 * @product type:应用类型
	 * @product description:应用描述
	 * @product instruction:应用说明
	 * @product icon:应用图标
	 * @product pay_type:销售方式
	 * @product pricing:销售价格
	 * @product unretired_time:发布时间
	 * @return currency:货币
	 * @return product_type:应用类型--所有
	 * @return developer:开发者信息@
	 * @developer name:开发者昵称
	 * @developer desc:简介
	 * @return relation_app:应用作者更多应用，与应用列表一样
	 */
	public function getDeveloperAppDetail()
	{
		$params = $this->context->request->param();
		$id = intval($params["id"]);
		$product = \App\Support\ThinkDbBridge::name("products")->field("name,info,type,description,instruction,icon,pay_type,retired,app_status,uuid,unretired_time,p_uid,app_type,version_description,app_version as version,app_score,app_images,app_file,app_pay_type")->where("id", $id)->where("p_uid", ">", 0)->find();
		if (empty($product)) {
			return jsons(["status" => 400, "msg" => lang("CART_DEVELOP_PRO_NOT_FOUND")]);
		}
		$product["version"] = $product["version"] != "" ? $product["version"] : "1.0.0";
		if (!empty($product["app_file"]) && file_exists(CMF_ROOT . "/public/upload/common/application/" . $product["app_file"])) {
			$size = filesize(CMF_ROOT . "/public/upload/common/application/" . $product["app_file"]);
			$product["filesize"] = dataUnitChange($size);
		} else {
			$product["filesize"] = "0B";
		}
		if ($this->context->request->uid) {
			$evaluation_like = \App\Support\ThinkDbBridge::name("evaluation_like")->where("uid", $this->context->request->uid)->select()->toArray();
			$evaluation_like = array_column($evaluation_like, "eid");
			$product["my_evaluation"] = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,b.username,a.content,a.score,a.like_num,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", 0)->where("a.rid", $id)->where("a.type", "products")->where("a.status", 1)->where("a.uid", $this->context->request->uid)->find();
			if (!empty($product["my_evaluation"]["id"])) {
				$product["my_evaluation"]["is_like"] = in_array($product["my_evaluation"]["id"], $evaluation_like);
				$product["my_evaluation"]["reply"] = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,a.aid,b.username,a.content,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", $product["my_evaluation"]["id"])->where("a.status", 1)->order("a.create_time", "asc")->select()->toArray();
			} else {
				$product["my_evaluation"] = [];
			}
			$app_favorite = \App\Support\ThinkDbBridge::name("app_favorite")->where("pid", $id)->where("uid", $this->context->request->uid)->find();
			$product["in_favorite"] = !empty($app_favorite) ? true : false;
		} else {
			$product["my_evaluation"] = [];
			$product["my_likes"] = [];
			$product["in_favorite"] = false;
			$evaluation_like = [];
		}
		$uid = $product["p_uid"];
		$currency = priorityCurrency($uid);
		$product = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $product);
		$product_paytype = config("product_paytype");
		$pay_type = json_decode($product["pay_type"], true);
		$pay_type = $pay_type["pay_type"];
		$product["pay_type"] = $pay_type ?? "";
		$product["pay_type_zh"] = $product_paytype[$pay_type] ?? "";
		if ($pay_type == "onetime") {
			$billingcycle = "onetime";
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->field($billingcycle)->where("type", "product")->where("currency", $currency)->where("relid", $id)->find();
			if ($pricing["onetime"] < 0) {
				unset($pricing["onetime"]);
			}
		} else {
			$billingcycle = "monthly,annually";
			$pricing = \App\Support\ThinkDbBridge::name("pricing")->field($billingcycle)->where("type", "product")->where("currency", $currency)->where("relid", $id)->find();
			if ($pricing["monthly"] < 0) {
				unset($pricing["monthly"]);
			}
			if ($pricing["annually"] < 0) {
				unset($pricing["annually"]);
			}
		}
		$product["pricing"] = $pricing ?? [];
		$url = request()->domain() . config("app_file_url");
		$product["icon"] = isset($product["icon"][0]) ? array_map(function ($v) use($url) {
			return $url . $v;
		}, explode(",", $product["icon"])) : [];
		$product["app_images"] = isset($product["app_images"][0]) ? array_map(function ($v) use($url) {
			return $url . $v;
		}, explode(",", $product["app_images"])) : [];
		$developer = \App\Support\ThinkDbBridge::name("developer")->field("name,desc")->where("uid", $uid)->find();
		$relation_app = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("b.id as uid,a.id,a.uuid,c.name as nickname,a.name,a.type,a.info,a.description,a.pay_type,a.icon,a.app_score,a.app_type,a.version_description,a.app_version,a.unretired_time,b.currency")->leftJoin("clients b", "a.p_uid = b.id")->leftJoin("developer c", "b.id = c.uid")->where("a.p_uid", $uid)->where("a.app_status", 1)->where("a.retired", 0)->where("a.hidden", 0)->where("a.type", $product["type"])->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("a.order", "asc")->page(1)->limit(8)->select()->toArray();
		foreach ($relation_app as &$v) {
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
		$other_app = \App\Support\ThinkDbBridge::name("products")->alias("a")->field("b.id as uid,a.id,a.uuid,c.name as nickname,a.name,a.type,a.info,a.description,a.pay_type,a.icon,a.app_score,a.app_type,a.version_description,a.app_version,a.unretired_time,b.currency")->leftJoin("clients b", "a.p_uid = b.id")->leftJoin("developer c", "b.id = c.uid")->where("a.p_uid", ">", 0)->where("a.app_status", 1)->where("a.retired", 0)->where("a.hidden", 0)->where("a.app_type", $product["app_type"])->where("a.type", $product["type"])->where("a.app_pay_type", $product["app_pay_type"])->withAttr("icon", function ($value) use($url) {
			$icon = explode(",", $value);
			foreach ($icon as &$vv) {
				$vv = $url . $vv;
			}
			return $icon;
		})->order("a.order", "asc")->page(1)->limit(8)->select()->toArray();
		foreach ($other_app as &$v) {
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
		$product["app_version"] = \App\Support\ThinkDbBridge::name("app_version")->where("pid", $id)->order("version", "desc")->select()->toArray();
		$product["update_time"] = $product["app_version"][0]["create_time"] ?? $product["unretired_time"];
		$product["evaluation"] = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,b.username,a.content,a.score,a.like_num,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", 0)->where("a.rid", $id)->where("a.type", "products")->where("a.status", 1)->order("create_time", "desc")->limit(3)->select()->toArray();
		foreach ($product["evaluation"] as &$v) {
			$v["is_like"] = in_array($v["id"], $evaluation_like);
			$v["reply"] = \App\Support\ThinkDbBridge::name("evaluation")->alias("a")->field("b.id as uid,a.id,a.aid,b.username,a.content,a.create_time")->leftJoin("clients b", "a.uid = b.id")->where("a.eid", $v["id"])->where("a.status", 1)->order("a.create_time", "asc")->select()->toArray();
		}
		$product["evaluation_count"] = \App\Support\ThinkDbBridge::name("evaluation")->where("eid", 0)->where("rid", $id)->where("type", "products")->where("status", 1)->count();
		$product["purchases"] = \App\Support\ThinkDbBridge::name("host")->field("id")->where("productid", $id)->where("domainstatus", "Active")->count();
		$product["scores"]["one"] = \App\Support\ThinkDbBridge::name("evaluation")->where("score like '1%' AND rid='{$id}' AND type='products' AND eid=0 AND status=1")->count();
		$product["scores"]["two"] = \App\Support\ThinkDbBridge::name("evaluation")->where("score like '2%' AND rid='{$id}' AND type='products' AND eid=0 AND status=1")->count();
		$product["scores"]["three"] = \App\Support\ThinkDbBridge::name("evaluation")->where("score like '3%' AND rid='{$id}' AND type='products' AND eid=0 AND status=1")->count();
		$product["scores"]["four"] = \App\Support\ThinkDbBridge::name("evaluation")->where("score like '4%' AND rid='{$id}' AND type='products' AND eid=0 AND status=1")->count();
		$product["scores"]["five"] = \App\Support\ThinkDbBridge::name("evaluation")->where("score like '5%' AND rid='{$id}' AND type='products' AND eid=0 AND status=1")->count();
		$data = ["product" => $product ?? [], "developer" => $developer ?? [], "product_type" => config("developer_app_product_type"), "currency" => getUserCurrency($uid), "other_app" => $other_app ?? [], "relation_app" => $relation_app ?? []];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
