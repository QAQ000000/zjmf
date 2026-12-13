<?php

namespace App\Services\Clients\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\PasswordResetChallenges;

final class ClientPasswordReset
{
	public function __construct(private readonly \think\Request $request) {}

	/**
	 * @title 短信密码重置发送验证码
	 * @description 接口说明:阿里大鱼发送短信验证码或PHPMailer发送邮件验证码--密码重置(username)
	 * @author wyh
	 * @url /reset_phone_send
	 * @method POST
	 * @param .name:phone_code type:string require:1 default:1 other: desc:区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 */
	public function resetPhoneSend()
	{
		return app(CaptchaManager::class)->track("allow_phone_forgetpwd_captcha", $this->sendPhoneResetCode(...), clearOnSuccess: false);
	}

	private function sendPhoneResetCode()
	{
		if (!checkPhoneLogin()) {
			return json(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		$agent = (string) $this->request->header("user-agent");
		if (strpos($agent, "Mozilla") === false) {
			return json(["status" => 400, "msg" => "短信发送失败"]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:4,11"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位"]);
			$data = $this->request->param();
			if (!app(CaptchaManager::class)->verifyIfRequired("allow_phone_forgetpwd_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$mobile = trim($data["phone"]);
			$rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
			if (is_array($rangeTypeCheck) && $rangeTypeCheck["status"] == 400) {
				return jsonrule($rangeTypeCheck);
			}
			if (!ClientRegistration::phoneExists($mobile, $phone_code)) {
				return json(["status" => 400, "msg" => lang("账号未注册，请先注册")]);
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
			$cli = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $mobile)->where("phone_code", $phone_code)->find();
			if (!$cli) {
				return json(["status" => 400, "msg" => lang("账号未注册，请先注册")]);
			}
			if ($cli["phone_code"] != "86" && sendGlobal() == 0) {
				$phone = $cli["phone_code"] . "-" . $mobile;
			}
			if (cmf_check_mobile($phone)) {
				if (\think\facade\Cache::has("resettime_" . $mobile . "_time")) {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
				$code = random_int(100000, 999999);
				if (time() - session("resettime" . $mobile) >= 60) {
					$params = ["code" => $code];
					$sms = new \app\common\logic\Sms();
					$ret = sendmsglimit($phone);
					if ($ret["status"] == 400) {
						return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
					}
					$result = $sms->sendSms(8, $phone, $params, false, $cli["id"]);
					session("resettime" . $mobile, time());
					if ($result["status"] == 200) {
						$data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
						\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
						if (!app(PasswordResetChallenges::class)->issue("resettel" . $mobile, $code, (int) $cli["id"])) {
                            return json(["status" => 400, "msg" => "请求处理中，请稍后重试"]);
                        }
						\think\facade\Cache::set("resettime_" . $mobile . "_time", $code, 60);
						return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
					} else {
						$msg = lang("CODE_SEND_FAIL");
						$tmp = config()["public"]["ali_sms_error_code"];
						if (isset($tmp[$result["data"]["Code"]])) {
							$msg = $tmp[$result["data"]["Code"]];
						}
						return json(["status" => 400, "msg" => $msg]);
					}
				} else {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
			} else {
				return json(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 邮箱密码重置发送验证码
	 * @description 接口说明:阿里大鱼发送短信验证码或PHPMailer发送邮件验证码--密码重置(username)
	 * @author wyh
	 * @url /reset_email_send
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 */
	public function resetEmailSend()
	{
		return app(CaptchaManager::class)->track("allow_email_forgetpwd_captcha", $this->sendEmailResetCode(...), clearOnSuccess: false);
	}

	private function sendEmailResetCode()
	{
		if (!checkEmailLogin()) {
			return json(["status" => 400, "msg" => lang("未开启邮箱登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["email" => "require"]);
			$validate->message(["email.require" => "邮箱不能为空"]);
			$data = $this->request->param();
			if (!app(CaptchaManager::class)->verifyIfRequired("allow_email_forgetpwd_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = trim($data["email"]);
			$key = "home_client_" . $email;
			if (\think\facade\Cache::has($key)) {
				return json(["status" => 200, "msg" => "发送中，请稍等"]);
			}
			\think\facade\Cache::set($key, 1, 5);
			if (!ClientRegistration::emailExists($email)) {
				return json(["status" => 400, "msg" => lang("账号未注册，请先注册")]);
			}
			if (\think\facade\Validate::isEmail(trim($data["email"]))) {
				$code = random_int(100000, 999999);
				if (time() - session("resettime" . $email) >= 60) {
					$email_logic = new \app\common\logic\Email();
					$result = $email_logic->sendEmailCode($email, $code, "find password");
					session("resettime" . $email, time());
					if ($result === true || (is_array($result) && ($result['status'] ?? null) === 'success')) {
						if (!app(PasswordResetChallenges::class)->issue("resetemail" . $email, $code, (int) \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->value("id"))) {
                            return json(["status" => 400, "msg" => "请求处理中，请稍后重试"]);
                        }
						return json(["status" => 200, "msg" => "验证码发送成功"]);
					} else {
						return json(["status" => 400, "msg" => "验证码发送失败"]);
					}
				} else {
					return json(["status" => 400, "msg" => "验证码已发送"]);
				}
			} else {
				return json(["status" => 400, "msg" => "请输入正确的邮箱"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 手机验证码密码重置
	 * @description 接口说明:手机+验证码--密码重置(username,code,password)
	 * @author wyh
	 * @url /reset_phone
	 * @method POST
	 * @param .name:phone_code type:string require:1 default:1 other: desc:区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 */
	public function passPhoneReset()
	{
		if (!checkPhoneLogin()) {
			return json(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$data = $this->request->param();
			$error = $this->resetInputError($data, byPhone: true);
			if ($error !== null) {
				return json(["status" => 400, "msg" => $error]);
			}
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$mobile = trim((string) $data["phone"]);
			if (!ClientRegistration::phoneExists($mobile, $phone_code)) {
				return json(["status" => 400, "msg" => lang("账号未注册，请先注册")]);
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
				$clientId = (int) \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $mobile)->where("phone_code", $phone_code)->value("id");
				return $this->consumeResetCode("resettel" . $mobile, $data["code"], $clientId,
					fn () => (new \app\home\model\ClientsModel())->pwReset($user, 1));
			} else {
				return json(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 邮箱验证码密码重置
	 * @description 接口说明:邮箱+验证码--密码重置(username,code,password)
	 * @author wyh
	 * @url /reset_email
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 */
	public function passEmailReset()
	{
		if (!checkEmailLogin()) {
			return json(["status" => 400, "msg" => lang("未开启邮箱登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$data = $this->request->param();
			$error = $this->resetInputError($data, byPhone: false);
			if ($error !== null) {
				return json(["status" => 400, "msg" => $error]);
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["email"] = $email = trim($data["email"]);
			if (!ClientRegistration::emailExists($email)) {
				return json(["status" => 400, "msg" => lang("账号未注册，请先注册")]);
			}
			if (\think\facade\Validate::isEmail($email)) {
				$clientId = (int) \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->value("id");
				return $this->consumeResetCode("resetemail" . $email, $data["code"], $clientId,
					fn () => $clientsModel->pwReset($user, 2));
			} else {
				return json(["status" => 400, "msg" => "请输入正确的邮箱"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

    private function resetInputError(array $data, bool $byPhone): ?string
    {
        $textOrInteger = $byPhone ? ['phone', 'phone_code', 'code'] : ['code'];
        foreach ($textOrInteger as $field) {
            if (is_int($data[$field] ?? null)) {
                $data[$field] = (string) $data[$field];
            }
        }

        $accountRules = $byPhone
            ? ['phone' => 'require|string|length:4,11', 'phone_code' => 'string']
            : ['email' => 'require|string'];
        $validate = new \think\Validate($accountRules + [
            'code' => 'require|string', 'password' => 'require|string|min:6|max:32', 'checkPassword' => 'string',
        ], [
            'phone.require' => '手机号不能为空', 'phone.string' => '请输入正确的手机号',
            'phone.min' => '手机长度为4-11位', 'phone.max' => '手机长度为4-11位', 'phone_code.string' => '区号格式错误',
            'email.require' => '邮箱不能为空', 'email.string' => '请输入正确的邮箱',
            'code.require' => '验证码必填', 'code.string' => '验证码格式错误',
            'password.require' => '密码必填', 'password.string' => '密码格式错误',
            'password.min' => '密码至少6位', 'password.max' => '密码最多32位', 'checkPassword.string' => '两次密码不一致',
        ]);
        if (!$validate->check($data)) {
            return $validate->getError();
        }

        return $data['password'] === ($data['checkPassword'] ?? $data['password']) ? null : '两次密码不一致';
    }

    private function consumeResetCode(string $key, mixed $provided, int $clientId, \Closure $reset)
    {
        $result = app(PasswordResetChallenges::class)->consume($key, $provided, $clientId, $reset);
        return $result['result'] ?? json(['status' => 400, 'msg' => match ($result['state']) {
            'expired' => '验证码已过期', 'busy' => '请求处理中，请稍后重试', default => '验证码错误',
        }]);
    }
}
