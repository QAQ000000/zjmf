<?php

function promoCodeDesc($data)
{
	$desc = "优惠码:" . $data["code"];
	if ($data["type"] == "percent") {
		$desc .= "- " . $data["value"] . "% ";
	} elseif ($data["type"] == "fixed") {
		$desc .= "- " . $data["value"] . " ";
	} elseif ($data["type"] == "override") {
		$desc .= "- 替换金额:" . $data["value"] . " ";
	} elseif ($data["type"] == "free") {
		$desc .= "- 免费安装 ";
	}
	if (!empty($data["recurring"])) {
		$desc .= "循环 折扣";
	} else {
		$desc .= "一次性 折扣";
	}
	return $desc;
}

/**
 * 客户关怀：注册用户超过XX天未登录
 * @param
 */
function registerLongTimeNoSee()
{
	$clientCares = \App\Support\ThinkDbBridge::name("client_care")->field("id,name,trigger,time,method,email_template_id,message_template_id,wechat_template_id,range_type")->where("trigger", "register_surpass")->where("status", 1)->order("id desc")->select();
	if (!empty($clientCares[0])) {
		foreach ($clientCares as $k => $clientCare) {
			$time = isset($clientCare["time"]) ? $clientCare["time"] : 0;
			$method = isset($clientCare["method"]) ? $clientCare["method"] : "";
			$clients = \App\Support\ThinkDbBridge::name("clients")->field("id,lastlogin")->select();
			$informClients = [];
			foreach ($clients as $client) {
				$lastLogin = $client["lastlogin"];
				$addTime = strtotime("+" . $time . " days", $lastLogin);
				if ($addTime <= time()) {
					array_push($informClients, $client["id"]);
				}
			}
			if ($method) {
				$methodArray = explode(",", $method);
				if (in_array("email", $methodArray)) {
					$email = new \app\common\logic\Email();
					$email->batchSendEmailBase($informClients, "general");
				}
				if (in_array("message", $methodArray)) {
				}
			}
		}
	}
	return true;
}

/**
 * 客户关怀：注册用户但未下单XX天
 * @param
 */
function registerNoOrder()
{
	$clientCares = \App\Support\ThinkDbBridge::name("client_care")->field("id,name,trigger,time,method,email_template_id,message_template_id,wechat_template_id,range_type")->where("trigger", "register_surpass")->where("status", 1)->order("id desc")->select();
	if (!empty($clientCares[0])) {
		foreach ($clientCares as $k => $clientCare) {
			$time = isset($clientCare["time"]) ?: 0;
			$method = isset($clientCare["method"]) ?: "";
			$clients = \App\Support\ThinkDbBridge::name("clients")->field("id,create_time")->select();
			$clientsArray = [];
			foreach ($clients as $client) {
				array_push($clientsArray, $client["id"]);
			}
			$hosts = \App\Support\ThinkDbBridge::name("host")->field("uid")->select();
			$hostArray = [];
			foreach ($hosts as $host) {
				array_push($hostArray, $host["uid"]);
			}
			$diff = array_diff($clientsArray, $hostArray);
			foreach ($diff as $client) {
				$createTime = $client["create_time"];
				$addTime = strtotime("+" . $time . " days", $createTime);
				if ($addTime <= time()) {
					array_push($informClients, $client);
				}
			}
			if ($method) {
				$methodArray = explode(",", $method);
				if (in_array("email", $methodArray)) {
					$email = new \app\common\logic\Email();
					$email->batchSendEmailBase($informClients, "general");
				}
				if (in_array("message", $methodArray)) {
				}
			}
		}
	}
	return true;
}

/**
 * 客户关怀：注册用户下单未支付XX天
 * @param
 */
function registerAndOrderNoPay()
{
	$clientCares = \App\Support\ThinkDbBridge::name("client_care")->field("id,name,trigger,time,method,email_template_id,message_template_id,wechat_template_id,range_type")->where("trigger", "register_surpass")->where("status", 1)->order("id desc")->select();
	if (!empty($clientCares[0])) {
		foreach ($clientCares as $k => $clientCare) {
			$method = isset($clientCare["method"]) ?: "";
			$clients = \App\Support\ThinkDbBridge::name("clients")->field("id")->select();
			$clientsArray = [];
			foreach ($clients as $client) {
				array_push($clientsArray, $client["id"]);
			}
			$hosts = \App\Support\ThinkDbBridge::name("host")->field("uid")->select();
			$hostArray = [];
			foreach ($hosts as $host) {
				array_push($hostArray, $host["uid"]);
			}
			$informClients = array_diff($clientsArray, $hostArray);
			if ($method) {
				$methodArray = explode(",", $method);
				if (in_array("email", $methodArray)) {
					$email = new \app\common\logic\Email();
					$email->batchSendEmailBase($informClients, "general");
				}
				if (in_array("message", $methodArray)) {
				}
			}
		}
	}
	return true;
}

function promoShow($code, $currencyid = "")
{
	if (empty($currencyid)) {
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("prefix", "suffix")->where("default", 1)->find();
	} else {
		$currency = \App\Support\ThinkDbBridge::name("currencies")->field("prefix", "suffix")->where("id", $currencyid)->find();
	}
	$promo = \App\Support\ThinkDbBridge::name("promo_code")->where("code", $code)->find();
	if (!$promo) {
		return "";
	}
	$show = "";
	$promo_cy = $promo["recurring"] == 1 ? " 循环" : " 一次性";
	if ($promo["type"] == "percent") {
		$show .= $promo["code"] . "-" . (100 - $promo["value"]) . "%" . $promo_cy;
	} elseif ($promo["type"] == "fixed") {
		$show .= $promo["code"] . "-" . $currency["prefix"] . $promo["value"] . $promo["suffix"] . $promo_cy;
	} elseif ($promo["type"] == "override") {
		$show .= $promo["code"] . "-" . $currency["prefix"] . $promo["value"] . $promo["suffix"] . " 置换价格";
	} else {
		$show .= "免费安装";
	}
	return $show;
}

function getAllPromoData($expiration = false)
{
	$currency = \App\Support\ThinkDbBridge::name("currencies")->field("id,code,prefix,suffix")->where("default", 1)->find();
	$prefix = $currency["prefix"];
	$suffix = $currency["suffix"];
	$promo_data = \App\Support\ThinkDbBridge::name("promo_code")->field("id,code,type,recurring,value,recurring,expiration_time")->where(function (\think\db\Query $query) use($expiration) {
		$time = time();
		if (!$expiration) {
			$query->whereRaw("expiration_time > ? or expiration_time = 0", [$time]);
		}
	})->select()->toArray();
	$promo_code_filter = [];
	foreach ($promo_data as $key => $value) {
		$promo_desc = $value["code"] . " - ";
		$promo_value = $value["value"];
		$promo_cy = $value["recurring"] == 1 ? " 循环" : " 一次性";
		switch ($value["type"]) {
			case "percent":
				$promo_desc .= $promo_value . "%" . $promo_cy;
				break;
			case "fixed":
				$promo_desc .= $prefix . $promo_value . $suffix . $promo_cy;
				break;
			case "override":
				$promo_desc .= $prefix . $promo_value . $suffix . " 置换价格";
				break;
			case "free":
				$promo_desc .= " 免费安装";
				break;
		}
		$value["promo_desc"] = $promo_desc;
		unset($value["type"]);
		unset($value["recurring"]);
		unset($value["value"]);
		if ($expiration) {
			if ($value["expiration_time"] > time() || $value["expiration_time"] == 0) {
				unset($value["expiration_time"]);
				$promo_code_filter["Active"][] = $value;
			} else {
				unset($value["expiration_time"]);
				$promo_code_filter["Expired"][] = $value;
			}
		} else {
			unset($value["expiration_time"]);
			$promo_code_filter[] = $value;
		}
	}
	return $promo_code_filter;
}
