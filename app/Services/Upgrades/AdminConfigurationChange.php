<?php

namespace App\Services\Upgrades;

use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use Illuminate\Support\Facades\DB;

final class AdminConfigurationChange
{
    public function __construct(private readonly UpgradeContext $context) {}

	public function upgradeConfigAdmin($hid, $configoptions)
	{
		$host = UpgradeQueryResults::firstRow(DB::table("host as h")->select("h.uid", "h.regdate", "h.billingcycle", "p.pay_type", "h.firstpaymentamount", "h.amount", "h.domain", "h.nextduedate", "h.payment", "p.id as pid", "p.server_group")->leftJoin("products as p", "h.productid", "=", "p.id")->where("h.id", $hid));
		if (!$host || !$host["pid"] || !is_array($configoptions)) {
			return ["status" => 400, "msg" => lang("ERROR_OPERATE")];
		}
		$pid = $host["pid"];
		$params = [];
		$configoptions_old = UpgradeQueryResults::rows(DB::table("host_config_options")->where("relid", $hid));
		foreach ($configoptions_old as $v) {
			$option = UpgradeQueryResults::firstRow(DB::table("product_config_options")->select("option_type", "option_name")->where("upgrade", 1)->where("id", $v["configid"]));
			if (!$option) {
				continue;
			}
			if (!judgeQuantity($option["option_type"])) {
				$name = DB::table("product_config_options_sub")->where("id", $v["optionid"])->value("option_name");
				$params["configoptions"][explode("|", $option["option_name"])[0]] = explode("|", $name ?? "")[0];
			} else {
				$params["configoptions"][explode("|", $option["option_name"])[0] ?? $option["option_name"]] = $v["qty"];
			}
		}
		$host_data_all = [];
		$base_configoptions = $configoptions;
		$configoptions = $this->context->filterConfigOptions($pid, $configoptions, true);
		$diff_configoptions = array_keys(array_diff($configoptions, $base_configoptions));
		$diff_configoptions_yes = array_keys($base_configoptions);
		$configoptions = $this->context->filterDelConfigOptions($base_configoptions, $configoptions, $hid, true);
		foreach ($configoptions as $k => $v) {
			$option = UpgradeQueryResults::firstRow(DB::table("product_config_options")->where("id", $k));
			if (!$option) {
				continue;
			}
			$option_type = $option["option_type"];
			if (judgeQuantity($option_type)) {
				$suboptions = UpgradeQueryResults::rows(DB::table("product_config_options_sub")->where("config_id", $k));
				foreach ($suboptions as $kk => $vv) {
					if ($v > 0 && $vv["qty_minimum"] <= $v && $v <= $vv["qty_maximum"]) {
						$host_config_data = ["relid" => $hid, "configid" => $k, "optionid" => $vv["id"], "qty" => $v];
						$host_data_all[] = $host_config_data;
					}
				}
			} else {
				if ($v) {
					if (judgeYesNo($option_type) && in_array($k, $diff_configoptions)) {
					} else {
						$qty = 0;
						if (judgeYesNo($option_type) && in_array($k, $diff_configoptions_yes)) {
							$qty = 1;
						}
						$host_config_data = ["relid" => $hid, "configid" => $k, "optionid" => $v, "qty" => $qty];
						$host_data_all[] = $host_config_data;
					}
				}
			}
		}
		DB::beginTransaction();
		try {
			DB::table("host_config_options")->where("relid", $hid)->delete();
			DB::table("host_config_options")->insert($host_data_all);
			$host_logic = new Host();
			$res = $host_logic->changePackage($hid, $params, true);
			$logic_run_map = new RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $hid;
			$data_i["active_type_param"] = [$hid, $params, 1, 0];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($res["status"] == 200) {
				$data_i["description"] = " 后台配置 - 进行升降级 Host ID:{$data_i["host_id"]}的产品成功";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 400, 5);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 300, 5);
				}
			} else {
				$data_i["description"] = " 后台配置 - 进行升降级 Host ID:{$data_i["host_id"]}的产品失败：{$res["msg"]}";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 400, 5);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 300, 5);
				}
			}
			if ($res["status"] == 200) {
				DB::commit();
				return ["status" => 200, "msg" => lang("SUCCESS MESSAGE")];
			} else {
				DB::rollBack();
				$module = DB::table("server_groups")->where("id", $host["server_group"])->value("name");
				$module = $module ?: "";
				return ["status" => 400, "msg" => "模块{$module}错误:" . $res["msg"]];
			}
		} catch (\Exception $e) {
			DB::rollBack();
			return ["status" => 400, "msg" => lang("FAIL MESSAGE")];
		}
	}
}
