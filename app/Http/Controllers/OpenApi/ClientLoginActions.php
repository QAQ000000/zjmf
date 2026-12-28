<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\ClientLoginAttempts;

trait ClientLoginActions
{
	public function login()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$param = $this->request->param();
		$purposes = [
			"phone" => "allow_login_phone_captcha", "phone_code" => "allow_login_code_captcha",
			"email" => "allow_login_email_captcha", "id" => "allow_login_id_captcha",
		];
		foreach ($purposes as $field => $purpose) {
			$data = $param[$field] ?? null;
			if (!is_array($data) || $data === []) {
				continue;
			}
			$account = $data[$field === "phone_code" ? "phone" : $field] ?? null;
			$account = is_scalar($account) ? (string) $account : null;
			return app(CaptchaManager::class)->track(
				$purpose, fn () => $this->attemptLogin([$field => $data], $purpose, $account), $account,
			);
		}
		return json(["status" => 400, "msg" => "illegal parameter"]);
	}

	private function attemptLogin(array $param, string $purpose, ?string $captchaAccount)
	{
		$captcha = app(CaptchaManager::class);
		$captchaRequired = $captcha->isRequired($purpose, account: $captchaAccount);
		$checkCaptcha = fn (array $data, string $step) => $captcha->openApiError($purpose, $data, $captchaAccount, $step, $captchaRequired);
		$passwordLogin = !isset($param["phone_code"]);
		$clients = \App\Support\ThinkDbBridge::name("clients");
		$loginFields = "id,phone_code,phonenumber,email,password,second_verify,status,username,usertype,email_remind,is_login_sms_reminder";
		$clientIP = get_client_ip6();
		$kind = array_key_first($param) === 'phone_code' ? 'phone' : array_key_first($param);
		$attempts = app(ClientLoginAttempts::class);
		$rejectCredentials = function (array $data) use ($checkCaptcha, $passwordLogin, $attempts, $kind, $captchaAccount) {
			if ($passwordLogin && ($error = $checkCaptcha($data, 'finish_login'))) {
				return json($error);
			}
			return json($attempts->failed($kind, $captchaAccount, true));
		};
		if (!empty($param["phone"])) {
			$data = $param["phone"];
			if (!configuration("allow_login_phone")) {
				return json(["status" => 400, "msg" => "Mobile login is not enabled"]);
			}
			$validate = new \think\Validate(["phone" => "require|length:4,11", "password" => "require|min:6|max:32"]);
			$validate->message(["phone.require" => "Mobile number cannot be empty", "phone.length" => "Phone length is 4-11 digits", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$requestedDialCode = $data["phone_code"] ?? "";
			$client = $clients->field($loginFields)->where("phonenumber", $data["phone"])->find();
			$data["phone_code"] = $client["phone_code"] ?? $requestedDialCode;
			if ($error = $checkCaptcha($data, "begin_login")) {
				return json($error);
			}
			if ($limited = $attempts->check($kind, $captchaAccount, true)) {
				return json($limited);
			}
			if (empty($client) || (int) $client['status'] !== 1) {
				return $rejectCredentials($data);
			}
			if (!empty($requestedDialCode) && ((!is_string($requestedDialCode) && !is_int($requestedDialCode))
				|| ltrim((string) $requestedDialCode, "+") !== ltrim((string) $client["phone_code"], "+"))) {
				return $rejectCredentials($data);
			}
			$comparePasswordResult = cmf_compare_password($data["password"], $client["password"]);
			$active_log_final = "手机密码";
			$account = $client["phonenumber"];
		} elseif (!empty($param["phone_code"])) {
			$data = $param["phone_code"];
			if (!configuration("allow_login_phone")) {
				return json(["status" => 400, "msg" => "Mobile login is not enabled"]);
			}
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require"]);
			$validate->message(["phone.require" => "Mobile number cannot be empty", "code.require" => "verification code must be filled"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$client = $clients->field($loginFields)->where("phonenumber", $data["phone"])->find();
			$data["phone_code"] = $client["phone_code"] ?? ($data["phone_code"] ?? '86');
			if ($error = $checkCaptcha($data, "consume")) {
				return json($error);
			}
			if ($limited = $attempts->check($kind, $captchaAccount, true)) {
				return json($limited);
			}
			if (empty($client) || (int) $client['status'] !== 1) {
				return $rejectCredentials($data);
			}
			if (!$this->verificationCodeMatches("verification_code_login_phone_code" . $client["phone_code"] . $data["phone"], $data["code"] ?? null)) {
				return $rejectCredentials($data);
			}
			$comparePasswordResult = true;
			$active_log_final = "手机验证码";
			$account = $client["phonenumber"];
		} elseif (!empty($param["email"])) {
			$data = $param["email"];
			if (!configuration("allow_login_email")) {
				return json(["status" => 400, "msg" => "Email login is not enabled"]);
			}
			$validate = new \think\Validate(["email" => "require", "password" => "require|min:6|max:32"]);
			$validate->message(["email.require" => "Email can not be empty", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if ($error = $checkCaptcha($data, "begin_login")) {
				return json($error);
			}
			if ($limited = $attempts->check($kind, $captchaAccount, true)) {
				return json($limited);
			}
			$client = $clients->field($loginFields)->where("email", $data["email"])->find();
			if (empty($client) || (int) $client['status'] !== 1) {
				return $rejectCredentials($data);
			}
			$comparePasswordResult = cmf_compare_password($data["password"], $client["password"]);
			$active_log_final = "邮箱密码";
			$account = $client["email"];
		} elseif (!empty($param["id"])) {
			$data = $param["id"];
			if (!configuration("allow_id")) {
				return json(["status" => 400, "msg" => "ID login function is not enabled"]);
			}
			$validate = new \think\Validate(["id" => "require", "password" => "require|min:6|max:32"]);
			$validate->message(["id.require" => "ID不能为空", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if ($error = $checkCaptcha($data, "begin_login")) {
				return json($error);
			}
			if ($limited = $attempts->check($kind, $captchaAccount, true)) {
				return json($limited);
			}
			$client = $clients->field($loginFields)->where("id", $data["id"])->find();
			if (empty($client) || (int) $client['status'] !== 1) {
				return $rejectCredentials($data);
			}
			$comparePasswordResult = cmf_compare_password($data["password"], $client["password"]);
			$active_log_final = "ID密码";
			$account = $client["id"];
		} else {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		if ($comparePasswordResult) {
			$second_verify_action_home = explode(",", (string) (configuration("second_verify_action_home") ?? ""));
			$second_verify_login = in_array("login", $second_verify_action_home);
			$second_verify_home = configuration("second_verify_home");
			$verification_success_1 = \think\facade\Cache::get("verification_success" . $client["phone_code"] . $client["phonenumber"]);
			$verification_success_2 = \think\facade\Cache::get("verification_success" . $client["email"]);
			if (empty($param["phone_code"]) && $client["second_verify"] == 1 && !empty($second_verify_home) && !empty($second_verify_login)) {
				if (empty($verification_success_1) && empty($verification_success_2)) {
					if ($error = $checkCaptcha($data, "request_second_verify")) {
						return json($error);
					}
					$result["second_verify"] = $this->secondVerifyPage($client);
					return json(["status" => 400, "msg" => $result]);
				}
			}
			if ($passwordLogin && ($error = $checkCaptcha($data, "finish_login"))) {
				return json($error);
			}
			if ($passwordLogin) {
				$client["password"] = \App\Support\PasswordHashes::upgrade("clients", (int) $client["id"], $data["password"], $client["password"]);
			}
			$_data = ["lastlogin" => time(), "lastloginip" => $clientIP];
			\App\Support\ThinkDbBridge::name("clients")->where("id", $client["id"])->update($_data);
			$userinfo["id"] = $client["id"];
			$userinfo["username"] = $client["username"];
			login_sms_remind($client);
			active_log_final(sprintf($this->lang["User_home_login"], $active_log_final, $account, $client["id"]), $client["id"], 1, 0, 2);
			updateUgp($client["id"]);
			$jwt = createJwt($userinfo, 7200, $client["password"]);
			userSetCookie($jwt);
			$attempts->passed($kind, $captchaAccount);
			return json(["jwt" => $jwt, "status" => 200, "msg" => "login successful"]);
		}
		return $rejectCredentials($data);
	}
}
