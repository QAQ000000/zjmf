<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\SendMailJob;
use App\Services\Bots\BotAccountNotifications;
use App\Services\Captcha\CaptchaManager;
use App\Support\AdminSession;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;

trait AdminLoginActions
{
	/**
	 * 后台登陆界面(原)
	 */
	public function login()
	{
		$loginAllowed = session("__LOGIN_BY_CMF_ADMIN_PW__");
		if (empty($loginAllowed)) {
			return redirect(cmf_get_root() . "/");
		}
		$admin_id = session("ADMIN_ID");
		if (!empty($admin_id)) {
			return redirect(url("admin/Index/index"));
		} else {
			session(["__SP_ADMIN_LOGIN_PAGE_SHOWED_SUCCESS__" => true]);
			return "";
		}
	}
	/**
	 * 登录验证(原)
	 */
	public function doLogin()
	{
		$loginAllowed = session("__LOGIN_BY_CMF_ADMIN_PW__");
		if (empty($loginAllowed)) {
			$this->error("非法登录!", cmf_get_root() . "/");
		}
		$captcha = $this->request->param("captcha");
		if (empty($captcha)) {
			$this->error(lang("CAPTCHA_REQUIRED"));
		}
		if (!cmf_captcha_check($captcha)) {
			$this->error(lang("CAPTCHA_NOT_RIGHT"));
		}
		$name = $this->request->param("username");
		if (empty($name)) {
			$this->error(lang("USERNAME_OR_EMAIL_EMPTY"));
		}
		$pass = $this->request->param("password");
		if (empty($pass)) {
			$this->error(lang("PASSWORD_REQUIRED"));
		}
		if (strpos($name, "@") > 0) {
			$where["user_email"] = $name;
		} else {
			$where["user_login"] = $name;
		}
		$result = \App\Support\ThinkDbBridge::name("user")->where($where)->find();
		if (!empty($result) && $result["user_type"] == 1) {
			if (cmf_compare_password($pass, $result["user_pass"])) {
				$groups = \App\Support\ThinkDbBridge::name("RoleUser")->alias("a")->join("__ROLE__ b", "a.role_id =b.id")->where(["user_id" => $result["id"], "status" => 1])->value("role_id");
				if ((int) $result["user_status"] !== 1 || ($result["id"] != 1 && empty($groups))) {
					$this->error(lang("USE_DISABLED"));
				}
				if (($error = $this->verifyLoginCode((string) $result["user_email"])) !== null) {
					$this->error($error);
				}
				$result["user_pass"] = \App\Support\PasswordHashes::upgrade("user", (int) $result["id"], $pass, $result["user_pass"], "user_pass");
				session(["ADMIN_ID" => $result["id"]]);
				session(["name" => $result["user_login"]]);
				$result["last_login_ip"] = get_client_ip(0, true);
				$result["last_login_time"] = time();
				$token = cmf_generate_user_token($result["id"], "web");
				if (!empty($token)) {
					session(["token" => $token]);
				}
				\App\Support\ThinkDbBridge::name("user")->where("id", $result["id"])->where("user_status", 1)->update([
					"last_login_ip" => $result["last_login_ip"], "last_login_time" => $result["last_login_time"],
				]);
				think_cookie("admin_username", $name, 2592000);
				session()->forget("__LOGIN_BY_CMF_ADMIN_PW__");
				app(BotAccountNotifications::class)->loggedIn("admin", (int) $result["id"], $result["last_login_ip"], $result["last_login_time"]);
				$this->success(lang("LOGIN_SUCCESS"), url("admin/Index/index"));
			} else {
				$this->error(lang("PASSWORD_NOT_RIGHT"));
			}
		} else {
			$this->error(lang("USERNAME_NOT_EXIST"));
		}
	}
	/**
	 * @title 获取验证码
	 * @description 接口说明: 获取验证码
	 * @author wyh
	 * @url /admin/get_verify_code
	 * @method GET
	 * @return captcha: 验证码
	 */
	public function getVerifyCode()
	{
		$captcha_obj = new \think\captcha\Captcha();
		$captcha_obj->__set("useZh", true);
		$captcha = $captcha_obj->entry();
		return $captcha;
	}
	/**
	 * @title 后台登录页面
	 * @description 接口说明: 后台登录页面
	 * @author wyh
	 * @url /admin/login_page
	 * @method GET
	 * @return second_verify_admin：是否开启 后台验证
	 * @return  second_verify_action_admin:是否有登录验证
	 */
	public function adPage()
	{
		$data = ["second_verify_admin" => configuration("second_verify_admin") ?? 0, "second_verify_action_admin" => explode(",", (string) configuration("second_verify_action_admin"))];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 二次验证发送验证码
	 * @description 接口说明:二次验证发送验证码,所有二次验证都调用此方法
	 * @author wyh
	 * @url /admin/second_verify_send
	 * @method POST
	 * @param .name:action type:string require:1 default:0 other:发送动作(login登录)
	 * @param .name:username type:string require:0 default:0 other:管理员用户名(以下两个参数仅action==login时传递)
	 * @param .name:password type:string require:0 default:0 other:密码
	 */
	public function secondVerifySend()
	{
		$params = $this->request->param();
		$action = is_string($params["action"] ?? null) ? trim($params["action"]) : "";
		if (!in_array($action, array_column(config("second_verify_action_admin"), "name"))) {
			return jsons(["status" => 400, "msg" => "非法操作"]);
		}
		if ($action === "login") {
			return app(CaptchaManager::class)->track(CaptchaManager::ADMIN,
				fn () => $this->sendSecondVerification($action, $params), clearOnSuccess: false);
		}
		return $this->sendSecondVerification($action, $params);
	}

	private function sendSecondVerification(string $action, array $params)
	{
		if ($action === "login") {
			if (!app(CaptchaManager::class)->verifyIfRequired(CaptchaManager::ADMIN)) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$username = is_string($params["username"] ?? null) ? trim($params["username"]) : "";
			$password = is_string($params["password"] ?? null) ? $params["password"] : "";
			$failure = ["status" => 400, "msg" => "账号或密码错误，验证码发送失败"];
			if ($username === "" || $password === "") {
				return json($failure);
			}
			$ip = get_client_ip(0, true);
			if ($this->adminLoginBlocked($username, $ip)) {
				return json($failure);
			}
			if (strpos($username, "@") > 0) {
				$where["user_email"] = $username;
			} else {
				$where["user_login"] = $username;
			}
			$result = \App\Support\ThinkDbBridge::name("user")->where($where)->find();
			if (empty($result) || $result["user_type"] != 1 || (int) $result["user_status"] !== 1
				|| !cmf_compare_password($password, $result["user_pass"]) || trim($result["user_email"] ?? "") === "") {
				$this->recordAdminLoginFailure($username, $ip);
				return json($failure);
			}
		} else {
			if (!cmf_get_current_admin_id()) {
				return json(["status" => 405, "msg" => "您还没有登录"]);
			}
			$result = \App\Support\ThinkDbBridge::name("user")->where("id", cmf_get_current_admin_id())->find();
		}
		if ((int) ($result["user_status"] ?? 0) !== 1) {
			return json(["status" => 400, "msg" => lang("ADMIN_USER_DISABLE")]);
		}
		$email = $result["user_email"] ?? "";
		if ($email === "") {
			return jsons(["status" => 400, "msg" => lang("验证码发送失败")]);
		}
		$code = random_int(100000, 999999);
		if (!\think\facade\Cache::has($action . "_" . $email . "_time_admin")) {
			$email_logic = new \app\common\logic\Email();
			$result = $email_logic->sendEmailCode($email, $code, true, $result["id"]);
			if ($result === true || (is_array($result) && ($result["status"] ?? null) === "success")) {
				$key = $action . "_admin_" . $email;
				if ($action === "login") {
					$stored = Cache::lock($key . ":lock", 10)->get(static fn () => Cache::put($key, $code, 300));
					if (!$stored) {
						return jsons(["status" => 400, "msg" => lang("验证码发送失败")]);
					}
				} else {
					tp_cache($key, $code, 300);
				}
				\think\facade\Cache::set($action . "_" . $email . "_time_admin", $code, 60);
				return jsons(["status" => 200, "msg" => lang("验证码发送成功")]);
			} else {
				return jsons(["status" => 400, "msg" => lang("验证码发送失败")]);
			}
		} else {
			return jsons(["status" => 400, "msg" => lang("请勿频繁发送验证码")]);
		}
	}
	/**
	 * @title 登录
	 * @description 接口说明: 验证码/new_captcha.html?height=高&width=宽&font_size=字体大小&time=时间戳
	 * @author 上官磨刀
	 * @url /admin/login
	 * @method POST
	 * @param name:username type:str require:1 default:1 other: desc:用户名
	 * @param name:password type:str require:1 default:1 other: desc:密码
	 * @param name:code type:str require:1 default:1 other: desc:验证码(手机)
	 * @return rule: 权限列表@
	 * @rule list:子权限列表@ name:子权限名称 title:子权限标题
	 * @list name:权限名称 title:权限标题
	 */
	public function ad_login()
	{
		return app(CaptchaManager::class)->track(CaptchaManager::ADMIN, $this->attemptAdminLogin(...));
	}

	private function attemptAdminLogin()
	{
		$data = ["data" => [], "status" => 400, "msg" => ""];
		$loginAllowed = true;
		if (empty($loginAllowed)) {
			$data["msg"] = "非法登录";
			return json($data);
		}
		if (!app(CaptchaManager::class)->verifyIfRequired(CaptchaManager::ADMIN)) {
			return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
		}
		$name = $this->request->param("username");
		if (!is_string($name) || $name === "") {
			$data["msg"] = lang("USERNAME_OR_EMAIL_EMPTY");
			return json($data);
		}
		$pass = $this->request->param("password");
		if (!is_string($pass) || $pass === "") {
			$data["msg"] = lang("PASSWORD_REQUIRED");
			return json($data);
		}
		$ip = get_client_ip(0, true);
		if ($this->adminLoginBlocked($name, $ip)) {
			$data["msg"] = lang("ADMIN_USER_DISABLE");
			return json($data);
		}
		if (strpos($name, "@") > 0) {
			$where["user_email"] = $name;
		} else {
			$where["user_login"] = $name;
		}
		$result = \App\Support\ThinkDbBridge::name("user")->where($where)->find();
		if (!empty($result) && $result["user_type"] == 1) {
			if ((int) $result["user_status"] !== 1) {
				$data["msg"] = lang("ADMIN_USER_DISABLE");
				return json($data);
			}
			if (cmf_compare_password($pass, $result["user_pass"])) {
				if (($error = $this->verifyLoginCode((string) $result["user_email"])) !== null) {
					return json(["status" => 400, "msg" => $error]);
				}
				$groups = \App\Support\ThinkDbBridge::name("RoleUser")->alias("a")->join("__ROLE__ b", "a.role_id =b.id")->where(["user_id" => $result["id"], "status" => 1])->value("role_id");
				if ($result["id"] != 1 && empty($groups)) {
					$this->error(lang("USE_DISABLED"));
				}
				$result["user_pass"] = \App\Support\PasswordHashes::upgrade("user", (int) $result["id"], $pass, $result["user_pass"], "user_pass");
				session(["ADMIN_ID" => $result["id"]]);
				session(["name" => $result["user_login"]]);
				session(["admin_login_info" => md5($ip)]);
				admin_log();
				$result["last_login_ip"] = $ip;
				$result["last_login_time"] = time();
				$token = cmf_generate_user_token($result["id"], "web");
				if (!empty($token)) {
					session(["token" => $token]);
				}
				\App\Support\ThinkDbBridge::name("user")->where("id", $result["id"])->where("user_status", 1)->update([
					"last_login_ip" => $result["last_login_ip"], "last_login_time" => $result["last_login_time"],
				]);
				think_cookie("admin_username", $name);
				think_cookie("SameSite", "Lax");
				session()->forget("__LOGIN_BY_CMF_ADMIN_PW__");
				$data["status"] = 200;
				$data["msg"] = lang("LOGIN_SUCCESS");
				$adminUserModel = new \app\admin\model\AdminUserModel();
			$data["data"]["user"]["id"] = (int) $result["id"];
				$data["data"]["user"]["user_login"] = $result["user_login"];
				$data["data"]["user"]["user_nickname"] = $result["user_nickname"];
				$data["data"]["rule"] = $adminUserModel->get_rule($result["id"]);
				$data["data"]["user_tastes"] = \App\Support\ThinkDbBridge::name("user_tastes")->field(["id", "uid"], true)->where("uid", $result["id"])->find();
				$arr_admin = ["relid" => cmf_get_current_admin_id(), "name" => "【管理员】登录提醒", "type" => "admin", "sync" => true, "admin" => true, "adminid" => cmf_get_current_admin_id(), "ip" => get_client_ip6()];
				$curl_multi_data[0] = ["url" => "async", "data" => $arr_admin];
				app(BotAccountNotifications::class)->loggedIn("admin", (int) $result["id"], $ip, $result["last_login_time"]);
				asyncCurlMulti($curl_multi_data);
				session_write_close();
				if (in_array($result["language"], ["zh-cn", "zh-hk", "en-us"])) {
					\App\Support\ThinkDbBridge::name("user")->where("id", $result["id"])->update(["language" => "CN"]);
				}
				$domain = config("database.admin_application") ?? "admin";
				$opendir = CMF_ROOT . "/public/{$domain}/lang/";
				$country_img_dir = configuration("domain") . "/upload/common/country/";
				$display_config = [];
				if (is_dir($opendir)) {
					$handler = opendir($opendir);
					while (($filename = readdir($handler)) !== false) {
						if ($filename == "." || $filename == "..") {
						} else {
							if (file_exists($opendir . $filename)) {
								$str = file_get_contents($opendir . $filename);
								preg_match("/display_name(.+?),/", $str, $display_name_ing);
								preg_match("/display_flag(.+?),/", $str, $display_flag_ing);
								$display_name = preg_replace("/:|'|,|\"/", "", $display_name_ing[1]);
								$display_flag = preg_replace("/:|'|,|\"/", "", $display_flag_ing[1]);
								$file_name = str_replace(strrchr($filename, "."), "", $filename);
								$display_config_now["display_name"] = trim($display_name);
								$display_config_now["display_flag"] = trim($display_flag);
								$display_config_now["file_name"] = trim($file_name);
								$display_config_now["country_imgUrl"] = $country_img_dir . $display_config_now["display_flag"] . ".png";
								$display_config[] = $display_config_now;
							}
						}
					}
				}
				$data["data"]["display_lang_config"] = $display_config;
				return json($data);
			} else {
				if ($this->recordAdminLoginFailure($name, $ip)) {
					$data["msg"] = lang("ADMIN_USER_DISABLE");
					$this->reportFailedLogin((int) $result["id"], $ip, $data["msg"]);
					return json($data);
				}
				$data["msg"] = lang("PASSWORD_NOT_RIGHT");
				$this->reportFailedLogin((int) $result["id"], $ip, $data["msg"]);
				return json($data);
			}
		} else {
			$this->recordAdminLoginFailure($name, $ip);
			$data["msg"] = lang("USERNAME_NOT_EXIST");
			$this->reportFailedLogin(0, $ip, $data["msg"]);
			return json($data);
		}
	}

	private function adminLoginBlocked(string $name, string $ip): bool
	{
		$key = "admin_user_login_error_num_" . $name;
		$disabledKey = "admin_user_disable_login_key_" . $name;
		$old = ThinkDbBridge::name("blacklist")->where("username", $name)->order("create_time", "asc")->find();
		if ($old && time() - $old["create_time"] >= 10800) {
			ThinkDbBridge::name("blacklist")->where("username", $name)->delete();
			Cache::forget($disabledKey);
			Cache::forget($key);
		}
		return (int) Cache::get($disabledKey, 0) > 0 || (bool) ThinkDbBridge::name("blacklist")
			->where("ip", sprintf("%u", ip2long($ip)))->where("username", $name)->find();
	}

	private function recordAdminLoginFailure(string $name, string $ip): bool
	{
		$key = "admin_user_login_error_num_" . $name;
		$count = (int) Cache::get($key, 0);
		Cache::put($key, $count + 1, $this->expire);
		if ($count < $this->num) {
			return false;
		}
		if (!ThinkDbBridge::name("blacklist")->where("ip", sprintf("%u", ip2long($ip)))->where("username", $name)->find()) {
			ThinkDbBridge::name("blacklist")->insert([
				"ip" => sprintf("%u", ip2long($ip)), "create_time" => $this->request->time(), "type" => 1, "username" => $name,
			]);
		}
		Cache::put("admin_user_disable_login_key_" . $name, 1, $this->disable_login_expire);
		return true;
	}
	private function verifyLoginCode(string $email): ?string
	{
		if (!isSecondVerify("login", true)) {
			return null;
		}
		$code = $this->request->param("code");
		if ($code === null || $code === "") {
			return "验证码不能为空";
		}
		if ($email === "" || !is_string($code) || !preg_match('/\A[0-9]{6}\z/', $code)) {
			return "验证码错误";
		}

		$key = "login_admin_" . $email;
		$valid = Cache::lock($key . ":lock", 10)->get(static function () use ($key, $code): bool {
			$expected = Cache::get($key);

			return (is_string($expected) || is_int($expected))
				&& hash_equals((string) $expected, $code) && Cache::forget($key);
		});

		return $valid ? null : "验证码错误";
	}

	private function reportFailedLogin(int $adminId, string $ip, string $reason): void
	{
		$message = "管理员在地址{$ip}登录失败,原因:" . $reason;
		if ($adminId > 0) {
			app(BotAccountNotifications::class)->loginFailed($adminId, $ip, $reason);
			SendMailJob::dispatch([
				"relid" => $adminId, "name" => "【管理员】登录提醒", "type" => "admin",
				"admin" => true, "adminid" => $adminId, "ip" => $ip,
				"message" => $message, "is_admin" => true, "retry_on_delivery_failure" => true,
			]);
		}
		active_log_final($message, $adminId, 1, $adminId);
	}
	public function getMenu()
	{
		$admin_id = cmf_get_current_admin_id();
		if (empty($admin_id)) {
			return json(["status" => 406, "msg" => "请先登录"]);
		}
	}
	/**
	 *
	 * @title 后台管理员退出
	 * @description 接口说明: 后台管理员退出
	 * @author 上官磨刀
	 * @url /admin/logout
	 * @method POST
	 */
	public function ad_logout()
	{
		$adminid = cmf_get_current_admin_id();
		if (!$adminid) {
			return json(["status" => 405, "msg" => "您还没有登录"]);
		}
		try {
			admin_log1();
		} catch (\Throwable $e) {
			report($e);
		} finally {
			AdminSession::clear(request(), $adminid);
		}
		return json(["status" => 200, "msg" => "退出登录成功"]);
	}
}
