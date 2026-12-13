<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\ClientLoginAttempts;
use App\Support\PasswordTransport;

final class ClientAuthentication
{
	public function __construct(private readonly \think\Request $request) {}

	public function loginPageAttempt(mixed $action): array
	{
		$result = match ($action) {
			"phone_code" => $this->mobileLoginVerify(),
			"phone" => $this->phonePassLogin(),
			default => $this->emailLogin(),
		};
		return $result instanceof \Illuminate\Http\JsonResponse ? $result->getData(true) : $result;
	}

	public function mobileLoginVerify()
	{
		return app(CaptchaManager::class)->track("allow_login_code_captcha", $this->attemptMobileLoginVerify(...));
	}

	private function attemptMobileLoginVerify()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require"]);
			$validate->message(["phone.require" => "手机号不能为空", "code.require" => "验证码不能为空"]);
			$data = $this->request->param();
			if ((!is_string($data["phone"] ?? null) && !is_int($data["phone"] ?? null)) || (!is_string($data["code"] ?? null) && !is_int($data["code"] ?? null)) || (isset($data["phone_code"]) && !is_scalar($data["phone_code"]))) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => "登录失败"]);
			}
			$captcha = app(CaptchaManager::class);
			// In always mode the existing SMS send action is the captcha gate.
			if ($captcha->triggerMode() === "threshold" && !$captcha->verifyIfRequired("allow_login_code_captcha")) {
				return jsons(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$mobile = trim($data["phone"]);
			if ($error = app(ClientLoginAttempts::class)->check("phone", $mobile)) {
				return jsons($error);
			}
			if (!ClientRegistration::phoneExists($mobile, $phone_code)) {
				return json(app(ClientLoginAttempts::class)->failed("phone", $mobile));
			}
			if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
				$phone = $mobile;
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . "-" . $mobile;
				} else {
					$phone = $phone_code . "-" . $mobile;
				}
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$cli = $clientsModel->getUser($mobile);
			if (sendGlobal() == 0) {
				$phone_code = $cli["phone_code"];
				$phone = ltrim((string) $phone_code, "+") === "86" ? $mobile : $phone_code . "-" . $mobile;
			}
			$code = trim($data["code"]);
			$user["phone_code"] = $phone_code;
			$user["phonenumber"] = $mobile;
			$user["code"] = $code;
			if (cmf_check_mobile($phone)) {
				$result = $clientsModel->mobileCodeVerify($user);
				return $result;
			} else {
				return jsons(["status" => 400, "msg" => lang("请输入正确的手机号")]);
			}
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function phonePassLogin()
	{
		return app(CaptchaManager::class)->track("allow_login_phone_captcha", $this->attemptPhonePassLogin(...));
	}

	private function attemptPhonePassLogin()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$data = $this->request->param();
			if ((!is_string($data["phone"] ?? null) && !is_int($data["phone"] ?? null)) || !is_string($data["password"] ?? null) || (isset($data["phone_code"]) && !is_scalar($data["phone_code"]))) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			// The default theme submits AES/Base64 here; match TP5's transport limit.
			$validate = new \think\Validate(["phone" => "require|length:4,11", "password" => "require|min:6|max:255"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_phone_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$phone = trim($data["phone"]);
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$check_code = $this->checkCode($data);
			if ($check_code["status"] == 400) {
				return jsons($check_code);
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["phonenumber"] = $phone;
			$user["phone_code"] = $phone_code;
			$user["code"] = $data["code"] ?? "";
			$result = $clientsModel->mobileVerify($user);
			return $result;
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function checkCode($param)
	{
		$code = $param["code"] ?? "";
		$code_type = $param["code_type"] ?? "";
		if (!$code && !$code_type) {
			return ["status" => 200, "msg" => "不验证验证码"];
		}
		$account = $param["email"] ?? $param["phone"] ?? "";
		$kind = isset($param["email"]) ? (str_contains((string) $account, "@") ? "email" : "id") : "phone";
		$attempts = app(ClientLoginAttempts::class);
		if ($error = $attempts->check($kind, $account)) {
			return $error;
		}
		$field = ["email" => "email", "phone" => "phonenumber", "id" => "id"][$kind];
		$user = \App\Support\ThinkDbBridge::name("clients")->where($field, $account)->find();
		$password = $param["password"] ?? null;
		if (!$user || (int) $user["status"] !== 1 || !is_string($password)
			|| PasswordTransport::forLogin($password, $user["password"], $this->request->input("password_transport")) === null) {
			return $attempts->failed($kind, $account);
		}
		$key = $code_type === "email" ? $user["email"] : $user["phonenumber"];
		$stored = tp_cache("login_" . $key);
		if (!$stored) {
			return ["status" => 400, "msg" => "验证码已过期"];
		}
		if (!is_scalar($code) || !hash_equals((string) $stored, (string) $code)) {
			return ["status" => 400, "msg" => "验证码错误"];
		}
		return ["status" => 200, "msg" => "验证通过"];
	}

	public function emailLogin()
	{
		$email = $this->request->input("email");
		$purpose = is_string($email) && !str_contains($email, "@") ? "allow_login_id_captcha" : "allow_login_email_captcha";
		return app(CaptchaManager::class)->track($purpose, $this->attemptEmailLogin(...));
	}

	private function attemptEmailLogin()
	{
		if ($this->request->isPost()) {
			$data = $this->request->param();
			if ((!is_string($data["email"] ?? null) && !is_int($data["email"] ?? null)) || !is_string($data["password"] ?? null)) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			// The default theme submits AES/Base64 here; match TP5's transport limit.
			$validate = new \think\Validate(["email" => "require", "password" => "require|min:6|max:255"]);
			$validate->message(["email.require" => "邮箱不能为空", "password.require" => "密码不能为空", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = trim($data["email"]);
			if (strpos($email, "@") > 0) {
				if (!checkEmailLogin()) {
					return jsons(["status" => 400, "msg" => lang("未开启邮箱登录功能")]);
				}
				$validate->message(["email.require" => "邮箱不能为空", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
				if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_email_captcha")) {
					return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
				}
			} else {
				if (!configuration("allow_id")) {
					return jsons(["status" => 400, "msg" => lang("未开启ID登录功能")]);
				}
				$validate->message(["email.require" => "ID不能为空", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
				if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_id_captcha")) {
					return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
				}
			}
			$check_code = $this->checkCode($data);
			if ($check_code["status"] == 400) {
				return jsons($check_code);
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["code"] = $data["code"] ?? "";
			if (strpos($email, "@") > 0) {
				if (\think\facade\Validate::isEmail($email)) {
					$user["email"] = $email;
					$result = $clientsModel->emailVerify($user);
					return $result;
				} else {
					return jsons(["status" => 400, "msg" => "邮箱格式错误"]);
				}
			} else {
				$user["id"] = $email;
				$result = $clientsModel->idVerify($user);
				return $result;
			}
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
}
