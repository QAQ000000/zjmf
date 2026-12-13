<?php

namespace App\Services\ProductOptions\Admin;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Support\ThinkDbBridge;
use think\Request;

final class OperatingSystemSync
{
	public function configOptionsOs(Request $request)
	{
		$params = $request->param();
		$pid = isset($params["pid"]) && is_scalar($params["pid"]) ? intval($params["pid"]) : "";
		if (!$pid) {
			return jsonrule(["status" => 400, "pid" => $pid, "msg" => lang("ID_ERROR")]);
		}
		$products = ThinkDbBridge::name("products")->alias("a")->leftJoin("product_config_links b", "a.id=b.pid")->leftJoin("product_config_options c", "b.gid=c.gid")->field("a.server_group,c.id as cid,a.api_type,a.type")->where(["a.id" => $pid, "c.option_type" => 5])->find();
		$cid = $products["cid"] ?? null;
		if (empty($cid)) {
			return jsonrule(["status" => 400, "pid" => $pid, "msg" => lang("ID_ERROR")]);
		}
		if ($products["type"] != "dcim" && $products["type"] != "dcimcloud" || $products["api_type"] != "normal" && $products["api_type"] != "") {
			return jsonrule(["status" => 400, "pid" => $pid, "msg" => "只有本地接口（魔方云或者DCIM）才能拉取"]);
		}
		$server_info = ThinkDbBridge::name("servers")->field("id,server_type")->where("gid", $products["server_group"])->whereIn("server_type", ["dcimcloud", "dcim"])->find();
		$getOs_name = [];
		if (($server_info["server_type"] ?? null) === "dcim") {
			$dcim = app(Dcim::class);
			$dcim->setUrl($server_info["id"]);
			$getOs_name = $dcim->getFormatOs();
		} elseif (($server_info["server_type"] ?? null) === "dcimcloud") {
			$dcimcloud = app(DcimCloud::class);
			$dcimcloud->setUrl($server_info["id"]);
			$getOs = $dcimcloud->getOs();
			$getOs_name = is_array($getOs) ? array_column($getOs, "name") : [];
		}
		if (!is_array($getOs_name) || empty($getOs_name[0]) || !is_string($getOs_name[0])) {
			return jsonrule(["status" => 400, "pid" => $pid, "msg" => lang("拉取操作系统失败,拉取数据为空")]);
		}
		[$num_update, $num_insert] = ThinkDbBridge::transaction(function () use ($cid, $getOs_name): array {
			$config_options_sub = ThinkDbBridge::name("product_config_options_sub")->field("id,option_name,hidden")->where("config_id", $cid)->select()->toArray();
			$getOs_name_new = [];
			foreach ($getOs_name as $os) {
				if (!is_string($os) || $os === "") {
					continue;
				}
				list($key) = explode("|", $os);
				$getOs_name_new[$key] = $os;
			}
			$hidden = array_column($config_options_sub, "hidden", "id");
			$config_options_sub_name = array_column($config_options_sub, "option_name", "id");
			$sub_name_diff = array_diff($config_options_sub_name, $getOs_name_new);
			$getOs_name_diff = array_diff($getOs_name_new, $config_options_sub_name);
			$num_update = 0;
			$num_insert = 0;
			foreach ($hidden as $hidden_k => $hidden_v) {
				if ($hidden_v == 1 && in_array($config_options_sub_name[$hidden_k], $getOs_name)) {
					ThinkDbBridge::name("product_config_options_sub")->where("id", $hidden_k)->update(["hidden" => 0]);
					$num_update++;
				}
			}
			if (is_array($sub_name_diff)) {
				foreach ($sub_name_diff as $sub_k => $sub_diff) {
					list($id) = explode("|", $sub_diff);
					if ($hidden[$sub_k] == 1) {
						if (!empty($getOs_name_new[$id])) {
							ThinkDbBridge::name("product_config_options_sub")->where("id", $sub_k)->update(["option_name" => $getOs_name_new[$id], "hidden" => 0]);
							$num_update++;
						}
					} else {
						if (!empty($getOs_name_new[$id])) {
							ThinkDbBridge::name("product_config_options_sub")->where("id", $sub_k)->update(["option_name" => $getOs_name_new[$id], "hidden" => 0]);
						} else {
							ThinkDbBridge::name("product_config_options_sub")->where("id", $sub_k)->update(["option_name" => $sub_diff, "hidden" => 1]);
						}
						$num_update++;
					}
				}
			}
			if (is_array($getOs_name_diff)) {
				$pricing = [];
				$config_options_sub_name_new = [];
				foreach ($config_options_sub_name as $os_k => $os) {
					list($key) = explode("|", $os);
					$config_options_sub_name_new[$key] = $os_k;
				}
				foreach ($getOs_name_diff as $kk => $vv) {
					if (empty($config_options_sub_name_new[$kk])) {
						$config_option_sub = ["config_id" => $cid, "option_name" => $vv, "qty_minimum" => 0, "qty_maximum" => 0];
						$sub_id = ThinkDbBridge::name("product_config_options_sub")->insertGetId($config_option_sub);
						$pricing[] = ["type" => "configoptions", "relid" => $sub_id, "monthly" => 0];
						$num_insert++;
					}
				}
				if (!empty($pricing)) {
					$currency = ThinkDbBridge::name("currencies")->column("id");
					foreach ($currency as $v) {
						foreach ($pricing as $kk => $vv) {
							$pricing[$kk]["currency"] = $v;
						}
						ThinkDbBridge::name("pricing")->insertAll($pricing);
					}
				}
			}
			return [$num_update, $num_insert];
		});
		if ($num_update == 0 && $num_insert == 0) {
			return jsonrule(["status" => 200, "pid" => $pid, "msg" => lang("CONFIG_GETOS_SUCCESS_NONUM")]);
		} else {
			$desc = lang("CONFIG_GETOS_ACTIVE_LOG", ["cid" => $cid, "num_update" => $num_update, "num_insert" => $num_insert]);
			active_log($desc);
			return jsonrule(["status" => 200, "pid" => $pid, "msg" => lang("CONFIG_GETOS_SUCCESS_NUM", ["num_update" => $num_update, "num_insert" => $num_insert])]);
		}
	}
}
