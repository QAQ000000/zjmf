<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\Home\ClientPasswordReset;
use App\Services\Clients\Home\ClientRegistration;
use App\Services\Clients\Home\RegistrationSalesperson;
use App\Services\Security\RegistrationEmailAllowlist;

/**
 * @title 前台注册和密码重置
 * @description 接口说明
 */
class RegisterController extends \cmf\controller\HomeBaseController
{
	public function resetPhoneSend()
	{
		return (new ClientPasswordReset($this->request))->resetPhoneSend();
	}

	public function resetEmailSend()
	{
		return (new ClientPasswordReset($this->request))->resetEmailSend();
	}

	public function passPhoneReset()
	{
		return (new ClientPasswordReset($this->request))->passPhoneReset();
	}

	public function passEmailReset()
	{
		return (new ClientPasswordReset($this->request))->passEmailReset();
	}

	/**
	 * @title 短信注册--验证码发送
	 * @description 接口说明:阿里大鱼发送短信验证码--注册(需要手机号，验证码模板<id=8>)
	 * @author wyh
	 * @url /register_phone_send
	 * @method POST
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 */
	public function registerPhoneSend()
	{
		return app(CaptchaManager::class)->track("allow_register_phone_captcha", $this->attemptRegisterPhoneSend(...), clearOnSuccess: false);
	}

	private function attemptRegisterPhoneSend()
	{
		$ip = $this->request->ip();
		$key = "home_client_register_phone_" . $ip;
		if (\think\facade\Cache::has($key)) {
			\think\facade\Cache::inc($key);
			$tmp = \think\facade\Cache::get($key);
			if ($tmp >= 10) {
				return json(["status" => 400, "msg" => "五分钟只能发送五次"]);
			}
		} else {
			\think\facade\Cache::set($key, 1, 300);
		}
		unset($ip);
		unset($key);
		unset($tmp);
		if (!checkPhoneRegister()) {
			return json(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		$data = $this->request->param();
		if (!app(CaptchaManager::class)->verifyIfRequired("allow_register_phone_captcha")) {
			return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
		}
		$agent = $this->request->header("user-agent");
		if (strpos($agent, "Mozilla") === false) {
			return json(["status" => 400, "msg" => "短信发送失败"]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:5,13"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位"]);
			if (think_cookie("msfntk") != $data["mk"] || !think_cookie("msfntk")) {
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$phone_code = trim($data["phone_code"]);
			$mobile = trim($data["phone"]);
			$rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
			if ($rangeTypeCheck["status"] == 400) {
				return jsonrule($rangeTypeCheck);
			}
			if (ClientRegistration::phoneExists($mobile, $phone_code)) {
				return json(["status" => 400, "msg" => lang("账号已存在，请前往登录")]);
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
			if (cmf_check_mobile($phone)) {
				if (\think\facade\Cache::has("registertime_" . $mobile . "_time")) {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
				$code = mt_rand(100000, 999999);
				if (time() - session("registertime" . $mobile) >= 60) {
					$params = ["code" => $code, "username" => ""];
					$sms = new \app\common\logic\Sms();
					$ret = sendmsglimit($phone);
					if ($ret["status"] == 400) {
						return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
					}
					$result = $sms->sendSms(8, $phone, $params);
					session("registertime" . $mobile, time());
					if ($result["status"] == 200) {
						$data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
						\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
						tp_cache("registertel" . $mobile, $code, 300);
						\think\facade\Cache::set("registertime_" . $mobile . "_time", $code, 60);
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
	 * @title 邮箱注册--验证码发送
	 * @description 接口说明:阿里大鱼发送短信验证码--注册
	 * @author wyh
	 * @url /register_email_send
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 */
	public function registerEmailSend()
	{
		return app(CaptchaManager::class)->track("allow_register_email_captcha", $this->attemptRegisterEmailSend(...), clearOnSuccess: false);
	}

	private function attemptRegisterEmailSend()
	{
		if (configuration("shd_allow_email_send") == 0) {
			return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
		}
		$ip = $this->request->ip();
		$key = "home_client_register_email_" . $ip;
		if (\think\facade\Cache::has($key)) {
			\think\facade\Cache::inc($key);
			$tmp = \think\facade\Cache::get($key);
			if ($tmp >= 10) {
				return json(["status" => 400, "msg" => "五分钟只能发送五次"]);
			}
		} else {
			\think\facade\Cache::set($key, 1, 300);
		}
		$data = $this->request->param();
		if (!app(CaptchaManager::class)->verifyIfRequired("allow_register_email_captcha")) {
			return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["email" => "require"]);
			$validate->message(["email.require" => "邮箱不能为空"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = is_string($data["email"]) ? trim($data["email"]) : "";
			if (ClientRegistration::emailExists($email)) {
				return json(["status" => 400, "msg" => lang("账号已存在，请前往登录")]);
			}
			if (\think\facade\Validate::isEmail($email)) {
				if (!app(RegistrationEmailAllowlist::class)->allows($email)) {
					return json(["status" => 400, "msg" => "该邮箱域名不允许注册"]);
				}
				$code = mt_rand(100000, 999999);
				if (time() - session("registertime" . $email) >= 60) {
					$email_logic = new \app\common\logic\Email();
					$result = $email_logic->sendEmailCode($email, $code);
					session("registertime" . $email, time());
					if ($result) {
						tp_cache("registeremail" . $email, $code, 600);
						return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
					} else {
						return json(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
					}
				} else {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
			} else {
				return json(["status" => 400, "msg" => lang("EMAIL_ERROR")]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 手机注册
	 * @description 接口说明: 手机注册
	 * @author wyh
	 * @url /register_phone
	 * @method POST
	 * @param .name:phone_code type:string require:1 default:1 other: desc:手机号区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 * @param .name:sale_id type:string require:0 default:1 other: desc:销售员
	 * @param .name:captcha type:string require:1 default:1 other: desc:图形验证码
	 * @param .name:fields[自定义字段ID] type:array require:0 default:1 other: desc:值,此字段非必传参数,数组形式
	 */
	public function registerPhone()
	{
		return (new ClientRegistration($this->request))->registerPhone();
	}
	/**
	 * @title 邮箱注册
	 * @description 接口说明: 邮箱注册
	 * @author wyh
	 * @url /register_email
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:手机号
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 * @param .name:sale_id type:string require:0 default:1 other: desc:销售员
	 * @param .name:captcha type:string require:1 default:1 other: desc:图形验证码
	 * @param .name:fields[自定义字段ID] type:array require:0 default:1 other: desc:值,此字段非必传参数,数组形式
	 */
	public function registerEmail()
	{
		return (new ClientRegistration($this->request))->registerEmail();
	}

	/**
	 * 时间 2020/6/24 11:25
	 * @title 设定销售员
	 * @desc 设定销售员
	 * @param name:sale_id type:int  require:0  default:1 other: desc:销售员id
	 * @url set_saler
	 * @method  POST
	 * @author lgd
	 * @version v1
	 */
	public function getSalerId($sale_id = 0)
	{
		return app(RegistrationSalesperson::class)->select($sale_id);
	}
}
