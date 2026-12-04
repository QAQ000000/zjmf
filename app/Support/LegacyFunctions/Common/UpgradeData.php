<?php

function executePrivate($class, $fun, ...$args)
{
	$ref_class = new ReflectionClass($class);
	$instance = $ref_class->newInstance();
	$method = $ref_class->getmethod($fun);
	$method->setAccessible(true);
	$result = $method->invoke($instance, ...$args);
	return $result;
}

function updateProductVersion()
{
	\App\Support\ThinkDbBridge::name("products")->where("location_version", "<>", 0)->setInc("location_version");
	\App\Support\ThinkDbBridge::name("product_groups")->where("gid", 0)->update(["gid" => 1]);
	return true;
}

function updateBates()
{
	$updatebates = configuration("updatebates");
	$updatebates1 = configuration("updatepromobates");
	if (empty($updatebates) || $updatebates == 0) {
		$user_product_bates = \App\Support\ThinkDbBridge::name("user_product_bates")->field("id,bates")->where("type", 1)->select()->toArray();
		foreach ($user_product_bates as $key => $value) {
			\App\Support\ThinkDbBridge::name("user_product_bates")->where("id", $value["id"])->update(["bates" => 100 - $value["bates"]]);
		}
		$promo_code = \App\Support\ThinkDbBridge::name("promo_code")->field("id,value")->where("type", "percent")->select()->toArray();
		foreach ($promo_code as $key => $value) {
			\App\Support\ThinkDbBridge::name("promo_code")->where("id", $value["id"])->update(["value" => 100 - $value["value"]]);
		}
		updateconfiguration("updatebates", 1);
	} else {
		if (empty($updatebates1) || $updatebates1 == 0) {
			$promo_code = \App\Support\ThinkDbBridge::name("promo_code")->field("id,value")->where("type", "percent")->select()->toArray();
			foreach ($promo_code as $key => $value) {
				\App\Support\ThinkDbBridge::name("promo_code")->where("id", $value["id"])->update(["value" => 100 - $value["value"]]);
			}
			updateconfiguration("updatepromobates", 1);
		}
	}
}

function checkDefaultProductGroup()
{
	$tmp = \App\Support\ThinkDbBridge::name("product_first_groups")->where("id", 1)->find();
	if (empty($tmp)) {
		\App\Support\ThinkDbBridge::name("product_first_groups")->insert(["id" => 1, "name" => "默认分组", "hidden" => 0, "order" => 0, "create_time" => time(), "update_time" => 0]);
	}
	return true;
}

function changeProductCycle()
{
	if (!configuration("change_product_cycle_to_recurring")) {
		$products = \App\Support\ThinkDbBridge::name("products")->field("id,pay_type")->select()->toArray();
		foreach ($products as $product) {
			$pay_type = json_decode($product["pay_type"], true);
			if ($pay_type["pay_type"] == "day" || $pay_type["pay_type"] == "hour") {
				$pay_type["pay_type"] = "recurring";
				$pay_type_new = json_encode($pay_type);
				\App\Support\ThinkDbBridge::name("products")->where("id", $product["id"])->update(["pay_type" => $pay_type_new]);
			}
		}
		updateconfiguration("change_product_cycle_to_recurring", 1);
	}
	return true;
}

function CompatibleOldVersionThree()
{
	if (!configuration("certification_compatible_old")) {
		$data = [];
		$certifi_select = (string) configuration("certifi_select");
		$arr = explode(",", $certifi_select) ?: [];
		if (in_array("three", $arr)) {
			$certifi_three_type = configuration("certifi_three_type");
			if ($certifi_three_type == "two") {
				$certifi_three_type = 2;
			} elseif ($certifi_three_type == "three") {
				$certifi_three_type = 3;
			} else {
				$certifi_three_type = 4;
			}
			$threehc_config = ["module_name" => "华辰--三要素", "app_code" => configuration("certifi_appcode"), "type" => $certifi_three_type, "amount" => 0, "free" => 0];
			$data[] = ["type" => 1, "has_admin" => 0, "status" => 1, "create_time" => time(), "name" => "Threehc", "title" => "华辰--三要素", "url" => "", "hooks" => "", "author" => "顺戴网络", "author_url" => "", "version" => "1.0", "description" => "三要素--深圳华辰", "config" => json_encode($threehc_config), "module" => "certification", "order" => 0];
		}
		if (in_array("phonethree", $arr)) {
			$phonethree_config = ["module_name" => "手机三要素", "app_code" => configuration("certifi_phonethree_appcode"), "amount" => 0, "free" => 0];
			$data[] = ["type" => 1, "has_admin" => 0, "status" => 1, "create_time" => time(), "name" => "Phonethree", "title" => "手机三要素", "url" => "", "hooks" => "", "author" => "顺戴网络", "author_url" => "", "version" => "1.0", "description" => "手机三要素", "config" => json_encode($phonethree_config), "module" => "certification", "order" => 0];
		}
		if (in_array("ali", $arr)) {
			$ali_config = ["module_name" => "芝麻信用", "app_id" => configuration("certifi_app_id"), "biz_code" => configuration("certifi_alipay_biz_code"), "public_key" => configuration("certifi_alipay_public_key"), "private_key" => configuration("certifi_merchant_private_key"), "amount" => 0, "free" => 0];
			$data[] = ["type" => 1, "has_admin" => 0, "status" => 1, "create_time" => time(), "name" => "Ali", "title" => "芝麻信用", "url" => "", "hooks" => "", "author" => "顺戴网络", "author_url" => "", "version" => "1.0", "description" => "芝麻信用", "config" => json_encode($ali_config), "module" => "certification", "order" => 0];
		}
		if (!empty($data[0])) {
			\App\Support\ThinkDbBridge::name("plugin")->insertAll($data);
		}
		$sms = [];
		if (configuration("smsbao_account")) {
			$sms["smsbao"] = ["title" => "短信宝", "description" => "短信宝", "help_url" => "http://www.smsbao.com/", "config" => ["user" => configuration("smsbao_account"), "pass" => configuration("smsbao_pwd"), "sign" => configuration("smsbao_mobile_signature")]];
		}
		if (configuration("aliyun_mobile_accesskeyid") != "Your Ali Key ID" && configuration("aliyun_mobile_accesskeyid")) {
			$sms["aliyun"] = ["title" => "阿里云", "description" => "阿里云", "help_url" => "https://www.aliyun.com/product/sms", "config" => ["AccessKeyId" => configuration("aliyun_mobile_accesskeyid"), "AccessKeySecret" => configuration("aliyun_mobile_accesskeysecret"), "SignName" => configuration("aliyun_mobile_signature")]];
		}
		if (configuration("submail_app_id") != "Your Submail APP ID" && configuration("submail_app_id")) {
			$sms["submail"] = ["title" => "赛邮", "description" => "赛邮", "help_url" => "https://www.mysubmail.com/", "config" => ["app_id" => configuration("submail_app_id"), "app_key" => configuration("submail_app_key"), "app_sign" => configuration("submail_sign_name"), "international_app_id" => configuration("submail_international_app_id"), "international_app_key" => configuration("submail_international_app_key"), "international_app_sign" => configuration("submail_international_sign_name")]];
		}
		$insertAll = [];
		foreach ($sms as $k => $v) {
			$plug = [];
			$plug["type"] = 1;
			$plug["has_admin"] = 0;
			$plug["status"] = 1;
			$plug["create_time"] = 1618883096;
			$plug["name"] = ucfirst($k);
			$plug["title"] = $v["title"];
			$plug["author"] = "智简魔方";
			$plug["version"] = "1.0";
			$plug["description"] = $v["description"];
			$plug["help_url"] = $v["help_url"];
			$plug["module"] = "sms";
			$plug["config"] = json_encode($v["config"]);
			$insertAll[] = $plug;
		}
		if (count($insertAll)) {
			\App\Support\ThinkDbBridge::name("plugin")->insertAll($insertAll);
		}
		productMenu();
		updateconfiguration("certification_compatible_old", 1);
	}
	return true;
}

/**
 * 同步通用接口组，之前的数据
 * @return mixed|void
 */
function serversTransfer()
{
	try {
		return \App\Support\ThinkDbBridge::transaction(function () {
			$servers = \App\Support\ThinkDbBridge::name("servers")->field("type,gid,id")->select()->toArray();
			if (empty($servers)) {
				return null;
			}
			$servers_group = \App\Support\ThinkDbBridge::name("server_groups")->field("type, id")->select()->toArray();
			if (empty($servers_group)) {
				return null;
			}
			$servers = array_column($servers, null, "id");
			$servers_group = array_column($servers_group, null, "id");
			foreach ($servers as $key => $val) {
				if ($val["type"]) {
					continue;
				}
				if (!isset($servers_group[$val["gid"]])) {
					continue;
				}
				if (!$servers_group[$val["gid"]]["type"]) {
					continue;
				}
				\App\Support\ThinkDbBridge::name("servers")->where("id", $val["id"])->update(["type" => $servers_group[$val["gid"]]["type"]]);
			}
		});
	} catch (Throwable $e) {
		return false;
	}
}

function manualHostOld()
{
	\App\Support\ThinkDbBridge::startTrans();
	try {
		$upper_reaches = \App\Support\ThinkDbBridge::name("upper_reaches")->select()->toArray();
		foreach ($upper_reaches as $v) {
			$insert1 = ["name" => $v["name"], "des" => $v["bz"], "contact_way" => $v["phone"], "create_time" => $v["create_time"], "type" => "manual"];
			$id = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->insertGetId($insert1);
			\App\Support\ThinkDbBridge::name("upper_reaches_res")->where("pid", $v["id"])->update(["pid" => $id]);
			\App\Support\ThinkDbBridge::name("products")->where("upper_reaches_id", $v["id"])->update(["upper_reaches_id" => $id]);
		}
		\App\Support\ThinkDbBridge::commit();
		return true;
	} catch (Exception $e) {
		\App\Support\ThinkDbBridge::rollback();
		return false;
	}
}

function updateConfigOptionUnit()
{
	$type = config("configurable_option_type_name");
	$new_type = array_column($type, "unit", "id");
	$options = \App\Support\ThinkDbBridge::name("product_config_options")->group("option_type")->column("option_type");
	array_walk($options, function ($value) use($new_type) {
		\App\Support\ThinkDbBridge::name("product_config_options")->where("option_type", $value)->update(["unit" => $new_type[$value]]);
	});
	return true;
}
