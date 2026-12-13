<?php

namespace App\Services\ProductOptions\Admin;

use think\Request;

final class LinkageMutations
{
	public function saveLinkAgeLevel(Request $request)
	{
		try {
			$param = $request->param();
			throwEditionError();
			$this->checkSaveLinkAgeLevel($param);
			$param["option_id"] = $this->saveConfigOption($param);
			$option_sub_data = ["option_name" => $param["option_sub_name"], "qty_minimum" => 0, "qty_maximum" => 0, "hidden" => $param["hidden"] ?: 0, "config_id" => $param["option_id"], "linkage_pid" => $param["sub_linkage_pid"] ?: 0];
			if ($param["sub_option_id"]) {
				\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $param["sub_option_id"])->update($option_sub_data);
			} else {
				$param["sub_option_id"] = \App\Support\ThinkDbBridge::name("product_config_options_sub")->insertGetId($option_sub_data);
				$currencies = (new \app\common\logic\Currencies())->getCurrencies("id");
				foreach ($currencies as $currency) {
					\app\common\logic\Pricing::addToConfig($param["sub_option_id"], "configoptions", $currency["id"]);
				}
			}
			if ($option_sub_data["linkage_pid"] == 0) {
				$sub_update_option["linkage_level"] = "0-" . $param["sub_option_id"];
			} else {
				$sub_linkage_top_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $option_sub_data["linkage_pid"])->find();
				$sub_update_option["linkage_top_pid"] = $sub_linkage_top_data["linkage_top_pid"];
				if ($sub_linkage_top_data["linkage_pid"] == 0) {
					$sub_update_option["linkage_top_pid"] = $sub_linkage_top_data["id"];
				}
				$sub_update_option["linkage_level"] = $sub_linkage_top_data["linkage_level"] . "-" . $param["sub_option_id"];
			}
			\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $param["sub_option_id"])->update($sub_update_option);
			return jsonrule(["status" => 200, "msg" => "success", "option_id" => $param["option_id"], "sub_option_id" => $param["sub_option_id"]]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	public function saveConfigOptionInfo(Request $request)
	{
		try {
			$param = $request->param();
			throwEditionError();
			if (!$param["gid"]) {
				throw new \think\Exception(lang("ID_ERROR"));
			}
			$pco = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $param["gid"])->find();
			if ($pco["upstream_id"] > 0) {
				throw new \think\Exception("上游配置项组,不可添加配置项");
			}
			if (!$param["option_name"]) {
				throw new \think\Exception("请填写配置选项名称");
			}
			$param["option_id"] = $this->saveConfigOption($param);
			return jsonrule(["status" => 200, "msg" => "success", "option_id" => $param["option_id"]]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	private function saveConfigOption(array $param)
	{
		$option_data = ["gid" => $param["gid"], "option_name" => $param["option_name"], "option_type" => $param["option_type"] ?: 1, "notes" => $param["notes"] ?: "", "qty_stage" => $param["qty_stage"] ?: 0, "linkage_pid" => $param["linkage_pid"] ?: 0, "is_discount" => $param["is_discount"] ?: 0, "unit" => $param["unit"] ?: "", "senior" => $param["senior"] ?: 0, "upgrade" => 0];
		if ($param["option_id"]) {
			app(ProductVersion::class)->update($param["option_id"], "options");
			\App\Support\ThinkDbBridge::name("product_config_options")->where("id", $param["option_id"])->update($option_data);
		} else {
			$param["option_id"] = \App\Support\ThinkDbBridge::name("product_config_options")->insertGetId($option_data);
			app(ProductVersion::class)->update($param["gid"], "groups");
		}
		if ($option_data["linkage_pid"] == 0) {
			$update_option["linkage_level"] = "0-" . $param["option_id"];
		} else {
			$linkage_top_data = \App\Support\ThinkDbBridge::name("product_config_options")->where("id", $option_data["linkage_pid"])->find();
			$update_option["linkage_top_pid"] = $linkage_top_data["linkage_top_pid"];
			if ($linkage_top_data["linkage_pid"] == 0) {
				$update_option["linkage_top_pid"] = $linkage_top_data["id"];
			}
			$update_option["linkage_level"] = $linkage_top_data["linkage_level"] . "-" . $param["option_id"];
		}
		\App\Support\ThinkDbBridge::name("product_config_options")->where("id", $param["option_id"])->update($update_option);
		return $param["option_id"];
	}

	public function saveLinkAgeOrder(Request $request)
	{
		try {
			$param = $request->param();
			throwEditionError();
			if (!$param["sub_ids"]) {
				throw new \think\Exception("排序数据不存在");
			}
			$param["sub_ids"] = is_array($param["sub_ids"]) ? $param["sub_ids"] : explode(",", $param["sub_ids"]);
			$count = count($param["sub_ids"]);
			foreach ($param["sub_ids"] as $key => $val) {
				\App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $val)->update(["sort_order" => $key]);
			}
			return jsonrule(["status" => 200, "msg" => "success"]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	public function delLinkAgeSub(Request $request)
	{
		try {
			$param = $request->param();
			throwEditionError();
			if (!$param["sub_id"]) {
				throw new \think\Exception(lang("ID_ERROR"));
			}
			$sub_data = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $param["sub_id"])->find();
			if ($sub_data["upstream_id"] > 0) {
				throw new \think\Exception("上游配置子项,不可删除");
			}
			app(ProductVersion::class)->update($param["sub_id"], "options_sub");
			$sub_ids = \App\Support\ThinkDbBridge::name("product_config_options_sub")->where("id", $param["sub_id"])->whereOr("linkage_level", "like", "%-" . $param["sub_id"] . "-%")->column("id");
			$sub_ids = $sub_ids ?: [0];
			\App\Support\ThinkDbBridge::name("product_config_options_sub")->whereIn("id", $sub_ids)->delete();
			\App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")->whereIn("relid", $sub_ids)->delete();
			return jsonrule(["status" => 200, "msg" => "success"]);
		} catch (\Throwable $e) {
			return jsonrule(["status" => 400, "msg" => $e->getMessage()]);
		}
	}

	private function checkSaveLinkAgeLevel($param)
	{
		if (!$param["gid"]) {
			throw new \think\Exception(lang("ID_ERROR"));
		}
		$pco = \App\Support\ThinkDbBridge::name("product_config_groups")->where("id", $param["gid"])->find();
		if ($pco["upstream_id"] > 0) {
			throw new \think\Exception("上游配置项组,不可添加配置项");
		}
		if (!$param["option_name"]) {
			throw new \think\Exception("请填写配置选项名称");
		}
		$validate = new \app\admin\validate\ConfigOptionsValidate();
		if (!$validate->scene("add_config_option_sub")->check(["option_name" => $param["option_sub_name"]])) {
			throw new \think\Exception($validate->getError()[0]);
		}
	}
}
