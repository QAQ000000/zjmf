<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\RegistrationEmailAllowlist;
use App\Services\Settings\RegistrationFields;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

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
		if (!is_array($param["phone"] ?? []) || !is_array($param["email"] ?? [])) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$verification_code_key = "";
		if (!empty($param["phone"])) {
			$data = $param["phone"];
			if (!configuration("allow_register_phone")) {
				return json(["status" => 400, "msg" => "Mobile phone registration is not turned on"]);
			}
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require", "password" => "require|min:6|max:32"]);
			$validate->message(["phone.require" => "Mobile number cannot be empty", "phone.length" => "Phone length is 4-11 digits", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required"]);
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
			$rules = ["email" => "require", "password" => "require|min:6|max:32"];
			if (configuration("allow_email_register_code")) {
				$rules["code"] = "require";
			}
			$validate = new \think\Validate($rules);
			$validate->message(["email.require" => "Email can not be empty", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required"]);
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
		if ($error = $this->registrationFieldsError($data)) {
			return json(["status" => 400, "msg" => $error]);
		}
		$username = (string) ($data["system_fields"]["username"] ?? "");
		if ($username === "") {
			$username = !empty($data["phone"]) ? (string) $data["phone"] : mb_substr(explode("@", $data["email"], 2)[0], 0, 50);
		}
		try {
			[$userId, $jwt] = $this->createRegisteredClient($data, $username);
		} catch (\Throwable $error) {
			report($error);
			return json(["status" => 400, "msg" => "Registration failed"]);
		}
		if ($verification_code_key !== "") {
			\think\facade\Cache::rm($verification_code_key);
		}
		$this->afterRegistration($userId, $username, empty($param["phone"]));
		return json(["jwt" => $jwt, "status" => 200, "msg" => "registration success"]);
	}

	private function afterRegistration(int $userId, string $username, bool $emailRegistration): void
	{
		DB::afterCommit(function () use ($userId, $username, $emailRegistration) {
			try {
				$this->notifyRegistration($userId, $username, $emailRegistration);
			} catch (\Throwable $error) {
				report($error);
			}
		});
	}

	private function createRegisteredClient(array $data, string $username): array
	{
		return DB::transaction(function () use ($data, $username) {
			$fields = $data["system_fields"] ?? [];
			$userId = ThinkDbBridge::name("clients")->insertGetId([
				"username" => $username, "email" => $data["email"] ?? "", "avatar" => "用户头像2-" . rand(10, 20) . ".jpg",
				"phone_code" => !empty($data["phone_code"]) ? $data["phone_code"] : "86", "phonenumber" => $data["phone"] ?? "",
				"currency" => getDefaultCurrencyId(), "password" => cmf_password($data["password"]),
				"lastloginip" => get_client_ip(0, true), "create_time" => time(), "lastlogin" => time(), "status" => 1,
				"defaultgateway" => gateway_list()[0]["name"] ?? "", "sale_id" => $this->getSalerId($data["sale_id"] ?? 0) ?: 0,
				"qq" => $fields["qq"] ?? "", "companyname" => $fields["companyname"] ?? "", "address1" => $fields["address1"] ?? "",
				"api_password" => aesPasswordEncode(randStrToPass(12, 0)), "marketing_emails_opt_in" => configuration("marketing_emails_opt_in"), "api_open" => 0,
			]);
			foreach ($data["custom_fields"] ?? [] as $id => $value) {
				ThinkDbBridge::name("customfieldsvalues")->insert(["fieldid" => $id, "relid" => $userId, "value" => $value, "create_time" => time()]);
			}
			update_aff($userId, 1);
			updateUgp($userId);
			return [$userId, createJwt(["id" => $userId, "username" => $username])];
		});
	}

	private function registrationFieldsError(array $data): ?string
	{
		$fields = $data["system_fields"] ?? [];
		$custom = $data["custom_fields"] ?? [];
		if (!is_array($fields) || !is_array($custom)) {
			return "Invalid registration fields";
		}
		if ($error = RegistrationFields::requiredError($fields) ?? $this->profileError($fields) ?? $this->profileError($data)) {
			return $error;
		}
		foreach (array_keys($custom) as $id) {
			if (!ThinkDbBridge::name("customfields")->where("id", $id)->find()) {
				return "Custom field parameter error";
			}
		}
		return null;
	}

	private function profileError(array $fields): ?string
	{
		foreach (["qq" => ["qq", 20], "username" => ["Username", 20], "companyname" => ["Company name", 50], "address1" => ["Address", 100], "email" => ["Email", 100]] as $key => [$label, $limit]) {
			$value = $fields[$key] ?? "";
			if (!is_string($value) && !is_int($value)) {
				return "Invalid " . $label;
			}
			if (mb_strlen((string) $value) > $limit) {
				return $label . " must not exceed " . $limit . " characters";
			}
		}
		return null;
	}

	private function notifyRegistration(int $userId, string $username, bool $emailRegistration): void
	{
		app(\App\Services\Bots\BotAccountNotifications::class)->registered((int) $userId);
		if ($emailRegistration) {
			$email = new \app\common\logic\Email();
			$email->sendEmailBase($userId, "注册成功", "general", true);
		} else {
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type[strtolower("Registration_Success")], $userId, $sms);
			if ($client) {
				$params = ["system_companyname" => configuration("company_name"), "username" => $username];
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
	}
}
