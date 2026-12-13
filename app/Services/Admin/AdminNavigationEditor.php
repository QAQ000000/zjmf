<?php

namespace App\Services\Admin;

use App\Services\Theme\ThemeSelection;
use App\Support\ThinkDbBridge;

final class AdminNavigationEditor
{
	private const SERVICE_NAME = "service";
	private const ORDER_FUC = "cart";

	public function __construct(private readonly AdminNavigationTree $tree)
	{
	}

	public function saveNavList(string $menuTable, array $param, bool $web)
	{
		return ThinkDbBridge::transaction(function () use ($menuTable, $param, $web) {
			$menu = $this->setNavListCheck($menuTable, $param);
			if (!is_array($param["nav_list"] ?? null)) {
				throw new \think\Exception("参数错误");
			}
			if ($web) {
				$this->delWebCustomMenu($param);
			} else {
				$this->delCustomProMenu($param);
			}
			$tree = $param["nav_list"];
			$type = (int) $menu["type"];
			$rows = $this->tree->navigationRows($tree);
			$previous = $this->tree->indexNodes($this->tree->decodeArray($menu["nav_list"] ?? ""));
			$navList = $this->tree->changeTwoArr($tree, $rows, $type, $previous);

			$missing = [];
			foreach ($navList as $node) {
				if (!isset($rows[$node["id"]])) {
					$missing[] = $node["name"];
				}
			}
			if ($missing !== []) {
				throw new \think\Exception(implode("、", $missing) . "菜单不存在！");
			}

			foreach ($navList as &$node) {
				if (!$node["name"]) {
					throw new \think\Exception("菜单名称不能为空");
				}
				$node["lang"] = $this->tree->languageForStorage($node["lang"]);
				if (!$web && $node["nav_type"] === 1 && $node["url"] !== "") {
					ThinkDbBridge::name("nav")->where("id", $node["id"])->update(["url" => $node["url"]]);
				}
				if (!$web && $node["nav_type"] === 2) {
					$node["senior"] ??= 0;
					$node["templatePage"] = ($node["templatePage"] ?? "") ?: $this->getTemplatePage($node["relid"]);
					$node["orderFuc"] ??= 1;
					$node["is_custom"] ??= 0;
					$orderFucUrl = $this->getOrderFucUrl($node["relid"]);
					$node["orderFucUrl"] = $node["is_custom"] && getEdition()
						? (($node["orderFucUrl"] ?? "") ?: $orderFucUrl)
						: $orderFucUrl;
				}
			}
			unset($node);

			return ThinkDbBridge::name($menuTable)->where("id", $menu["id"])->update([
				"nav_list" => json_encode($this->tree->getTree($navList), JSON_THROW_ON_ERROR),
				"name" => $param["menu_name"],
			]);
		});
	}

	public function defaultProductSettings($productIds): array
	{
		return ["orderFucUrl" => $this->getOrderFucUrl($productIds), "templatePage" => $this->getTemplatePage($productIds)];
	}

	private function getOrderFucUrl($pIds)
	{
		$url = (string) configuration("domain") . "/" . self::ORDER_FUC;
		$product = $this->firstRelatedProduct($pIds);

		return isset($product["gid"]) ? $url . "?gid=" . $product["gid"] : $url;
	}

	private function getTemplatePage($pIds)
	{
		$product = $this->firstRelatedProduct($pIds);
		$tpl_name = config("product_type_tpl", [])[$product["type"] ?? ""] ?? null;
		if ($tpl_name === null) {
			return self::SERVICE_NAME;
		}
		$theme = ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
		if (ThemeSelection::clientareaTemplateTheme($theme, $tpl_name) !== null) {
			return $tpl_name;
		}
		return self::SERVICE_NAME;
	}

	private function getTplList()
	{
		$theme = ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
		return ThemeSelection::serviceTemplates($theme);
	}

	private function getWebTplList()
	{
		return ThemeSelection::webTemplates(ThemeSelection::resolve("web", configuration("themes_templates")));
	}

	private function setNavListCheck(string $menuTable, $param)
	{
		if (empty($param["menu_name"])) {
			throw new \think\Exception("菜单名称不能为空");
		}
		$menuId = (int) ($param["menu_id"] ?? 0);
		$menu_model = ThinkDbBridge::name($menuTable)->where("name", $param["menu_name"])->where("id", "<>", $menuId)->find();
		if ($menu_model) {
			throw new \think\Exception("菜单名称已存在");
		}
		$model = ThinkDbBridge::name($menuTable)->find($menuId);
		if (!$model) {
			throw new \think\Exception("导航不存在");
		}
		return $model;
	}

	private function firstRelatedProduct($ids): ?array
	{
		foreach ($this->tree->parseIds($ids) as $id) {
			if (ctype_digit((string) $id) && (int) $id > 0) {
				return ThinkDbBridge::name("products")->find((int) $id);
			}
		}

		return null;
	}

	private function delWebCustomMenu($param)
	{
		if (empty($param["del_ids"])) {
			return true;
		}
		$param["del_ids"] = $this->tree->parseIds($param["del_ids"]);
		$param["del_ids"] = array_filter($param["del_ids"], function ($v) {
			if (strpos($v, "-") !== false) {
				return false;
			}
			return true;
		});
		return \App\Support\ThinkDbBridge::name("nav")->whereIn("id", array_unique($param["del_ids"]))->where("menuid", 0)->whereIn("menu_type", [2, 3])->delete();
	}

	private function delCustomProMenu($param)
	{
		if (empty($param["del_ids"])) {
			return true;
		}
		$param["del_ids"] = $this->tree->parseIds($param["del_ids"]);
		if (!\App\Support\ThinkDbBridge::name("nav")->whereIn("id", array_unique($param["del_ids"]))->whereIn("nav_type", [1, 2])->select()) {
			return true;
		}
		return \App\Support\ThinkDbBridge::name("nav")->whereIn("id", array_unique($param["del_ids"]))->whereIn("nav_type", [1, 2])->delete();
	}

	private function clientareaDefaultNav(&$nav_arr)
	{
		$data = ["name" => "所有产品", "url" => "", "pid" => 2, "order" => 0, "fa_icon" => "", "nav_type" => 2, "relid" => "", "menuid" => 1, "lang" => json_encode(["chinese" => "所有产品", "chinese_tw" => "所有產品", "english" => "All products"]), "plugin" => "", "menu_type" => 1];
		$all_p_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId($data);
		\App\Support\ThinkDbBridge::name("nav")->where("id", $all_p_id)->update(["url" => "service?groupid=" . $all_p_id]);
		$p_ids = \App\Support\ThinkDbBridge::name("products")->column("id");
		$nav_arr = array_column($nav_arr, null, "id");
		$relid = $p_ids ? implode(",", $p_ids) : "";
		$other_data = ["relid" => $relid, "id" => $all_p_id, "order" => $all_p_id, "senior" => 0, "templatePage" => $this->getTemplatePage($relid), "orderFuc" => 1, "is_custom" => 0, "orderFucUrl" => $this->getOrderFucUrl($relid)];
		$data = array_merge($data, $other_data);
		$nav_arr[$all_p_id] = $data;
	}

	private function websiteDefaultNav(&$nav_arr)
	{
		foreach ($nav_arr as $key => $val) {
			if (in_array((int) ($val["nav_type"] ?? 0), [1, 2], true)) {
				$nav_arr[$key]["custom"] = "all";
				$nav_arr[$key]["relid"] = "";
			}
		}
	}

	public function directDel(string $menuTable, $param)
	{
		$menuId = (int) ($param["menu_id"] ?? 0);
		if ($menuId <= 0) {
			return 0;
		}
		$model = ThinkDbBridge::name($menuTable)->find($menuId);
		if (empty($model["nav_list"])) {
			return 0;
		}
		$del_ids = array_keys($this->tree->indexNodes($this->tree->decodeArray($model["nav_list"])));
		if ($model["type"] == 1) {
			return $this->delCustomProMenu(["del_ids" => $del_ids]);
		}
		return $this->delWebCustomMenu(["del_ids" => $del_ids]);
	}

	public function getOneNavs(string $menuTable, $type, $id, $p_name = "relid")
	{
		try {
			$menuid = \App\Support\ThinkDbBridge::name("menu_active")->where("type", $type)->value("menuid");
			if (!$menuid) {
				return [];
			}
			$model = \App\Support\ThinkDbBridge::name($menuTable)->find($menuid);
			if (empty($model["nav_list"])) {
				return [];
			}
			$tree = $this->tree->decodeArray($model["nav_list"]);
			$rows = $this->tree->navigationRows($tree);
			$nav_list = array_intersect_key(array_column($this->tree->changeTwoArr($tree, $rows, (int) ($model["type"] ?? 1)), null, "id"), $rows);
			return $nav_list[$id][$p_name] ?? "";
		} catch (\Throwable $e) {
			return [$e->getMessage(), $e->getLine()];
		}
	}

	public function addCustomPage(string $menuTable, array $param)
	{
		$check_param = ["url" => "链接", "name" => "名称", "menu_id" => "菜单id"];
		foreach ($check_param as $key => $val) {
			if (empty($param[$key])) {
				throw new \think\Exception($val . "不能为空");
			}
		}
		$menu_model = \App\Support\ThinkDbBridge::name($menuTable)->find(intval($param["menu_id"]));
		if (!$menu_model) {
			throw new \think\Exception("菜单项不存在！");
		}
		$data = ["url" => $param["url"], "name" => $param["name"], "pid" => 0, "order" => 0, "fa_icon" => $param["fa_icon"] ?? "", "nav_type" => 1, "relid" => $this->tree->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => $this->tree->languageForStorage($param["lang"] ?? ""), "menu_type" => ($menu_model["type"] ?? 0) ?: 1];
		return \App\Support\ThinkDbBridge::name("nav")->insertGetId($data);
	}

	public function addProductPage(string $menuTable, array $param)
	{
		$check_param = ["name" => "名称", "menu_id" => "菜单id"];
		foreach ($check_param as $key => $val) {
			if (empty($param[$key])) {
				throw new \think\Exception($val . "不能为空");
			}
		}
		$menu_model = \App\Support\ThinkDbBridge::name($menuTable)->find(intval($param["menu_id"]));
		if (!$menu_model) {
			throw new \think\Exception("菜单项不存在！");
		}
		$data = ["url" => "", "name" => $param["name"], "pid" => 0, "order" => 0, "fa_icon" => $param["fa_icon"] ?? "", "nav_type" => 2, "relid" => $this->tree->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => $this->tree->languageForStorage($param["lang"] ?? ""), "menu_type" => ($menu_model["type"] ?? 0) ?: 1];
		$pid = \App\Support\ThinkDbBridge::name("nav")->insertGetId($data);
		\App\Support\ThinkDbBridge::name("nav")->where("id", $pid)->update(["url" => "service?groupid=" . $pid]);
		return $pid;
	}

	public function getProductList(string $menuTable, array $param)
	{
		$p_arr = \App\Support\ThinkDbBridge::name($menuTable)->field("nav_list")->where("id", intval($param["m_id"] ?? 0))->column("nav_list");
		$relid = [0];
		foreach ($p_arr as $val) {
			if ($val) {
				$tree = $this->tree->decodeArray($val);
				$info_arr = $this->tree->changeTwoArr($tree, $this->tree->navigationRows($tree), 1);
				foreach ($info_arr as $key => $info) {
					if ($info["nav_type"] == 2 && $info["relid"]) {
						$relid = $info["id"] != intval($param["id"] ?? 0) ? array_merge($relid, $this->tree->parseIds($info["relid"])) : $relid;
					}
				}
			}
		}
		$relid = array_merge($relid, $this->tree->parseIds($param["ids"] ?? []));
		$model = \App\Support\ThinkDbBridge::name("products")->field("id,gid,name,type")->whereNotIn("id", array_unique($relid))->select()->toArray();
		if (!$model) {
			return ["tplList" => $this->getTplList()];
		}
		$model_ids = array_column($model, "gid");
		$model_group = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->whereIn("id", $model_ids)->select()->toArray();
		$model_group = array_column($model_group, null, "id");
		foreach ($model as $key => $val) {
			$gid = $val["gid"];
			$val["gid"] = $val["gid"] . "-" . $val["gid"];
			if (isset($model_group[$gid])) {
				$model_group[$gid]["son"][] = $val;
			}
		}
		foreach ($model_group as $k => $v) {
			$model_group[$k]["id"] = $v["id"] . "-" . $v["id"];
		}
		$menu_id = \App\Support\ThinkDbBridge::name("nav")->where("nav_type", 2)->find();
		return ["list" => array_values($model_group), "id" => $menu_id ? $menu_id["id"] : 0, "tplList" => $this->getTplList()];
	}

	public function createWebPage(array $param, array $navTypes)
	{
		if (empty($param["name"])) {
			throw new \think\Exception("菜单名称不能为空");
		}
		if (!isset($navTypes[$param["type"] ?? -1])) {
			throw new \think\Exception("页面类型不存在");
		}
		if (empty($param["menu_type"])) {
			throw new \think\Exception("导航类型不存在");
		}
		return \App\Support\ThinkDbBridge::name("nav")->insertGetId(["name" => $param["name"], "url" => $param["url"] ?? "", "pid" => 0, "nav_type" => $param["type"], "relid" => $this->tree->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => "", "plugin" => "", "menu_type" => $param["menu_type"]]);
	}

	public function addMenu(string $menuTable, array $param)
	{
		if (empty($param["name"])) {
			throw new \think\Exception("菜单项名称不能为空");
		}
		$model = \App\Support\ThinkDbBridge::name("menu_active")->find(intval($param["menu_type"] ?? 0));
		if (!$model) {
			throw new \think\Exception("菜单类型不存在");
		}
		$menu_model = \App\Support\ThinkDbBridge::name($menuTable)->where("name", $param["name"])->find();
		if ($menu_model) {
			throw new \think\Exception("菜单名称已存在");
		}
		$nav_arr = \App\Support\ThinkDbBridge::name("nav")->where("plugin", "")->where("menu_type", intval($param["menu_type"] ?? 0));
		if ($param["menu_type"] == 1) {
			$nav_arr->where("nav_type", 0);
		}
		$nav_arr = $nav_arr->where("menuid", 1)->order("order")->select()->toArray();
		switch (intval($param["menu_type"] ?? 0)) {
			case 1:
				$this->clientareaDefaultNav($nav_arr);
				break;
			case 2:
			case 3:
				$this->websiteDefaultNav($nav_arr);
				break;
		}
		foreach ($nav_arr as $key => $val) {
			$nav_arr[$key]["order"] = $key;
			$nav_arr[$key]["muti"] = !empty($val["lang"]) ? 1 : 0;
		}
		return \App\Support\ThinkDbBridge::name($menuTable)->insertGetId(["name" => $param["name"], "type" => intval($param["menu_type"] ?? 0), "nav_list" => json_encode($this->tree->getTree($nav_arr)), "active" => 1]);
	}

	public function getCreateWebData()
	{
		$tpl = $this->getWebTplList();
		$topGroups = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id,name")->select()->toArray();
		$groups = \App\Support\ThinkDbBridge::name("product_groups")->field("id,name")->select()->toArray();
		$sys_tpl = [];
		$web_default_url = config("web_default_url", []);
		foreach ($tpl as $key => $val) {
			if (in_array($key, $web_default_url)) {
				$sys_tpl[$key] = $val;
			}
		}
		return ["all_tpl" => $tpl, "topGroups" => $topGroups ? array_column($topGroups, "name", "id") : [], "groups" => $groups ? array_column($groups, "name", "id") : [], "sys_tpl" => $sys_tpl];
	}
}
