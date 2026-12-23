<?php

namespace App\Services\Upgrades;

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
				$params["configoptions"][explode("|", $option["option_name"])[0]] = $v["qty"];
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
		return app(AdminConfigurationTask::class)->create((int) $hid, $params, $configoptions_old, $host_data_all);
	}
}
