<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\ClientLoginAttempts;

trait ClientLoginVerificationActions
{
	/**
	 * @title 二次验证页面
	 * @description 接口说明:二次验证页面,此接口登录验证使用
	 * @author wyh
	 * @url login/second_verify_page
	 * @method GET
	 * @param .name:username type:string require:0 default:0 other:用户名
	 * @param .name:password type:string require:0 default:0 other:密码
	 */
	public function getSecondVerifyPage()
	{
		$account = request()->input("username");
		$account = is_string($account) ? trim($account) : "";
		$purpose = str_contains($account, "@") ? "allow_login_email_captcha" : "allow_login_phone_captcha";
		return app(CaptchaManager::class)->track($purpose, $this->loginSecondVerifyPage(...), $account, clearOnSuccess: false);
	}

	private function loginSecondVerifyPage()
	{
		$params = $this->request->param();
		$username = is_string($params["username"] ?? null) ? trim($params["username"]) : "";
		$password = is_string($params["password"] ?? null) ? trim($params["password"]) : "";
		$kind = str_contains($username, "@") ? "email" : "phone";
		$attempts = app(ClientLoginAttempts::class);
		if ($error = $attempts->check($kind, $username)) {
			return jsons($error);
		}
		if ($username === "" || $password === "") {
			return jsons($attempts->failed($kind, $username));
		}
		if (strpos($username, "@") === false) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,password,status")->where("phonenumber", $username)->find();
		} else {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,password,status")->where("email", $username)->find();
		}
		if (empty($client) || (int) $client["status"] !== 1) {
			return jsons($attempts->failed($kind, $username));
		}
		if (!cmf_compare_password($password, $client["password"])) {
			return jsons($attempts->failed($kind, $username));
		}
		$type = explode(",", configuration("second_verify_action_home_type") ?? "");
		$all_type = config("second_verify_action_home_type");
		$allow_type = [];
		foreach ($all_type as $v) {
			foreach ($type as $vv) {
				if ($vv == $v["name"]) {
					if ($v["name"] == "email") {
						$v["account"] = !empty($client["email"]) ? str_replace(substr($client["email"], 3, 4), "****", $client["email"]) : "未绑定邮箱";
					} elseif ($v["name"] == "phone") {
						$v["account"] = !empty($client["phonenumber"]) ? str_replace(substr($client["phonenumber"], 3, 4), "****", $client["phonenumber"]) : "未绑定手机";
					}
					$allow_type[] = $v;
				}
			}
		}
		$data = ["allow_type" => $allow_type];
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 二次验证发送验证码
	 * @description 接口说明:二次验证发送验证码,登录调用此方法
	 * @author wyh
	 * @url login/second_verify_send
	 * @method POST
	 * @param .name:type type:string require:1 default:0 other:发送方式email,phone
	 * @param .name:action type:string require:1 default:0 other:发送动作(closed关闭二次验证)
	 * @param .name:username type:string require:0 default:0 other:用户名
	 * @param .name:password type:string require:0 default:0 other:密码
	 */
	public function secondVerifySend()
	{
		$params = $this->request->param();
		$username = is_string($params["username"] ?? null) ? trim($params["username"]) : "";
		$password = is_string($params["password"] ?? null) ? trim($params["password"]) : "";
		$kind = str_contains($username, "@") ? "email" : "phone";
		$attempts = app(ClientLoginAttempts::class);
		if ($error = $attempts->check($kind, $username)) {
			return jsons($error);
		}
		if ($username === "" || $password === "") {
			return jsons($attempts->failed($kind, $username));
		}
		if (cmf_check_mobile($username)) {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("id,phone_code,phonenumber,email,password,status")->where("phonenumber", $username)->find();
		} else {
			$client = \App\Support\ThinkDbBridge::name("clients")->field("id,phone_code,phonenumber,email,password,status")->where("email", $username)->find();
		}
		if (empty($client) || (int) $client["status"] !== 1) {
			return jsons($attempts->failed($kind, $username));
		}
		if (!cmf_compare_password($password, $client["password"])) {
			return jsons($attempts->failed($kind, $username));
		}
		$type = is_string($params["type"] ?? null) ? trim($params["type"]) : "";
		$allow_type = explode(",", configuration("second_verify_action_home_type") ?? "");
		if (!in_array($type, $allow_type)) {
			return jsons(["status" => 400, "msg" => "发送方式错误"]);
		}
		$action = is_string($params["action"] ?? null) ? trim($params["action"]) : "";
		if (!in_array($action, array_column(config("second_verify_action_home"), "name"))) {
			return jsons(["status" => 400, "msg" => "非法操作"]);
		}
		$code = mt_rand(100000, 999999);
		if ($type == "phone") {
			if (empty($client["phonenumber"])) {
				return jsons(["status" => 400, "msg" => "短信发送失败"]);
			}
			$agent = $this->request->header("user-agent", "");
			if (strpos($agent, "Mozilla") === false) {
				return jsons(["status" => 400, "msg" => "短信发送失败"]);
			}
			$phone_code = trim($client["phone_code"]);
			$mobile = trim($client["phonenumber"]);
			$rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
			if (($rangeTypeCheck["status"] ?? null) == 400) {
				return jsonrule($rangeTypeCheck);
			}
			if (\think\facade\Cache::has($action . "_" . $mobile . "_time")) {
				return jsons(["status" => 400, "msg" => lang("CODE_SENDED")]);
			}
			if ($phone_code == "+86" || $phone_code == "86") {
				$phone = $mobile;
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . "-" . $mobile;
				} else {
					$phone = $phone_code . "-" . $mobile;
				}
			}
			$params = ["code" => $code];
			$sms = new \app\common\logic\Sms();
			$result = $sms->sendSms(8, $phone, $params, false, $client["id"]);
			if ($result["status"] == 200) {
				tp_cache($action . "_" . $mobile, $code, 300);
				\think\facade\Cache::set($action . "_" . $mobile . "_time", $code, 60);
				return jsons(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
			} else {
				return jsons(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
			}
		} elseif ($type == "email") {
			if (empty($client["email"])) {
				return jsons(["status" => 400, "msg" => "发送失败"]);
			}
			$email = $client["email"];
			if (!\think\facade\Cache::has($action . "_" . $email . "_time")) {
				$email_logic = new \app\common\logic\Email();
				$result = $email_logic->sendEmailCode($email, $code);
				if ($result) {
					tp_cache($action . "_" . $email, $code, 300);
					\think\facade\Cache::set($action . "_" . $email . "_time", $code, 60);
					return jsons(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
				} else {
					return jsons(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
				}
			} else {
				return jsons(["status" => 400, "msg" => lang("CODE_SENDED")]);
			}
		} else {
			return jsons(["status" => 400, "msg" => "发送失败"]);
		}
	}
}
