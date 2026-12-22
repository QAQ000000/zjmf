<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\PhoneBindingVerification;
use App\Services\Security\PasswordResetChallenges;
use App\Services\Security\RegistrationEmailAllowlist;

/**
 * @title 公共接口
 * @description 接口说明
 */
class PublicController extends \cmf\controller\HomeBaseController
{
	/**
	 * @title 二次验证
	 * @description 接口说明:二次验证
	 * @author xiong
	 * @url v1/second_verify
	 * @method POST
	 */
	public function secondVerify()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "request error"]);
		}
		$data = $this->request->param();
		if (empty($data["code"]) || empty($data["account"])) {
			return json(["status" => 400, "msg" => "verification code must be filled"]);
		}
		if (strpos($data["account"], "@") !== false) {
			$second = "second_email";
		} else {
			$second = "second_phone";
		}
		$account = (string) $data["account"];
		$clients = \App\Support\ThinkDbBridge::name("clients");
		$clients->field("id,phone_code,phonenumber,email,password,second_verify,status,username");
		$clients->where(function (\think\db\Query $query) use($account) {
			$query->where("phonenumber", $account)->whereOr("email", $account);
		});
		$client = $clients->find();
		if (empty($client["id"])) {
			return json(["status" => 400, "msg" => "Account does not exist"]);
		}
		if ($client["phonenumber"] === $account) {
			$data["account"] = $client["phone_code"] . $account;
		}
		$verification_code_key = "verification_code_" . $second . $data["account"];
		$cached_code = \think\facade\Cache::has($verification_code_key) ? \think\facade\Cache::get($verification_code_key) : null;
		if (is_scalar($cached_code) && hash_equals((string) $cached_code, (string) $data["code"])) {
			\think\facade\Cache::set("verification_success" . $data["account"], $data["code"], 1800);
			\think\facade\Cache::rm($verification_code_key);
			return json(["status" => 200, "msg" => "success"]);
		} else {
			return json(["status" => 400, "msg" => "Verification code error"]);
		}
	}
	/**
	 * @title 发送验证码
	 * @description 接口说明:发送验证码
	 * @author xiong
	 * @url v1/code
	 * @method POST
	 */
	public function code()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "request error"]);
		}
		$data = $this->request->param();
		$actions = CaptchaManager::OPEN_API_CODE_PURPOSES;
		$action = $data["action"] ?? "";
		if (!is_string($action)) {
			return json(["status" => 400, "msg" => "Captcha supported method does not exist"]);
		}
		$data["action"] = $action;
		$purpose = $actions[$action] ?? null;
		if ($purpose === null) {
			return $this->sendCode($data, array_key_exists($action, $actions), null);
		}
		$account = $data["account"] ?? null;
		return app(CaptchaManager::class)->track(
			$purpose, fn () => $this->sendCode($data, true, $purpose),
			is_string($account) || is_int($account) ? (string) $account : null, clearOnSuccess: false,
		);
	}

	private function sendCode(array $data, bool $knownAction, ?string $purpose)
	{
		$hasAuthenticatedClient = (int) request()->attributes->get("uid", 0) > 0;
		if (!$hasAuthenticatedClient && $data["action"] === "") {
			return json(["status" => 400, "msg" => "Captcha supported methods are required"]);
		}
		if (!$hasAuthenticatedClient && !$knownAction) {
			return json(["status" => 400, "msg" => "Captcha supported method does not exist"]);
		}
		$type = $data["type"] ?? "";
		if (!in_array($type, ["phone", "email"], true)) {
			return json(["status" => 400, "msg" => "The requested type parameter values are only mobile and email."]);
		}
		$continues = in_array($data["action"], ["login_phone_code", "register_phone", "register_email", "pwreset_phone", "pwreset_email"], true);
		$captcha = app(CaptchaManager::class);
		$accountInput = $data["account"] ?? null;
		if ((!is_string($accountInput) && !is_int($accountInput)) || trim((string) $accountInput) === "") {
			return json(["status" => 400, "msg" => $type === "phone" ? "Mobile number cannot be empty" : "Email format error"]);
		}
		$captchaRequired = $purpose !== null && $captcha->isRequired($purpose, account: (string) $accountInput);
		$captchaStep = $continues ? "send_code" : "consume";
		if ($data["action"] === "bind_phone") {
			return $this->sendPhoneBindingCode($data, $type, $purpose, $captchaRequired);
		}
		if ($data["action"] != "bind_email") {
			$clients = \App\Support\ThinkDbBridge::name("clients");
			$clients->field("id,phone_code,phonenumber,email,password,second_verify,status,username");
			if ($data["type"] == "phone") {
				$clients->where("phonenumber", $data["account"]);
                if ($data["action"] === "pwreset_phone") {
                    $clients->where("phone_code", ltrim((string) ($data["phone_code"] ?? "86"), "+") ?: "86");
                }
			} elseif ($data["type"] == "email") {
				$clients->where("email", $data["account"]);
			}
			$client = $clients->find();
			if ($data["action"] != "register_email" && $data["action"] != "register_phone") {
				if (empty($client["id"])) {
					return json(["status" => 400, "msg" => "Account does not exist"]);
				}
			} else {
				if ($data["action"] != "register_email" || $data["action"] != "register_phone") {
					if (!empty($client["id"])) {
						return json(["status" => 400, "msg" => "Account already exists and cannot be registered"]);
					}
				}
			}
		}
		if ($data["type"] == "phone") {
			if (!$hasAuthenticatedClient && strpos($data["action"], "phone") === false) {
				return json(["status" => 400, "msg" => "Send type and verification code supported way than match"]);
			}
			if (!!\think\facade\Cache::get("verification_code_time_" . $data["account"])) {
				return json(["status" => 400, "msg" => "can only be sent once per minute"]);
			}
			$phone = $data["account"];
			$phone_code = $data["phone_code"] ?? "";
			if (!configuration("shd_allow_sms_send_global") && !empty($phone_code) && $phone_code != "+86") {
				return json(["status" => 400, "msg" => "International SMS is turned off"]);
			} else {
				if (!configuration("shd_allow_sms_send") && (empty($phone_code) || $phone_code == "+86")) {
					return json(["status" => 400, "msg" => "Domestic SMS has been turned off"]);
				}
			}
			$validate = new \think\Validate(["account" => "require|length:4,11"]);
			$validate->message(["account.require" => "Mobile number cannot be empty", "account.length" => "Phone length is 4-11 digits"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if ($captchaRequired && ($error = $captcha->openApiError($purpose, $data, $accountInput, $captchaStep, required: true))) {
				return json($error);
			}
			$clients = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $phone)->find();
			if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
				$phone = $phone;
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . $phone;
				} else {
					$phone = $phone_code . $phone;
				}
			}
			if (cmf_check_mobile($phone)) {
				$code = in_array($data["action"], ["pwreset_phone", "pwreset_email"], true)
                    ? random_int(100000, 999999) : mt_rand(100000, 999999);
				$params = ["code" => $code];
				$sms = new \app\common\logic\Sms();
				$ret = sendmsglimit($phone);
				if ($ret["status"] == 400) {
					return json(["status" => 400, "msg" => "Failed to send:" . $ret["msg"]]);
				}
				$result = $sms->sendSms(8, $phone, $params, false, $clients["id"] ?? 0);
				if ($result["status"] == 200) {
					$sendmsglimit = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
					\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($sendmsglimit);
					if (empty($phone_code)) {
						$account = "86" . $data["account"];
					} else {
						$account = str_replace("+", "", $phone_code) . $data["account"];
					}
                    $key = "verification_code_" . $data["action"] . $account;
                    if ($data["action"] === "pwreset_phone") {
                        if (!app(PasswordResetChallenges::class)->issue($key, $code, (int) $client["id"])) {
                            return json(["status" => 400, "msg" => "Request in progress; try again shortly"]);
                        }
                    } else {
                        \think\facade\Cache::set($key, $code, 300);
                    }
					\think\facade\Cache::set("verification_code_time_" . $data["account"], $code, 60);
					if ($captchaRequired && $continues && ($error = $captcha->openApiError($purpose, ["code" => $code] + $data, $accountInput, "code_sent", required: true))) {
						return json($error);
					}
					return json(["status" => 200, "msg" => "Verification code sent successfully"]);
				} else {
					return json(["status" => 400, "msg" => "Failed to send verification code"]);
				}
			} else {
				return json(["status" => 400, "msg" => "please enter a valid phone number"]);
			}
		} elseif ($data["type"] == "email") {
			if (!$hasAuthenticatedClient && strpos($data["action"], "email") === false) {
				return json(["status" => 400, "msg" => "Send type and verification code supported way than match"]);
			}
			if (!!\think\facade\Cache::get("verification_code_time_" . $data["account"])) {
				return json(["status" => 400, "msg" => "can only be sent once per minute"]);
			}
			$email = $data["account"];
			$key = "email_" . get_client_ip6();
			if (\think\facade\Cache::has($key)) {
				\think\facade\Cache::inc($key);
				$tmp = \think\facade\Cache::get($key);
				if ($tmp >= 10) {
					return json(["status" => 400, "msg" => "Only send five times in five minutes"]);
				}
			} else {
				\think\facade\Cache::set($key, 1, 300);
			}
			if ($captchaRequired && ($error = $captcha->openApiError($purpose, $data, $accountInput, $captchaStep, required: true))) {
				return json($error);
			}
			if (\think\facade\Validate::isEmail($email)) {
				if ($data["action"] === "register_email" && !app(RegistrationEmailAllowlist::class)->allows($email)) {
					return json(["status" => 400, "msg" => "This email domain is not allowed for registration"]);
				}
				$code = in_array($data["action"], ["pwreset_phone", "pwreset_email"], true)
                    ? random_int(100000, 999999) : mt_rand(100000, 999999);
				$email_logic = new \app\common\logic\Email();
				$result = $email_logic->sendEmailCode($email, $code);
				if ($result["status"] == "success") {
                    $key = "verification_code_" . $data["action"] . $data["account"];
                    if ($data["action"] === "pwreset_email") {
                        if (!app(PasswordResetChallenges::class)->issue($key, $code, (int) $client["id"])) {
                            return json(["status" => 400, "msg" => "Request in progress; try again shortly"]);
                        }
                    } else {
                        \think\facade\Cache::set($key, $code, 300);
                    }
					\think\facade\Cache::set("verification_code_time_" . $data["account"], $code, 60);
					if ($captchaRequired && $continues && ($error = $captcha->openApiError($purpose, ["code" => $code] + $data, $accountInput, "code_sent", required: true))) {
						return json($error);
					}
					return json(["status" => 200, "msg" => "Verification code sent successfully"]);
				} else {
					return json(["status" => 400, "msg" => "Failed to send verification code"]);
				}
			} else {
				return json(["status" => 400, "msg" => "Email format error"]);
			}
		} else {
			return json(["status" => 400, "msg" => "The requested type parameter values are only mobile and email."]);
		}
	}
	private function sendPhoneBindingCode(array $data, string $type, ?string $purpose, bool $captchaRequired)
	{
		$clientId = (int) request()->attributes->get('uid', 0);
		if ($clientId <= 0 || !\App\Support\ContactPermissions::allows(request(), 'profile') || $type !== 'phone') {
			return json(['status' => 400, 'msg' => 'An authenticated profile is required to bind a phone']);
		}
		$client = \App\Support\ThinkDbBridge::name('clients')->find($clientId);
		if (!$client || (int) $client['status'] !== 1 || $client['phonenumber'] !== '') {
			return json(['status' => 400, 'msg' => 'Please use the phone change workflow for a bound account']);
		}
		$number = PhoneBindingVerification::number(($data['phone_code'] ?? '') === '' ? '86' : $data['phone_code'], $data['account']);
		if (!$number || PhoneBindingVerification::targetInUse($clientId, $number)) {
			return json(['status' => 400, 'msg' => 'Please enter an available phone number']);
		}
		if ($captchaRequired && ($error = app(CaptchaManager::class)->openApiError($purpose, $data, (string) $data['account'], 'consume', required: true))) {
			return json($error);
		}
		$result = app(PhoneBindingVerification::class)->send($clientId, 'openapi-bind', $number);
		return json(['status' => $result['status'], 'msg' => $result['status'] === 200
			? 'Verification code sent successfully' : 'Failed to send verification code']);
	}

	/**
	 * @title 获取图形验证码图片
	 * @description 接口说明:获取图形验证码图片
	 * @author xiong
	 * @url v1/captcha
	 * @method GET
	 */
	public function captcha()
	{
		return json(app(CaptchaManager::class)->openApiChallenge(request()), 200, ["Cache-Control" => "no-store, private"]);
	}
	/**
	 * @title 获取支付方式
	 * @description 接口说明:获取支付方式
	 * @author xiong
	 * @url v1/gateway
	 * @method GET
	 */
	public function gateway()
	{
		$gateway = gateway_list();
		$gateway_new = [];
		foreach ($gateway as $k => $v) {
			$gateway_new[$k]["name"] = $v["name"];
			$gateway_new[$k]["title"] = $v["title"];
			$gateway_new[$k]["img"] = str_replace("\r\n", "", $v["author_url"]);
		}
		return json(["status" => 200, "data" => $gateway_new]);
	}
}
