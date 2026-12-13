<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\AdminNavigationEditor;
use App\Services\Admin\AdminNavigationTree;

use App\Services\Logic\Menu;
use App\Support\ThinkDbBridge;

class MenusController extends AdminBaseController
{
	const SERVICE_NAME = "service";
	const ORDER_FUC = "cart";
	protected $navType = ["系统页面", "自定义页面", "产品管理"];
	protected $webNavType = ["系统页面", "一级-商品分组", "商品分组-商品", "URL", "自定义页面"];
	protected $menuType = ["client" => ["field" => "client", "name" => "会员中心导航", "desc" => "此处可对会员中心导航进行修改，并放置在会员中心左侧"], "www_top" => ["field" => "www_top", "name" => "官网顶部导航", "desc" => "此处可对官网顶部导菜单航进行修改，并放置在官网页面顶部"], "www_bottom" => ["field" => "www_bottom", "name" => "官网底部导航", "desc" => "此处可对官网底部导菜单航进行修改，并放置在官网页面底部"]];
	public $menu_table = "menus";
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
			$menu_id = $param["menu_id"] ?? 0;
			$query = ThinkDbBridge::name($this->menu_table);
			$menu = $menu_id ? $query->where("id", $menu_id)->find() : $query->find();
			if ($menu !== null && $menu_id && !array_key_exists($menu_id, [$menu["id"] => true])) {
				$menu = null;
			}
			if ($menu === null) {
				if (!$menu_id || ThinkDbBridge::name($this->menu_table)->field("id")->find() === null) {
					return [];
				}
				throw new \think\Exception("导航不存在");
			}
			$menu = $this->setCnName([$menu])[0];
			$navigation = app(AdminNavigationTree::class);
			$tree = $navigation->decodeArray($menu["nav_list"] ?? "");
			$rows = $navigation->navigationRows($tree);
			$type = (int) $menu["type"];
			$navList = $navigation->changeTwoArr($tree, $rows, $type);
			if ($type === 1) {
				$menu["nav_list"] = $navigation->packData($navList, $rows, $this->navType);
			} elseif (in_array($type, [2, 3], true)) {
				$menu["nav_list"] = $navigation->webPackData($navList, $rows, $this->webNavType);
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
			if ($active_menu !== []) {
				$model->orderRaw("CASE WHEN id IN (" . implode(",", array_map("intval", $active_menu)) . ") THEN 1 ELSE 0 END DESC");
			}
			$model = $model->page(max(1, (int) ($param["page"] ?? 1)), $this->getLimit())->order("id", "desc")->select()->toArray();
			$model = array_map(function ($v) use($active_menu) {
				$v["sort"] = $v["is_active"] = in_array($v["id"], $active_menu) ? 1 : 0;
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->saveNavList($this->menu_table, $this->request->param(), false));
	}

	public function setWebNavList()
	{
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->saveNavList($this->menu_table, $this->request->param(), true));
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
			return app(AdminNavigationEditor::class)->defaultProductSettings($pIds);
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->addCustomPage($this->menu_table, $this->request->param()));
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->addProductPage($this->menu_table, $this->request->param()));
	}
	/**
	 * @title 获取指定的页面
	 * @description 接口说明:获取指定的页面
	 * @param .name:menu_type type:int require:1 default: other: desc:menu_type（会员中心的，还是头部的.....）
	 * @param .name:nav_type type:int require:1 default: other: desc:nav_type（系统页面、自定义页面、产品管理）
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->getProductList($this->menu_table, $this->request->param()));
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->createWebPage($this->request->param(), $this->webNavType));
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->addMenu($this->menu_table, $this->request->param()));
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
		return $this->tryCatch(fn () => app(AdminNavigationEditor::class)->getCreateWebData());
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
		return app(AdminNavigationEditor::class)->directDel($this->menu_table, $param);
	}
	public function getOneNavs($type, $id, $p_name = "relid")
	{
		return app(AdminNavigationEditor::class)->getOneNavs($this->menu_table, $type, $id, $p_name);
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
