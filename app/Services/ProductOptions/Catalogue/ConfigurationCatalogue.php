<?php

namespace App\Services\ProductOptions\Catalogue;

use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;
use App\Services\Logic\Pricing;

final class ConfigurationCatalogue
{
    public function __construct(private readonly ConfigurationContext $context) {}

    /** Preserve hidden conditions and all child types in the order returned by the database. */
    public function configurationLinks(array $optionIds): array
    {
        $decodeSubIds = static fn ($value) => json_decode((string) $value, true);
        $links = ThinkDbBridge::name('product_config_options_links')->whereIn('config_id', $optionIds)
            ->where('type', 'condition')->where('relation_id', 0)->withAttr('sub_id', $decodeSubIds)->select()->toArray();
        if (!$links) {
            return [];
        }

        $byCondition = [];
        foreach (ThinkDbBridge::name('product_config_options_links')->whereIn('relation_id', array_column($links, 'id'))
            ->withAttr('sub_id', $decodeSubIds)->select() as $result) {
            $byCondition[$result['relation_id']][] = $result;
        }
        foreach ($links as $index => $link) {
            $links[$index]['result'] = $byCondition[$link['id']] ?? [];
        }

        return $links;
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
				$columns = $this->context->config("price_type")[$cycle] ?? [];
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
	public function projectCatalogSuboption(array $suboption, $type): array
	{
		$name = $suboption["option_name"];
		$nameParts = explode("|", (string) $name);
		$originalName = $suboption["option_name"] = ($nameParts[1] ?? "") ?: $name;
		$suboption["option_name_first"] = !empty($nameParts[1]) ? $nameParts[0] : $name;
		$parts = explode("^", (string) $suboption["option_name"]);
		if ($this->context->judgeOs($type)) {
			$os = str_replace(str_split("0123456789."), "", !empty($parts[1]) ? $parts[0] : (string) $originalName);
			$suboption["option_name"] = !empty($parts[1]) ? $os : "os";
			$os = strtolower(trim($os));
			$icons = ["windows" => 1, "centos" => 2, "ubuntu" => 3, "debian" => 4, "esxi" => 5, "xenserver" => 6, "freebsd" => 7, "fedora" => 8];
			$suboption["version"] = ($parts[1] ?? "") ?: $originalName;
			$suboption["ico_url"] = $this->context->iconRoot() . ($icons[$os] ?? 9) . "." . $this->context->iconExtension();
			$suboption["system"] = $os;
		} elseif ($this->context->judgeNoc($type)) {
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
	public function getOs($configid, $subid)
	{
		$data = ["os" => "", "os_url" => ""];
		$type = DB::table("product_config_options")->where("id", $configid)->value("option_type");
		if (!$this->context->judgeOs($type)) {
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
}
