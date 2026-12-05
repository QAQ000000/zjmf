<?php

namespace App\Services\ProductOptions\Catalogue;

use Illuminate\Support\Facades\DB;

final class HostConfigurationProjection
{
    public function __construct(private readonly ConfigurationContext $context) {}

	/**
	 * @title 前台产品内页可配置选项显示数组
	 * @param .name:hostid desc:主机id
	 */
	public function showInfo($pid, $host_id, $currency, $billingcycle, $show_price = true)
	{
		return $this->context->options->projectHostConfiguration($pid, $host_id, $currency, $billingcycle, $show_price)["options"];
	}
	public function projectHostConfiguration($pid, $host_id, $currency, $billingcycle, $show_price = true): array
	{
		$configGroups = DB::table("products as p")
			->join("product_config_links as pcl", "pcl.pid", "=", "p.id")
			->join("product_config_groups as pcg", "pcg.id", "=", "pcl.gid")
			->where("p.id", (int) $pid)->pluck("pcg.id")->all();
		if (!$configGroups) {
			return ["options" => [], "selections" => []];
		}
		$options = DB::table("product_config_options")->whereIn("gid", $configGroups)
			->where("hidden", 0)->orderBy("id")->get()->map(static fn ($row): array => (array) $row)->all();
		if (!$options) {
			return ["options" => [], "selections" => []];
		}
		$optionsByGroup = [];
		foreach ($options as $option) {
			$optionsByGroup[$option["gid"]][] = $option;
		}
		$configIds = array_column($options, "id");
		$storedOptions = [];
		$storedRows = DB::table("host_config_options")->select("configid", "optionid", "qty")
			->where("relid", $host_id)->whereIn("configid", $configIds)->orderBy("id")->get()->map(static fn ($row): array => (array) $row)->all();
		foreach ($storedRows as $stored) {
			$storedOptions[$stored["configid"]] ??= $stored;
		}
		[$selectedSuboptions, $defaultSuboptions] = $this->projectionSuboptions($configIds, array_column($storedOptions, "optionid"));
		$configShow = [];
		$selections = [];
		$pricedOptions = [];
		foreach ($configGroups as $groupId) {
			foreach ($optionsByGroup[$groupId] ?? [] as $option) {
				$configId = $option["id"];
				$type = $option["option_type"];
				$selection = $storedOptions[$configId] ?? null;
				if ($type == 20 && !$selection) {
					continue;
				}

				$suboption = isset($selection["optionid"]) ? ($selectedSuboptions[$selection["optionid"]] ?? null) : null;
				if ($suboption === null || $suboption["config_id"] != $configId) {
					$suboption = $defaultSuboptions[$configId] ?? null;
				}
				if (!$suboption) {
					continue;
				}

				$name = explode("|", $option["option_name"]);
				$row = [
					"id" => $configId,
					"pid" => $option["linkage_top_pid"],
					"option_type" => $type,
					"name" => ($name[1] ?? "") ?: $option["option_name"],
					"name_k" => $name[0] ?: $option["option_name"],
				];
				$qty = $selection["qty"] ?? 0;
				$includePrice = $show_price;
				if ($this->context->judgeYesNo($type)) {
					$enabled = $qty == 1;
					$qty = (int) $enabled;
					$row["sub_name"] = $enabled ? "是" : "否";
					$includePrice = $show_price && $enabled;
				} elseif ($this->context->judgeQuantity($type)) {
					$row["sub_name"] = (is_numeric($qty) ? $qty : 0) . $option["unit"];
				} else {
					$subName = explode("|", $suboption["option_name"]);
					$subName = ($subName[1] ?? "") ?: $suboption["option_name"];
					$parts = explode("^", $subName);
					$row["sub_name"] = $parts[1] ?? $subName;
					if (isset($parts[1]) && $this->context->judgeOs($type)) {
						$row["os_group"] = $parts[0];
					} elseif (isset($parts[1]) && $this->context->judgeNoc($type)) {
						$row["code"] = $parts[0];
					}
				}
				if ($includePrice) {
					$pricedOptions[$configId] = $suboption["id"];
				}
				$configShow[$configId] = $row;
				$selections[$configId] = [
					"name" => $suboption["option_name"],
					"value" => $qty ?: $suboption["id"],
				];
			}
		}
		if ($pricedOptions) {
			$prices = [];
			$priceRows = DB::table("pricing")->where("type", "configoptions")
				->where("currency", $currency["id"] ?? 0)->whereIn("relid", array_unique($pricedOptions))->get()->map(static fn ($row): array => (array) $row)->all();
			foreach ($priceRows as $price) {
				if (!array_key_exists($price["relid"], $prices)) {
					$prices[$price["relid"]] = $price[$billingcycle] ?? null;
				}
			}
			foreach ($pricedOptions as $configId => $subId) {
				if (!empty($prices[$subId])) {
					$configShow[$configId]["sub_name"] .= " " . ($currency["prefix"] ?? "") . $prices[$subId] . ($currency["suffix"] ?? "");
				}
			}
		}
		return ["options" => $this->context->changeTwoArr($this->context->toTree($configShow)), "selections" => $selections];
	}
	public function projectionSuboptions(array $configIds, array $selectedIds): array
	{
		// A stored selection may be hidden. Defaults use only the first visible suboption for each configuration.
		$defaultIds = DB::table("product_config_options_sub")->selectRaw("MIN(id)")
			->whereIn("config_id", $configIds)->where("hidden", 0)->groupBy("config_id");
		$suboptions = DB::table("product_config_options_sub")->whereIn("id", $defaultIds)
			->orWhereIn("id", array_unique($selectedIds))->orderBy("id")->get(["id", "config_id", "option_name", "hidden"]);
		$selected = [];
		$defaults = [];
		foreach ($suboptions as $suboption) {
			$selected[$suboption->id] = (array) $suboption;
			if ($suboption->hidden !== null && $suboption->hidden == 0) {
				$defaults[$suboption->config_id] ??= $selected[$suboption->id];
			}
		}
		return [$selected, $defaults];
	}
}
