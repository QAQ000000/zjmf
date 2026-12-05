<?php

namespace App\Services\ProductOptions\Catalogue;

use Illuminate\Support\Facades\DB;

final class LinkageSelections
{
    public function __construct(private readonly ConfigurationContext $context) {}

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
			$param["sub_id"] = $this->context->options->getSubId($list);
		}
		$sub_data_val = DB::table("product_config_options_sub")->where("id", $param["sub_id"])->value("linkage_level");
		$sub_data_val_arr = explode("-", $sub_data_val);
		$tree_data = $this->context->options->getTree($list);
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
	public function changeTwoArr($tree, $children = "son", $arr = [], $i = 1, $sub_pid = 0)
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
		$subId = $req->param("sub_id") ?? $this->context->options->webGetSubId($req);
		return $this->webLinkageList((int) $req->cid, (int) $subId);
	}
	public function webLinkageList(int $cid, int $subId): array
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
		return $this->webLinkageDefaults($list, (int) $req->cid, (int) ($req->sub_id ?: $this->context->options->webGetSubId($req)));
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
				$this->context->options->getTree($list), $defaultPaths[$id],
				static fn ($subId) => $optionBySub[$subId] ?? null,
				static fn ($subId) => array_keys($optionsByParent[$subId] ?? [])
			);
		}

		return $selections;
	}
	public function webLinkageDefaults(array $list, int $cid, int $subId): array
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
			$this->context->options->getTree($list), $sub_data_val_arr,
			static fn ($id) => DB::table("product_config_options_sub")->where("id", $id)->value("config_id"),
			static fn ($parent) => DB::table("product_config_options_sub")->where("linkage_pid", $parent)->pluck("config_id")->all()
		);
	}
	public function webGetSubId($req)
	{
		return $this->firstWebSubId((int) $req->cid);
	}
	public function firstWebSubId(int $cid): int
	{
		return (int) DB::table("product_config_options_sub")->where("config_id", $cid)->orderBy("sort_order", "asc")->value("id");
	}
	public function webChangeTwoArr(array $tree, array $path, callable $optionBySub, callable $optionsByParent, int $i = 1, int $subPid = 0): array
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
}
