<?php

namespace App\Http\Controllers\Admin;

use App\Services\Logic\Menu;
use App\Services\Theme\ThemeSelection;
use App\Support\ThinkDbBridge;

class MenusController extends AdminBaseController
{
	const SERVICE_NAME = "service";
	const ORDER_FUC = "cart";
	protected $navType = ["系统页面", "自定义页面", "产品管理", "hook/插件"];
	protected $webNavType = ["系统页面", "一级-商品分组", "商品分组-商品", "URL", "自定义页面"];
	protected $menuType = ["client" => ["field" => "client", "name" => "会员中心导航", "desc" => "此处可对会员中心导航进行修改，并放置在会员中心左侧"], "www_top" => ["field" => "www_top", "name" => "官网顶部导航", "desc" => "此处可对官网顶部导菜单航进行修改，并放置在官网页面顶部"], "www_bottom" => ["field" => "www_bottom", "name" => "官网底部导航", "desc" => "此处可对官网底部导菜单航进行修改，并放置在官网页面底部"]];
	public $menu_table = "menus";
	protected $hook_name = "plugin";
	/**
	 * @title 获取导航以及导航对应的菜单列表
	 * @description 接口说明:获取导航以及导航对应的菜单列表
	 * @param .name:menu_id type:int require:0 default:菜单列表中第一个 other: desc:菜单ID
	 * @return $_model:array
	 * @author xue
	 * @url /admin/menus/getMenu
	 * @method post
	 */
	public function getMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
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
			$menu = $this->setCnName([$menu])[0];
			$tree = $this->decodeArray($menu["nav_list"] ?? "");
			$rows = $this->navigationRows($tree);
			$type = (int) $menu["type"];
			$navList = $this->changeTwoArr($tree, $rows, $type);
			if ($type === 1) {
				$menu["nav_list"] = $this->packData($navList, $rows);
			} elseif (in_array($type, [2, 3], true)) {
				$menu["nav_list"] = $this->webPackData($navList, $rows);
			}

			return $menu;
		});
	}
	/**
	 * @title 获取菜单列表table
	 * @description 接口说明:获取菜单列表table
	 * @param .name:page type:int require:0 default:1 other: desc:分页
	 * @param .name:limit type:int require:0 default:50 other: desc:偏移量
	 * @param .name:nav_type type:int require:0 default: other: desc:navID
	 * @return $_model:array
	 * @author xue
	 * @url /admin/menus/getMenuList
	 * @method post
	 */
	public function getMenuList()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			$model = \App\Support\ThinkDbBridge::name($this->menu_table);
			$count = $model->count();
			if (!empty($param["nav_type"])) {
				$model->where("type", $param["nav_type"]);
			}
			$active_menu = array_filter(\App\Support\ThinkDbBridge::name("menu_active")->column("menuid"));
			\App\Support\ThinkDbBridge::name($this->menu_table)->whereNotIn("id", $active_menu)->update(["sort" => 0]);
			\App\Support\ThinkDbBridge::name($this->menu_table)->whereIn("id", $active_menu)->update(["sort" => 1]);
			$model = $model->page(max(1, (int) ($param["page"] ?? 1)), $this->getLimit())->order(["sort" => "desc", "id" => "desc"])->select()->toArray();
			$model = array_map(function ($v) use($active_menu) {
				$v["is_active"] = in_array($v["id"], $active_menu) ? 1 : 0;
				return $v;
			}, $model);
			return ["count" => $count, "list" => $this->setCnName($model)];
		});
	}
	/**
	 * @title 设置导航对应的菜单列表
	 * @description 接口说明:设置导航对应的菜单列表
	 * @param .name:menu_id type:int require:1 default: other: desc:菜单ID
	 * @param .name:nav_list type:array require:1 default: other: desc:菜单列表项（tree）
	 * @param .name:menu_name type:array require:1 default: other: desc:菜单name
	 * @author xue
	 * @url /admin/menus/setNavList
	 * @method post
	 */
	public function setNavList()
	{
		return $this->tryCatch(fn () => $this->saveNavList($this->request->param(), false));
	}

	public function setWebNavList()
	{
		return $this->tryCatch(fn () => $this->saveNavList($this->request->param(), true));
	}

	private function saveNavList(array $param, bool $web)
	{
		return ThinkDbBridge::transaction(function () use ($param, $web) {
			$menu = $this->setNavListCheck($param);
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
			$rows = $this->navigationRows($tree);
			$previous = $this->indexNodes($this->decodeArray($menu["nav_list"] ?? ""));
			$navList = $this->changeTwoArr($tree, $rows, $type, $previous);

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
				$node["lang"] = $this->languageForStorage($node["lang"]);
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

			return ThinkDbBridge::name($this->menu_table)->where("id", $menu["id"])->update([
				"nav_list" => json_encode($this->getTree($navList), JSON_THROW_ON_ERROR),
				"name" => $param["menu_name"],
			]);
		});
	}

	protected function setNavListCheck($param)
	{
		if (empty($param["menu_name"])) {
			throw new \think\Exception("菜单名称不能为空");
		}
		$menuId = (int) ($param["menu_id"] ?? 0);
		$menu_model = ThinkDbBridge::name($this->menu_table)->where("name", $param["menu_name"])->where("id", "<>", $menuId)->find();
		if ($menu_model) {
			throw new \think\Exception("菜单名称已存在");
		}
		$model = ThinkDbBridge::name($this->menu_table)->find($menuId);
		if (!$model) {
			throw new \think\Exception("导航不存在");
		}
		return $model;
	}
	protected function getOrderFucUrl($pIds)
	{
		$url = (string) configuration("domain") . "/" . self::ORDER_FUC;
		$product = $this->firstRelatedProduct($pIds);

		return isset($product["gid"]) ? $url . "?gid=" . $product["gid"] : $url;
	}
	/**
	 * 获取导航产品默认模板页
	 */
	protected function getTemplatePage($pIds)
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

	private function firstRelatedProduct($ids): ?array
	{
		foreach ($this->parseIds($ids) as $id) {
			if (ctype_digit((string) $id) && (int) $id > 0) {
				return ThinkDbBridge::name("products")->find((int) $id);
			}
		}

		return null;
	}
	/**
	 * @title 根据第一个产品获取高级设置
	 * @description 接口说明:根据第一个产品获取高级设置
	 * @param .name:pIds type:int|string require:1 default: other: desc:产品id
	 * @author xue
	 * @url /admin/menus/getDefaultSenior
	 * @method post
	 */
	public function getDefaultSenior()
	{
		return $this->tryCatch(function () {
			$param = $this->request->param();
			$pIds = $param["pIds"] ?? [];
			return ["orderFucUrl" => $this->getOrderFucUrl($pIds), "templatePage" => $this->getTemplatePage($pIds)];
		});
	}
	/**
	 * @title 添加自定义页面
	 * @description 接口说明:添加自定义页面
	 * @param .name:url type:string require:1 default: other: desc:自定义页面url
	 * @param .name:name type:string require:1 default: other: desc:自定义页面名称
	 * @param .name:menu_id type:int require:1 default: other: desc:当前所编辑的菜单id
	 * @author xue
	 * @url /admin/menus/addCustomPage
	 * @method post
	 */
	public function addCustomPage()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			$check_param = ["url" => "链接", "name" => "名称", "menu_id" => "菜单id"];
			foreach ($check_param as $key => $val) {
				if (empty($param[$key])) {
					throw new \think\Exception($val . "不能为空");
				}
			}
			$menu_model = \App\Support\ThinkDbBridge::name($this->menu_table)->find(intval($param["menu_id"]));
			if (!$menu_model) {
				throw new \think\Exception("菜单项不存在！");
			}
			$data = ["url" => $param["url"], "name" => $param["name"], "pid" => 0, "order" => 0, "fa_icon" => $param["fa_icon"] ?? "", "nav_type" => 1, "relid" => $this->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => $this->languageForStorage($param["lang"] ?? ""), "menu_type" => ($menu_model["type"] ?? 0) ?: 1];
			return \App\Support\ThinkDbBridge::name("nav")->insertGetId($data);
		});
	}
	/**
	 * @title 添加产品中心页面
	 * @description 接口说明:添加产品中心页面
	 * @param .name:name type:string require:1 default: other: desc:自定义页面名称
	 * @param .name:menu_id type:int require:1 default: other: desc:当前所编辑的菜单id
	 * @author xue
	 * @url /admin/menus/addProductPage
	 * @method post
	 */
	public function addProductPage()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			$check_param = ["name" => "名称", "menu_id" => "菜单id"];
			foreach ($check_param as $key => $val) {
				if (empty($param[$key])) {
					throw new \think\Exception($val . "不能为空");
				}
			}
			$menu_model = \App\Support\ThinkDbBridge::name($this->menu_table)->find(intval($param["menu_id"]));
			if (!$menu_model) {
				throw new \think\Exception("菜单项不存在！");
			}
			$data = ["url" => "", "name" => $param["name"], "pid" => 0, "order" => 0, "fa_icon" => $param["fa_icon"] ?? "", "nav_type" => 2, "relid" => $this->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => $this->languageForStorage($param["lang"] ?? ""), "menu_type" => ($menu_model["type"] ?? 0) ?: 1];
			$pid = \App\Support\ThinkDbBridge::name("nav")->insertGetId($data);
			\App\Support\ThinkDbBridge::name("nav")->where("id", $pid)->update(["url" => "service?groupid=" . $pid]);
			return $pid;
		});
	}
	/**
	 * @title 获取指定的页面
	 * @description 接口说明:获取指定的页面
	 * @param .name:menu_type type:int require:1 default: other: desc:menu_type（会员中心的，还是头部的.....）
	 * @param .name:nav_type type:int require:1 default: other: desc:nav_type（系统页面，还是插件页面。。。）
	 * @author xue
	 * @url /admin/menus/getSystemNav
	 * @method post
	 */
	public function getSystemNav()
	{
		$param = $this->request->param();
		return $this->tryCatch(fn () => app(Menu::class)->getSystemNav((int) ($param["menu_type"] ?? 1), (int) ($param["nav_type"] ?? 0)));
	}
	/**
	 * @title 导航类型为产品管理时： 获取产品列表
	 * @description 接口说明:导航类型为产品管理时： 获取产品列表
	 * @author xue
	 * @url /admin/menus/getProductList
	 * @method post
	 */
	public function getProductList()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			$p_arr = \App\Support\ThinkDbBridge::name($this->menu_table)->field("nav_list")->where("id", intval($param["m_id"] ?? 0))->column("nav_list");
			$relid = [0];
			foreach ($p_arr as $val) {
				if ($val) {
					$tree = $this->decodeArray($val);
					$info_arr = $this->changeTwoArr($tree, $this->navigationRows($tree), 1);
					foreach ($info_arr as $key => $info) {
						if ($info["nav_type"] == 2 && $info["relid"]) {
							$relid = $info["id"] != intval($param["id"] ?? 0) ? array_merge($relid, $this->parseIds($info["relid"])) : $relid;
						}
					}
				}
			}
			$relid = array_merge($relid, $this->parseIds($param["ids"] ?? []));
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
		});
	}
	/**
	 * @title 创建web页面
	 * @description 接口说明:创建web页面
	 * @author xue
	 * @url /admin/menus/createWebPage
	 * @method post
	 */
	public function createWebPage()
	{
		return $this->tryCatch(function () {
			$param = $this->request->param();
			if (empty($param["name"])) {
				throw new \think\Exception("菜单名称不能为空");
			}
			if (!isset($this->webNavType[$param["type"] ?? -1])) {
				throw new \think\Exception("页面类型不存在");
			}
			if (empty($param["menu_type"])) {
				throw new \think\Exception("导航类型不存在");
			}
			return \App\Support\ThinkDbBridge::name("nav")->insertGetId(["name" => $param["name"], "url" => $param["url"] ?? "", "pid" => 0, "nav_type" => $param["type"], "relid" => $this->relatedIdsForStorage($param["relid"] ?? ""), "menuid" => 0, "lang" => "", "plugin" => "", "menu_type" => $param["menu_type"]]);
		});
	}
	protected function getTplList()
	{
		$theme = ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
		return ThemeSelection::serviceTemplates($theme);
	}
	protected function getWebTplList()
	{
		return ThemeSelection::webTemplates(ThemeSelection::resolve("web", configuration("themes_templates")));
	}

	/**
	 * @title 获取菜单项类型（会员中心菜单，头部菜单， 尾部菜单）
	 * @description 接口说明:获取菜单项类型（会员中心菜单，头部菜单， 尾部菜单）
	 * @author xue
	 * @url /admin/menus/getMenuType
	 * @method post
	 */
	public function getMenuType()
	{
		return $this->tryCatch(function () {
			$data = \App\Support\ThinkDbBridge::name("menu_active")->select()->toArray();
			$list_data = \App\Support\ThinkDbBridge::name($this->menu_table)->field("id,name,type")->order(["sort" => "desc", "id" => "desc"])->select()->toArray();
			foreach ($data as $key => $val) {
				if (!isset($this->menuType[$val["type"] ?? ""])) {
					unset($data[$key]);
					continue;
				}
				$data[$key]["name"] = $this->menuType[$val["type"]]["name"] ?? "其他";
				$data[$key]["desc"] = $this->menuType[$val["type"]]["desc"] ?? "";
				$data[$key]["menuid"] = ($val["menuid"] ?? "") ?: "";
				$data[$key]["list"] = array_filter($list_data, function ($v) use($val) {
					if ($v["type"] == $val["id"]) {
						return true;
					}
					return false;
				});
			}
			return $data;
		});
	}
	/**
	 * @title 获取除菜单id之外的菜单
	 * @description 接口说明:获取除菜单id之外的菜单
	 * @author xue
	 * @url /admin/menus/getOtherMenu
	 * @method post
	 */
	public function getOtherMenu()
	{
		return $this->tryCatch(function () {
			$param = $this->request->param();
			if (empty($param["id"])) {
				throw new \think\Exception("id不能为空");
			}
			$model = \App\Support\ThinkDbBridge::name($this->menu_table)->where("id", $param["id"])->find();
			if (!$model) {
				throw new \think\Exception("数据不存在");
			}
			$data = \App\Support\ThinkDbBridge::name($this->menu_table)->where("id", "<>", $param["id"])->where("type", $model["type"])->select()->toArray();
			return $data;
		});
	}
	/**
	 * @title 添加菜单项
	 * @description 接口说明:添加菜单项
	 * @param .name:menu_type type:int require:1 default: other: desc:菜单项类型
	 * @param .name:name type:string require:1 default: other: desc:菜单项名称
	 * @method post
	 * @author xue
	 * @url /admin/menus/addMenu
	 */
	public function addMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			if (empty($param["name"])) {
				throw new \think\Exception("菜单项名称不能为空");
			}
			$model = \App\Support\ThinkDbBridge::name("menu_active")->find(intval($param["menu_type"] ?? 0));
			if (!$model) {
				throw new \think\Exception("菜单类型不存在");
			}
			$menu_model = \App\Support\ThinkDbBridge::name($this->menu_table)->where("name", $param["name"])->find();
			if ($menu_model) {
				throw new \think\Exception("菜单名称已存在");
			}
			$nav_arr = \App\Support\ThinkDbBridge::name("nav")->where("menu_type", intval($param["menu_type"] ?? 0));
			if ($param["menu_type"] == 1) {
				$nav_arr->where("nav_type", 0);
			}
			$nav_arr = $nav_arr->where("menuid", 1)->order("order")->select()->toArray();
			switch (intval($param["menu_type"] ?? 0)) {
				case 1:
					$this->clentareaDefaultNav($nav_arr);
					break;
				case 2:
					$this->webHeadNav($nav_arr);
					break;
				case 3:
					$this->webFootNav($nav_arr);
					break;
			}
			foreach ($nav_arr as $key => $val) {
				$nav_arr[$key]["order"] = $key;
				$nav_arr[$key]["muti"] = !empty($val["lang"]) ? 1 : 0;
			}
			return \App\Support\ThinkDbBridge::name($this->menu_table)->insertGetId(["name" => $param["name"], "type" => intval($param["menu_type"] ?? 0), "nav_list" => json_encode($this->getTree($nav_arr)), "active" => 1]);
		});
	}
	/**
	 * @title 修改菜单项
	 * @description 接口说明:修改菜单项
	 * @param .name:menu_type type:int require:1 default: other: desc:菜单项类型
	 * @param .name:name type:string require:1 default: other: desc:菜单项名称
	 * @param .name:menu_id type:int require:1 default: other: desc:菜单项id
	 * @method post
	 * @author xue
	 * @url /admin/menus/editMenu
	 */
	public function editMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			if (!\App\Support\ThinkDbBridge::name($this->menu_table)->find($param["menu_id"] ?? 0)) {
				throw new \think\Exception("要修改的菜单不存在");
			}
			if (empty($param["name"])) {
				throw new \think\Exception("菜单项名称不能为空");
			}
			$model = \App\Support\ThinkDbBridge::name("menu_active")->find(intval($param["menu_type"] ?? 0));
			if (!$model) {
				throw new \think\Exception("菜单类型不存在");
			}
			$menu_model = \App\Support\ThinkDbBridge::name($this->menu_table)->where("name", $param["name"])->where("id", "<>", $param["menu_id"])->find();
			if ($menu_model) {
				throw new \think\Exception("菜单名称已存在");
			}
			return \App\Support\ThinkDbBridge::name($this->menu_table)->update(["name" => $param["name"], "type" => intval($param["menu_type"] ?? 0), "nav_list" => "", "active" => 1, "id" => $param["menu_id"]]);
		});
	}
	/**
	 * @title 删除菜单项
	 * @description 接口说明:删除菜单项
	 * @param .name:menu_id type:int require:1 default: other: desc:菜单项id
	 * @method post
	 * @author xue
	 * @url /admin/menus/delMenu
	 */
	public function delMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			return \App\Support\ThinkDbBridge::transaction(function () use($param) {
				if (empty($param["menu_id"])) {
					throw new \think\Exception("参数错误");
				}
				if (\App\Support\ThinkDbBridge::name("menu_active")->where("menuid", intval($param["menu_id"]))->find()) {
					throw new \think\Exception("菜单正被使用....");
				}
				$this->directDel($param);
				return \App\Support\ThinkDbBridge::name($this->menu_table)->delete($param["menu_id"]);
			});
		});
	}
	/**
	 * @title 删除菜单项(二次)
	 * @description 接口说明:删除菜单项
	 * @param .name:menu_id type:int require:1 default: other: desc:菜单项id
	 * @param .name:old_menu_id type:int require:1 default: other: desc:old_菜单项id
	 * @method post
	 * @author xue
	 * @url /admin/menus/delTwoMenu
	 */
	public function delTwoMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			return \App\Support\ThinkDbBridge::transaction(function () use($param) {
				if (empty($param["menu_id"]) || empty($param["old_menu_id"])) {
					throw new \think\Exception("参数错误");
				}
				\App\Support\ThinkDbBridge::name("menu_active")->where("menuid", intval($param["old_menu_id"]))->update(["menuid" => intval($param["menu_id"])]);
				$this->directDel(["menu_id" => $param["old_menu_id"]]);
				return \App\Support\ThinkDbBridge::name($this->menu_table)->delete($param["old_menu_id"]);
			});
		});
	}
	/**
	 * @title 获取导航对应的菜单项列表
	 * @description 接口说明:获取导航对应的菜单项列表
	 * @author xue
	 * @url /admin/menus/getTypeAllMenu
	 * @param .name:menu_type type:int require:1 default: other: desc:菜单项类型
	 * @method post
	 */
	public function getTypeAllMenu()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			$menu_type = ($param["menu_type"] ?? 0) ?: 1;
			return \App\Support\ThinkDbBridge::name($this->menu_table)->field("id,name")->where("type", $menu_type)->select()->toArray();
		});
	}
	/**
	 * @title 修改默认菜单
	 * @description 接口说明:修改默认菜单
	 * @author xue
	 * @url /admin/menus/editMenuActive
	 * @param .name:data type:array require:1 default: other: desc:例子[{id:1,val:2},{id:2,val:3}]
	 * @method post
	 */
	public function editMenuActive()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			if (empty($param["data"]) || !is_array($param["data"])) {
				throw new \think\Exception("参数错误");
			}
			foreach ($param["data"] as $val) {
				if (!isset($val["id"], $val["val"])) {
					throw new \think\Exception("参数错误");
				}
			}
			foreach ($param["data"] as $val) {
				ThinkDbBridge::name("menu_active")->where("id", $val["id"])->update(["menuid" => $val["val"]]);
			}
			return 1;
		});
	}
	/**
	 * @title 获取页面类型
	 * @description 接口说明:获取页面类型
	 * @author xue
	 * @url /admin/menus/getNavType
	 * @method post
	 */
	public function getNavType()
	{
		return $this->tryCatch(function () {
			$param = $this->request->param();
			if (empty($param["menu_type"])) {
				return $this->navType;
			}
			return $this->webNavType;
		});
	}
	/**
	 * @title 获取创建web导航所需数据
	 * @description 接口说明:获取创建web导航所需数据
	 * @author xue
	 * @url /admin/menus/getCreateWebData
	 * @method get
	 */
	public function getCreateWebData()
	{
		return $this->tryCatch(function () {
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
		});
	}
	/**
	 * @title 获取语言列表
	 * @description 接口说明:获取语言列表
	 * @author xue
	 * @url /admin/menus/getLang
	 * @method post
	 */
	public function getLang()
	{
		$param = $this->request->param();
		return $this->tryCatch(function () use($param) {
			return get_lang();
		});
	}
	public function directDel($param)
	{
		$menuId = (int) ($param["menu_id"] ?? 0);
		if ($menuId <= 0) {
			return 0;
		}
		$model = ThinkDbBridge::name($this->menu_table)->find($menuId);
		if (empty($model["nav_list"])) {
			return 0;
		}
		$del_ids = array_keys($this->indexNodes($this->decodeArray($model["nav_list"])));
		if ($model["type"] == 1) {
			return $this->delCustomProMenu(["del_ids" => $del_ids]);
		}
		return $this->delWebCustomMenu(["del_ids" => $del_ids]);
	}
	protected function clentareaDefaultNav(&$nav_arr)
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
	protected function webHeadNav(&$nav_arr)
	{
		foreach ($nav_arr as $key => $val) {
			if (in_array((int) ($val["nav_type"] ?? 0), [1, 2], true)) {
				$nav_arr[$key]["custom"] = "all";
				$nav_arr[$key]["relid"] = "";
			}
		}
	}
	protected function webFootNav(&$nav_arr)
	{
		foreach ($nav_arr as $key => $val) {
			if (in_array((int) ($val["nav_type"] ?? 0), [1, 2], true)) {
				$nav_arr[$key]["custom"] = "all";
				$nav_arr[$key]["relid"] = "";
			}
		}
	}
	private function delWebCustomMenu($param)
	{
		if (empty($param["del_ids"])) {
			return true;
		}
		$param["del_ids"] = $this->parseIds($param["del_ids"]);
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
		$param["del_ids"] = $this->parseIds($param["del_ids"]);
		if (!\App\Support\ThinkDbBridge::name("nav")->whereIn("id", array_unique($param["del_ids"]))->whereIn("nav_type", [1, 2])->select()) {
			return true;
		}
		return \App\Support\ThinkDbBridge::name("nav")->whereIn("id", array_unique($param["del_ids"]))->whereIn("nav_type", [1, 2])->delete();
	}
	public function addHookMenu($data)
	{
		return $this->tryCatch(function () use($data) {
			if (empty($data["menu_type"])) {
				throw new \think\Exception("定义菜单归属，参考" . json_encode($this->menuType));
			}
			if (empty($data[$this->hook_name])) {
				throw new \think\Exception("插件名称?");
			}
			if (!\App\Support\ThinkDbBridge::name("nav")->where($this->hook_name, $data[$this->hook_name])->find()) {
				throw new \think\Exception("插件名称已存在");
			}
			$arr = ["name" => $data["name"] ?? "", "url" => $data["url"] ?? "", "pid" => 0, "order" => 0, "fa_icon" => $data["fa_icon"] ?? "", "nav_type" => 3, "relid" => "", "lang" => $this->languageForStorage($data["lang"] ?? ""), "menu_type" => $data["menu_type"], $this->hook_name => $data[$this->hook_name]];
			return \App\Support\ThinkDbBridge::name("nav")->insert($arr);
		});
	}
	public function delHookMenu($name)
	{
		return $this->tryCatch(function () use($name) {
			return \App\Support\ThinkDbBridge::name("nav")->where($this->hook_name, $name)->delete();
		});
	}
	public function getOneNavs($type, $id, $p_name = "relid")
	{
		try {
			$menuid = \App\Support\ThinkDbBridge::name("menu_active")->where("type", $type)->value("menuid");
			if (!$menuid) {
				return [];
			}
			$model = \App\Support\ThinkDbBridge::name($this->menu_table)->find($menuid);
			if (empty($model["nav_list"])) {
				return [];
			}
			$tree = $this->decodeArray($model["nav_list"]);
			$nav_list = array_column($this->changeTwoArr($tree, $this->navigationRows($tree), (int) ($model["type"] ?? 1)), null, "id");
			return $nav_list[$id][$p_name] ?? "";
		} catch (\Throwable $e) {
			return [$e->getMessage(), $e->getLine()];
		}
	}
	private function setCnName($model)
	{
		$nav_model = \App\Support\ThinkDbBridge::name("menu_active")->select()->toArray();
		foreach ($nav_model as $key => $val) {
			$nav_model[$key]["cn_name"] = $this->menuType[$val["type"] ?? ""]["name"] ?? "未知类型";
		}
		if ($nav_model) {
			$nav_model = array_column($nav_model, "cn_name", "id");
		}
		foreach ($model as $key => $val) {
			$model[$key]["cn_name"] = $nav_model[$val["type"]] ?? "未知类型";
		}
		return $model;
	}
	private function packData($model, $data)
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
			$val["nav_type_name"] = $this->navType[$val["nav_type"]] ?? "其他";
			$val["url"] = htmlspecialchars_decode((string) ($data[$val["id"]]["url"] ?? ""));
			$result[] = $val;
		}
		return $this->getTree($result);
	}
	/**
	 * @title 组装web数据
	 * @param $model
	 * @param $data
	 * @return array
	 */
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
		return $this->getTree($result);
	}
	private function getTopGroupData($data)
	{
		$data["custom"] = $data["custom"] ?? "all";
		if ($data["custom"] == "all") {
			$data["relid"] = \App\Support\ThinkDbBridge::name("product_first_groups")->order("order", "desc")->column("id");
		}
		$data["relid"] = $this->parseIds($data["relid"] ?? []);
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
		$data["relid"] = $this->parseIds($data["relid"] ?? []);
		return $this->getGroupsData([["id", "in", $data["relid"]]]);
	}
	/**
	 * 获取商品分组
	 */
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
	/**
	 * 获取商品
	 */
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
	private function decodeArray($value): array
	{
		if (is_string($value) && $value !== "") {
			$value = json_decode($value, true);
		}

		return is_array($value) ? $value : [];
	}

	private function languageForStorage($value): string
	{
		$lang = $this->decodeArray($value);

		return $lang ? json_encode($lang, JSON_THROW_ON_ERROR) : "";
	}

	private function parseIds($value): array
	{
		$ids = is_array($value) ? $value : explode(",", is_scalar($value) ? (string) $value : "");

		return array_values(array_filter($ids, static fn ($id) => (is_int($id) || is_string($id)) && $id !== ""));
	}

	private function relatedIdsForStorage($value): string
	{
		return implode(",", $this->parseIds($value));
	}

	private function indexNodes(array $tree): array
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

	private function navigationRows(array $tree): array
	{
		$ids = array_filter(array_keys($this->indexNodes($tree)), static fn ($id) => ctype_digit((string) $id));
		if ($ids === []) {
			return [];
		}

		return array_column(ThinkDbBridge::name("nav")->whereIn("id", $ids)->select()->toArray(), null, "id");
	}

	private function changeTwoArr(array $tree, array $rows, int $menuType, array $previous = [], int|string|null $parent = null, int &$order = 0): array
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
	private function getTree($data, $son = "son")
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
	private function tryCatch(\Closure $closure)
	{
		try {
			return $this->toJson(call_user_func($closure));
		} catch (\Throwable $exception) {
			return $this->errorJson($exception);
		}
	}
	private function getLimit()
	{
		$limit = max(1, (int) $this->request->param("limit", 50));
		if ($limit > 50) {
			$limit = 50;
		}
		return intval($limit);
	}
	private function errorJson(\Throwable $exception)
	{
		return json(["status" => 406, "msg" => $exception->getMessage()]);
	}
	private function toJson($result)
	{
		return json(["status" => 200, "msg" => "请求成功", "data" => $result]);
	}
	/**
	 * @title 友情连接保存
	 * @description 接口说明:获保存友情连接,id存在为更新
	 * @param .name:id type:int require:0 default: other: desc:修改记录的id
	 * @param .name:name type:string require:0  other: desc:名称
	 * @param .name:domain type:string require:0  other: desc:地址
	 * @param .name:link_tag type:string require:0  other: desc:标签
	 * @param .name:is_open type:int require:0  other: desc:状态
	 * @return json
	 * @author x
	 * @url menus/saveLinks
	 * @method post
	 */
	public function saveLinks()
	{
		$param = $this->request->param();
		$data_ins["name"] = $param["name"] ?? "";
		$data_ins["domain"] = $param["domain"] ?? "";
		$data_ins["link_tag"] = $param["link_tag"] ?? "";
		$data_ins["is_open"] = $param["is_open"] ?? 0;
		$data_ins["id"] = $param["id"] ?? 0;
		$validate = new \think\Validate(["name" => "require", "domain" => "url", "link_tag" => "require"]);
		$validate->message(["name" => "名称不能为空", "domain" => "地址不正确", "link_tag" => "标签不能为空"]);
		if (!$validate->check($data_ins)) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$FriendlyLinks = new \app\admin\model\FriendlyLinksModel();
		try {
			$FriendlyLinks->saveData($data_ins);
		} catch (\Exception $exception) {
			return json(["status" => 400, "msg" => $exception->getMessage()]);
		}
		return json(["status" => 200, "msg" => "保存成功"]);
	}
	/**
	 * @title 友情连接删除
	 * @description 接口说明:友情连接删除
	 * @param .name:id type:int require:0 default: other: desc:记录id
	 * @return json
	 * @author x
	 * @url menus/deleteLinks
	 * @method post
	 */
	public function deleteLinks()
	{
		$param = $this->request->param();
		$FriendlyLinks = new \app\admin\model\FriendlyLinksModel();
		try {
			$FriendlyLinks->deleteData($param["id"] ?? 0);
		} catch (\Exception $exception) {
			return json(["status" => 400, "msg" => $exception->getMessage()]);
		}
		return json(["status" => 200, "msg" => "删除成功"]);
	}
	/**
	 * @title 友情连接列表
	 * @description 接口说明:友情连接删除
	 * @param .name:keywords type:int require:0 default: other: desc:关键字
	 * @param .name:page type:int require:0 default: other: desc:分页
	 * @param .name:limit type:int require:0 default: other: desc:每页条数
	 * @param .name:order type:int require:0 default: other: desc:排序字段
	 * @param .name:sorting type:int require:0 default: other: desc:排序规则
	 * @return json
	 * @author x
	 * @url menus/allLinks
	 * @method get
	 */
	public function allLinks()
	{
		$param = $this->request->param();
		$page = isset($param["page"]) ? intval($param["page"]) : config("page");
		$limit = isset($param["limit"]) ? intval($param["limit"]) : (configuration("NumRecordstoDisplay") ?: config("limit"));
		$order = (string) ($param["order"] ?? "") ?: "create_time";
		$sorting = $param["sorting"] ?? "DESC";
		$FriendlyLinks = new \app\admin\model\FriendlyLinksModel();
		try {
			$data = $FriendlyLinks->getAllPage($param + ["keywords" => ""], $page, $limit, $order, $sorting);
		} catch (\Exception $exception) {
			return json(["status" => 400, "msg" => $exception->getMessage()]);
		}
		return json(["status" => 200, "data" => $data]);
	}
}
