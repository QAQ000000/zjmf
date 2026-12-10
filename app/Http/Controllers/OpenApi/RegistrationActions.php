<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\RegistrationEmailAllowlist;

trait RegistrationActions
{
	/**
	 * @title 注册
	 * @description
	 * return
	 * @author xiong
	 * @url /register
	 * @method POST
	 */
	public function register(\think\Request $request)
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$param = $this->request->param();
		$verification_code_key = "";
		if (!empty($param["phone"])) {
			$data = $param["phone"];
			if (!configuration("allow_register_phone")) {
				return json(["status" => 400, "msg" => "Mobile phone registration is not turned on"]);
			}
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require", "password" => "require|min:6|max:32", "qq" => "max:20", "username" => "max:20", "companyname" => "max:50", "address1" => "max:100"]);
			$validate->message(["phone.require" => "Mobile number cannot be empty", "phone.length" => "Phone length is 4-11 digits", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required", "qq.max" => "qq no more than 20 characters", "username.max" => "Username must not exceed 20 characters", "companyname.max" => "Company name no more than 20 characters", "address1.max" => "Address no more than 20 characters"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if (!empty($data["email"]) && !app(RegistrationEmailAllowlist::class)->allows($data["email"])) {
				return json(["status" => 400, "msg" => "This email domain is not allowed for registration"]);
			}
			if ($error = app(CaptchaManager::class)->openApiError("allow_register_phone_captcha", $data, $data["phone"] ?? null)) {
				return json($error);
			}
			if (empty($data["phone_code"])) {
				$account = "86" . $data["phone"];
			} else {
				$account = str_replace("+", "", $data["phone_code"]) . $data["phone"];
			}
			$verification_code_key = "verification_code_register_phone" . $account;
			if (!$this->verificationCodeMatches($verification_code_key, $data["code"] ?? null)) {
				return json(["status" => 400, "msg" => "Verification code error"]);
			}
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,password,second_verify,status")->where("phonenumber", $data["phone"])->find();
			if (!empty($client)) {
				return json(["status" => 400, "msg" => "This account already exists"]);
			}
		} elseif (!empty($param["email"])) {
			$data = $param["email"];
			if (!configuration("allow_register_email")) {
				return json(["status" => 400, "msg" => "Email registration is not opened"]);
			}
			$rules = ["email" => "require", "password" => "require|min:6|max:32", "qq" => "max:20", "username" => "max:20", "companyname" => "max:50", "address1" => "max:100"];
			if (configuration("allow_email_register_code")) {
				$rules["code"] = "require";
			}
			$validate = new \think\Validate($rules);
			$validate->message(["email.require" => "Email can not be empty", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required", "qq.max" => "qq no more than 20 characters", "username.max" => "Username must not exceed 20 characters", "companyname.max" => "Company name no more than 20 characters", "address1.max" => "Address no more than 20 characters"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if (!\think\facade\Validate::isEmail($data["email"])) {
				return json(["status" => 400, "msg" => "Email format error"]);
			}
			if (!app(RegistrationEmailAllowlist::class)->allows($data["email"])) {
				return json(["status" => 400, "msg" => "This email domain is not allowed for registration"]);
			}
			if ($error = app(CaptchaManager::class)->openApiError("allow_register_email_captcha", $data, $data["email"] ?? null)) {
				return json($error);
			}
			if (configuration("allow_email_register_code")) {
				$verification_code_key = "verification_code_register_email" . $data["email"];
				if (!$this->verificationCodeMatches($verification_code_key, $data["code"] ?? null)) {
					return json(["status" => 400, "msg" => "Verification code error"]);
				}
			}
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,password,second_verify,status")->where("email", $data["email"])->find();
			if (!empty($client)) {
				return json(["status" => 400, "msg" => "This account already exists"]);
			}
		} else {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$login_register = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
		if (!empty($login_register[0])) {
			$allow = config("login_register_custom_require");
			foreach ($login_register as $v) {
				if ($v["require"] && empty($data["system_fields"][$v["name"]])) {
					return json(["status" => 400, "msg" => $allow[$v["name"]] . "必填"]);
				}
			}
		}
		if (isset($data["custom_fields"]) && is_array($data["custom_fields"]) && !empty($data["custom_fields"])) {
			$custom_fields = $data["custom_fields"];
			foreach ($custom_fields as $k => $v) {
				$tmp = \App\Support\ThinkDbBridge::name("customfields")->where("id", $k)->find();
				if (empty($tmp)) {
					return json(["status" => 400, "msg" => "Custom field parameter error"]);
				}
			}
		}
		$sale_id = $this->getSalerId($data["sale_id"]);
		$data_clients = ["username" => !empty($data["system_fields"]["username"]) ? $data["system_fields"]["username"] : $data["phone"] ?? substr($data["email"], 0, strpos($data["email"], "@")), "email" => !empty($data["email"]) ? $data["email"] : "", "avatar" => "用户头像2-" . rand(10, 20) . ".jpg", "phone_code" => !empty($data["phone_code"]) ? $data["phone_code"] : "86", "phonenumber" => !empty($data["phone"]) ? $data["phone"] : "", "currency" => getDefaultCurrencyId(), "password" => !empty($data["password"]) ? cmf_password($data["password"]) : "", "lastloginip" => get_client_ip(0, true), "create_time" => time(), "lastlogin" => time(), "status" => 1, "defaultgateway" => gateway_list()[0]["name"] ?? "", "sale_id" => !empty($sale_id) ? $sale_id : 0, "qq" => $data["system_fields"]["qq"] ?? "", "companyname" => $data["system_fields"]["companyname"] ?? "", "address1" => $data["system_fields"]["address1"] ?? "", "api_password" => aesPasswordEncode(randStrToPass(12, 0)), "marketing_emails_opt_in" => configuration("marketing_emails_opt_in"), "api_open" => 0];
		$userId = \App\Support\ThinkDbBridge::name("clients")->insertGetId($data_clients);
		if (!empty($data["custom_fields"])) {
			foreach ($data["custom_fields"] as $k => $v) {
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->insert(["fieldid" => $k, "relid" => $userId, "value" => $v, "create_time" => time()]);
			}
		}
		app(\App\Services\Bots\BotAccountNotifications::class)->registered((int) $userId);
		if (!empty($param["email"])) {
			$email = new \app\common\logic\Email();
			$email->sendEmailBase($userId, "注册成功", "general", true);
		} elseif (!empty($param["phone"])) {
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type[strtolower("Registration_Success")], $userId, $sms);
			if ($client) {
				$params = ["system_companyname" => configuration("company_name"), "username" => $data["system_fields"]["username"]];
				$ret = sendmsglimit($client["phonenumber"]);
				if ($ret["status"] !== 400) {
					$ret = $sms->sendSms($message_template_type[strtolower("Registration_Success")], $client["phone_code"] . $client["phonenumber"], $params, false, $userId);
					if ($ret["status"] == 200) {
						$data_sendmsglimit = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
						\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data_sendmsglimit);
					}
				}
			}
		}
		update_aff($userId, 1);
		updateUgp($userId);
		$userinfo["id"] = $userId;
		$userinfo["username"] = $data["system_fields"]["username"];
		$jwt = createJwt($userinfo);
		$userinfo["jwt"] = $jwt;
		if ($verification_code_key !== "") {
			\think\facade\Cache::rm($verification_code_key);
		}
		return json(["jwt" => $jwt, "status" => 200, "msg" => "registration success"]);
	}
}
