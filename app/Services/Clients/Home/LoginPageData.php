<?php

namespace App\Services\Clients\Home;

final class LoginPageData
{
	public function settingsResult()
	{
		$data = [];
		$data["allow_phone"] = !configuration("allow_phone") ? 0 : 1;
		$data["allow_email"] = !configuration("allow_email") ? 0 : 1;
		$data["allow_wechat"] = !configuration("allow_wechat") ? 0 : 1;
		$data["allow_email_register_code"] = !configuration("allow_email_register_code") ? 0 : 1;
		$data["clients_profoptional"] = explode(",", configuration("clients_profoptional") ?? "") ?? [];
		$allow_phone = !configuration("allow_phone") ? 0 : 1;
		$allow_id = !configuration("allow_id") ? 0 : 1;
		$allow_email = !configuration("allow_email") ? 0 : 1;
		$allow_wechat = !configuration("allow_wechat") ? 0 : 1;
		$data["allow_register_phone"] = configuration("allow_register_phone") == null ? $allow_phone : intval(configuration("allow_register_phone"));
		$data["allow_register_email"] = configuration("allow_register_email") == null ? $allow_email : intval(configuration("allow_register_email"));
		$data["allow_register_wechat"] = configuration("allow_register_wechat") == null ? $allow_wechat : intval(configuration("allow_register_wechat"));
		$data["allow_login_phone"] = configuration("allow_login_phone") == null ? $allow_phone : intval(configuration("allow_login_phone"));
		$data["allow_login_email"] = configuration("allow_login_email") == null ? $allow_email : intval(configuration("allow_login_email"));
		$data["allow_login_wechat"] = configuration("allow_login_wechat") == null ? $allow_wechat : intval(configuration("allow_login_wechat"));
		$data["allow_id"] = configuration("allow_id") == null ? $allow_wechat : intval(configuration("allow_id"));
		$data["server_clause_url"] = configuration("server_clause_url") ?? "";
		$data["privacy_clause_url"] = configuration("privacy_clause_url") ?? "";
		$data["saler"] = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
		$data["setsaler"] = configuration("sale_reg_setting") ? configuration("sale_reg_setting") : 0;
		$data["allow_second_verify"] = configuration("second_verify_home") ?? 0;
		$data["second_verify_action_home"] = explode(",", configuration("second_verify_action_home") ?? "");
		$data["cart_product_description"] = configuration("cart_product_description") ?: "";
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getClientCustomField();
		$data["fields"] = $fields;
		$data["login_register_custom_require"] = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
		$data["allow_login_register_sms_global"] = sendGlobal();
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data];
	}

	public function countriesResult()
	{
		if (!checkPhoneLogin()) {
			return ["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码"), "data" => []];
		}
		return ["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => getCountryCode()];
	}
}
