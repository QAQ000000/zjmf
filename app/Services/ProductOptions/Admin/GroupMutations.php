<?php

namespace App\Services\ProductOptions\Admin;

use think\Request;

final class GroupMutations
{
	public function createGroupsPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			$params = $request->only(["p_id", "name", "description", "global"]);
			$products = $params["p_id"] ?? [];
			unset($params["p_id"]);
			$data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $params);
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$groupid = \App\Support\ThinkDbBridge::name("product_config_groups")->insertGetId($data);
				if (!empty($products) && is_array($products)) {
					$products = \App\Support\ThinkDbBridge::name("products")->field("id")->whereIn("id", $products)->select()->toArray();
					$products = array_column($products, "id");
					$insert = [];
					foreach ($products as $product) {
						$insert[] = ["gid" => $groupid, "pid" => $product];
					}
					\App\Support\ThinkDbBridge::name("product_config_links")->insertAll($insert);
					\App\Support\ThinkDbBridge::name("products")->whereIn("id", $products)->setInc("location_version");
					(new \app\common\logic\Product())->updateCache($products);
					active_log(sprintf($messages["Configoption_admin_createGroupsPost"], $groupid));
				}
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "groupid" => $groupid]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function editGroupsPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			$param = $request->param();
			$gid = isset($param["gid"]) ? intval($param["gid"]) : "";
			if (!$gid) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$pcg = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->find();
			if (!$pcg) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$dec = "";
			$optiongroup["name"] = (string) ($param["name"] ?? "");
			if ($optiongroup["name"] != $pcg["name"]) {
				$dec .= " -组名" . $pcg["name"] . "修改为" . $optiongroup["name"];
			}
			$optiongroup["description"] = (string) ($param["description"] ?? "");
			if ($optiongroup["description"] != $pcg["description"]) {
				$dec .= " -描述" . $pcg["description"] . "修改为" . $optiongroup["description"];
			}
			$optiongroupfilter = array_map("trim", $optiongroup);
			if (isset($param["order"]) && is_array($param["order"])) {
				$orders = $param["order"];
			} else {
				$orders = [];
			}
			if (isset($param["upgrade"]) && is_array($param["upgrade"])) {
				$upgrades = $param["upgrade"];
			} else {
				$upgrades = [];
			}
			$product = \App\Support\ThinkDbBridge::name("product_config_links")->alias("a")->field("b.api_type")->leftJoin("products b", "a.pid=b.id")->leftJoin("product_config_groups c", "a.gid=c.id")->where("a.gid", $gid)->where("c.global", 0)->find();
			if (($product["api_type"] ?? "") == "zjmf_api" && $pcg["upstream_id"] > 0) {
				$product = \App\Support\ThinkDbBridge::name("products")->alias("a")->leftJoin("product_config_links b", "a.id = b.pid")->where("b.gid", $gid)->find();
				$param["productlinks"] = [];
				if ($product["upstream_price_type"] == "custom") {
					$location_options = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->select()->toArray();
					$res = getZjmfUpstreamProductConfig($product["zjmf_api_id"], $product["upstream_pid"]);
					if ($res["status"] == 200) {
						$config_groups = $res["data"]["config_groups"] ?? [];
						if (!empty($config_groups)) {
							foreach ($config_groups as $config_group) {
								$options1 = $config_group["options"];
								foreach ($options1 as $option) {
									foreach ($location_options as $location_option) {
										if ($location_option["upstream_id"] == $option["id"] && $option["upgrade"] == 0) {
											$upgrades[$location_option["id"]] = 0;
										}
									}
								}
							}
						}
					}
				} else {
					return jsonrule(["status" => 400, "msg" => lang("不可更改配置项")]);
				}
			}
			$pids = is_array($param["productlinks"] ?? null) ? $param["productlinks"] : [];
			\App\Support\ThinkDbBridge::startTrans();
			try {
				\App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->update($optiongroupfilter);
				$pcg2 = \App\Support\ThinkDbBridge::name("product_config_links")->where("gid", $gid)->select()->toArray();
				if ($pcg["upstream_id"] == 0) {
					\App\Support\ThinkDbBridge::name("product_config_links")->where("gid", $gid)->delete();
					if ($pids) {
						$insert = [];
						$gids = "";
						$gids1 = "";
						foreach ($pids as $key => $value) {
							$insert[] = ["gid" => $gid, "pid" => $value];
							if ($key == 0) {
								$gids .= $value;
							} else {
								$gids .= "," . $value;
							}
						}
						foreach ($pcg2 as $key => $value) {
							if ($key == 0) {
								$gids1 .= $value["pid"];
							} else {
								$gids1 .= "," . $value["pid"];
							}
						}
						\App\Support\ThinkDbBridge::name("product_config_links")->insertAll($insert);
						if ($gids != $gids1) {
							$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", "in", $gids)->select()->toArray();
							$product1 = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", "in", $gids1)->select()->toArray();
							$pname = "";
							$pname1 = "";
							foreach ($product as $key => $value) {
								if ($key == 0) {
									$pname .= $value["name"];
								} else {
									$pname .= "," . $value["name"];
								}
							}
							foreach ($product1 as $key => $value) {
								if ($key == 0) {
									$pname1 .= $value["name"];
								} else {
									$pname1 .= "," . $value["name"];
								}
							}
							$dec .= "指定产品由“" . $pname1 . "”改为“" . $pname . "”，";
						}
					}
				}
				foreach ($orders as $key => $value) {
					$options["order"] = is_numeric($value) ? ceil($value) : 0;
					$options["hidden"] = !empty($param["hidden"][$key]) ? 1 : 0;
					$options["upgrade"] = !empty($upgrades[$key]) ? 1 : 0;
					$options["is_discount"] = !empty($param["is_discount"][$key]) ? 1 : 0;
					$options["is_rebate"] = intval($param["is_rebate"][$key] ?? 1);
					$pco = \App\Support\ThinkDbBridge::name("product_config_options")->field("option_name,order,hidden,upgrade,is_discount,option_type")->where("id", intval($key))->find();
					if (!$pco) {
						continue;
					}
					if ($pco["option_type"] == 20) {
						\App\Support\ThinkDbBridge::name("product_config_options")->where("linkage_top_pid", intval($key))->update($options);
					}
					\App\Support\ThinkDbBridge::name("product_config_options")->where("id", intval($key))->update($options);
					if ($pco["order"] != $options["order"]) {
						$dec .= " - " . $pco["option_name"] . " -排序 " . $pco["order"] . "修改为 " . $options["order"];
					}
					if ($pco["hidden"] != $options["hidden"]) {
						if ($options["hidden"] == 1) {
							$dec .= $pco["option_name"] . "由“显示”改为“隐藏”，";
						} else {
							$dec .= $pco["option_name"] . "由“隐藏”改为“显示”，";
						}
					}
					if ($pco["upgrade"] != $options["upgrade"]) {
						if ($options["upgrade"] == 1) {
							$dec .= $pco["option_name"] . "升级由“关闭”改为“开启”，";
						} else {
							$dec .= $pco["option_name"] . "升级由“开启”改为“关闭”，";
						}
					}
					if ($pco["is_discount"] != $options["is_discount"]) {
						if ($options["is_discount"] == 1) {
							$dec .= $pco["option_name"] . "使用折扣由“关闭”改为“开启”，";
						} else {
							$dec .= $pco["option_name"] . "使用折扣由“开启”改为“关闭”，";
						}
					}
				}
				if (empty($dec)) {
					$dec .= "没有任何修改";
				}
				active_log(sprintf($messages["Configoption_admin_editGroupsPost"], $gid, $dec));
				unset($dec);
				if ($pids) {
					\App\Support\ThinkDbBridge::name("products")->whereIn("id", $pids)->setInc("location_version");
					(new \app\common\logic\Product())->updateCache($pids);
				}
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			return jsonrule(["status" => 200, "msg" => lang("EDIT SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function deleteGroups(Request $request, $messages)
	{
		$params = $request->param();
		$gid = intval($params["gid"] ?? 0);
		if ($gid) {
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$pids = app(ProductVersion::class)->update($gid, "groups");
				\App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->delete();
				\App\Support\ThinkDbBridge::name("product_config_links")->where("gid", $gid)->delete();
				$cids = \App\Support\ThinkDbBridge::name("product_config_options")->field("id")->where("gid", $gid)->select();
				if (!empty($cids)) {
					foreach ($cids as $cid) {
						$subids = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("id")->where("config_id", $cid["id"])->select();
						if (!empty($subids)) {
							foreach ($subids as $subid) {
								\App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("relid", $subid["id"])->delete();
							}
						}
						\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $cid["id"])->delete();
					}
					\App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->delete();
				}
				active_log(sprintf($messages["Configoption_admin_delete"], $gid));
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
	}

	public function duplicateGroupsPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			$data = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $request->param());
			$gid = isset($data["gid"]) ? intval($data["gid"]) : "";
			if (!$gid) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$oldgroup = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->find();
			if (empty($oldgroup)) {
				return jsonrule(["status" => 400, "msg" => lang("CONFIG_OPITON_GROUP_CAN_NOT_FIND")]);
			}
			$newgroup = [];
			$newgroup["description"] = $oldgroup["description"];
			$newname = isset($data["newname"]) ? trim($data["newname"]) : "";
			if (!$newname) {
				return jsonrule(["status" => 400, "msg" => lang("CONFIG_OPITON_GROUP_NAME_REQUIRE")]);
			}
			$newgroup["name"] = $newname;
			$newgroup["global"] = $oldgroup["global"];
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$newgroupid = \App\Support\ThinkDbBridge::name("product_config_groups")->insertGetId($newgroup);
				$oldpids = \App\Support\ThinkDbBridge::name("product_config_links")->field("pid")->where("gid", $gid)->select();
				if (!empty($oldpids)) {
					foreach ($oldpids as $oldpid) {
						$newlinks["gid"] = $newgroupid;
						$newlinks["pid"] = $oldpid["pid"];
						\App\Support\ThinkDbBridge::name("product_config_links")->insertGetId($newlinks);
					}
				}
				$oldoptions = \App\Support\ThinkDbBridge::name("product_config_options")->where("gid", $gid)->select()->toArray();
				if (!empty($oldoptions[0])) {
					foreach ($oldoptions as $oldoption) {
						$newoption["gid"] = $newgroupid;
						$newoption["option_name"] = $oldoption["option_name"];
						$newoption["option_type"] = $oldoption["option_type"];
						$newoption["qty_minimum"] = $oldoption["qty_minimum"];
						$newoption["qty_maximum"] = $oldoption["qty_maximum"];
						$newoption["order"] = $oldoption["order"];
						$newoption["hidden"] = $oldoption["hidden"];
						$newoption["upgrade"] = $oldoption["upgrade"];
						$newcid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId($newoption);
						$oldcid = $oldoption["id"];
						$oldsuboptions = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $oldcid)->select()->toArray();
						if (!empty($oldsuboptions[0])) {
							foreach ($oldsuboptions as $oldsuboption) {
								$newsuboption["config_id"] = $newcid;
								$newsuboption["option_name"] = $oldsuboption["option_name"];
								$newsuboption["sort_order"] = $oldsuboption["sort_order"];
								$newsuboption["hidden"] = $oldsuboption["hidden"];
								$newsuboption["qty_minimum"] = $oldsuboption["qty_minimum"];
								$newsuboption["qty_maximum"] = $oldsuboption["qty_maximum"];
								$newsubid = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($newsuboption);
								$oldsubid = $oldsuboption["id"];
								$oldpricings = \App\Support\ThinkDbBridge::name("pricing")->field("id,relid", true)->where("type", "configoptions")->where("relid", $oldsubid)->select()->toArray();
								if (!empty($oldpricings[0])) {
									foreach ($oldpricings as $oldpricing) {
										$newpricing = $oldpricing;
										$newpricing["relid"] = $newsubid;
										\App\Support\ThinkDbBridge::name("pricing")->insertGetId($newpricing);
									}
								}
							}
						}
					}
				}
				active_log(sprintf($messages["Configoption_admin_duplicateGroupsPost"], $gid));
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("DUPLICATE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("DUPLICATE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
}
