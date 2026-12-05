<?php

namespace App\Services\Upgrades;

use App\Services\Logic\Host;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ConfigurationSelections
{
	public function checkChange($hid, $configoptions)
	{
		$host_config = $this->hostConfigSelections($hid);
		$host_config_filter = [];
		foreach ($host_config as $v) {
			$option_type = $v["option_type"];
			if (judgeQuantity($option_type)) {
				$host_config_filter[$v["configid"]] = $v["qty"];
			} else {
				if (judgeYesNo($option_type) && $v["qty"] == 0) {
					continue;
				} else {
					$host_config_filter[$v["configid"]] = $v["optionid"];
				}
			}
		}
		if ($configoptions == $host_config_filter) {
			return false;
		}
		return true;
	}
	public function checkChangeText($hid, $configoptions)
	{
		$host_config = $this->hostConfigSelections($hid);
		$changedSelections = [];
		foreach ($host_config as $selection) {
			$value = $configoptions[$selection["configid"]] ?? null;
			if (!judgeQuantity($selection["option_type"]) && $value != $selection["optionid"]) {
				$changedSelections[] = $selection["optionid"];
				if (is_scalar($value)) {
					$changedSelections[] = $value;
				}
			}
		}
		$optionNames = $changedSelections === [] ? [] : DB::table("product_config_options_sub")
			->whereIn("id", array_unique($changedSelections))->pluck("option_name", "id")->all();

		$text = "主机配置修改 Host ID:" . $hid . " ";
		$texts = "";
		foreach ($host_config as $v) {
			$option_type = $v["option_type"];
			$name_parts = explode("|", (string) $v["option_name"]);
			$name = array_pop($name_parts);
			$value = $configoptions[$v["configid"]] ?? null;
			if (judgeQuantity($option_type)) {
				if ($value != $v["qty"]) {
					$texts .= $name . "由 " . $v["qty"] . " 变更为" . $value . "、";
				}
			} else {
				if ($value != $v["optionid"]) {
					$option_name_old = $optionNames[$v["optionid"]] ?? "";
					$old_name_parts = explode("|", $option_name_old);
					$option_name_old = array_pop($old_name_parts);
					$option_name_new = is_scalar($value) ? ($optionNames[(string) $value] ?? "") : "";
					$new_name_parts = explode("|", $option_name_new);
					$option_name_new = array_pop($new_name_parts);
					$texts .= $name . "由 " . $option_name_old . " 变更为" . $option_name_new . "、";
				}
			}
		}
		$text .= empty($texts) ? "未修改" : $texts;
		return ["data" => $text];
	}
	public function hostConfigSelections($hid): array
	{
		return UpgradeQueryResults::rows(DB::table("host_config_options as selection")
			->leftJoin("product_config_options as option", "option.id", "=", "selection.configid")
			->where("selection.relid", $hid)
			->select("selection.configid", "selection.optionid", "selection.qty", "option.option_type", "option.option_name"));
	}
	/**
	 * 过滤要删除的配置项
	 * @param $conf
	 * @param $hid
	 */
	public function filterDelConfigOptions($conf, $filter_conf, $hid, $admin = false)
	{
		$configid = DB::table("host_config_options")->where("relid", $hid)->pluck("configid")->all();
		if (!$configid) {
			return $conf;
		}
		if ($admin) {
			$upgrade_config_id = UpgradeQueryResults::rows(DB::table("product_config_options")->whereIn("id", $configid));
		} else {
			$upgrade_config_id = UpgradeQueryResults::rows(DB::table("product_config_options")->whereIn("id", $configid)->where("hidden", 0)->where("upgrade", 1));
		}
		if (!$upgrade_config_id) {
			return $conf;
		}
		foreach ($upgrade_config_id as $k => $val) {
			if (!isset($conf[$val["id"]]) && $val["option_type"] != 12 && $val["option_type"] != 5) {
				$filter_conf[$val["id"]] = 0;
				if ($val["option_type"] == 3) {
					$filter_conf[$val["id"]] = DB::table("product_config_options_sub")->where("config_id", $val["id"])->orderBy("sort_order")->value("id");
				} else {
					if (judgeQuantity($val["option_type"])) {
						$filter_conf[$val["id"]] = 0;
					} else {
						$filter_conf[$val["id"]] = DB::table("product_config_options_sub")->where("config_id", $val["id"])->orderBy("sort_order")->value("id");
					}
				}
			}
		}
		if ($filter_conf) {
			$data = UpgradeQueryResults::rows(DB::table("product_config_options")->select("id", "linkage_top_pid as pid")->whereIn("id", array_keys($filter_conf)));
			$data = changeTwoArr(toTree($data));
			$new_filter_conf = [];
			foreach ($data as $v) {
				$new_filter_conf[$v["id"]] = $filter_conf[$v["id"]] ?? "";
			}
			$filter_conf = $new_filter_conf;
		}
		return $filter_conf;
	}
	public function filterConfigOptions($pid, $configoptions, $admin = false)
	{
		$configoptions = is_array($configoptions) ? $configoptions : [];
		$allConfigQuery = DB::table("product_config_options as a")->select("a.*")
			->leftJoin("product_config_links as b", "b.gid", "=", "a.gid")->where("b.pid", $pid);
		$allConfigQuery->where(function (Builder $query) use($admin, $configoptions) {
			if (!$admin) {
				$query->where("a.upgrade", 1);
				$query->where("hidden", 0);
				if ($configoptions) {
					$query->whereIn("a.id", array_keys($configoptions))->orWhere("a.option_type", 3);
				}
			}
		});
		$allConfigArr = UpgradeQueryResults::rows($allConfigQuery->orderBy("a.order"));
		$configoptions_filter = [];
		if (!empty($allConfigArr[0])) {
			foreach ($allConfigArr as $k => $v) {
				$option_type = $v["option_type"];
				$config_id = $v["id"];
				$selected = $configoptions[$config_id] ?? null;
				if (judgeQuantity($option_type)) {
					$qty_minimum = $v["qty_minimum"];
					$qty_maximum = $v["qty_maximum"];
					if ($selected) {
						$qty = $selected < $qty_minimum ? $qty_minimum : $selected;
						$qty = $qty_maximum < $qty ? $qty_maximum : $qty;
						$configoptions_filter[$v["id"]] = $qty;
					} else {
						$configoptions_filter[$v["id"]] = $qty_minimum;
					}
				} else {
					if ($option_type == 3) {
						$exists_data = $selected ? UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->where("id", $selected)) : null;
						if (!empty($exists_data)) {
							$configoptions_filter[$config_id] = $selected;
						} else {
							$sub_data = UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
							if (!empty($sub_data)) {
								$configoptions_filter[$config_id] = $sub_data["id"];
							} else {
								$configoptions_filter[$config_id] = "";
							}
						}
					} else {
						if ($option_type != 5 || $admin) {
							if ($selected) {
								$exists_data = UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->where("id", $selected));
								if (!empty($exists_data)) {
									$configoptions_filter[$config_id] = $selected;
								} else {
									$sub_data = UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
									if (!empty($sub_data)) {
										$configoptions_filter[$config_id] = $sub_data["id"];
									}
								}
							} else {
								$sub_data = UpgradeQueryResults::firstRow(DB::table("product_config_options_sub")->where("config_id", $config_id)->orderBy("sort_order"));
								if (!empty($sub_data)) {
									$configoptions_filter[$config_id] = $sub_data["id"];
								}
							}
						}
					}
				}
			}
		}
		return $configoptions_filter;
	}
}
