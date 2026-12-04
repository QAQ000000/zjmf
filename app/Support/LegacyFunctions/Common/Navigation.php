<?php

function updateUgp($uid)
{
	$ngu = \App\Support\ThinkDbBridge::name("nav_group_user")->where("uid", $uid ?? 0)->select()->toArray();
	if ($uid != 0 && $uid != "" && !empty($uid)) {
		if (empty($ngu[0])) {
			$ng = \App\Support\ThinkDbBridge::name("nav_group")->select()->toArray();
			foreach ($ng as $key => $value) {
				$data = ["groupid" => $value["id"], "uid" => $uid ?? 0, "is_show" => 1];
				\App\Support\ThinkDbBridge::name("nav_group_user")->insert($data);
			}
		} else {
			$data = \App\Support\ThinkDbBridge::name("nav_group")->alias("ng")->join("nav_group_user agu", "ng.id=agu.groupid")->where("agu.uid", "=", $uid)->field("ng.*")->select()->toArray();
			$ng = \App\Support\ThinkDbBridge::name("nav_group")->select()->toArray();
			foreach ($ng as $key => $value) {
				$flag = true;
				foreach ($data as $k => $v) {
					if ($value["id"] == $v["id"]) {
						$flag = false;
						break;
					}
				}
				if ($flag) {
					$data = ["groupid" => $value["id"], "uid" => $uid ?? 0, "is_show" => 0];
					\App\Support\ThinkDbBridge::name("nav_group_user")->insert($data);
				}
			}
		}
	}
}

function productMenu()
{
	try {
		return (new \app\common\logic\Menu())->productMenu();
	} catch (Throwable $e) {
		return false;
	}
}

function createMenus()
{
	try {
		return (new \app\common\logic\Menu())->createMenus();
	} catch (Throwable $e) {
		return false;
	}
}

/**
 * 添加菜单到默认的菜单导航
 * @return array|int|string
 */
function addNavToMenus()
{
	return (new \app\common\logic\Menu())->addNavToMenus();
}

/**
 * 添加
 * @param string $title
 * @return mixed
 */
function setMenuToRule($value = "下个版本", $name = "title")
{
	return \App\Support\ThinkDbBridge::transaction(function () use($value, $name) {
		if (!$value) {
			return null;
		}
		if (!is_array($value)) {
			$value = [$value];
		}
		$menu_id = \App\Support\ThinkDbBridge::name("auth_rule")->field("id,name")->whereIn($name, $value)->select()->toArray();
		if (!$menu_id) {
			return null;
		}
		$role = \App\Support\ThinkDbBridge::name("role")->field("id,auth_role,name")->select()->toArray();
		foreach ($role as $val) {
			$insert = [];
			foreach ($menu_id as $v) {
				$insert[] = ["role_id" => $val["id"], "rule_name" => $v["name"], "rule_id" => $v["id"], "type" => "admin_url"];
			}
			$insert && \App\Support\ThinkDbBridge::name("auth_access")->insertAll($insert);
		}
		return null;
	});
}

function addWebDefaultNav()
{
	$_data2 = [];
	$field = ["name", "url", "pid", "order", "fa_icon", "nav_type", "relid", "menuid", "lang", "plugin", "menu_type"];
	$data = [["首页", "index", 0, 0, "", 0, "", 1, json_encode(["chinese" => "首页", "chinese_tw" => "首頁", "english" => "home page"]), "", 2], ["产品服务", "", 0, 0, "", 1, "", 1, json_encode(["chinese" => "产品服务", "chinese_tw" => "產品服務", "english" => "Product service"]), "", 2]];
	$_data = [];
	foreach ($data as $k => $v) {
		$_data[] = array_combine($field, $v);
	}
	\App\Support\ThinkDbBridge::name("nav")->insertAll($_data);
	$data2 = ["服务支持", "", 0, 0, "", 0, "", 1, json_encode(["chinese" => "服务支持", "chinese_tw" => "服務支援", "english" => "Service support"]), "", 2];
	$data2_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId(array_combine($field, $data2));
	$data2_son = [["帮助中心", "help", $data2_id, 0, "", 0, "", 1, json_encode(["chinese" => "帮助中心", "chinese_tw" => "幫助中心", "english" => "Help center"]), "", 2], ["管家服务", "management", $data2_id, 0, "", 0, json_encode(["chinese" => "管家服务", "chinese_tw" => "管家服務", "english" => "butler service"]), 1, "", "", 2], ["新闻资讯", "news", $data2_id, 0, "", 0, "", 1, json_encode(["chinese" => "新闻资讯", "chinese_tw" => "新聞資訊", "english" => "News information"]), "", 2]];
	foreach ($data2_son as $k => $v) {
		$_data2[] = array_combine($field, $v);
	}
	\App\Support\ThinkDbBridge::name("nav")->insertAll($_data2);
	$data1 = ["关于我们", "about", 0, 0, "", 0, "", 1, json_encode(["chinese" => "关于我们", "chinese_tw" => "關於我們", "english" => "About us"]), "", 2];
	$about_son = ["联系我们", "contact", 0, 0, "", 0, "", 1, json_encode(["chinese" => "联系我们", "chinese_tw" => "聯繫我們", "english" => "contact us"]), "", 2];
	$about_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId(array_combine($field, $data1));
	$about_son = array_combine($field, $about_son);
	$about_son["pid"] = $about_id;
	\App\Support\ThinkDbBridge::name("nav")->insert($about_son);
}

function addWebFootDefaultNav()
{
	$_data1 = $_data2 = $_data3 = [];
	$field = ["name", "url", "pid", "order", "fa_icon", "nav_type", "relid", "menuid", "lang", "plugin", "menu_type"];
	$data1 = ["主要产品", "", 0, 0, "", 0, "", 1, json_encode(["chinese" => "主要产品", "chinese_tw" => "主要產品", "english" => "main products"]), "", 3];
	$data1_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId(array_combine($field, $data1));
	$data1_son = [["云服务器", "cloud", $data1_id, 0, "", 0, "", 1, json_encode(["chinese" => "云服务器", "chinese_tw" => "雲服務器", "english" => "Cloud server"]), "", 3], ["独立服务器", "server", $data1_id, 0, "", 0, "", 1, json_encode(["chinese" => "独立服务器", "chinese_tw" => "獨立服務器", "english" => "Stand alone server"]), "", 3], ["SSL证书代办", "ssl", $data1_id, 0, "", 0, "", 1, json_encode(["chinese" => "SSL证书代办", "chinese_tw" => "SSL證書代辦", "english" => "SSL certificate agent"]), "", 3]];
	foreach ($data1_son as $k => $v) {
		$_data1[] = array_combine($field, $v);
	}
	\App\Support\ThinkDbBridge::name("nav")->insertAll($_data1);
	$data2 = ["服务支持", "", 0, 0, "", 0, "", 1, json_encode(["chinese" => "服务支持", "chinese_tw" => "服務支援", "english" => "Service support"]), "", 3];
	$data2_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId(array_combine($field, $data2));
	$data2_son = [["帮助中心", "help", $data2_id, 0, "", 0, "", 1, json_encode(["chinese" => "帮助中心", "chinese_tw" => "幫助中心", "english" => "Help center"]), "", 3], ["管家服务", "management", $data2_id, 0, "", 0, json_encode(["chinese" => "管家服务", "chinese_tw" => "管家服務", "english" => "butler service"]), 1, "", "", 3], ["新闻资讯", "news", $data2_id, 0, "", 0, "", 1, json_encode(["chinese" => "新闻资讯", "chinese_tw" => "新聞資訊", "english" => "News information"]), "", 3]];
	foreach ($data2_son as $k => $v) {
		$_data2[] = array_combine($field, $v);
	}
	\App\Support\ThinkDbBridge::name("nav")->insertAll($_data2);
	$data3 = ["其他", "", 0, 0, "", 0, "", 1, json_encode(["chinese" => "其他", "chinese_tw" => "其他", "english" => "other"]), "", 3];
	$data3_id = \App\Support\ThinkDbBridge::name("nav")->insertGetId(array_combine($field, $data3));
	$data3_son = [["关于我们", "about", $data3_id, 0, "", 0, "", 1, json_encode(["chinese" => "关于我们", "chinese_tw" => "關於我們", "english" => "About us"]), "", 3], ["服务条款", "tos", $data3_id, 0, "", 0, "", 1, json_encode(["chinese" => "服务条款", "chinese_tw" => "服務條款", "english" => "Terms of service"]), "", 3], ["隐私政策", "privacy", $data3_id, 0, "", 0, "", 1, json_encode(["chinese" => "隐私政策", "chinese_tw" => "隱私政策", "english" => "Privacy policy"]), "", 3]];
	foreach ($data3_son as $k => $v) {
		$_data3[] = array_combine($field, $v);
	}
	\App\Support\ThinkDbBridge::name("nav")->insertAll($_data3);
}

/**
 * 更新时创建默认的头部 底部导航
 * @throws \think\Exception
 * @throws \think\exception\PDOException
 */
function createWebDefaultMenu()
{
	$menu = new \app\common\logic\Menu();
	$www_top_id = $menu->addMenu(["name" => "官网头部导航", "menu_type" => "2"]);
	$www_bom_id = $menu->addMenu(["name" => "官网底部导航", "menu_type" => "3"]);
	\App\Support\ThinkDbBridge::name("menu_active")->where("id", 2)->update(["menuid" => $www_top_id]);
	\App\Support\ThinkDbBridge::name("menu_active")->where("id", 3)->update(["menuid" => $www_bom_id]);
}

/**
 * 会员中心导航，产品 高级设置 默认值
 * @return array|int|string
 */
function setNavSenior()
{
	return (new \app\common\logic\Menu())->setNavSenior();
}
