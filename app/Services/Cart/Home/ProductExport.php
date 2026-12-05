<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class ProductExport
{
    public function __construct(private readonly HomeCartContext $context) {}

	/**
	 * @title 获取所有产品
	 * @description 接口说明:获取所有产品
	 * @author wyh
	 * @url /cart/all
	 * @method GET
	 * @return .products:所有在售产品
	 * @return .count:产品数量
	 */
	public function getProducts()
	{
		$uid = request()->uid;
		if ($uid > 0) {
			$desc = "客户User ID:{$uid}在" . $this->context->date("Y-m-d H:i:s") . "调取cart/all接口获取产品数据";
			$this->context->apiResourceLog($uid, $desc);
		}
		$developer_app_product_type = config("developer_app_product_type");
		$count = \App\Support\ThinkDbBridge::name("products")->where("hidden", 0)->where("retired", 0)->whereNotIn("type", array_keys($developer_app_product_type))->count();
		$groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->where("hidden", 0)->select()->toArray();
		foreach ($groups as &$group) {
			$products = \App\Support\ThinkDbBridge::name("products")->field("id,type,name,description")->where("gid", $group["id"])->where("hidden", 0)->where("retired", 0)->whereNotIn("type", array_keys($developer_app_product_type))->select()->toArray();
			$group["products"] = $products;
		}
		$code = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("code");
		$data = ["products" => $groups, "count" => $count, "currency" => $code];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}

	/**
	 * @title 获取产品配置
	 * @description 接口说明:获取产品配置
	 * @author wyh
	 * @url /cart/get_product_config
	 * @method GET
	 * @param .name:pid type:int require:1 default:1 other: desc:产品ID
	 * @return .products:
	 */
	public function getProductConfig()
	{
		$data = [];
		$params = $this->context->request->param();
		$pid = intval($params["pid"]);
		$uid = request()->uid;
		$flag = getSaleProductUser($pid, $uid);
		$data["flag"] = $flag;
		$product = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->where(function (\think\db\Query $query) {
		})->find();
		if (empty($product)) {
			return jsons(["status" => 400, "msg" => lang("CART_PRO_CONF_NOTFOUND")]);
		}
		$desc = "客户User ID:{$uid}在" . $this->context->date("Y-m-d H:i:s") . "调取cart/get_product_config接口";
		$this->context->apiResourceLog($uid, $desc, $pid, $product["location_version"]);
		unset($product["upstream_product_shopping_url"]);
		$data["products"] = $product;
		$fields = \App\Support\ThinkDbBridge::name("customfields")->field("id,fieldname,description,fieldtype,fieldoptions,regexpr,required,showorder,showinvoice,sortorder,showdetail")->where("type", "product")->where("relid", $pid)->where("adminonly", 0)->where("showorder", 1)->order("sortorder desc")->select()->toArray();
		$data["customfields"] = $fields;
		$product_pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.code")->leftJoin("currencies b", "a.currency = b.id")->where("a.type", "product")->where("a.relid", $pid)->where("b.default", 1)->select()->toArray();
		$data["product_pricings"] = $product_pricings;
		$config_groups = \App\Support\ThinkDbBridge::name("product_config_groups")->alias("a")->leftJoin("product_config_links b", "a.id = b.gid")->field("a.id,a.name,a.description")->where("b.pid", $pid)->select()->toArray();
		$config_links_data = \App\Support\ThinkDbBridge::name("product_config_links")->where("pid", $pid)->select()->toArray();
		$oids_all = [];
		foreach ($config_groups as $k => $v) {
			$options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $v["id"])->where("hidden", 0)->select()->toArray();
			foreach ($options as $kk => $vv) {
				$subs = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $vv["id"])->where("hidden", 0)->select()->toArray();
				foreach ($subs as $kkk => $vvv) {
					$pricings = \App\Support\ThinkDbBridge::name("pricing")->alias("a")->field("a.*,b.code")->leftJoin("currencies b", "a.currency = b.id")->where("type", "configoptions")->where("relid", $vvv["id"])->where("b.default", 1)->select()->toArray();
					$subs[$kkk]["pricings"] = $pricings;
				}
				$options[$kk]["sub"] = $subs;
			}
			$oids_all = array_merge($oids_all, array_column($options, "id"));
			$config_groups[$k]["options"] = $options;
		}
		$advanced = \App\Support\ThinkDbBridge::name("product_config_options_links")->whereIn("config_id", array_unique($oids_all))->order("id", "asc")->select()->toArray();
		foreach ($advanced as &$advance) {
			$advance["sub_id"] = json_decode($advance["sub_id"], true);
		}
		$data["advanced"] = $advanced;
		$data["config_groups"] = $config_groups;
		$data["config_links"] = array_column($config_links_data, "gid");
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
