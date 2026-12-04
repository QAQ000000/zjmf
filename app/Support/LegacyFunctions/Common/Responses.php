<?php

function localAPI($class, $data = [])
{
	$array = explode("_", $class);
	$module = $array[0];
	$action = $array[1];
	if (strtolower(\think\facade\Request::action()) == strtolower($action)) {
		return ["status" => 400, "msg" => "不能调用当前函数"];
	}
	$result = controller("openapi/" . $module);
	foreach ($data as $k => $v) {
		request()->{$k} = $v;
	}
	$result = $result->{$action}()->getData();
	return $result;
}

/**
 * 返回json数据
 * @param string $data
 * @param int $status
 * @param string $msg
 * @return \think\response\Json
 */
function j($data = "", $status = 400, $msg = "")
{
	return jsonrule(["data" => $data, "status" => $status, "msg" => $msg]);
}

function jsonrule($data = [], $code = 200, $header = [], $options = [])
{
	if (!is_array($data)) {
		$data = ["status" => $code === 200 ? 200 : 400, "msg" => (string) $data];
	}
	if (defined("VIEW_TEMPLATE_RETURN_ARRAY") && VIEW_TEMPLATE_RETURN_ARRAY === true) {
		return $data;
	}
	$sessionAdminId = session("ADMIN_ID");
	$user = \App\Support\AdminRequestRecord::read((int) $sessionAdminId);
	$data["identify"] = sub_strs(request()->url());
	$data["action"] = request()->action();
	$data["is_sale"] = $user["is_sale"] ?? null;
	$data["per_page_limit"] = configuration("per_page_limit") ?? 50;
	return \think\Response::create($data, "json", $code, $header, $options);
}

function jsons($data = [], $code = 200, $header = [], $options = [])
{
	if ($data instanceof \Symfony\Component\HttpFoundation\Response) {
		return $data;
	}
	if (defined("VIEW_TEMPLATE_RETURN_ARRAY") && VIEW_TEMPLATE_RETURN_ARRAY === true) {
		return $data;
	}
	if (is_array($data)) {
		$data["is_aff"] = configuration("affiliate_enabled");
	}
	return \think\Response::create($data, "json", $code, $header, $options);
}

function jsonseparate($data = [], $code = 200, $header = [], $options = [])
{
	return \think\Response::create($data, "json", $code, $header, $options);
}

function sub_strs($strs)
{
	$str = str_replace("/admin/", "", $strs);
	if (strpos($str, "?") > 0) {
		$str = substr($str, 0, strpos($str, "?"));
	}
	if (strpos($str, "/") > 0) {
		$str = substr($str, 0, strpos($str, "/"));
	}
	return $str;
}
