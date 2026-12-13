<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\RegistrationEmailAllowlist;

final class ClientRegistration
{
	public function __construct(private readonly \think\Request $request) {}

	public function registerPhone()
	{
		if (!checkPhoneRegister()) {
			return json(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|string|length:4,11", "phone_code" => "string", "code" => "require|string", "password" => "require|string|min:6|max:255|confirm:checkPassword", "qq" => "max:20", "username" => "max:20", "companyname" => "max:50", "address1" => "max:100"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码传输内容过长", "password.confirm" => "两次密码不一致", "code.require" => "验证码必填", "qq.max" => "qq不超过20个字符", "username.max" => "用户名不超过20个字符", "companyname.max" => "公司名不超过20个字符", "address1.max" => "地址不超过20个字符"]);
			$data = $this->request->param();
			$data["checkPassword"] = $data["repassword"] ?? $data["checkPassword"] ?? null;
			foreach (["phone", "phone_code", "code"] as $field) {
				if (is_int($data[$field] ?? null)) {
					$data[$field] = (string) $data[$field];
				}
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$login_register = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
			if (!empty($login_register[0])) {
				$allow = config("login_register_custom_require");
				foreach ($login_register as $v) {
					if ($v["require"] && empty($data[$v["name"]])) {
						return json(["status" => 400, "msg" => $allow[$v["name"]] . "必填"]);
					}
				}
			}
			if (isset($data["fields"]) && is_array($data["fields"]) && !empty($data["fields"])) {
				$fields = $data["fields"];
				foreach ($fields as $k => $v) {
					$tmp = \App\Support\ThinkDbBridge::name("customfields")->where("id", $k)->find();
					if (empty($tmp)) {
						return json(["status" => 400, "msg" => "参数错误"]);
					}
				}
			}
			$phone_code = trim($data["phone_code"] ?? "");
			$mobile = trim($data["phone"]);
			if (self::phoneExists($mobile, $phone_code)) {
				return json(["status" => 400, "msg" => lang("账号已存在，请前往登录")]);
			}
			if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
				$phone = $mobile;
				$phone_code = "86";
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . "-" . $mobile;
				} else {
					$phone = $phone_code . "-" . $mobile;
				}
			}
			if (cmf_check_mobile($phone)) {
				$user["phone_code"] = $phone_code;
				$user["phonenumber"] = $mobile;
				$user["password"] = $data["password"];
				$user["qq"] = $data["qq"] ?? "";
				$user["username"] = $data["username"] ?? "";
				$user["companyname"] = $data["companyname"] ?? "";
				$user["address1"] = $data["address1"] ?? "";
				$user["fields"] = $fields ?? [];
				$rand = rand(1, 20);
				if ($rand < 10) {
					$user["avatar"] = "用户头像2-0" . $rand . ".jpg";
				} else {
					$user["avatar"] = "用户头像2-" . $rand . ".jpg";
				}
				$code = tp_cache("registertel" . $mobile);
				if (empty($code)) {
					return json(["status" => 400, "msg" => "验证码已过期"]);
				}
				if (trim($data["code"]) == $code) {
					$clientsModel = new \app\home\model\ClientsModel();
					$data["sale_id"] = app(RegistrationSalesperson::class)->select($data["sale_id"] ?? 0);
					$user["sale_id"] = $data["sale_id"];
					$log = $clientsModel->register($user, 1);
					return $log;
				} else {
					return json(["status" => 400, "msg" => "验证码错误"]);
				}
			} else {
				return json(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function registerEmail()
	{
		if (!checkEmailRegister()) {
			return json(["status" => 400, "msg" => lang("未开启邮箱登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$requireCode = (bool) configuration("allow_email_register_code");
			$rules = ["email" => "require|string", "password" => "require|string|min:6|max:255|confirm:checkPassword", "qq" => "max:20", "username" => "max:20", "companyname" => "max:50", "address1" => "max:100"];
			if ($requireCode) {
				$rules["code"] = "require|string";
			}
			$validate = new \think\Validate($rules);
			$validate->message(["email.require" => "邮箱不能为空", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码传输内容过长", "password.confirm" => "两次密码不一致", "code.require" => "验证码必填", "qq.max" => "qq不超过20个字符", "username.max" => "用户名不超过20个字符", "companyname.max" => "公司名不超过20个字符", "address1.max" => "地址不超过20个字符"]);
			$data = $this->request->param();
			// Without an email code the registration submit is the captcha gate.
			if (!$requireCode
				&& !app(CaptchaManager::class)->verifyIfRequired("allow_register_email_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$data["checkPassword"] = $data["repassword"] ?? $data["checkPassword"] ?? null;
			if (is_int($data["code"] ?? null)) {
				$data["code"] = (string) $data["code"];
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$login_register = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
			if (!empty($login_register[0])) {
				$allow = config("login_register_custom_require");
				foreach ($login_register as $v) {
					if ($v["require"] && empty($data[$v["name"]])) {
						return json(["status" => 400, "msg" => $allow[$v["name"]] . "必填"]);
					}
				}
			}
			if (isset($data["fields"]) && is_array($data["fields"]) && !empty($data["fields"])) {
				$fields = $data["fields"];
				foreach ($fields as $k => $v) {
					$tmp = \App\Support\ThinkDbBridge::name("customfields")->where("id", $k)->find();
					if (empty($tmp)) {
						return json(["status" => 400, "msg" => "参数错误"]);
					}
				}
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["email"] = $email = trim($data["email"]);
			$user["qq"] = $data["qq"] ?? "";
			$user["username"] = $data["username"] ?? "";
			$user["companyname"] = $data["companyname"] ?? "";
			$user["address1"] = $data["address1"] ?? "";
			$user["fields"] = $fields ?? [];
			$rand = rand(1, 20);
			if ($rand < 10) {
				$user["avatar"] = "用户头像2-0" . $rand . ".jpg";
			} else {
				$user["avatar"] = "用户头像2-" . $rand . ".jpg";
			}
			if (self::emailExists($email)) {
				return json(["status" => 400, "msg" => lang("账号已存在，请前往登录")]);
			}
			if (\think\facade\Validate::isEmail($email)) {
				if (!app(RegistrationEmailAllowlist::class)->allows($email)) {
					return json(["status" => 400, "msg" => "该邮箱域名不允许注册"]);
				}
				if ($requireCode) {
					$code = tp_cache("registeremail" . $email);
					if (empty($code)) {
						return json(["status" => 400, "msg" => "验证码已过期"]);
					}
					if (trim($data["code"]) == $code) {
						$data["sale_id"] = app(RegistrationSalesperson::class)->select($data["sale_id"] ?? 0);
						$user["sale_id"] = $data["sale_id"];
						$log = $clientsModel->register($user, 2);
						return $log;
					} else {
						return json(["status" => 400, "msg" => "验证码错误"]);
					}
				} else {
					$data["sale_id"] = app(RegistrationSalesperson::class)->select($data["sale_id"] ?? 0);
					$user["sale_id"] = $data["sale_id"];
					$log = $clientsModel->register($user, 2);
					return $log;
				}
			} else {
				return json(["status" => 400, "msg" => "请输入正确的邮箱"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public static function phoneExists($phone, $phone_code)
	{
		$clients = \App\Support\ThinkDbBridge::name("clients");
		if (sendGlobal() == 1) {
			if (empty($phone_code)) {
				$phone_code = "86";
			}
			$clients->where("phone_code", $phone_code);
		}
		$clients->where("phonenumber", $phone);
		$count = $clients->count();
		return $count > 0 ? true : false;
	}

	public static function emailExists($email)
	{
		$count = \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->count();
		return $count > 0 ? true : false;
	}
}
