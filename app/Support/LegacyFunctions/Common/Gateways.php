<?php

/**
 * 判断网关是否开通并激活
 */
function get_gateway_status($name)
{
	if (\App\Services\Logic\GatewayDirectory::isRetired($name)) {
		return null;
	}
	$where = ["status" => 1, "module" => "gateways", "name" => $name];
	$id = db("plugin")->where($where)->value("id");
	return $id;
}

/**
 * 可用【支付】网关列表
 */
function gateway_list($module = "gateways", $status = 1)
{
	return app(\App\Services\Logic\GatewayDirectory::class)->listWithIcons($status);
}

/**
 * 可用【支付】网关列表
 */
function gateway_list1($module = "gateways", $status = 1)
{
	return app(\App\Services\Logic\GatewayDirectory::class)->listWithoutIcons($status);
}

/**
 * 获取网关信息
 * @param $type
 * @return mixed
 */
function getGatewayInfo($type)
{
	$lowerName = lower_str_type($type);
	$res["gateways_dir"] = "gateways\\" . $lowerName . "\\" . $type . "Plugin";
	$res["typename"] = $lowerName . "_handle";
	$res["typename"] = cmf_parse_name($res["typename"], 1);
	return $res;
}

function getGatewayName($name)
{
	return strtolower(preg_replace("/(?<=[a-z])([A-Z])/", "_\$1", $name));
}

function getGateway($uid)
{
	$client_gateway = \App\Support\ClientRequestRecord::read((int) $uid)["defaultgateway"] ?? null;
	$gateways = gateway_list1();
	foreach ($gateways as $v) {
		if ($client_gateway == $v["id"]) {
			$client_gateway = $v["name"];
		}
	}
	if (empty($client_gateway) || \App\Services\Logic\GatewayDirectory::isRetired($client_gateway)) {
		$client_gateway = $gateways[0]["name"] ?? null;
	}
	return $client_gateway;
}

function gateway_list_openapi($module = "gateways", $status = 1)
{
	return app(\App\Services\Logic\GatewayDirectory::class)->listForOpenApi($status);
}
