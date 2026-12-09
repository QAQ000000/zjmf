<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\PasswordResetChallenges;

/**
 * @title 前台登录
 * @description 接口说明
 */
class LoginController extends \cmf\controller\HomeBaseController
{
	use RegistrationActions;
	private $num_1 = 10;
	private $num_2 = 20;
	private $expire_1 = 60;
	private $expire_2 = 1800;
	private $disable_login_expire_1 = 600;
	private $disable_login_expire_2 = 2592000;
	protected function initialize()
	{
		$this->lang = home_system_lang();
	}
	/**
	 * @title 登录
	 * @description 
	 * return
	 * @author xiong
	 * @url /login_api
	 * @method POST
	 */
	public function loginAPI()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		if (!configuration("allow_resource_api")) {
			return json(["status" => 400, "msg" => "API function is not enabled yet"]);
		}
		$param = $this->request->param();
		$clients = \App\Support\ThinkDbBridge::name("clients");
		$clientIP = get_client_ip6();
		if (empty($param["account"]) || empty($param["password"])) {
			return json(["status" => 400, "msg" => "parameter cannot be empty"]);
		}
		$clients->field("id,api_password,api_open,phonenumber,email,password,status,username");
		if (strpos($param["account"], "@") !== false) {
			$clients->where("email", $param["account"]);
		} else {
			$clients->where("phonenumber", $param["account"]);
		}
		$client = $clients->find();
		if (empty($client)) {
			return json(["status" => 400, "msg" => "Account does not exist"]);
		}
		if ($client["status"] != 1) {
			return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
		}
		if ($client["api_open"] != 1) {
			return json(["status" => 400, "msg" => "The account has not yet enabled the API docking function"]);
		}
		$api_password = aesPasswordDecode($client["api_password"]);
		if (md5($param["password"]) != md5($api_password)) {
			return json(["status" => 400, "msg" => "Account or API key error"]);
		}
		$userinfo["id"] = $client["id"];
		$userinfo["username"] = $client["username"];
		$userinfo["credential_type"] = "api";
		$jwt = createJwt($userinfo, 7200);
		return json(["jwt" => $jwt, "status" => 200, "msg" => "login successful"]);
	}
	/**
	 * @title 获取支持的登录方式
	 * @description 获取支持的登录方式
	 * return
	 * @author xiong
	 * @url /login
	 * @method GET
	 */
	public function loginPage()
	{
		$dataLogin = [];
		$login_email = intval(configuration("allow_login_email"));
		$login_phone = intval(configuration("allow_login_phone"));
		$login_id = intval(configuration("allow_id"));
		$login_phone_captcha = (int) app(CaptchaManager::class)->isRequired("allow_login_phone_captcha");
		$login_email_captcha = (int) app(CaptchaManager::class)->isRequired("allow_login_email_captcha");
		$login_id_captcha = (int) app(CaptchaManager::class)->isRequired("allow_login_id_captcha");
		$login_code_captcha = (int) app(CaptchaManager::class)->isRequired("allow_login_code_captcha");
		if ($login_email) {
			$dataLogin["login_email"]["captcha"] = intval($login_email_captcha);
		}
		if ($login_phone) {
			$dataLogin["login_phone"]["captcha"] = intval($login_phone_captcha);
		}
		if ($login_phone) {
			$dataLogin["login_phone_captcha"]["captcha"] = intval($login_code_captcha);
		}
		if ($login_id) {
			$dataLogin["login_id"]["captcha"] = intval($login_id_captcha);
		}
		if (!!sendGlobal()) {
			$dataLogin["sms_country"] = \getCountryCode();
		} else {
			if ($login_phone == 1) {
				$dataLogin["sms_country"][0]["phone_code"] = "+86";
				$dataLogin["sms_country"][0]["link"] = "+86(中国)";
			}
		}
		if (\is_profession()) {
			$plugins = [];
			$list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => "oauth", "status" => 1])->order("order", "asc")->select()->toArray();
			$oauth = array_map("basename", glob(plugin_root() . "oauth/*", GLOB_ONLYDIR));
			$oauth2 = array_map("basename", glob(WEB_ROOT . "plugins/oauth/*", GLOB_ONLYDIR));
			foreach ($list as $k => $plugin) {
				if (!$plugin["config"]) {
					continue;
				}
				$plugins[$k]["name"] = $plugin["title"];
				$plugins[$k]["dirName"] = $plugin["name"];
				$plugins[$k]["url"] = request()->domain() . "/oauth/url/" . $plugin["name"];
				$class = \cmf_get_oauthPlugin_class_shd($plugin["name"], "oauth");
				$obj = new $class();
				$meta = $obj->meta();
				if (in_array($plugin["name"], $oauth)) {
					$oauth_img = plugin_root() . "oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				}
				if (in_array($plugin["name"], $oauth2)) {
					$oauth_img = WEB_ROOT . "plugins/oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				}
				if (stripos($oauth_img, ".svg") === false) {
					$plugins[$k]["img"] = base64EncodeImage($oauth_img);
				} else {
					$plugins[$k]["img"] = svgBase64EncodeImage($oauth_img);
				}
			}
			$dataLogin["Oauth"] = $plugins;
		}
		return json(["status" => 200, "data" => $dataLogin]);
	}
	/**
	 * @title 登录
	 * @description 
	 * return
	 * @author xiong
	 * @url /login
	 * @method POST
	 */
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
		$second_verify = false;
		$login = false;
		$clientIP = get_client_ip6();
		$ip_restriction = $this->login_get($clientIP);
		if ($ip_restriction["status"] == 400) {
			return json($ip_restriction);
		}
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
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
			}
			if (!empty($requestedDialCode) && ((!is_string($requestedDialCode) && !is_int($requestedDialCode))
				|| ltrim((string) $requestedDialCode, "+") !== ltrim((string) $client["phone_code"], "+"))) {
				return json(["status" => 400, "msg" => "wrong phone area code"]);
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
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			$data["phone_code"] = $client["phone_code"];
			if ($error = $checkCaptcha($data, "consume")) {
				return json($error);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
			}
			if (!$this->verificationCodeMatches("verification_code_login_phone_code" . $client["phone_code"] . $data["phone"], $data["code"] ?? null)) {
				return json(["status" => 400, "msg" => "Mobile verification code error"]);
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
			$client = $clients->field($loginFields)->where("email", $data["email"])->find();
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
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
			$client = $clients->field($loginFields)->where("id", $data["id"])->find();
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
			}
			$comparePasswordResult = cmf_compare_password($data["password"], $client["password"]);
			$active_log_final = "ID密码";
			$account = $client["id"];
		}
		if ($comparePasswordResult) {
			$second_verify_action_home = explode(",", (string) (configuration("second_verify_action_home") ?? ""));
			if (in_array("login", $second_verify_action_home)) {
				$second_verify_login = 1;
			} else {
				$second_verify_login = 0;
			}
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
			return json(["jwt" => $jwt, "status" => 200, "msg" => "login successful"]);
		}
		if ($passwordLogin && ($error = $checkCaptcha($data, "finish_login"))) {
			return json($error);
		}
		$this->login_inc($clientIP);
		return json(["status" => 400, "msg" => "Incorrect username or password"]);
	}
	/**
	 * @title 获取支持的注册方式
	 * @description 
	 * return
	 * @author xiong
	 * @url /register
	 * @method GET
	 */
	public function registerPage()
	{
		$register_email = intval(configuration("allow_register_email"));
		$register_email_register_code = intval(configuration("allow_email_register_code"));
		$register_phone = intval(configuration("allow_register_phone"));
		$register_email_captcha = (int) app(CaptchaManager::class)->isRequired("allow_register_email_captcha");
		$register_phone_captcha = (int) app(CaptchaManager::class)->isRequired("allow_register_phone_captcha");
		if ($register_email) {
			$dataRegister["register_email"]["captcha"] = intval($register_email_captcha);
			$dataRegister["register_email"]["code"] = $register_email_register_code;
		}
		if ($register_phone) {
			$dataRegister["register_phone"]["captcha"] = intval($register_phone_captcha);
			$dataRegister["register_phone"]["code"] = 1;
		}
		if (!!sendGlobal()) {
			$dataRegister["sms_country"] = \getCountryCode();
		} else {
			if ($dataRegister["allow_login_phone"] == 1) {
				$dataRegister["sms_country"][0]["phone_code"] = "+86";
				$dataRegister["sms_country"][0]["link"] = "+86(中国)";
			}
		}
		if (configuration("sale_reg_setting") == 2) {
			$dataRegister["sale"] = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
		}
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getClientCustomField();
		$dataRegister["custom_fields"] = $fields;
		$dataRegister["system_fields"] = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
		return json(["status" => 200, "msg" => "SUCCESS MESSAGE", "data" => $dataRegister]);
	}
	/**
	 * @title 获取支持的找回密码方式
	 * @description 获取支持的找回密码方式
	 * return
	 * @author xiong
	 * @url /pwreset
	 * @method GET
	 */
	public function pwresetPage()
	{
		$login_email = intval(configuration("allow_login_email"));
		$login_phone = intval(configuration("allow_login_phone"));
		$allow_phone_forgetpwd_captcha = (int) app(CaptchaManager::class)->isRequired("allow_phone_forgetpwd_captcha");
		$allow_email_forgetpwd_captcha = (int) app(CaptchaManager::class)->isRequired("allow_email_forgetpwd_captcha");
		if ($login_email) {
			$dataPwreset["pwreset_email"]["captcha"] = $allow_email_forgetpwd_captcha;
		}
		if ($login_phone) {
			$dataPwreset["pwreset_phone"]["captcha"] = $allow_phone_forgetpwd_captcha;
		}
		if (!!sendGlobal()) {
			$dataPwreset["sms_country"] = \getCountryCode();
		} else {
			if ($login_phone == 1) {
				$dataPwreset["sms_country"][0]["phone_code"] = "+86";
				$dataPwreset["sms_country"][0]["link"] = "+86(中国)";
			}
		}
		return json(["status" => 200, "data" => $dataPwreset]);
	}
	/**
	 * @title 找回密码
	 * @description 
	 * return
	 * @author xiong
	 * @url /pwreset
	 * @method POST
	 */
	public function pwreset()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$param = $this->request->param();
		$clients = \App\Support\ThinkDbBridge::name("clients");
		$verification_code_key = "";
		if (!empty($param["phone"])) {
			$data = $param["phone"];
			if (!configuration("allow_login_phone")) {
				return json(["status" => 400, "msg" => "The mobile phone login function is not turned on, and the password cannot be retrieved with the mobile phone"]);
			}
			$client = $clients->field("id,phone_code,phonenumber,email,password,second_verify,status,username")->where("phonenumber", $data["phone"])->where("phone_code", ltrim((string) ($data["phone_code"] ?? "86"), "+") ?: "86")->find();
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
			}
			$validate = new \think\Validate(["phone" => "require|length:4,11", "password" => "require|min:6|max:32", "code" => "require"]);
			$validate->message(["phone.require" => "Mobile number cannot be empty", "phone.length" => "Phone length is 4-11 digits", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if ($error = app(CaptchaManager::class)->openApiError("allow_phone_forgetpwd_captcha", $data, $data["phone"] ?? null)) {
				return json($error);
			}
			if (empty($data["phone_code"])) {
				$account_phone = "86" . $data["phone"];
			} else {
				$account_phone = str_replace("+", "", $data["phone_code"]) . $data["phone"];
			}
			$verification_code_key = "verification_code_pwreset_phone" . $account_phone;
			$active_log_final = "手机";
			$account = $data["phone"];
		} elseif (!empty($param["email"])) {
			$data = $param["email"];
			if (!configuration("allow_login_email")) {
				return json(["status" => 400, "msg" => "The email login function is not turned on, and the email cannot be used to retrieve the password"]);
			}
			$client = $clients->field("id,phone_code,phonenumber,email,password,second_verify,status,username")->where("email", $data["email"])->find();
			if (empty($client)) {
				return json(["status" => 400, "msg" => "Account does not exist"]);
			}
			if ($client["status"] != 1) {
				return json(["status" => 400, "msg" => "The account has been deactivated/closed, please contact the administrator"]);
			}
			$validate = new \think\Validate(["email" => "require", "password" => "require|min:6|max:32", "code" => "require"]);
			$validate->message(["email.require" => "Mobile number cannot be empty", "password.require" => "Password required", "password.min" => "Password must be at least 6 characters", "password.max" => "Password up to 32 characters", "code.require" => "Verification code required"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			if ($error = app(CaptchaManager::class)->openApiError("allow_email_forgetpwd_captcha", $data, $data["email"] ?? null)) {
				return json($error);
			}
			$verification_code_key = "verification_code_pwreset_email" . $data["email"];
			$active_log_final = "邮箱";
			$account = $data["email"];
		} else {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
        $outcome = app(PasswordResetChallenges::class)->consume($verification_code_key, $data['code'] ?? null,
            (int) $client['id'], function () use ($client, $data, $active_log_final, $account): array {
                if (!\App\Services\Logic\ClientPasswordChange::save($client, $data['password'])) {
                    return ['status' => 400, 'msg' => 'Account or password changed; request a new verification code'];
                }
                \App\Support\ThinkDbBridge::name('clients')->where('id', $client['id'])->update(['update_time' => time()]);
                active_log_final(sprintf($this->lang['User_home_reset_pass'], $active_log_final, $account), $client['id'], 0, 0, 2);
                return ['status' => 200, 'msg' => 'Password reset successful'];
            });
        return json($outcome['result'] ?? ['status' => 400, 'msg' => $outcome['state'] === 'busy'
            ? 'Request in progress; try again shortly' : 'Verification code error']);
	}
	private function verificationCodeMatches($key, $provided_code)
	{
		if (!is_scalar($provided_code) || (string) $provided_code === "" || !\think\facade\Cache::has($key)) {
			return false;
		}
		$cached_code = \think\facade\Cache::get($key);
		return is_scalar($cached_code) && hash_equals((string) $cached_code, (string) $provided_code);
	}
	/**
	 * @title 二次验证信息
	 * @description 接口说明:二次验证信息
	 */
	private function secondVerifyPage($client)
	{
		$type = explode(",", configuration("second_verify_action_home_type"));
		$all_type = config("second_verify_action_home_type");
		$second_verify = [];
		foreach ($all_type as $v) {
			foreach ($type as $vv) {
				if ($vv == $v["name"]) {
					if ($v["name"] == "email") {
						$v["account"] = !empty($client["email"]) ? str_replace(substr($client["email"], 3, 4), "****", $client["email"]) : "未绑定邮箱";
					} elseif ($v["name"] == "phone") {
						$v["account"] = !empty($client["phonenumber"]) ? str_replace(substr($client["phonenumber"], 3, 4), "****", $client["phonenumber"]) : "未绑定手机";
					}
					$second_verify[] = $v;
				}
			}
		}
		return $second_verify;
	}
	public function login_inc($ip)
	{
		$key = "cwxt_home_login_" . $ip . "_";
		$key_1 = $key . "_1";
		if (\think\facade\Cache::has($key_1)) {
			\think\facade\Cache::inc($key_1);
		} else {
			\think\facade\Cache::set($key_1, 1, $this->expire_1);
		}
		$key_2 = $key . "_2";
		if (\think\facade\Cache::has($key_2)) {
			\think\facade\Cache::inc($key_2);
		} else {
			\think\facade\Cache::set($key_2, 1, $this->expire_2);
		}
		return true;
	}
	public function login_get($ip)
	{
		$key = "cwxt_home_login_" . $ip . "_";
		$key_1_block = $key . "_1_block";
		$key_2_block = $key . "_2_block";
		if (\think\facade\Cache::has($key_2_block)) {
			return ["status" => 400, "msg" => lang("login_block")];
		}
		if (\think\facade\Cache::has($key_1_block)) {
			return ["status" => 400, "msg" => lang("frequent_login")];
		}
		$key_1 = $key . "_1";
		$key_2 = $key . "_2";
		$num_1 = \think\facade\Cache::get($key_1);
		$num_2 = \think\facade\Cache::get($key_2);
		if ($this->num_1 <= $num_1) {
			\think\facade\Cache::set($key_1_block, 1, $this->disable_login_expire_1);
			return ["status" => 400, "msg" => lang("frequent_login")];
		}
		if ($this->num_2 <= $num_2) {
			\think\facade\Cache::set($key_2_block, 1, $this->disable_login_expire_2);
			return ["status" => 400, "msg" => lang("login_block")];
		}
		return ["status" => 200];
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
	public function getSalerId($sale_id)
	{
		if (!$sale_id) {
			$sale_reg_setting = configuration("sale_reg_setting");
			if ($sale_reg_setting == 0) {
				return 0;
			} elseif ($sale_reg_setting == 1) {
				$sale_auto_setting = configuration("sale_auto_setting");
				if ($sale_auto_setting == 1) {
					$data = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->select()->toArray();
					$num = rand(0, count($data) - 1);
					if (count($data) == 1) {
						$num = 0;
					}
					$sale_id = $data[$num]["id"];
				} else {
					$setsalerinc = configuration("setsalerinc") ?? 0;
					$data = db("user")->field("id")->where("is_sale", 1)->where("id", ">", $setsalerinc)->order("id", "asc")->find();
					if (empty($data)) {
						$data = db("user")->field("id")->where("is_sale", 1)->order("id", "asc")->find();
					}
					$sale_id = $data["id"];
					updateConfiguration("setsalerinc", $sale_id);
				}
			}
		}
		return $sale_id;
	}
}
