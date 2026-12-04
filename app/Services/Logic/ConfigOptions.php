<?php

namespace App\Services\Logic;

use Illuminate\Support\Facades\DB;

class ConfigOptions
{
	private $pid;
	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "svg";
	public function __construct()
	{
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}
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
				if (judgeQuantity($option_type)) {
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
	public function getConfigInfo($pid, $admin = false, ?int $currencyId = null, string $cycle = "")
	{
		$pid = (int) $pid;
		$options = DB::table("products as p")
			->join("product_config_links as pcl", "pcl.pid", "=", "p.id")
			->join("product_config_groups as pcg", "pcg.id", "=", "pcl.gid")
			->leftJoin("product_config_options as pco", "pco.gid", "=", "pcg.id")
			->where("p.id", $pid)
			->when(!$admin, static fn ($query) => $query->where("pco.hidden", 0))
			->orderBy("pco.order")
			->orderBy("pco.id")
			->get([
				"pcg.id as pcgid", "p.id as pid", "pcg.name", "pcg.description", "pco.id", "pco.is_discount",
				"pco.option_name", "pco.linkage_pid", "pco.linkage_top_pid", "pco.option_type", "pco.qty_minimum",
				"pco.qty_maximum", "pco.order", "pco.hidden", "pco.upstream_id", "pco.upgrade", "pco.auto",
				"pco.notes", "pco.qty_stage", "pco.unit",
			])->map(static fn ($row): array => (array) $row)->all();
		if (!$options) {
			return [];
		}

		$typesById = array_column($options, "option_type", "id");
		$suboptions = [];
		$suboptionIds = [];
		$suboptionRows = DB::table("product_config_options_sub")
			->whereIn("config_id", array_unique(array_column($options, "id")))
			->when(!$admin, static fn ($query) => $query->where("hidden", 0))
			->orderBy("sort_order")
			->orderBy("id")
			->get();
		foreach ($suboptionRows as $row) {
			// Toggle options use the first suboption even if that choice has no price.
			if ($typesById[$row->config_id] == 3 && isset($suboptions[$row->config_id])) {
				continue;
			}
			$suboptions[$row->config_id][] = (array) $row;
			$suboptionIds[] = $row->id;
		}

		$prices = [];
		if ($cycle !== "free" && $suboptionIds) {
			$product = (array) DB::table("products")->where("id", $pid)
				->first(["api_type", "upstream_price_type", "upstream_price_value"]);
			$priceQuery = DB::table("pricing")->where("type", "configoptions")->whereIn("relid", $suboptionIds);
			if ($currencyId !== null) {
				$columns = config("price_type")[$cycle] ?? [];
				if (!isset($columns[0], $columns[1])) {
					return [];
				}
				$priceQuery->where("currency", $currencyId)->where($columns[0], ">=", 0)->orderBy("id");
			}
			foreach ($priceQuery->get() as $price) {
				$prices[$price->relid][] = Pricing::projectUpstreamPercent((array) $price, $product);
			}
		}

		foreach ($options as &$option) {
			$nameParts = explode("|", (string) $option["option_name"]);
			$option["option_name"] = ($nameParts[1] ?? "") ?: $option["option_name"];
			if (!getEdition()) {
				$option["qty_stage"] = 1;
			}
			foreach ($suboptions[$option["id"]] ?? [] as $suboption) {
				if ($cycle !== "free" && empty($prices[$suboption["id"]])) {
					continue;
				}
				$suboption = $this->projectCatalogSuboption($suboption, $option["option_type"]);
				$suboption["pricing"] = $prices[$suboption["id"]] ?? [];
				$option["sub"][] = $suboption;
			}
		}
		unset($option);

		return $options;
	}

	private function projectCatalogSuboption(array $suboption, $type): array
	{
		$name = $suboption["option_name"];
		$nameParts = explode("|", (string) $name);
		$originalName = $suboption["option_name"] = ($nameParts[1] ?? "") ?: $name;
		$suboption["option_name_first"] = !empty($nameParts[1]) ? $nameParts[0] : $name;
		$parts = explode("^", (string) $suboption["option_name"]);
		if (judgeOs($type)) {
			$os = str_replace(str_split("0123456789."), "", !empty($parts[1]) ? $parts[0] : (string) $originalName);
			$suboption["option_name"] = !empty($parts[1]) ? $os : "os";
			$os = strtolower(trim($os));
			$icons = ["windows" => 1, "centos" => 2, "ubuntu" => 3, "debian" => 4, "esxi" => 5, "xenserver" => 6, "freebsd" => 7, "fedora" => 8];
			$suboption["version"] = ($parts[1] ?? "") ?: $originalName;
			$suboption["ico_url"] = $this->osIco . ($icons[$os] ?? 9) . "." . $this->ext;
			$suboption["system"] = $os;
		} elseif (judgeNoc($type)) {
			$hasRegion = !empty($parts[2]) || !empty($parts[1]);
			$suboption["country_code"] = $hasRegion ? trim(strtoupper($parts[0])) : "";
			$suboption["option_name"] = $hasRegion ? trim($parts[1]) : "";
			$suboption["area"] = ($parts[2] ?? "") ?: "";
			$suboption["area_zh"] = $suboption["area"];
		} else {
			$suboption["option_name"] = ($parts[1] ?? "") ?: $suboption["option_name"];
		}
		return $suboption;
	}
	public function configShow($configInfo, $user_currcy_id, $billingcycle, $uid = 0, $upgrade = false)
	{
		$currency = (array) DB::table("currencies")->where("id", $user_currcy_id)->first(["prefix", "suffix"]);
		$prefix = $currency["prefix"] ?? "";
		$suffix = $currency["suffix"] ?? "";
		$cycleField = config("price_type")[$billingcycle][0] ?? null;
		$config_array = [];
		$discounts = [];
		$i = 0;
		foreach ($configInfo as $key => $val) {
			$j = 0;
			$config_array[$i]["id"] = $val["id"];
			$config_array[$i]["pid"] = $val["pid"];
			$config_array[$i]["option_name"] = $val["option_name"];
			$config_array[$i]["option_type"] = $val["option_type"];
			$config_array[$i]["notes"] = $val["notes"];
			$config_array[$i]["qty_minimum"] = $val["qty_minimum"];
			$config_array[$i]["qty_maximum"] = $val["qty_maximum"];
			$config_array[$i]["upgrade"] = $val["upgrade"];
			$config_array[$i]["is_discount"] = $val["is_discount"];
			$config_array[$i]["qty_stage"] = $val["qty_stage"];
			$config_array[$i]["unit"] = $val["unit"];
			$config_array[$i]["linkage_pid"] = $val["linkage_pid"];
			$config_array[$i]["linkage_top_pid"] = $val["linkage_top_pid"];
			$sub = $val["sub"] ?? [];
			$option_sub = [];
			if (!$upgrade) {
				$bates = 0;
				$flags = false;
				$flag = $discounts[$val["pid"]] ??= getSaleProductUser($val["pid"], $uid);
				if ($flag && $flag["type"] == 1 && $val["is_discount"] == 1) {
					$bates = 1 - $flag["bates"] / 100;
					$flags = true;
				}
			} else {
				$bates = 0;
				$flags = false;
			}
			$qty_minimum = [];
			$qty_maximum = [];
			if ($val["option_type"] == 5) {
				foreach ($sub as $k => $v) {
					$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
					if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
						continue;
					}
					$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
					$version = [];
					if (!isset($option_sub[$v["option_name"]]["child"])) {
						$option_sub[$v["option_name"]]["child"] = [];
					}
					$version["id"] = $v["id"];
					$version["version"] = $v["version"];
					$version["pricing"] = $show_pricing1;
					$version["show_pricing"] = $v["version"] . $show_pricing;
					$option_sub[$v["option_name"]]["ico_url"] = $v["ico_url"];
					$option_sub[$v["option_name"]]["child"][] = $version;
					$option_sub[$v["option_name"]]["qty_stage"] = $val["qty_stage"];
				}
			} else {
				if (judgeNoc($val["option_type"])) {
					foreach ($sub as $k => $v) {
						$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
						if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
							continue;
						}
						$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
						$area = [];
						if (!isset($option_sub[$v["option_name"]])) {
							$option_sub[$v["option_name"]] = [];
						}
						$area["id"] = $v["id"];
						$area["pricing"] = $show_pricing1;
						$area["area"] = $v["area"];
						$area["area_zh"] = $v["area_zh"];
						$area["show_pricing"] = $v["area"] . $show_pricing;
						$option_sub[$v["option_name"]]["option_name"] = $v["option_name"];
						$option_sub[$v["option_name"]]["option_name_first"] = $v["option_name_first"];
						$option_sub[$v["option_name"]]["country_code"] = strtoupper($v["country_code"]);
						$option_sub[$v["option_name"]]["area"][] = $area;
						$option_sub[$v["option_name"]]["qty_stage"] = $val["qty_stage"];
					}
					$option_sub = combine($option_sub, "option_name", "area");
				} else {
					$j = 0;
					foreach ($sub as $k => $v) {
						$show_pricing1 = $this->optionCyclePrice($v["pricing"], $user_currcy_id, $cycleField, $flags, $bates);
						if ($upgrade && $billingcycle !== "free" && $show_pricing1 === null) {
							continue;
						}
						$show_pricing = $this->formatOptionPrice($show_pricing1, $prefix, $suffix);
						$qty_minimum[] = $v["qty_minimum"];
						$qty_maximum[] = $v["qty_maximum"];
						$option_sub[$j]["id"] = $v["id"];
						$option_sub[$j]["config_id"] = $v["config_id"];
						$option_sub[$j]["qty_minimum"] = $v["qty_minimum"];
						$option_sub[$j]["qty_maximum"] = $v["qty_maximum"];
						$option_sub[$j]["option_name"] = $v["option_name"];
						$option_sub[$j]["option_name_first"] = $v["option_name_first"];
						$option_sub[$j]["pricing"] = $show_pricing1;
						$option_sub[$j]["qty_stage"] = $val["qty_stage"];
						$option_sub[$j]["show_pricing"] = $v["option_name"] . $show_pricing;
						$j++;
					}
				}
			}
			if (count($qty_minimum) > 0) {
				$config_array[$i]["qty_minimum"] = min($qty_minimum);
			}
			if (count($qty_maximum) > 0) {
				$config_array[$i]["qty_maximum"] = max($qty_maximum);
			}
			$config_array[$i]["sub"] = $option_sub;
			$i++;
		}
		return $config_array;
	}
	private function optionCyclePrice(array $prices, $currencyId, ?string $cycle, bool $discount, $discountRate)
	{
		if ($cycle === null) {
			return null;
		}

		$amount = null;
		foreach ($prices as $price) {
			if ($price["currency"] == $currencyId) {
				$amount = $price[$cycle] ?? null;
			}
		}

		return $discount && $amount !== null ? bcsub($amount, bcmul($amount, $discountRate, 2), 2) : $amount;
	}

	private function formatOptionPrice($amount, string $prefix, string $suffix): string
	{
		return $amount === null ? "" : " " . $prefix . ($amount > 0 ? $amount : "0.00") . $suffix;
	}

	public static function osOptionId($productId)
	{
		return DB::table("product_config_links as links")
			->leftJoin("product_config_options as options", "links.gid", "=", "options.gid")
			->where("links.pid", $productId)
			->where("options.option_type", 5)
			->value("options.id");
	}

	public static function visibleOsOptions($configId): array
	{
		return DB::table("product_config_options_sub")
			->where("config_id", $configId)->where("hidden", 0)
			->orderBy("sort_order")->orderBy("id")
			->get(["id", "option_name"])->map(static fn ($row): array => (array) $row)->all();
	}

	/**
	 * @title 前台产品内页可配置选项显示数组
	 * @param .name:hostid desc:主机id
	 */
	public function showInfo($pid, $host_id, $currency, $billingcycle, $show_price = true)
	{
		return $this->projectHostConfiguration($pid, $host_id, $currency, $billingcycle, $show_price)["options"];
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
				if (judgeYesNo($type)) {
					$enabled = $qty == 1;
					$qty = (int) $enabled;
					$row["sub_name"] = $enabled ? "是" : "否";
					$includePrice = $show_price && $enabled;
				} elseif (judgeQuantity($type)) {
					$row["sub_name"] = (is_numeric($qty) ? $qty : 0) . $option["unit"];
				} else {
					$subName = explode("|", $suboption["option_name"]);
					$subName = ($subName[1] ?? "") ?: $suboption["option_name"];
					$parts = explode("^", $subName);
					$row["sub_name"] = $parts[1] ?? $subName;
					if (isset($parts[1]) && judgeOs($type)) {
						$row["os_group"] = $parts[0];
					} elseif (isset($parts[1]) && judgeNoc($type)) {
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
		return ["options" => changeTwoArr(toTree($configShow)), "selections" => $selections];
	}

	private function projectionSuboptions(array $configIds, array $selectedIds): array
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
	/**
	 * @title 更新产品可配置选项后台
	 * @param .name:hostid desc:主机id
	 * configoption[11]: 21
	 * configoption[12]: 23
	 */
	public function updateConfig($hostid, $configoption, $new_productid = 0, $product_info = [])
	{
		$log_desc = "";
		$pid = DB::table("host")->where("id", $hostid)->value("productid");
		if ($pid != $new_productid && $new_productid > 0) {
			$host_config_options = DB::table("host_config_options")->where("relid", $hostid)
				->get(["id", "configid", "optionid"])->map(static fn ($row): array => (array) $row)->all();
			$host_del = [];
			$config_links = DB::table("product_config_links")->where("pid", $pid)->pluck("gid")->all();
			$new_config_links = DB::table("product_config_links")->where("pid", $new_productid)->pluck("gid")->all();
			$intersect = array_intersect($config_links, $new_config_links);
			if (count($intersect) > 0) {
				$old_configoptions = DB::table("product_config_options as o")
					->leftJoin("product_config_options_sub as o_sub", "o_sub.config_id", "=", "o.id")
					->whereIn("o.gid", $intersect)->pluck("o_sub.id", "o_sub.config_id")->all();
				foreach ($host_config_options as $v) {
					if (($old_configoptions[$v["configid"]] ?? null) != $v["optionid"]) {
						$host_del[] = $v["id"];
					}
				}
			}
			if (($product_info["api_type"] ?? null) != "zjmf_api") {
				DB::table("host")->where("id", $hostid)->update(["serverid" => 0]);
			}
			$new_config = DB::table("product_config_options_sub as o_sub")
				->leftJoin("product_config_options as o", "o_sub.config_id", "=", "o.id")
				->leftJoin("product_config_links as links", "o.gid", "=", "links.gid")
				->where("links.pid", $new_productid)->orderBy("o_sub.sort_order")->orderBy("o_sub.id")
				->get([
					"o.hidden", "o.option_name", "o.qty_minimum", "o.qty_maximum", "o_sub.option_name as option_name_sub",
					"o_sub.qty_minimum as qty_minimum_sub", "o_sub.qty_maximum as qty_maximum_sub", "o_sub.id",
					"o_sub.config_id", "o.option_type", "o.is_discount", "o.is_rebate",
				])->map(static fn ($row): array => (array) $row)->all();
			$old_config = DB::table("host_config_options as h")
				->leftJoin("product_config_options as o", "o.id", "=", "h.configid")
				->leftJoin("product_config_options_sub as o_sub", "o_sub.id", "=", "h.optionid")
				->where("h.relid", $hostid)->get([
					"o.option_name", "o.qty_minimum", "o.qty_maximum", "o_sub.option_name as option_name_sub",
					"o_sub.qty_minimum as qty_minimum_sub", "o_sub.qty_maximum as qty_maximum_sub", "h.qty", "o.option_type",
				])->map(static fn ($row): array => (array) $row)->all();
			$old_con = [];
			$qty = [];
			foreach ($old_config as $v) {
				$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
				$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
				$old_con[$config] = $option;
				$qty[$config] = $v["qty"];
			}
			$new_con = [];
			$host_configoptions = [];
			$config_id = [];
			foreach ($new_config as $v) {
				$host = [];
				$config = md5($v["option_name"] . $v["qty_minimum"] . $v["qty_maximum"]);
				$option = md5($v["option_name_sub"] . $v["qty_minimum_sub"] . $v["qty_maximum_sub"]);
				if (($old_con[$config] ?? null) == $option) {
					$host["relid"] = $hostid;
					$host["configid"] = $v["config_id"];
					$host["optionid"] = $v["id"];
					$host["qty"] = $qty[$config];
					$config_id[] = $v["config_id"];
				} else {
					if (!in_array($v["config_id"], $config_id)) {
						$host["relid"] = $hostid;
						$host["configid"] = $v["config_id"];
						$host["optionid"] = $v["id"];
						$host["qty"] = 0;
						$config_id[] = $v["config_id"];
					}
				}
				if (count($host) > 0) {
					$host_configoptions[$v["config_id"]] = $host;
				}
			}
			if (count($host_del) > 0) {
				DB::table("host_config_options")->whereIn("id", $host_del)->delete();
			} else {
				DB::table("host_config_options")->where("relid", $hostid)->delete();
			}
			if (count($host_configoptions) > 0) {
				DB::table("host_config_options")->insert($host_configoptions);
			}
		} else {
			$configgroups = DB::table("products as p")->select("pcg.id", "pcg.name", "pcg.description", "p.type")
				->join("product_config_links as pcl", "pcl.pid", "=", "p.id")->join("product_config_groups as pcg", "pcg.id", "=", "pcl.gid")
				->where("p.id", $pid)->get()->map(static fn ($row): array => (array) $row)->all();
			$before_config = DB::table("host_config_options")->where("relid", $hostid)->get()->map(static fn ($row): array => (array) $row)->all();
			$host_del_ids = [];
			foreach ($before_config as $key => $val) {
				if (!isset($configoption[$val["configid"]])) {
					$host_del_ids[] = $val["id"];
				}
			}
			$host_del_ids && DB::table("host_config_options")->whereIn("id", $host_del_ids)->delete();
			$alloption = [];
			foreach ($configgroups as $ckey => $configgroup) {
				if (!empty($configgroup)) {
					$gid = $configgroup["id"];
					$options = DB::table("product_config_options")->where("gid", $gid)->get()->map(static fn ($row): array => (array) $row)->all();
					foreach ($options as $okey => $option) {
						if ($option["option_type"] == 20 && !isset($configoption[$option["id"]])) {
							continue;
						}
						if (!empty($option)) {
							$cid = $option["id"];
							$option_type = $option["option_type"];
							$option_qty_minimum = $option["qty_minimum"];
							$option_qty_maximum = $option["qty_maximum"];
							if (judgeQuantity($option_type)) {
								$config_value = $config_value_old = $configoption[$cid] ?: 0;
								$config_value = $config_value <= $option_qty_minimum ? $option_qty_minimum : $config_value;
								$config_value = $option_qty_maximum <= $config_value ? $option_qty_maximum : $config_value;
								$suboptions = (array) DB::table("product_config_options_sub")->where("qty_minimum", "<=", $config_value)->where("qty_maximum", ">=", $config_value)->where("config_id", $cid)->orderBy("sort_order", "asc")->orderBy("id", "asc")->first();
								if (!empty($suboptions)) {
									$suboptions_id = $suboptions["id"];
									$this->saveHostConfig($hostid, $cid, $suboptions_id, $config_value_old);
								} else {
									continue;
								}
							} else {
								if (judgeYesNo($option_type)) {
									$config_value = $configoption[$cid] ?: 0;
									if (!empty($config_value)) {
										$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
										if (!empty($suboptions)) {
											$suboptions_id = $suboptions["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 1);
										} else {
											continue;
										}
									} else {
										DB::table("host_config_options")->where("relid", $hostid)->where("configid", $cid)->delete();
										continue;
									}
								} else {
									$config_value = $configoption[$cid] ?: 0;
									if (!empty($config_value)) {
										$exists_data = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->where("id", $config_value)->first();
										if (!empty($exists_data)) {
											$suboptions_id = $exists_data["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
										} else {
											$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
											if (!empty($suboptions)) {
												$suboptions_id = $suboptions["id"];
												$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
											} else {
												continue;
											}
										}
									} else {
										$suboptions = (array) DB::table("product_config_options_sub")->where("config_id", "=", $cid)->first();
										if (!empty($suboptions)) {
											$suboptions_id = $suboptions["id"];
											$this->saveHostConfig($hostid, $cid, $suboptions_id, 0);
										} else {
											continue;
										}
									}
								}
							}
						}
					}
				}
			}
		}
		return ["status" => 200, "log_desc" => $log_desc];
	}
	private function saveHostConfig($hostid, $cid, $suboptions_id, $qty = 0)
	{
		$selection = DB::table("host_config_options")->where("relid", $hostid)->where("configid", $cid);
		if ($selection->exists()) {
			$selection->update(["optionid" => $suboptions_id, "qty" => $qty]);
		} else {
			$idata = ["relid" => $hostid, "configid" => $cid, "optionid" => $suboptions_id, "qty" => $qty];
			DB::table("host_config_options")->insert($idata);
		}
	}
	public function setHostid($host_id)
	{
		$this->host_id = $host_id;
	}
	public function getOs($configid, $subid)
	{
		$data = ["os" => "", "os_url" => ""];
		$type = DB::table("product_config_options")->where("id", $configid)->value("option_type");
		if (!judgeOs($type)) {
			return $data;
		}
		$name = DB::table("product_config_options_sub")->where("id", $subid)->value("option_name");
		$replace = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "."];
		$names = explode("|", (string) $name);
		$name = ($names[1] ?? "") ?: $name;
		$parts = explode("^", (string) $name);
		if (!empty($parts[1])) {
			$os = $parts[1];
			$os_url = str_replace($replace, "", $parts[0]);
		} else {
			$os_url = "";
			$os = $name;
		}
		return $data = ["os" => $os, "os_url" => $os_url];
	}
	public function getLinkAgeList($req)
	{
		$cid = intval($req->cid);
		$all_linkage = DB::table("product_config_options")->where("id", $cid)->where("linkage_pid", 0);
		if ($req->sub_id) {
			$sub_data = DB::table("product_config_options_sub")->where("id", $req->sub_id)->value("linkage_level");
			if ($sub_data) {
				$sub_data_arr = explode("-", $sub_data);
				unset($sub_data_arr[0]);
				$config_id = DB::table("product_config_options_sub")->whereIn("id", $sub_data_arr)->orWhereIn("linkage_pid", $sub_data_arr)->pluck("config_id")->all();
				$all_linkage->orWhereIn("id", $config_id);
			}
		}
		$all_linkage = $all_linkage->get()->map(static fn ($row): array => (array) $row)->all();
		if (!$all_linkage) {
			return [];
		}
		$all_linkage = array_column($all_linkage, null, "id");
		$all_linkage_ids = array_column($all_linkage, "id");
		foreach ($all_linkage as $k => $v) {
			$all_linkage[$k]["sub_son"] = [];
		}
		$linkage_sub = DB::table("product_config_options_sub")->whereIn("config_id", $all_linkage_ids)->orderBy("sort_order", "asc")->cursor();
		foreach ($linkage_sub as $val) {
			$val = (array) $val;
			$val["disabled"] = false;
			if (isset($all_linkage[$val["config_id"]])) {
				$all_linkage[$val["config_id"]]["sub_son"][] = $val;
			}
		}
		unset($linkage_sub);
		return $all_linkage;
	}
	public function setLinkAgeListDefaultVal($list, $param)
	{
		if (!$list || !$param) {
			return $list;
		}
		$check_data = (array) DB::table("product_config_options")->where("id", $param["cid"])->first();
		if ($check_data && $check_data["linkage_pid"] != 0) {
			$check_data = (array) DB::table("product_config_options")->where("id", $check_data["linkage_top_pid"])->first();
		}
		if (!$check_data) {
			return $list;
		}
		if (!isset($param["sub_id"])) {
			$param["sub_id"] = $this->getSubId($list);
		}
		$sub_data_val = DB::table("product_config_options_sub")->where("id", $param["sub_id"])->value("linkage_level");
		$sub_data_val_arr = explode("-", $sub_data_val);
		$tree_data = $this->getTree($list);
		$data = $this->changeTwoArr($tree_data, "son", $sub_data_val_arr);
		return $data;
	}
	public function getSubId(&$list)
	{
		$sub_id = 0;
		foreach ($list as $key => &$val) {
			if (!isset($val["sub_son"]) || empty($val["sub_son"])) {
				continue;
			}
			if ($val["linkage_pid"] == 0) {
				return $val["sub_son"][0]["id"];
			}
		}
		return $sub_id;
	}
	public function getTree($data, $son = "son")
	{
		if (empty($data)) {
			return [];
		}
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($_data as $key => $val) {
			if (isset($_data[$val["linkage_pid"]])) {
				$_data[$val["linkage_pid"]][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}
	private function changeTwoArr($tree, $children = "son", $arr = [], $i = 1, $sub_pid = 0)
	{
		$imparr = [];
		foreach ($tree as $w) {
			if (isset($arr[$i])) {
				$w["checkSubId"] = $arr[$i];
			} else {
				$arr[] = $w["sub_son"][0]["id"] ?? 0;
				$w["checkSubId"] = $w["sub_son"][0]["id"] ?? 0;
				unset($w[$children]);
			}
			foreach ($w["sub_son"] as $sub_k => $sub_v) {
				if ($sub_v["linkage_pid"] != $sub_pid) {
					unset($w["sub_son"][$sub_k]);
				}
			}
			if (isset($w[$children])) {
				$t = $w[$children];
				unset($w[$children]);
				$imparr[] = $w;
				if (is_array($t)) {
					$imparr = array_merge($imparr, $this->changeTwoArr($t, $children, $arr, ++$i, $w["checkSubId"]));
				}
			} else {
				$imparr[] = $w;
			}
		}
		return $imparr;
	}
	public function webGetLinkAgeList($req)
	{
		$subId = $req->param("sub_id") ?? $this->webGetSubId($req);
		return $this->webLinkageList((int) $req->cid, (int) $subId);
	}

	private function webLinkageList(int $cid, int $subId): array
	{
		$all_linkage = DB::table("product_config_options")->where("id", $cid)->where("linkage_pid", 0);
		$sub_data = DB::table("product_config_options_sub")->where("id", $subId)->value("linkage_level");
		if ($sub_data) {
			$sub_data = explode("-", $sub_data);
			unset($sub_data[0]);
			$config_id = DB::table("product_config_options_sub")->whereIn("id", $sub_data)->orWhereIn("linkage_top_pid", $sub_data)->pluck("config_id")->all();
			if (!!array_unique($config_id)) {
				$all_linkage->orWhereIn("id", array_unique($config_id));
			}
		}
		$all_linkage = $all_linkage->get()->map(static fn ($row): array => (array) $row)->all();
		if (!$all_linkage) {
			return [];
		}
		$all_linkage = array_column($all_linkage, null, "id");
		$all_linkage_ids = array_column($all_linkage, "id");
		foreach ($all_linkage as $k => $v) {
			$all_linkage[$k]["sub_son"] = [];
		}
		$linkage_sub = DB::table("product_config_options_sub")->whereIn("config_id", $all_linkage_ids)->orderBy("sort_order", "asc")->cursor();
		foreach ($linkage_sub as $val) {
			$val = (array) $val;
			if (isset($all_linkage[$val["config_id"]])) {
				$all_linkage[$val["config_id"]]["sub_son"][] = $val;
			}
		}
		unset($linkage_sub);
		return $all_linkage;
	}
	public function webSetLinkAgeListDefaultVal($list, $req)
	{
		if (!$list || !$req->cid) {
			return $list;
		}
		return $this->webLinkageDefaults($list, (int) $req->cid, (int) ($req->sub_id ?: $this->webGetSubId($req)));
	}

	public function projectWebLinkageSelection(int $cid, int $subId): array
	{
		$subId = $subId ?: $this->firstWebSubId($cid);
		return $this->webLinkageDefaults($this->webLinkageList($cid, $subId), $cid, $subId);
	}

	/**
	 * Load the same default selections as webGetLinkAgeList/webSetLinkAgeListDefaultVal for a catalogue.
	 */
	public function loadWebLinkageSelections(array $roots, mixed $selection): array
	{
		$rootSubs = DB::table("product_config_options_sub")->whereIn("config_id", array_keys($roots));
		if ($selection !== null) {
			$rootSubs->orWhere("id", (int) $selection);
		}
		$firstSubIds = $levels = [];
		foreach ($rootSubs->orderBy("sort_order")->orderBy("id")->get() as $sub) {
			$firstSubIds[$sub->config_id] ??= $sub->id;
			$levels[$sub->id] = explode("-", (string) $sub->linkage_level);
		}

		$filteredPaths = $defaultPaths = $pathOwners = [];
		foreach ($roots as $id => $root) {
			$firstSubId = $firstSubIds[$id] ?? 0;
			$filteredPaths[$id] = array_slice($levels[(int) ($selection ?? $firstSubId)] ?? [], 1);
			$defaultPaths[$id] = $levels[(int) ($selection ?: $firstSubId)] ?? [""];
			foreach ($filteredPaths[$id] as $subId) {
				$pathOwners[$subId][] = $id;
			}
		}

		$optionIdsByRoot = [];
		$optionQuery = DB::table("product_config_options_sub")->whereIn("config_id", array_keys($roots));
		if ($pathOwners) {
			$pathIds = array_keys($pathOwners);
			$linkedSubs = DB::table("product_config_options_sub")->whereIn("id", $pathIds)
				->orWhereIn("linkage_top_pid", $pathIds)->select("config_id");
			$optionQuery->orWhereIn("config_id", $linkedSubs);
		}

		$subOptions = $optionsByParent = $optionBySub = [];
		$subs = DB::table("product_config_options_sub as sub")
			->join("product_config_options as option", "option.id", "=", "sub.config_id")
			->whereIn("sub.config_id", $optionQuery->select("config_id"))
			->orderBy("sub.sort_order")->orderBy("sub.id")
			->get(["sub.*", "option.linkage_pid as option_linkage_pid"]);
		$options = $roots;
		foreach ($subs as $sub) {
			$options[$sub->config_id] ??= ["id" => $sub->config_id, "linkage_pid" => $sub->option_linkage_pid];
			foreach ([$sub->id, $sub->linkage_top_pid] as $pathId) {
				foreach ($pathOwners[$pathId] ?? [] as $rootId) {
					$optionIdsByRoot[$rootId][$sub->config_id] = true;
				}
			}
			$optionsByParent[$sub->linkage_pid][$sub->config_id] = true;
			$optionBySub[$sub->id] = $sub->config_id;
			unset($sub->option_linkage_pid);
			$subOptions[$sub->config_id][] = (array) $sub;
		}

		$selections = [];
		foreach ($roots as $id => $root) {
			$list = [];
			$ids = ($optionIdsByRoot[$id] ?? []) + [$id => true];
			foreach (array_intersect_key($options, $ids) as $optionId => $option) {
				$option["sub_son"] = $subOptions[$optionId] ?? [];
				$list[$optionId] = $option;
			}
			ksort($list);
			$selections[$id] = $this->webChangeTwoArr(
				$this->getTree($list), $defaultPaths[$id],
				static fn ($subId) => $optionBySub[$subId] ?? null,
				static fn ($subId) => array_keys($optionsByParent[$subId] ?? [])
			);
		}

		return $selections;
	}

	private function webLinkageDefaults(array $list, int $cid, int $subId): array
	{
		if (!$list) {
			return [];
		}
		$check_data = (array) DB::table("product_config_options")->where("id", $cid)->first();
		if ($check_data && $check_data["linkage_pid"] != 0) {
			$check_data = (array) DB::table("product_config_options")->where("id", $check_data["linkage_top_pid"])->first();
		}
		if (!$check_data) {
			return $list;
		}
		$sub_data_val = DB::table("product_config_options_sub")->where("id", $subId)->value("linkage_level");
		$sub_data_val_arr = explode("-", (string) $sub_data_val);
		return $this->webChangeTwoArr(
			$this->getTree($list), $sub_data_val_arr,
			static fn ($id) => DB::table("product_config_options_sub")->where("id", $id)->value("config_id"),
			static fn ($parent) => DB::table("product_config_options_sub")->where("linkage_pid", $parent)->pluck("config_id")->all()
		);
	}
	public function webGetSubId($req)
	{
		return $this->firstWebSubId((int) $req->cid);
	}

	private function firstWebSubId(int $cid): int
	{
		return (int) DB::table("product_config_options_sub")->where("config_id", $cid)->orderBy("sort_order", "asc")->value("id");
	}
	private function webChangeTwoArr(array $tree, array $path, callable $optionBySub, callable $optionsByParent, int $i = 1, int $subPid = 0): array
	{
		if (isset($path[$i])) {
			$configId = $optionBySub($path[$i]);
			$tree = array_column($tree, null, "id");
			$tree = isset($tree[$configId]) ? [$tree[$configId]] : [];
		} elseif ($i > 1) {
			$allowed = $optionsByParent($path[$i - 1]);
			$tree = array_values(array_filter($tree, static fn ($option) => in_array($option["id"], $allowed)));
			$tree = array_slice($tree, 0, 1);
		}
		$result = [];
		foreach ($tree as $option) {
			$path[$i] ??= $option["sub_son"][0]["id"] ?? 0;
			$option["checkSubId"] = $path[$i];
			$option["sub_son"] = array_filter($option["sub_son"], static fn ($sub) => $sub["linkage_pid"] == $subPid);
			$children = $option["son"] ?? [];
			unset($option["son"]);
			$result[] = $option;
			if ($children) {
				array_push($result, ...$this->webChangeTwoArr($children, $path, $optionBySub, $optionsByParent, ++$i, (int) $option["checkSubId"]));
			}
		}
		return $result;
	}
	public function openAPIconfig($pid, $admin = false)
	{
		return $this->getConfigInfo($pid, $admin);
	}
}
