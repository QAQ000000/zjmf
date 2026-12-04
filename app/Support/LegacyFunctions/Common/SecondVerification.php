<?php

function isSecondVerify($action, $admin = false, $uid = "")
{
	if (empty($action)) {
		return false;
	}
	$action = cmf_parse_name($action, 0);
	if ($admin) {
		if (configuration("second_verify_admin")) {
			$allow_action = explode(",", configuration("second_verify_action_admin"));
			if (in_array($action, $allow_action)) {
				return true;
			}
		}
	} else {
		$uid = $uid ? intval($uid) : request()->uid;
		$second_verify = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->value("second_verify");
		if (configuration("second_verify_home") && $second_verify) {
			$allow_action = explode(",", configuration("second_verify_action_home"));
			if (in_array($action, $allow_action)) {
				return true;
			}
		}
	}
	return false;
}

function secondVerifyResultHome($action = "")
{
	$action = $action ? $action : request()->action();
	$client = \App\Support\ThinkDbBridge::name("clients")->field("id,phonenumber,email")->where("id", request()->uid)->find();
	$mobile = $client["phonenumber"];
	$email = $client["email"];
	if (issecondverify($action, false, $client["id"])) {
		$action = cmf_parse_name($action, 0);
		$code = request()->code;
		if (empty($code)) {
			return ["status" => 400, "msg" => "请输入验证码"];
		}
		if ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email)) {
			return ["status" => 400, "msg" => "验证码错误"];
		}
	}
	tp_cache($action . "_" . $mobile, null);
	tp_cache($action . "_" . $email, null);
	return ["status" => 200];
}

function secondVerifyResultAdmin($action = "", bool $required = false)
{
	$action = $action ? $action : request()->action();
	$result = \App\Support\ThinkDbBridge::name("user")->where("id", cmf_get_current_admin_id())->find();
	$email = $result["user_email"] ?? "";
	if ($required || issecondverify($action, true)) {
		$code = request()->code;
		if (!is_scalar($code) || (string) $code === "") {
			return ["status" => 400, "msg" => "验证码不能为空"];
		}
		$expected = tp_cache($action . "_admin_" . $email);
		if ($email === "" || !is_scalar($expected) || !hash_equals((string) $expected, (string) $code)) {
			return ["status" => 400, "msg" => "验证码错误"];
		}
	}
	tp_cache($action . "_admin_" . $email, null);
	return ["status" => 200];
}
