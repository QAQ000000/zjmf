<?php

/**
 * 获取产品类型字符串连接
 * @return string
 */
function getProductTypeString()
{
	return implode(",", array_keys(config("product_type")));
}

function getAppTypeString()
{
	return implode(",", array_keys(config("developer_app_product_type")));
}

function getAppModuleString()
{
	return implode(",", array_keys(config("developer_app_type")));
}

function getCountryCode()
{
	$lang = think_cookie("language") ?: "zh-cn";
	if ($lang == "zh-cn") {
		$sms = \App\Support\ThinkDbBridge::name("sms_country")->fieldRaw("concat(\"+\",phone_code) as phone_code,concat(\"+\",phone_code,\"(\",name_zh,\")\") as link")->order("phone_code asc")->select()->toArray();
	} else {
		$sms = \App\Support\ThinkDbBridge::name("sms_country")->fieldRaw("concat(\"+\",phone_code) as phone_code,concat(\"+\",phone_code,\"(\",name,\")\") as link")->order("phone_code asc")->select()->toArray();
	}
	return $sms;
}

/**
 * 获取产品组信息
 */
function get_product_groups()
{
	$filterproductgroups = [];
	$productgroups = db("product_groups")->field("id,name,headline,tagline,order")->order("order", "asc")->select();
	foreach ($productgroups as $key => $productgroup) {
		$filterproductgroups[$key] = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $productgroup);
	}
	return $filterproductgroups;
}

/**
 * 获取产品组信息
 */
function get_product_group()
{
	$filterproductgroups = [];
	$productgroups = db("product_groups")->field("id,name")->select();
	foreach ($productgroups as $key => $productgroup) {
		$filterproductgroups[$key] = array_map(function ($v) {
			return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
		}, $productgroup);
	}
	return $filterproductgroups;
}

/**
 * 获取产品开通条件
 */
function get_product_condition($id)
{
	return db("products")->where("id", $id)->value("auto_setup");
}

function getProductList($type = 0, $id = 0)
{
	$groups = get_product_groups();
	if (!$groups) {
		return $groups;
	}
	$query = db("products")->field("id,name,type,api_type,gid")->whereIn("gid", array_column($groups, "id"))
		->where("retired", 0)->order("order", "asc");
	if (isset($type)) {
		$query->where("id", "<>", $id);
	}
	$productsByGroup = [];
	foreach ($query->select() as $product) {
		$gid = $product["gid"];
		unset($product["gid"]);
		$product["type"] = config("product_type")[$product["type"]] ?? null;
		$productsByGroup[$gid][] = $product;
	}
	foreach ($groups as $k => $v) {
		$groups[$k]["product"] = $productsByGroup[$v["id"]] ?? [];
	}
	return $groups;
}

function getProductLists($is_resource = false, $pid = 0)
{
	$where = static function (\think\db\Query $query) use ($is_resource, $pid) {
		if ($is_resource) {
			$query->where("resource_pid", "=", 0);
		}
		if ($pid) {
			$query->whereOr("id", $pid);
		}
	};
	return \App\Support\ProductGroupPicker::groups("sale_products", "id,gid as pid,name,type", condition: $where);
}

function getuserProductLists()
{
	return \App\Support\ProductGroupPicker::groups("user_products");
}

function getUserProductListss($id)
{
	return \App\Support\ProductGroupPicker::groups("user_products", excludeGroup: true, groupId: $id);
}

function getProductListss($id)
{
	return \App\Support\ProductGroupPicker::groups("sale_products", excludeGroup: true, groupId: $id);
}

function getProductListbypid($ids)
{
	try {
		$groups = db("product_groups")->alias("c")->field("c.id,c.name")->join("products p", "p.gid=c.id")->where(function (\think\db\Query $query) use($ids) {
			if (!empty($ids)) {
				$query->where("p.id", "in", $ids);
			}
		})->group("c.id")->select()->toArray();
		foreach ($groups as $k => $v) {
			$groupid = $v["id"];
			$groups[$k]["pid"] = 0;
			$groups[$k]["name"] = $v["name"];
			$groups[$k]["children"] = db("products")->alias("c")->field("c.id,c.name,c.gid")->join("product_groups p", "p.id=c.gid")->where("p.id", $v["id"])->where(function (\think\db\Query $query) use($ids) {
				if (!empty($ids)) {
					$query->where("c.id", "in", $ids);
				}
			})->select()->toArray();
		}
		return $groups;
	} catch (Exception $e) {
		return "";
	}
}

function checkDeveloperApp($pid)
{
	$developer_app = \App\Support\ThinkDbBridge::name("products")->field("type")->where("id", $pid)->where("hidden", 0)->where("p_uid", ">", 0)->find();
	return $developer_app ?? [];
}
