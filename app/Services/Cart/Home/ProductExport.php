<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;
use App\Services\Products\Catalogue\ProductConfigurationExport;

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
		$productsByGroup = [];
		if ($groups) {
			$products = \App\Support\ThinkDbBridge::name("products")->field("id,type,name,description,gid")
				->whereIn("gid", array_column($groups, "id"))->where("hidden", 0)->where("retired", 0)
				->whereNotIn("type", array_keys($developer_app_product_type))->select()->toArray();
			foreach ($products as $product) {
				$gid = $product["gid"];
				unset($product["gid"]);
				$productsByGroup[$gid][] = $product;
			}
		}
		foreach ($groups as &$group) {
			$group["products"] = $productsByGroup[$group["id"]] ?? [];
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
		$export = (new ProductConfigurationExport())->attach([$product])[0];
		$data["customfields"] = $export["customfields"];
		$data["product_pricings"] = $export["product_pricings"];
		$data["advanced"] = $export["advanced"];
		$data["config_groups"] = $export["config_groups"];
		$data["config_links"] = $export["config_links"];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
}
