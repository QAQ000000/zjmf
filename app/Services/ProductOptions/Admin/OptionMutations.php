<?php

namespace App\Services\ProductOptions\Admin;

use think\Request;

final class OptionMutations
{
	public function addOptions(Request $request, $messages)
	{
		if ($request->isPost()) {
			$param = $request->param();
			$gid = isset($param["gid"]) ? intval($param["gid"]) : "";
			if (!$gid) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			$pco = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $gid)->find();
			if ($pco["upstream_id"] > 0) {
				return jsonrule(["status" => 400, "msg" => lang("上游配置项组,不可添加配置项")]);
			}
			$validate = new \app\admin\validate\ConfigOptionsValidate();
			$option["gid"] = $gid;
			$option["option_name"] = $param["option_name"];
			$option["option_type"] = $param["option_type"];
			$option["notes"] = $param["notes"];
			if (!getEdition() && $param["qty_stage"] > 1) {
				return jsonrule(["status" => 400, "msg" => "此功能仅专业版可用"]);
			}
			$option["qty_stage"] = isset($param["qty_stage"]) ? intval($param["qty_stage"]) : 0;
			if (!$validate->scene("add_config_option")->check($option)) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			$optionfilter = array_map("trim", $option);
			$suboption = [];
			$suboption["option_name"] = trim($param["addoptionname"]);
			if (!$validate->scene("add_config_option_sub")->check($suboption)) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$optionfilter["linkage_pid"] = $param["linkage_pid"] ?: 0;
				$cid = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId($optionfilter);
				if ($optionfilter["linkage_pid"] == 0) {
					$update_option["linkage_level"] = "0-" . $cid;
					$update_option["linkage_top_pid"] = 0;
				} else {
					$linkage_top_data = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $optionfilter["linkage_pid"])->find();
					$update_option["linkage_top_pid"] = $linkage_top_data["linkage_top_pid"];
					if ($linkage_top_data["linkage_pid"] == 0) {
						$update_option["linkage_top_pid"] = $linkage_top_data["id"] ?? 0;
					}
					$update_option["linkage_level"] = $linkage_top_data["linkage_level"] . "-" . $cid;
				}
				\App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->update($update_option);
				$suboption["config_id"] = $cid;
				$suboption["sort_order"] = isset($param["addsortorder"]) && !empty($param["addsortorder"]) ? ceil($param["addsortorder"]) : 0;
				$suboption["hidden"] = isset($param["addhidden"]) && !empty($param["addhidden"]) ? 1 : 0;
				$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($suboption);
				$pids = app(ProductVersion::class)->update($gid, "groups");
				$currencies = (new \app\common\logic\Currencies())->getCurrencies("id");
				foreach ($currencies as $currency) {
					$pricing_logic = new \app\common\logic\Pricing();
					$pricing_logic::addToConfig($sub_id, "configoptions", $currency["id"]);
				}
				\App\Support\ThinkDbBridge::commit();
				active_log(sprintf($messages["Configoption_admin_add"], $cid));
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			return jsonrule(["status" => 200, "msg" => lang("ADD SUCCESS"), "cid" => $cid]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function deleteSubOptions(Request $request)
	{
		$params = $request->param();
		$subid = intval($params["subid"]);
		if (!$subid) {
			return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$pcos = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $subid)->find();
		if ($pcos["upstream_id"] > 0) {
			return jsonrule(["status" => 400, "msg" => lang("上游配置子项,不可删除")]);
		}
		if ($subid) {
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$pids = app(ProductVersion::class)->update($subid, "options_sub");
				$sub_ids = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $subid)->whereOr("linkage_level", "like", "%-" . $subid . "-%")->column("id");
				$sub_ids = $sub_ids ?: [0];
				\App\Support\ThinkDbBridge::name("product_config_options_sub")->whereIn("id", $sub_ids)->delete();
				\App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->whereIn("relid", $sub_ids)->delete();
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function deleteOptions(Request $request, $messages)
	{
		$params = $request->param();
		$cid = intval($params["cid"]);
		if ($cid) {
			$pco = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->find();
			if ($pco["upstream_id"] > 0) {
				return jsonrule(["status" => 400, "msg" => lang("上游配置项,不可删除")]);
			}
			$pricing = new \app\common\logic\Pricing();
			\App\Support\ThinkDbBridge::startTrans();
			try {
				$pids = app(ProductVersion::class)->update($cid, "options");
				\App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->delete();
				$subids = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("id")->where("config_id", $cid)->select();
				if (!empty($subids)) {
					foreach ($subids as $key => $value) {
						$pricing->delete("configoptions", $value);
					}
				}
				\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $cid)->delete();
				active_log(sprintf($messages["Configoption_admin_delete"], $cid));
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => lang("DELETE FAIL")]);
			}
			return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
	}

	public function editConfigPost(Request $request, $messages)
	{
		if ($request->isPost()) {
			$param = $request->param();
			$validate = new \app\admin\validate\ConfigOptionsValidate();
			$cid = isset($param["cid"]) ? intval($param["cid"]) : "";
			if (!$cid) {
				return jsonrule(["status" => 400, "msg" => lang("ID_ERROR")]);
			}
			if ($param["configoptiontype"] == 20 && !getEdition()) {
				return jsonrule(["status" => 400, "msg" => "该功能仅专业版可用！"]);
			}
			$dec = "";
			$pco = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->find();
			$option["option_name"] = $param["configoptionname"] ?? "";
			if ($option["option_name"] != $pco["option_name"]) {
				$dec .= "配置项名称" . $pco["option_name"] . "改为" . $option["option_name"];
			}
			$option["option_type"] = $param["configoptiontype"] ?? "";
			$option["notes"] = $param["notes"] ?? "";
			$cot = config("configurable_option_type");
			$cot1 = config("configurable_option_type_name");
			$cot1 = array_column($cot1, "name_zh", "name");
			if ($option["option_type"] != $pco["option_type"]) {
				$dec .= "配置项类型" . $cot1[$cot[$pco["option_type"]]] . "改为" . $cot1[$cot[$option["option_type"]]];
			}
			$qtyminimum = isset($param["qtyminimum"]) ? $param["qtyminimum"] : [];
			$qtyminimum = array_values($qtyminimum);
			$qtymaximum = isset($param["qtymaximum"]) ? $param["qtymaximum"] : [];
			$qtymaximum = array_values($qtymaximum);
			$arr = array_merge($qtyminimum, $qtymaximum);
			$option["qty_minimum"] = min($arr) ? intval(min($arr)) : 0;
			$option["qty_maximum"] = max($arr) ? intval(max($arr)) : 0;
			$option["is_discount"] = isset($param["is_discount"]) ? $param["is_discount"] : 0;
			if (!getEdition() && $param["qty_stage"] > 1) {
				return jsonrule(["status" => 400, "msg" => "此功能仅专业版可用"]);
			}
			$option["qty_stage"] = isset($param["qty_stage"]) ? intval($param["qty_stage"]) : 0;
			$option["unit"] = isset($param["unit"]) ? $param["unit"] : "";
			$option["senior"] = isset($param["senior"]) ? intval($param["senior"]) : 0;
			if (!$validate->scene("config_option")->check($option)) {
				return jsonrule(["status" => 400, "msg" => $validate->getError()]);
			}
			$option = array_map("trim", $option);
			\App\Support\ThinkDbBridge::startTrans();
			try {
				if ($pco["upstream_id"] == 0) {
					\App\Support\ThinkDbBridge::name("product_config_options")->where("id", $cid)->update($option);
					if (isset($param["optionname"]) && is_array($param["optionname"])) {
						$optionname = $param["optionname"];
						$sortorder = isset($param["sortorder"]) ? $param["sortorder"] : 0;
						$qtyminimum = isset($param["qtyminimum"]) ? $param["qtyminimum"] : 0;
						$qtymaximum = isset($param["qtymaximum"]) ? $param["qtymaximum"] : 0;
						$hidden = isset($param["hidden"]) ? $param["hidden"] : 0;
						$qty_arr = [];
						if (is_array($qtyminimum) && is_array($qtymaximum)) {
							foreach ($qtyminimum as $k => $v) {
								foreach ($qtymaximum as $kk => $vv) {
									if ($k == $kk) {
										$qty_arr[$v] = $vv;
									}
								}
							}
							ksort($qty_arr);
							$key = array_keys($qty_arr);
							$value = array_values($qty_arr);
							$flag = true;
							for ($i = 0; $i < count($qty_arr) - 1; $i++) {
								if ($key[$i + 1] <= $value[$i]) {
									$flag = false;
								}
							}
							if (!$flag) {
								return jsonrule(["status" => 400, "msg" => "最大值最小值配置错误"]);
							}
						}
						foreach ($optionname as $key => $value) {
							$pcos = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $key)->find();
							$suboption["option_name"] = trim($value);
							if ($pcos["option_name"] != $suboption["option_name"]) {
								$dec .= "配置子项名称由“" . $pcos["option_name"] . "”改为“" . $suboption["option_name"] . "”，";
							}
							$suboption["sort_order"] = isset($sortorder[$key]) ? ceil($sortorder[$key]) : 0;
							if ($pcos["sort_order"] != $suboption["sort_order"]) {
								$dec .= "配置子项排序由“" . $pcos["sort_order"] . "”改为“" . $suboption["sort_order"] . "”，";
							}
							$suboption["qty_minimum"] = isset($qtyminimum[$key]) ? floor($qtyminimum[$key]) : 0;
							if ($pcos["qty_minimum"] != $suboption["qty_minimum"]) {
								$dec .= "配置子项最小由“" . $pcos["qty_minimum"] . "”改为“" . $suboption["qty_minimum"] . "”，";
							}
							$suboption["qty_maximum"] = isset($qtymaximum[$key]) ? floor($qtymaximum[$key]) : 0;
							if ($pcos["qty_maximum"] != $suboption["qty_maximum"]) {
								$dec .= "配置子项最大由“" . $pcos["qty_maximum"] . "”改为“" . $suboption["qty_maximum"] . "”，";
							}
							$suboption["hidden"] = isset($hidden[$key]) ? intval($hidden[$key]) : 0;
							if ($pcos["hidden"] != $suboption["hidden"]) {
								if ($pcos["hidden"] == 1) {
									$dec .= "配置子项“显示”改为“隐藏”，";
								} else {
									$dec .= "配置子项“隐藏”改为“显示”，";
								}
							}
							if ($dec == "") {
								$dec .= "没有任何修改";
							}
							if (!$validate->scene("config_suboption")->check($suboption)) {
								return jsonrule(["status" => 400, "msg" => $validate->getError()]);
							}
							\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $key)->update($suboption);
						}
					}
					if (isset($param["addoptionname"]) && !empty($param["addoptionname"])) {
						if ($option["option_type"] == 3) {
							$yesno = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("config_id", $cid)->count();
							if ($yesno > 1) {
								return jsonrule(["status" => 400, "msg" => lang("CONFIG_YES_NO_ONLY_ONE")]);
							}
						}
						$isadd["config_id"] = $cid;
						$isadd["option_name"] = trim($param["addoptionname"]);
						$isadd["sort_order"] = isset($param["addsortorder"]) ? ceil($param["addsortorder"]) : 0;
						$isadd["hidden"] = isset($param["addhidden"]) ? intval($param["addhidden"]) : 0;
						$sub_id = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($isadd);
						$currencies = (new \app\common\logic\Currencies())->getCurrencies("id");
						foreach ($currencies as $currency) {
							$pricing_logic = new \app\common\logic\Pricing();
							$pricing_logic::addToConfig($sub_id, "configoptions", $currency["id"]);
						}
					}
				}
				$product = \App\Support\ThinkDbBridge::name("products")->alias("a")->leftJoin("product_config_links b", "a.id = b.pid")->leftJoin("product_config_groups c", "b.gid = c.id")->leftJoin("product_config_options d", "d.gid = c.id")->where("d.id", $cid)->find();
				if ($pco["upstream_id"] > 0 && $product["upstream_price_type"] == "percent") {
				} else {
					if (isset($param["price"]) && is_array($param["price"])) {
						$pricing = $param["price"];
						foreach ($pricing as $currency_id => $temp_value) {
							foreach ($temp_value as $suboptionid => $value) {
								$price = new \app\common\logic\Pricing();
								$data = $price->getUpdateOrInsertData($value);
								$pricings = \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("currency", $currency_id)->where("relid", $suboptionid)->find();
								if (!empty($pricings)) {
									\App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->where("currency", $currency_id)->where("relid", $suboptionid)->update($data);
								} else {
									$data["type"] = "configoptions";
									$data["currency"] = $currency_id;
									$data["relid"] = $suboptionid;
									\App\Support\ThinkDbBridge::name("pricing")->insertGetId($data);
								}
							}
						}
					}
				}
				if (empty($dec)) {
					$dec .= "没有任何修改";
				}
				active_log(sprintf($messages["Configoption_admin_editConfigPost"], $cid, $dec));
				unset($dec);
				$pids = app(ProductVersion::class)->update($cid, "options");
				\App\Support\ThinkDbBridge::commit();
			} catch (\Exception $e) {
				\App\Support\ThinkDbBridge::rollback();
				return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
			}
			return jsonrule(["status" => 200, "msg" => lang("EDIT SUCCESS")]);
		}
		return jsonrule(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
}
