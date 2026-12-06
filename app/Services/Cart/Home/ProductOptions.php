<?php

namespace App\Services\Cart\Home;

final class ProductOptions
{
    public function __construct(private readonly HomeCartContext $context) {}

	public function getOptions($pid, $currencyid, $admin = false, $cycle = "")
	{
		if ($cycle !== "") {
			$cycle = \App\Services\Orders\AdminOrderBilling::normalizeCycle($cycle);
			if ($cycle === null) {
				return [];
			}
		}
		$columns = $cycle === "" ? [] : (config("price_type")[$cycle] ?? []);
		if ($cycle !== "" && $cycle !== "free" && !isset($columns[0], $columns[1])) {
			return [];
		}
		$configgroups = \App\Support\ThinkDbBridge::name("products")->alias("p")->field("pcg.id,pcg.name,pcg.description")->join("product_config_links pcl", "pcl.pid = p.id")->join("product_config_groups pcg", "pcg.id = pcl.gid")->where("p.id", $pid)->select()->toArray();
		$optionsByGroup = [];
		$suboptionsByConfig = [];
		$prices = [];
		$groupIds = array_column($configgroups, "id");
		if ($groupIds !== []) {
			$options = \App\Support\ThinkDbBridge::name("product_config_options")->whereIn("gid", $groupIds)
				->order("order asc")->order("id ASC");
			if ($cycle !== "") {
				$options->where("hidden", 0);
			}
			$options = $options->select()->toArray();
			foreach ($options as $option) {
				$optionsByGroup[$option["gid"]][] = $option;
			}
			if ($options !== []) {
				$suboptions = \App\Support\ThinkDbBridge::name("product_config_options_sub")
					->whereIn("config_id", array_column($options, "id"))->order("sort_order ASC")->order("id ASC");
				if ($cycle !== "") {
					$suboptions->where("hidden", 0);
				}
				foreach ($suboptions->select()->toArray() as $suboption) {
					$suboptionsByConfig[$suboption["config_id"]][] = $suboption;
				}
				$subIds = [];
				foreach ($options as $option) {
					if ($option["option_type"] == 3) {
						$suboptionsByConfig[$option["id"]] = array_slice($suboptionsByConfig[$option["id"]] ?? [], 0, 1);
					}
					array_push($subIds, ...array_column($suboptionsByConfig[$option["id"]] ?? [], "id"));
				}
				if ($cycle !== "free" && $subIds !== []) {
					foreach (\App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")
						->whereIn("relid", $subIds)->where("currency", $currencyid)->order("id DESC")->select()->toArray() as $price) {
						$prices[$price["relid"]] ??= $price;
					}
				}
			}
		}
		$alloption = [];
		foreach ($configgroups as $ckey => $configgroup) {
			if (!empty($configgroup)) {
				$gid = $configgroup["id"];
				$options = $optionsByGroup[$gid] ?? [];
				foreach ($options as $okey => $option) {
					if (!empty($option) && ($cycle === "" || empty($option["hidden"]))) {
						$cid = $option["id"];
						$option["option_name"] = $this->optionDisplayName($option["option_name"]);
						$suboptions = $suboptionsByConfig[$cid] ?? [];
						if (in_array(strtolower($option["option_name"]), $this->context->allowSystem) || $option["option_type"] == 5) {
							unset($option["qty_minimum"]);
							unset($option["qty_maximum"]);
							unset($option["order"]);
							unset($option["hidden"]);
							$option["child"] = [];
							foreach ($suboptions as $subkey => $suboption) {
								if (!empty($suboption)) {
									$subid = $suboption["id"];
									$pricing = $this->optionPricing($subid, $currencyid, $cycle, $columns, $prices);
									if ($pricing !== null) {
										$replace = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, "."];
										$original_name = $suboption["option_name"] = $this->optionDisplayName($suboption["option_name"]);
										$osParts = explode("^", $original_name);
										$version = $osParts[1] ?? "";
										if ($version) {
											$os = $osParts[0];
											$os = str_replace($replace, "", $os);
											$suboption["option_name"] = $os;
										} else {
											$os = $suboption["option_name"];
											$os = str_replace($replace, "", $os);
											$suboption["option_name"] = "os";
										}
										$os = strtolower(trim($os));
										$icoName = getOsSvg($os) ?: 9;
										${$subkey} = base64EncodeImage($this->context->osIco . $icoName . "." . $this->context->ext);
										$suboption["version"] = $version ?: $original_name;
										unset($suboption["qty_minimum"]);
										unset($suboption["qty_maximum"]);
										unset($suboption["sort_order"]);
										unset($suboption["hidden"]);
										unset($suboption["config_id"]);
										unset($suboption["option_name"]);
										$suboption["child"][$currencyid] = $pricing;
										if (!isset($option["child"][strtolower(trim($os))]["child"])) {
											$option["child"][strtolower(trim($os))]["child"] = [];
										}
										$option["child"][strtolower(trim($os))]["ico_url"] = ${$subkey};
										$option["child"][strtolower(trim($os))]["system"] = strtolower(trim($os));
										array_push($option["child"][strtolower(trim($os))]["child"], $suboption);
									}
								}
							}
						} else {
							if (judgeNoc($option["option_type"])) {
								foreach ($suboptions as $subkey => $suboption) {
									if (!empty($suboption)) {
										$subid = $suboption["id"];
										$nameParts = explode("^", $this->optionDisplayName($suboption["option_name"]));
										if (!empty($nameParts[2])) {
											$suboption["country_code"] = $nameParts[0];
											$suboption["option_name"] = $nameParts[1];
											$suboption["area"] = $nameParts[2];
											$suboption["area_zh"] = $nameParts[2];
										} elseif (!empty($nameParts[1])) {
											$suboption["country_code"] = $nameParts[0];
											$suboption["option_name"] = $nameParts[1];
											$suboption["area"] = "";
											$suboption["area_zh"] = "";
										} else {
											$suboption["country_code"] = "";
											$suboption["option_name"] = "";
											$suboption["area"] = "";
											$suboption["area_zh"] = "";
										}
										$pricing = $this->optionPricing($subid, $currencyid, $cycle, $columns, $prices);
										if ($pricing !== null) {
											$suboption["child"][$currencyid] = $pricing;
											if (!isset($option["child"][$suboption["option_name"]]["area"])) {
												$option["child"][$suboption["option_name"]]["area"] = [];
											}
											$option["child"][$suboption["option_name"]]["country_code"] = $suboption["country_code"];
											array_push($option["child"][$suboption["option_name"]]["area"], $suboption);
										}
									}
								}
							} else {
								foreach ($suboptions as $subkey => $suboption) {
									if (!empty($suboption)) {
										$subid = $suboption["id"];
										$suboption["option_name"] = $this->optionDisplayName($suboption["option_name"]);
										$pricing = $this->optionPricing($subid, $currencyid, $cycle, $columns, $prices);
										if ($pricing !== null) {
											$suboption["child"][$currencyid] = $pricing;
											$option["child"][] = $suboption;
										}
									}
								}
							}
						}
						$option["sub"] = $option["child"] ?? null;
						array_push($alloption, $option);
					}
				}
			}
		}
		$alloption = $this->context->handleLinkAgeLevel($alloption);
		$alloption = $this->context->handleTreeArr($alloption);
		return $alloption;
	}

	public function optionPricing($subId, $currencyId, $cycle, array $columns, ?array $preloadedPrices = null): ?array
	{
		if ($cycle === "free") {
			return ["fee" => "0.00", "setupfee" => "0.00"];
		}
		$price = $preloadedPrices === null
			? \App\Support\ThinkDbBridge::name("pricing")->where("type", "configoptions")
				->where("relid", $subId)->where("currency", $currencyId)->order("id DESC")->find()
			: ($preloadedPrices[$subId] ?? null);
		if ($price === null || $columns === []) {
			return $price;
		}
		$fee = $price[$columns[0]] ?? null;
		if (!is_numeric($fee) || $fee < 0) {
			return null;
		}
		return ["fee" => $fee, "setupfee" => $price[$columns[1]] ?? "0.00"];
	}

	public function optionDisplayName(string $name): string
	{
		$parts = explode("|", $name);
		return ($parts[1] ?? "") ?: $name;
	}
}
