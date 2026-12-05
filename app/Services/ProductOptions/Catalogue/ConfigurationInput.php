<?php

namespace App\Services\ProductOptions\Catalogue;

use Illuminate\Support\Facades\DB;

final class ConfigurationInput
{
    public function __construct(private readonly ConfigurationContext $context) {}

	public function filterConfigOptions($pid, $configoptions)
	{
		$configoptions = $configoptions ?? [];
		$allConfigArr = DB::table("product_config_options as a")
			->leftJoin("product_config_links as b", "b.gid", "=", "a.gid")
			->where("b.pid", $pid)->where("a.hidden", 0)->orderBy("a.order")
			->get(["a.*"])->map(static fn ($row): array => (array) $row)->all();
		$config_keys = array_keys($configoptions);
		$configoptions_filter = [];
		if (!empty($allConfigArr[0])) {
			foreach ($allConfigArr as $k => $v) {
				if (!in_array($v["id"], $config_keys)) {
					continue;
				}
				$option_type = $v["option_type"];
				$config_id = $v["id"];
				if ($this->context->judgeQuantity($option_type)) {
					$qty_minimum = $v["qty_minimum"];
					$qty_maximum = $v["qty_maximum"];
					if ($configoptions[$config_id]) {
						$qty = $configoptions[$config_id] < $qty_minimum ? $qty_minimum : $configoptions[$config_id];
						$qty = $qty_maximum < $qty ? $qty_maximum : $qty;
						$configoptions_filter[$v["id"]] = $qty;
					} else {
						$configoptions_filter[$v["id"]] = $qty_minimum;
					}
				} else {
					if ($option_type == 3) {
						if ($configoptions[$config_id]) {
							$exists_data = (array) DB::table("product_config_options_sub")->where("hidden", 0)->where("config_id", $config_id)->where("id", $configoptions[$config_id])->first();
							if (!empty($exists_data)) {
								$configoptions_filter[$config_id] = $configoptions[$config_id];
							} else {
								$sub_data = (array) DB::table("product_config_options_sub")->where("hidden", 0)->where("config_id", $config_id)->orderBy("sort_order", "asc")->orderBy("id", "asc")->first();
								if (!empty($sub_data)) {
									$configoptions_filter[$config_id] = $sub_data["id"];
								}
							}
						} else {
							$configoptions_filter[$config_id] = "";
						}
					} else {
						if ($configoptions[$config_id]) {
							$exists_data = (array) DB::table("product_config_options_sub")->where("config_id", $config_id)->where("id", $configoptions[$config_id])->first();
							if (!empty($exists_data)) {
								$configoptions_filter[$config_id] = $configoptions[$config_id];
							} else {
								$sub_data = (array) DB::table("product_config_options_sub")->where("hidden", 0)->where("config_id", $config_id)->orderBy("sort_order", "asc")->orderBy("id", "asc")->first();
								if (!empty($sub_data)) {
									$configoptions_filter[$config_id] = $sub_data["id"];
								}
							}
						} else {
							$sub_data = (array) DB::table("product_config_options_sub")->where("hidden", 0)->where("config_id", $config_id)->orderBy("sort_order", "asc")->orderBy("id", "asc")->first();
							if (!empty($sub_data)) {
								$configoptions_filter[$config_id] = $sub_data["id"];
							}
						}
					}
				}
			}
		}
		return $configoptions_filter;
	}
}
