<?php

namespace App\Services\Admin;

use App\Services\Logic\Menu;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class AdminNavigationTree
{
	public function packData($model, $data, array $navTypes)
	{
		if ($model === []) {
			return [];
		}
		$result = [];
		$displayNav = app(Menu::class)->getDisplayNav();
		$edition = getEdition();
		foreach ($model as $val) {
			if (!isset($data[$val["id"]])) {
				continue;
			}
			$val["is_display"] = 0;
			$val["other_name"] = "";
			if (in_array($val["id"], $displayNav)) {
				$val["is_display"] = 1;
				$val["other_name"] = "(该功能已停用)";
			}
			if (!$edition && isset($val["orderFuc"])) {
				$val["orderFuc"] = 0;
			}
			$val["nav_type_name"] = $navTypes[$val["nav_type"]] ?? "其他";
			$val["url"] = htmlspecialchars_decode((string) ($data[$val["id"]]["url"] ?? ""));
			$result[] = $val;
		}
		return $this->getTree($result);
	}

	public function webPackData($model, $data, array $navTypes)
	{
		$catalogue = $this->webCatalogue($model, $data);
		$result = [];
		foreach ($model as $val) {
			if (!isset($data[$val["id"]])) {
				continue;
			}
			switch ($val["nav_type"]) {
				case 1:
					$val["son"] = [];
					foreach ($catalogue["first"][$catalogue["keys"][$val["id"]]] ?? [] as $first) {
						$groups = array_filter($catalogue["groups"]["top"] ?? [], static fn ($group) => $group["gid"] == $first["id"]);
						$val["son"][] = ["id" => "0-" . $first["id"], "name" => $first["name"], "nav_type_name" => "一级分组", "is_display" => 1,
							"son" => $this->getGroupsData($groups, $catalogue["products"], true)];
					}
					break;
				case 2:
					$val["son"] = $this->getGroupsData($catalogue["groups"][$catalogue["keys"][$val["id"]]] ?? [], $catalogue["products"]);
					break;
			}
			$val["nav_type_name"] = $navTypes[$val["nav_type"]] ?? "其他";
			$result[] = $val;
		}
		return $this->getTree($result);
	}

	public function decodeArray($value): array
	{
		if (is_string($value) && $value !== "") {
			$value = json_decode($value, true);
		}

		return is_array($value) ? $value : [];
	}

	public function languageForStorage($value): string
	{
		$lang = $this->decodeArray($value);

		return $lang ? json_encode($lang, JSON_THROW_ON_ERROR) : "";
	}

	public function parseIds($value): array
	{
		$ids = is_array($value) ? $value : explode(",", is_scalar($value) ? (string) $value : "");

		return array_values(array_filter($ids, static fn ($id) => (is_int($id) || is_string($id)) && $id !== ""));
	}

	public function relatedIdsForStorage($value): string
	{
		return implode(",", $this->parseIds($value));
	}

	public function indexNodes(array $tree): array
	{
		$result = [];
		foreach ($tree as $node) {
			if (!is_array($node)) {
				continue;
			}
			if (isset($node["id"]) && (is_int($node["id"]) || is_string($node["id"]))) {
				$result[$node["id"]] = $node;
			}
			if (is_array($node["son"] ?? null)) {
				$result += $this->indexNodes($node["son"]);
			}
		}

		return $result;
	}

	public function navigationRows(array $tree): array
	{
		$ids = array_filter(array_keys($this->indexNodes($tree)), static fn ($id) => ctype_digit((string) $id));
		if ($ids === []) {
			return [];
		}

		return array_column(ThinkDbBridge::name("nav")->where("plugin", "")->whereIn("id", $ids)->select()->toArray(), null, "id");
	}

	public function changeTwoArr(array $tree, array $rows, int $menuType, array $previous = [], int|string|null $parent = null, int &$order = 0): array
	{
		$result = [];
		foreach ($tree as $node) {
			if (!is_array($node)) {
				continue;
			}
			$id = $node["id"] ?? 0;
			if (!is_int($id) && !is_string($id)) {
				$id = 0;
			}
			$children = $node["son"] ?? [];
			$pid = $parent ?? ($node["pid"] ?? 0);
			$row = $rows[$id] ?? [];
			$url = $node["url"] ?? ($menuType === 1 ? ($row["url"] ?? null) : null);
			$node += $previous[$id] ?? [];
			unset($node["son"]);
			$node["id"] = $id;
			$node["name"] ??= $row["name"] ?? "";
			$node["pid"] = $pid;
			$node["order"] = $order++;
			$node["fa_icon"] ??= $row["fa_icon"] ?? "";
			$node["relid"] ??= $row["relid"] ?? "";
			$node["menu_type"] = (int) (($node["menu_type"] ?? 0) ?: ($row["menu_type"] ?? $menuType));
			$navType = $node["nav_type"] ?? "";
			$node["nav_type"] = (int) ($navType === "" ? ($row["nav_type"] ?? 0) : $navType);
			$webGroup = in_array($menuType, [2, 3], true) && in_array($node["nav_type"], [1, 2], true);
			if ($node["nav_type"] === 2 && $menuType === 1) {
				// The client product editor reads a comma-separated list.
				$node["relid"] = $this->relatedIdsForStorage($node["relid"]);
			} elseif ($webGroup) {
				// The website product editor binds its multi-select to an array.
				$node["relid"] = array_map("strval", $this->parseIds($node["relid"]));
				$node["custom"] ??= "all";
			}
			$node["url"] = htmlspecialchars_decode((string) ($url ?? $node["url"] ?? $row["url"] ?? ""));
			$node["lang"] = $this->decodeArray($node["lang"] ?? $row["lang"] ?? "") ?: null;
			$node["muti"] = ($node["muti"] ?? $node["lang"]) ? 1 : 0;
			$result[] = $node;

			// Website product groups display generated children that are not saved navigation nodes.
			if ($webGroup) {
				continue;
			}
			if (is_array($children) && $children !== []) {
				$result = array_merge($result, $this->changeTwoArr($children, $rows, $menuType, $previous, $id, $order));
			}
		}

		return $result;
	}

	public function getTree($data, $son = "son")
	{
		if (empty($data)) {
			return [];
		}
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($_data as $key => $val) {
			if (($parent = $val["pid"] ?? 0) != $key && isset($_data[$parent])) {
				$_data[$parent][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}

	private function webCatalogue(array $model, array $data): array
	{
		$firstSelections = $groupSelections = $keys = [];
		foreach ($model as $node) {
			if (!isset($data[$node["id"]])) {
				continue;
			}
			$where = ($node["custom"] ?? "all") == "all" ? null : ["id", $this->parseIds($node["relid"] ?? [])];
			$keys[$node["id"]] = json_encode($where);
			if ($node["nav_type"] === 1) {
				$firstSelections[json_encode($where)] = $where;
			} elseif ($node["nav_type"] === 2) {
				$groupSelections[json_encode($where)] = $where;
			}
		}
		$first = $this->webCatalogueRows("product_first_groups", $firstSelections, ["id", "name", "order"]);
		$parentIds = array_unique(array_column(array_merge(...array_values($first)), "id"));
		if ($parentIds !== []) {
			$groupSelections["top"] = ["gid", $parentIds];
		}
		$groups = $this->webCatalogueRows("product_groups", $groupSelections, ["id", "gid", "name"]);
		$groupIds = array_unique(array_column(array_merge(...array_values($groups)), "id"));
		$products = $groupIds === [] ? [] : DB::table("products")->whereIn("gid", $groupIds)
			->get(["id", "gid", "name", "type"])->groupBy("gid")->all();
		return ["first" => $first, "groups" => $groups, "products" => $products, "keys" => $keys];
	}

	private function webCatalogueRows(string $table, array $selections, array $fields): array
	{
		$batch = null;
		foreach ($selections as $key => $where) {
			$query = DB::table($table)->select($fields)->selectRaw("? AS nav_selection", [$key]);
			if ($where !== null) {
				$query->whereIn($where[0], $where[1]);
			}
			// Keep each distinct selection's native row order, including MyISAM ID ranges.
			$batch = $batch === null ? $query : $batch->unionAll($query);
		}
		$result = [];
		foreach ($batch?->get() ?? [] as $row) {
			$key = $row->nav_selection;
			unset($row->nav_selection);
			$result[$key][] = (array) $row;
		}
		return $result;
	}

	private function getGroupsData(array $groups, array $products, bool $url = false)
	{
		return array_values(array_map(static function ($group) use ($products, $url): array {
			$node = ["id" => $group["gid"] . "-" . $group["id"], "name" => $group["name"], "nav_type_name" => "商品分组", "is_display" => 1];
			$children = $products[$group["id"]] ?? collect();
			if ($url) {
				$template = config("product_type_web_tpl", [])[$children->first()->type ?? ""] ?? "";
				$node["url"] = $template . ($template ? ".html" : "");
			} else {
				$node["son"] = $children->map(static fn ($product) => ["id" => "0-" . $product->gid . "-" . $product->id,
					"name" => $product->name, "nav_type_name" => "商品", "is_display" => 1, "son" => []])->all();
			}
			return $node;
		}, $groups));
	}
}
