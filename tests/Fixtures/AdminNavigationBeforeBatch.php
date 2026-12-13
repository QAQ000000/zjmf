<?php

namespace Tests\Fixtures;

use App\Http\Controllers\Admin\MenusController;
use App\Services\Admin\AdminNavigationTree;

// Frozen pre-batch reads. Shared hydration helpers are shared with the current implementation.
final class AdminNavigationBeforeBatch extends MenusController
{
	public function getMenu()
	{
		$param = $this->request->param();
		return $this->original("tryCatch", function () use($param) {
			$model = \App\Support\ThinkDbBridge::name($this->menu_table)->select()->toArray();
			if (count($model) == 0) {
				return [];
			}
			$models = array_column($model, null, "id");
			$menu_id = ($param["menu_id"] ?? 0) ?: key($models);
			$menu = $models[$menu_id] ?? null;
			if ($menu === null) {
				throw new \think\Exception("导航不存在");
			}
			$menu = $this->original("setCnName", [$menu])[0];
			$tree = app(AdminNavigationTree::class)->decodeArray($menu["nav_list"] ?? "");
			$rows = app(AdminNavigationTree::class)->navigationRows($tree);
			$type = (int) $menu["type"];
			$navList = app(AdminNavigationTree::class)->changeTwoArr($tree, $rows, $type);
			if ($type === 1) {
				$menu["nav_list"] = app(AdminNavigationTree::class)->packData($navList, $rows, $this->navType);
			} elseif (in_array($type, [2, 3], true)) {
				$menu["nav_list"] = $this->webPackData($navList, $rows);
			}

			return $menu;
		});
	}
	public function getMenuList()
	{
		$param = $this->request->param();
		return $this->original("tryCatch", function () use($param) {
			$model = \App\Support\ThinkDbBridge::name($this->menu_table);
			$count = $model->count();
			if (!empty($param["nav_type"])) {
				$model->where("type", $param["nav_type"]);
			}
			$active_menu = array_filter(\App\Support\ThinkDbBridge::name("menu_active")->column("menuid"));
			\App\Support\ThinkDbBridge::name($this->menu_table)->whereNotIn("id", $active_menu)->update(["sort" => 0]);
			\App\Support\ThinkDbBridge::name($this->menu_table)->whereIn("id", $active_menu)->update(["sort" => 1]);
			$model = $model->page(max(1, (int) ($param["page"] ?? 1)), $this->original("getLimit"))->order(["sort" => "desc", "id" => "desc"])->select()->toArray();
			$model = array_map(function ($v) use($active_menu) {
				$v["is_active"] = in_array($v["id"], $active_menu) ? 1 : 0;
				return $v;
			}, $model);
			return ["count" => $count, "list" => $this->original("setCnName", $model)];
		});
	}
	private function webPackData($model, $data)
	{
		$result = [];
		foreach ($model as $val) {
			if (!isset($data[$val["id"]])) {
				continue;
			}
			switch ($val["nav_type"]) {
				case 1:
					$val["son"] = $this->getTopGroupData($val);
					break;
				case 2:
					$val["son"] = $this->getProductGroups($val);
					break;
			}
			$val["nav_type_name"] = $this->webNavType[$val["nav_type"]] ?? "其他";
			$result[] = $val;
		}
		return app(AdminNavigationTree::class)->getTree($result);
	}
	private function getTopGroupData($data)
	{
		$data["custom"] = $data["custom"] ?? "all";
		if ($data["custom"] == "all") {
			$data["relid"] = \App\Support\ThinkDbBridge::name("product_first_groups")->order("order", "desc")->column("id");
		}
		$data["relid"] = app(AdminNavigationTree::class)->parseIds($data["relid"] ?? []);
		$first_group = \App\Support\ThinkDbBridge::name("product_first_groups")->field("id, name, order")->whereIn("id", $data["relid"])->select();
		$result = [];
		foreach ($first_group as $k => $v) {
			$result_val = ["id" => "0-" . $v["id"], "name" => $v["name"], "nav_type_name" => "一级分组", "is_display" => 1, "son" => $this->getGroupsData([["gid", "=", $v["id"]]], true)];
			$result[] = $result_val;
		}
		return $result;
	}
	private function getProductGroups($data)
	{
		$data["custom"] = $data["custom"] ?? "all";
		if ($data["custom"] == "all") {
			$data["relid"] = \App\Support\ThinkDbBridge::name("product_groups")->order("order", "desc")->column("id");
		}
		$data["relid"] = app(AdminNavigationTree::class)->parseIds($data["relid"] ?? []);
		return $this->getGroupsData([["id", "in", $data["relid"]]]);
	}
	private function getGroupsData($where, $url = false)
	{
		$data = \App\Support\ThinkDbBridge::name("product_groups")->where($where)->select();
		$result = [];
		foreach ($data as $k => $v) {
			$result_val = ["id" => $v["gid"] . "-" . $v["id"], "name" => $v["name"], "nav_type_name" => "商品分组", "is_display" => 1];
			$son = $this->getProductData([["gid", "=", $v["id"]]], $url);
			if ($url) {
				$result_val["url"] = $son["web_url"];
			}
			if (!$url) {
				$result_val["son"] = $son;
			}
			$result[] = $result_val;
		}
		return $result;
	}
	private function getProductData($where, $url)
	{
		$data = \App\Support\ThinkDbBridge::name("products")->where($where);
		if ($url) {
			$result = $data->find() ?? [];
			$result["web_url"] = config("product_type_web_tpl", [])[$result["type"] ?? ""] ?? "";
			$result["web_url"] .= $result["web_url"] ? ".html" : "";
			return $result;
		}
		$result = $data->select();
		$arr = [];
		foreach ($result as $k => $v) {
			$result_val = ["id" => "0-" . $v["gid"] . "-" . $v["id"], "name" => $v["name"], "nav_type_name" => "商品", "is_display" => 1, "son" => []];
			$arr[] = $result_val;
		}
		return $arr;
	}
    private function original(string $name, ...$arguments)
    {
        return (new \ReflectionMethod(MenusController::class, $name))->invokeArgs($this, $arguments);
    }
}
