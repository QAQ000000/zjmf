<?php

namespace App\Services\Cart\Home;

use App\Services\Logic\Cart;

final class ResourceProductImport
{
    public function __construct(private readonly HomeCartContext $context) {}

	public function getProductType($pid = 0)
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

	public function setProToNav($param, $id)
	{
		$menu = new \app\common\logic\Menu();
		$menu_list = $menu->getOneNavs("client", null);
		if (!$param["ptype"] || !isset($menu_list[$param["ptype"]])) {
			throw new \Exception("前台导航页面不存在！");
		}
		foreach ($menu_list as $key => $val) {
			if ($val["nav_type"] == 2) {
				$relid = explode(",", $val["relid"]);
				$is_exits = array_search($id, $relid);
				if ($is_exits !== false) {
					unset($relid[$is_exits]);
					$menu_list[$key]["relid"] = implode(",", $relid);
				}
			}
		}
		$p_relid = explode(",", $menu_list[$param["ptype"]]["relid"]);
		$menu_list[$param["ptype"]]["relid"] = implode(",", array_merge($p_relid, [$id]));
		return $menu->editDefaultNav($menu_list);
	}

	/**
	 * @title 获取分组
	 * @description 接口说明:获取分组
	 * @author xiong
	 * @time 2021-10-20
	 * @url /cart/productsgroups
	 * @method POST
	 */
	public function postProductGroups()
	{
		$resource = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->order("id", "desc")->find();
		$resource_id = $resource["id"] ?? 0;
		$first_groups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->where("hidden", 0)->where("is_upstream", 1)->where("zjmf_api_id", $resource_id)->order("order", "asc")->order("id", "asc")->select()->toArray();
		$product_groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,gid,name")->where("hidden", 0)->where("is_upstream", 1)->where("zjfm_api_id", $resource_id)->order("order", "asc")->order("id", "asc")->select()->toArray();
		$groups = [];
		$_product_groups = [];
		$second = [];
		foreach ($product_groups as $second_key => $second) {
			$_product_groups[$second["gid"]][$second_key]["id"] = $second["id"];
			$_product_groups[$second["gid"]][$second_key]["name"] = $second["name"];
		}
		foreach ($first_groups as $first_key => $first) {
			if (!empty($_product_groups[$second["gid"]])) {
				$groups[$first_key]["id"] = $first["id"];
				$groups[$first_key]["name"] = $first["name"];
				$groups[$first_key]["second"] = array_merge($_product_groups[$second["gid"]]);
			}
		}
		if (count($groups) == 0) {
			$groups[0]["id"] = 0;
			$groups[0]["name"] = "一级分组(系统默认)";
			$second[0]["id"] = 0;
			$second[0]["name"] = "二级分组(系统默认)";
			$groups[0]["second"] = $second;
		}
		return jsons(["status" => 200, "data" => $groups]);
	}

	/**
	 * @title 导入商品
	 * @description 接口说明:导入商品
	 * @author wyh
	 * @time 2021-08-25
	 * @url /cart/createproducts
	 * @method POST
	 */
	public function postCreateProducts()
	{
		$param = $this->context->request->param();
		\App\Support\ThinkDbBridge::startTrans();
		try {
			$percent_value = $param["percent_value"];
			$supplier_currency = $param["currency"];
			$currency = \App\Support\ThinkDbBridge::name("currencies")->where("default", 1)->value("code");
			if ($currency == $supplier_currency["code"]) {
				$rate = 1;
			} else {
				$arr = getRate("json");
				$rate = bcdiv($arr[$currency], $arr[$supplier_currency["code"]], 20);
			}
			$product = $param["product"];
			$product_groups_id = $param["product_groups_id"];
			$token = $param["token"];
			$pid = $product["id"];
			unset($product["id"]);
			unset($product["gid"]);
			unset($product["token"]);
			unset($product["resource_pid"]);
			unset($product["info"]);
			unset($product["version"]);
			unset($product["app_file"]);
			unset($product["instruction"]);
			unset($product["icon"]);
			unset($product["unretired_time"]);
			unset($product["reason"]);
			unset($product["app_tag_id"]);
			unset($product["professional_discount"]);
			unset($product["app_auth"]);
			unset($product["app_open_source"]);
			$api_type = $product["api_type"];
			$upstream_pid = $product["upstream_pid"];
			$upstream_price_type = $product["upstream_price_type"];
			$upstream_price_value = $product["upstream_price_value"];
			$resource = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("is_resource", 1)->where("is_using", 1)->order("id", "desc")->find();
			$resource_id = $resource["id"];
			if (!empty($product_groups_id)) {
				$gexist = \App\Support\ThinkDbBridge::name("product_groups")->where("id", $product_groups_id)->find();
				$fgid = $gexist["gid"];
				$gid = $gexist["id"];
			} else {
				$fexist = \App\Support\ThinkDbBridge::name("product_first_groups")->where("name", "一级分组(系统默认)")->find();
				if (empty($fexist)) {
					$fgid = \App\Support\ThinkDbBridge::name("product_first_groups")->insertGetId(["name" => "一级分组(系统默认)", "hidden" => 0, "order" => 0, "create_time" => time(), "zjmf_api_id" => $resource_id, "is_upstream" => 1]);
				} else {
					$fgid = $fexist["id"];
				}
				$gexist = \App\Support\ThinkDbBridge::name("product_groups")->where("name", "二级分组(系统默认)")->find();
				if (empty($gexist)) {
					$gid = \App\Support\ThinkDbBridge::name("product_groups")->insertGetId(["name" => "二级分组(系统默认)", "headline" => "", "tagline" => "", "order_frm_tpl" => "default", "disabled_gateways" => "", "order" => 0, "type" => 1, "create_time" => time(), "gid" => $fgid, "tpl_type" => "default", "is_upstream" => 1, "zjfm_api_id" => $resource_id]);
				} else {
					$gid = $gexist["id"];
				}
			}
			$product["gid"] = $gid;
			$product["api_type"] = "zjmf_api";
			$product["zjmf_api_id"] = $resource_id;
			$product["server_group"] = $resource_id;
			$product["upstream_version"] = $product["location_version"] ?: 1;
			$product["location_version"] = 1;
			$product["upstream_pid"] = $pid;
			$product["upstream_price_type"] = "percent";
			$product["upstream_price_value"] = $percent_value;
			$product = array_map(function ($v) {
				return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
			}, $product);
			$id = \App\Support\ThinkDbBridge::name("products")->insertGetId($product);
			$ptype["ptype"] = $this->getProductType()[0]["id"];
			$this->setProToNav($ptype, $id);
			$up = ["product_shopping_url" => request()->getSchemeAndHttpHost() . "/cart?action=configureproduct&pid=" . $id, "product_group_url" => request()->getSchemeAndHttpHost() . "/cart?gid=" . $gid . "&fid=" . $fgid];
			\App\Support\ThinkDbBridge::name("products")->where("id", $id)->update($up);
			$currencies = \App\Support\ThinkDbBridge::name("currencies")->field("id,code")->where("default", 1)->select()->toArray();
			$product_pricings = $param["product_pricings"];
			$price_type = config("price_type");
			if (!empty($product_pricings[0])) {
				foreach ($currencies as $currency) {
					foreach ($product_pricings as $product_pricing) {
						if ($product_pricing["code"] == $currency["code"]) {
							unset($product_pricing["id"]);
							unset($product_pricing["code"]);
							$product_pricing["relid"] = $id;
							$product_pricing["currency"] = $currency["id"];
							if ($api_type == "zjmf_api" && $upstream_pid > 0 && $upstream_price_type == "percent") {
								foreach ($price_type as $v) {
									$product_pricing[$v[0]] = $product_pricing[$v[0]] * $upstream_price_value / 100;
									$product_pricing[$v[1]] = $product_pricing[$v[1]] * $upstream_price_value / 100;
								}
							}
							\App\Support\ThinkDbBridge::name("pricing")->insert($product_pricing);
						} else {
							unset($product_pricing["id"]);
							unset($product_pricing["code"]);
							$product_pricing["relid"] = $id;
							$product_pricing["currency"] = $currency["id"];
							foreach ($price_type as $v) {
								if ($product_pricing[$v[0]] >= 0) {
									$product_pricing[$v[0]] = $product_pricing[$v[0]] * $rate;
								}
								$product_pricing[$v[1]] = $product_pricing[$v[1]] * $rate;
								if ($api_type == "zjmf_api" && $upstream_pid > 0 && $upstream_price_type == "percent") {
									if ($product_pricing[$v[0]] >= 0) {
										$product_pricing[$v[0]] = $product_pricing[$v[0]] * $upstream_price_value / 100;
									}
									$product_pricing[$v[1]] = $product_pricing[$v[1]] * $upstream_price_value / 100;
								}
							}
							\App\Support\ThinkDbBridge::name("pricing")->insert($product_pricing);
						}
					}
				}
			}
			$customfields = $param["customfields"];
			if (!empty($customfields[0])) {
				foreach ($customfields as $customfield) {
					$customfield["type"] = "product";
					$customfield["relid"] = $id;
					$customfield["adminonly"] = 0;
					$customfield["create_time"] = time();
					$customfield["update_time"] = 0;
					$customfield["upstream_id"] = $customfield["id"];
					unset($customfield["id"]);
					\App\Support\ThinkDbBridge::name("customfields")->insertGetId($customfield);
				}
			}
			$config_groups = $param["config_groups"];
			if (!empty($config_groups[0])) {
				foreach ($config_groups as $config_group) {
					$options = $config_group["options"];
					$config_group["upstream_id"] = $config_group["id"];
					unset($config_group["id"]);
					unset($config_group["options"]);
					$gid = \App\Support\ThinkDbBridge::name("product_config_groups")->insertGetId($config_group);
					$config_link = ["gid" => $gid, "pid" => $id];
					\App\Support\ThinkDbBridge::name("product_config_links")->insert($config_link);
					foreach ($options as $option) {
						unset($option["advanced"]);
						$subs = $option["sub"];
						$option["upstream_id"] = $option["id"];
						unset($option["id"]);
						unset($option["gid"]);
						unset($option["sub"]);
						$option["gid"] = $gid;
						$option["auto"] = 1;
						$option["is_rebate"] = $option["is_rebate"] ?? 1;
						$option["qty_stage"] = $option["qty_stage"] ?? 0;
						$config_id = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId($option);
						foreach ($subs as $sub) {
							$pricings = $sub["pricings"];
							$sub["upstream_id"] = $sub["id"];
							unset($sub["id"]);
							unset($sub["config_id"]);
							unset($sub["pricings"]);
							$sub["config_id"] = $config_id;
							$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($sub);
							foreach ($currencies as $currency) {
								foreach ($pricings as $pricing) {
									if ($pricing["code"] == $currency["code"]) {
										unset($pricing["id"]);
										unset($pricing["currency"]);
										unset($pricing["relid"]);
										unset($pricing["code"]);
										$pricing["currency"] = $currency["id"];
										$pricing["relid"] = $sub_id;
										if ($api_type == "zjmf_api" && $upstream_pid > 0 && $upstream_price_type == "percent") {
											foreach ($price_type as $v) {
												$pricing[$v[0]] = $pricing[$v[0]] * $upstream_price_value / 100;
												$pricing[$v[1]] = $pricing[$v[1]] * $upstream_price_value / 100;
											}
										}
										\App\Support\ThinkDbBridge::name("pricing")->insert($pricing);
									} else {
										unset($pricing["id"]);
										unset($pricing["currency"]);
										unset($pricing["relid"]);
										unset($pricing["code"]);
										$pricing["currency"] = $currency["id"];
										$pricing["relid"] = $sub_id;
										foreach ($price_type as $v) {
											$pricing[$v[0]] = $rate * $pricing[$v[0]];
											$pricing[$v[1]] = $rate * $pricing[$v[1]];
											if ($api_type == "zjmf_api" && $upstream_pid > 0 && $upstream_price_type == "percent") {
												$pricing[$v[0]] = $pricing[$v[0]] * $upstream_price_value / 100;
												$pricing[$v[1]] = $pricing[$v[1]] * $upstream_price_value / 100;
											}
										}
										\App\Support\ThinkDbBridge::name("pricing")->insert($pricing);
									}
								}
							}
						}
					}
				}
			}
			$advanced = $param["advanced"];
			foreach ($advanced as $m) {
				if ($m["type"] == "condition") {
					$advanced_sub_id = $m["sub_id"];
					$new_advanced_data = [];
					foreach ($advanced_sub_id as $nn => $mm) {
						$advanced_sub = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("config_id,id")->where("upstream_id", $nn)->order("id", "desc")->find();
						$new_advanced_sub_id = $advanced_sub["id"];
						$config_id_condition = $advanced_sub["config_id"];
						$new_advanced_data[$new_advanced_sub_id] = $mm;
					}
					$new_advanced = ["config_id" => intval($config_id_condition), "sub_id" => json_encode($new_advanced_data), "relation" => $m["relation"], "type" => $m["type"], "relation_id" => 0, "upstream_id" => $m["id"]];
					$condition_id = \App\Support\ThinkDbBridge::name("product_config_options_links")->insertGetId($new_advanced);
					foreach ($advanced as $m3) {
						if ($m3["type"] == "result") {
							if ($m3["relation_id"] == $m["id"]) {
								$advanced_sub_id_result = $m3["sub_id"];
								$new_advanced_data_result = [];
								foreach ($advanced_sub_id_result as $n4 => $m4) {
									$new_advanced_sub_result = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("config_id,id")->where("upstream_id", $n4)->order("id", "desc")->find();
									$new_advanced_sub_id_result = $new_advanced_sub_result["id"];
									$config_id_result = $new_advanced_sub_result["config_id"];
									$new_advanced_data_result[$new_advanced_sub_id_result] = $m4;
								}
								$result_advanced = ["config_id" => intval($config_id_result), "sub_id" => json_encode($new_advanced_data_result), "relation" => $m3["relation"], "type" => $m3["type"], "relation_id" => $condition_id, "upstream_id" => $m3["id"]];
								\App\Support\ThinkDbBridge::name("product_config_options_links")->insertGetId($result_advanced);
							}
						}
					}
				}
			}
			\App\Support\ThinkDbBridge::commit();
		} catch (\Exception $e) {
			\App\Support\ThinkDbBridge::rollback();
			return jsons(["status" => 400, "msg" => "代理失败:" . $e->getMessage()]);
		}
		return jsons(["status" => 200, "msg" => "代理成功", "rate" => $rate]);
	}
}
