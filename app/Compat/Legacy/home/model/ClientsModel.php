<?php

namespace app\home\model;

use App\Services\Security\ClientLoginAttempts;

class ClientsModel extends \think\Model
{
	protected $pk = "id";
	protected $type = ["more" => "array"];
	public $lang = "";
	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->initialize();
	}
	protected function initialize()
	{
		$this->lang = home_system_lang();
	}
	public function register($user, $type, bool $withoutPassword = false)
	{
		switch ($type) {
			case 1:
				$result = \App\Support\ThinkDbBridge::name("clients")->where("phone_code", $user["phone_code"])->where("phonenumber", $user["phonenumber"])->find();
				break;
			case 2:
				$result = \App\Support\ThinkDbBridge::name("clients")->where("email", $user["email"])->find();
				break;
			default:
				$result = 0;
		}
		$status = 1;
		try {
			if (!$withoutPassword) {
				$user["password"] = \App\Support\PasswordTransport::forRegistration($user["password"], request()->input("password_transport"));
			}
		} catch (\Illuminate\Validation\ValidationException $exception) {
			return json(["status" => 400, "msg" => $exception->validator->errors()->first()]);
		}
		if (empty($result)) {
			$data = ["username" => !empty($user["username"]) ? $user["username"] : $user["phonenumber"] ?? substr($user["email"], 0, strpos($user["email"], "@")), "email" => $user["email"] ?? "", "avatar" => $user["avatar"] ?? "用户头像2-" . rand(10, 20) . ".jpg", "phone_code" => $user["phone_code"] ?? "86", "phonenumber" => $user["phonenumber"] ?? "", "currency" => getDefaultCurrencyId(), "password" => $withoutPassword ? "" : cmf_password($user["password"]), "lastloginip" => get_client_ip(0, true), "create_time" => time(), "lastlogin" => time(), "status" => $status, "defaultgateway" => gateway_list()[0]["name"] ?? "", "sale_id" => $user["sale_id"] ?? 0, "qq" => $user["qq"] ?? "", "companyname" => $user["companyname"] ?? "", "address1" => $user["address1"] ?? "", "api_password" => aesPasswordEncode(randStrToPass(12, 0)), "marketing_emails_opt_in" => configuration("marketing_emails_opt_in"), "api_open" => 0];
			$storedPassword = $data["password"];
			$userId = \App\Support\ThinkDbBridge::name("clients")->insertGetId($data);
			if (!empty($user["fields"])) {
				foreach ($user["fields"] as $k => $v) {
					\App\Support\ThinkDbBridge::name("customfieldsvalues")->insert(["fieldid" => $k, "relid" => $userId, "value" => $v, "create_time" => time()]);
				}
			}
			$data = \App\Support\ThinkDbBridge::name("clients")->where("id", $userId)->find();
			$username = $data["username"];
			cmf_update_current_user($data);
			if (!empty($user["phonenumber"])) {
				tp_cache("registertel" . $user["phonenumber"], null);
				active_log_final(sprintf($this->lang["User_home_regist"], "手机", $user["phonenumber"]), $userId, 0, 0, 2);
			}
			if (!empty($user["email"])) {
				tp_cache("registeremail" . $user["email"], null);
				active_log_final(sprintf($this->lang["User_home_regist"], "邮箱", $user["email"]), $userId, 0, 0, 2);
			}
			$email = new \app\common\logic\Email();
			app(\App\Services\Bots\BotAccountNotifications::class)->registered((int) $userId);
			$email->sendEmailBase($userId, "注册成功", "general", true);
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type[strtolower("Registration_Success")], $userId, $sms);
			if ($client) {
				$params = ["system_companyname" => configuration("company_name"), "username" => $data["username"]];
				$ret = sendmsglimit($client["phonenumber"]);
				if ($ret["status"] !== 400) {
					$ret = $sms->sendSms($message_template_type[strtolower("Registration_Success")], $client["phone_code"] . $client["phonenumber"], $params, false, $userId);
					if ($ret["status"] == 200) {
						$data = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
						\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
					}
				}
			}
			update_aff($userId, 1);
			updateUgp($userId);
			$userinfo["id"] = $userId;
			$userinfo["username"] = $username;
			$jwt = createJwt($userinfo, clientPassword: $storedPassword);
			$userinfo["jwt"] = $jwt;
			session(["user" => $userinfo]);
			return json(["jwt" => $jwt, "status" => 200, "msg" => "注册成功"]);
		}
		return json(["status" => 400, "msg" => "此账户已存在"]);
	}
	public function mobileVerify($user, $is_market = false)
	{
		$attempts = app(ClientLoginAttempts::class);
		$account = $user["phonenumber"] ?? "";
		if ($error = $attempts->check("phone", $account)) {
			return json($error);
		}
		$query = $this->where("phonenumber", $user["phonenumber"]);
		if (isset($user["phone_code"]) && sendGlobal() == 1) {
			$query->where("phone_code", $user["phone_code"]);
		}
		$result = $query->find();
		if (!empty($result)) {
			if ($result["status"] != 1) {
				return json($attempts->failed("phone", $account));
			}
			$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
			$clientIP = (string) request()->ip();
			if ($comparePasswordResult) {
				$action = "login";
				$mobile = $result["phonenumber"];
				$email = $result["email"];
				if (isSecondVerify($action, false, $result["id"]) && !$is_market) {
					$code = $user["code"];
					if (empty($code)) {
						return jsons(["status" => 400, "msg" => "请输入验证码"]);
					}
					if ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email)) {
						return json(["status" => 400, "msg" => "验证码错误"]);
					}
				}
				tp_cache($action . "_" . $mobile, null);
				tp_cache($action . "_" . $email, null);
				$result["password"] = \App\Support\PasswordHashes::upgrade("clients", (int) $result["id"], $user["password"], $result["password"]);
				session(["user" => is_array($result) ? $result : $result->toArray()]);
				$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
				$this->where("id", $result["id"])->update($data);
				$userinfo["id"] = $result["id"];
				$userinfo["username"] = $result["username"];
				$param["id"] = $result["id"];
				$param["username"] = $result["username"];
				login_sms_remind($result);
				active_log_final(sprintf($this->lang["User_home_login"], "手机密码", $user["phonenumber"], $userinfo["id"]), $userinfo["id"], 1, 0, 2);
				updateUgp($result["id"]);
				$attempts->passed("phone", $account);
				if ($is_market) {
					return ["jwt" => createJwt($userinfo, 604800, $result["password"]), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
				} else {
					if (file_exists(CMF_ROOT . "app/res/common.php")) {
						$jwt = createJwt($userinfo, clientPassword: $result["password"]);
						userSetCookie($jwt);
						return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
					} else {
						return json(["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"]);
					}
				}
			}
			return json($attempts->failed("phone", $account));
		} else {
			$result = \App\Support\ThinkDbBridge::name("contacts")->field("con.id as contactid,con.uid,con.username,con.avatar,con.password,con.status")->alias("con")->leftJoin("clients c", "c.id=con.uid")->where("con.email", $user["phonenumber"])->where("con.status", 1)->where("c.status", 1)->find();
			if (!empty($result)) {
				$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
				$clientIP = (string) request()->ip();
				if ($comparePasswordResult) {
					$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
					\App\Support\ThinkDbBridge::name("contacts")->where("id", $result["contactid"])->update($data);
					$userinfo["contactid"] = $result["contactid"];
					$userinfo["id"] = $result["uid"];
					$userinfo["username"] = $result["username"];
					$param["id"] = $result["contactid"];
					$param["username"] = $result["username"];
					login_sms_remind($result);
					active_log_final(sprintf($this->lang["User_home_login"], "手机密码", $user["phonenumber"], $userinfo["id"]), $userinfo["id"], 1, 0, 2);
					updateUgp($result["uid"]);
					$attempts->passed("phone", $account);
					if ($is_market) {
						return ["jwt" => createJwt($userinfo, 604800), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
					} else {
						if (file_exists(CMF_ROOT . "app/res/common.php")) {
							$jwt = createJwt($userinfo);
							userSetCookie($jwt);
							return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
						} else {
							return json(["jwt" => createJwt($userinfo), "status" => 200, "msg" => "登录成功"]);
						}
					}
				}
				return json($attempts->failed("phone", $account));
			}
		}
		return json($attempts->failed("phone", $account));
	}
	public function idVerify($user, $is_market = false)
	{
		$attempts = app(ClientLoginAttempts::class);
		$account = $user["id"] ?? "";
		if ($error = $attempts->check("id", $account)) {
			return json($error);
		}
		$result = $this->where("id", $user["id"])->find();
		if (!empty($result)) {
			if ($result["status"] != 1) {
				return json($attempts->failed("id", $account));
			}
			$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
			$clientIP = (string) request()->ip();
			if ($comparePasswordResult) {
				session_start();
				$action = "login";
				$mobile = $result["phonenumber"];
				$id = $result["id"];
				if (isSecondVerify($action, false, $result["id"]) && !$is_market) {
					$code = $user["code"];
					if (empty($code)) {
						return jsons(["status" => 400, "msg" => "请输入验证码"]);
					}
					if ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $id)) {
						return json(["status" => 400, "msg" => "验证码错误"]);
					}
				}
				tp_cache($action . "_" . $mobile, null);
				tp_cache($action . "_" . $id, null);
				$result["password"] = \App\Support\PasswordHashes::upgrade("clients", (int) $result["id"], $user["password"], $result["password"]);
				session(["user" => is_array($result) ? $result : $result->toArray()]);
				$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
				$this->where("id", $result["id"])->update($data);
				$userinfo["id"] = $result["id"];
				$userinfo["username"] = $result["username"];
				$param["id"] = $result["id"];
				$param["username"] = $result["username"];
				login_sms_remind($result);
				active_log_final(sprintf($this->lang["User_home_login"], "id密码", $user["id"], $userinfo["id"]), $userinfo["id"], 1, 0, 2);
				updateUgp($result["id"]);
				$attempts->passed("id", $account);
				session_write_close();
				if ($is_market) {
					return ["jwt" => createJwt($userinfo, 604800, $result["password"]), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
				} else {
					if (file_exists(CMF_ROOT . "app/res/common.php")) {
						$jwt = createJwt($userinfo, clientPassword: $result["password"]);
						userSetCookie($jwt);
						return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
					} else {
						return json(["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"]);
					}
				}
			}
			return json($attempts->failed("id", $account));
		} else {
			$result = \App\Support\ThinkDbBridge::name("contacts")->field("con.id as contactid,con.uid,con.username,con.avatar,con.password,con.status")->alias("con")->leftJoin("clients c", "c.id=con.uid")->where("con.email", ($user["email"] ?? $account))->where("con.status", 1)->where("c.status", 1)->find();
			if (!empty($result)) {
				$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
				$clientIP = (string) request()->ip();
				if ($comparePasswordResult) {
					$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
					\App\Support\ThinkDbBridge::name("contacts")->where("id", $result["contactid"])->update($data);
					$userinfo["contactid"] = $result["contactid"];
					$userinfo["id"] = $result["uid"];
					$userinfo["username"] = $result["username"];
					$param["id"] = $result["contactid"];
					$param["username"] = $result["username"];
					login_sms_remind($result);
					active_log_final(sprintf($this->lang["User_home_login"], "邮件密码", ($user["email"] ?? $account), $userinfo["id"]), $userinfo["id"], 1, 0, 2);
					updateUgp($result["uid"]);
					$attempts->passed("id", $account);
					if ($is_market) {
						return ["jwt" => createJwt($userinfo, 604800), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
					} else {
						if (file_exists(CMF_ROOT . "app/res/common.php")) {
							$jwt = createJwt($userinfo);
							userSetCookie($jwt);
							return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
						} else {
							return json(["jwt" => createJwt($userinfo), "status" => 200, "msg" => "登录成功"]);
						}
					}
				}
				return json($attempts->failed("id", $account));
			}
		}
		return json($attempts->failed("id", $account));
	}
	public function emailVerify($user, $is_market = false)
	{
		$attempts = app(ClientLoginAttempts::class);
		$account = $user["email"] ?? "";
		if ($error = $attempts->check("email", $account)) {
			return json($error);
		}
		$result = $this->where("email", $user["email"])->find();
		if (!empty($result)) {
			if ($result["status"] != 1) {
				return json($attempts->failed("email", $account));
			}
			$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
			$clientIP = (string) request()->ip();
			if ($comparePasswordResult) {
				$action = "login";
				$mobile = $result["phonenumber"];
				$email = $result["email"];
				if (isSecondVerify($action, false, $result["id"]) && !$is_market) {
					$code = $user["code"];
					if (empty($code)) {
						return jsons(["status" => 400, "msg" => "请输入验证码"]);
					}
					if ($code != tp_cache($action . "_" . $mobile) && $code != tp_cache($action . "_" . $email)) {
						return json(["status" => 400, "msg" => "验证码错误"]);
					}
				}
				tp_cache($action . "_" . $mobile, null);
				tp_cache($action . "_" . $email, null);
				$result["password"] = \App\Support\PasswordHashes::upgrade("clients", (int) $result["id"], $user["password"], $result["password"]);
				session(["user" => is_array($result) ? $result : $result->toArray()]);
				$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
				$this->where("id", $result["id"])->update($data);
				$userinfo["id"] = $result["id"];
				$userinfo["username"] = $result["username"];
				$param["id"] = $result["id"];
				$param["username"] = $result["username"];
				login_sms_remind($result);
				active_log_final(sprintf($this->lang["User_home_login"], "邮件密码", ($user["email"] ?? $account), $userinfo["id"]), $userinfo["id"], 1, 0, 2);
				updateUgp($result["id"]);
				$attempts->passed("email", $account);
				if ($is_market) {
					return ["jwt" => createJwt($userinfo, 604800, $result["password"]), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
				} else {
					if (file_exists(CMF_ROOT . "app/res/common.php")) {
						$jwt = createJwt($userinfo, clientPassword: $result["password"]);
						userSetCookie($jwt);
						return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
					} else {
						return json(["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"]);
					}
				}
			}
			return json($attempts->failed("email", $account));
		} else {
			$result = \App\Support\ThinkDbBridge::name("contacts")->field("con.id as contactid,con.uid,con.username,con.avatar,con.password,con.status")->alias("con")->leftJoin("clients c", "c.id=con.uid")->where("con.email", ($user["email"] ?? $account))->where("con.status", 1)->where("c.status", 1)->find();
			if (!empty($result)) {
				$comparePasswordResult = $this->compareLoginPassword($user, $result["password"]);
				$clientIP = (string) request()->ip();
				if ($comparePasswordResult) {
					$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
					\App\Support\ThinkDbBridge::name("contacts")->where("id", $result["contactid"])->update($data);
					$userinfo["contactid"] = $result["contactid"];
					$userinfo["id"] = $result["uid"];
					$userinfo["username"] = $result["username"];
					$param["id"] = $result["contactid"];
					$param["username"] = $result["username"];
					login_sms_remind($result);
					active_log_final(sprintf($this->lang["User_home_login"], "邮件密码", ($user["email"] ?? $account), $userinfo["id"]), $userinfo["id"], 1, 0, 2);
					updateUgp($result["uid"]);
					$attempts->passed("email", $account);
					if ($is_market) {
						return ["jwt" => createJwt($userinfo, 604800), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
					} else {
						if (file_exists(CMF_ROOT . "app/res/common.php")) {
							$jwt = createJwt($userinfo);
							userSetCookie($jwt);
							return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
						} else {
							return json(["jwt" => createJwt($userinfo), "status" => 200, "msg" => "登录成功"]);
						}
					}
				}
				return json($attempts->failed("email", $account));
			}
		}
		return json($attempts->failed("email", $account));
	}
	public function emailOauth($user, $is_market = false)
	{
		$result = \App\Support\ThinkDbBridge::name("clients")->where("id", $user["id"])->find();
		if (!empty($result)) {
			if ($result["status"] != 1) {
				return json(["status" => 400, "msg" => "该帐号已停用/关闭，请联系管理员处理"]);
			}
			$comparePasswordResult = cmf_compare_password($result["password"], $result["password"]);
			$clientIP = get_client_ip(0, true);
			session(["user" => $result]);
			$data = ["lastlogin" => time(), "lastloginip" => $clientIP];
			\App\Support\ThinkDbBridge::name("clients")->where("id", $result["id"])->update($data);
			$userinfo["id"] = $result["id"];
			$userinfo["username"] = $result["username"];
			$param["id"] = $result["id"];
			$param["username"] = $result["username"];
			app(\App\Services\Bots\BotAccountNotifications::class)->loggedIn("client", (int) $result["id"], $clientIP, $data["lastlogin"]);
			updateUgp($result["id"]);
			return ["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"];
			if ($is_market) {
				return ["jwt" => createJwt($userinfo, 604800, $result["password"]), "uid" => $userinfo["id"], "username" => $userinfo["username"], "status" => 200, "msg" => "登录成功"];
			} else {
				return json(["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"]);
			}
		}
	}
	public function mobileCodeVerify($user)
	{
		$attempts = app(ClientLoginAttempts::class);
		$account = $user["phonenumber"] ?? "";
		if ($error = $attempts->check("phone", $account)) {
			return json($error);
		}
		$result = $this->where("phonenumber", $user["phonenumber"])->where("phone_code", $user["phone_code"])->find();
		if (!empty($result)) {
			$mobile = $user["phonenumber"];
			if ($result["status"] != 1) {
				return json($attempts->failed("phone", $account));
			}
			if (!tp_cache("logintel" . $mobile)) {
				return json($attempts->failed("phone", $account));
			}
			if ($user["code"] == tp_cache("logintel" . $mobile)) {
				$data = ["lastlogin" => time(), "lastloginip" => (string) request()->ip()];
				$this->where("id", $result["id"])->update($data);
				session(["user" => is_array($result) ? $result : $result->toArray()]);
				tp_cache("logintel" . $mobile, null);
				$userinfo["id"] = $result["id"];
				$userinfo["username"] = $result["username"];
				$param["id"] = $result["id"];
				$param["username"] = $result["username"];
				login_sms_remind($result);
				active_log_final(sprintf($this->lang["User_home_login"], "手机短信", $user["phonenumber"], $userinfo["id"]), $userinfo["id"], 1, 0, 2);
				updateUgp($result["id"]);
				$attempts->passed("phone", $account);
				if (file_exists(CMF_ROOT . "app/res/common.php")) {
					$jwt = createJwt($userinfo, clientPassword: $result["password"]);
					userSetCookie($jwt);
					return json(["jwt" => $jwt, "status" => 200, "msg" => "登录成功"]);
				} else {
					return json(["jwt" => createJwt($userinfo, clientPassword: $result["password"]), "status" => 200, "msg" => "登录成功"]);
				}
			}
			return json($attempts->failed("phone", $account));
		}
		return json($attempts->failed("phone", $account));
	}
	public function pwReset($user, $type)
	{
        $field = $type === 1 ? 'phonenumber' : 'email';
        $account = $user[$field];
        $query = \App\Support\ThinkDbBridge::name('clients')->where($field, $account);
        if ($type === 1) {
            $query->where('phone_code', ltrim((string) ($user['phone_code'] ?? '86'), '+') ?: '86');
        }
        $client = $query->find();
        if (!$client) {
            return json(['status' => 401, 'msg' => '此用户未注册']);
        }
        if ((int) $client['status'] !== 1) {
            return json(['status' => 400, 'msg' => '该帐号已停用/关闭，请联系管理员处理']);
        }
        if (cmf_compare_password($user['password'], $client['password'])) {
            return json(['status' => 400, 'msg' => lang('新密码不能与原密码一样')]);
        }
        if (!\App\Services\Logic\ClientPasswordChange::save($client, $user['password'])) {
            return json(['status' => 400, 'msg' => '密码已变更，请重新申请验证码']);
        }
        \App\Support\ThinkDbBridge::name('clients')->where('id', $client['id'])->update(['update_time' => time()]);
        active_log_final(sprintf($this->lang['User_home_reset_pass'], $type === 1 ? '手机' : '邮箱', $account), $client['id'], 0, 0, 2);
        return json(['status' => 200, 'msg' => '修改成功']);
	}
	public function checkIPRequestTimes($ip)
	{
		$key = md5($_SERVER["REQUEST_URI"]);
		$data["status"] = 400;
		$data["msg"] = "登录失败";
		session_start();
		if (!isset($_SESSION[$ip][$key]) || !is_array($_SESSION[$ip][$key])) {
			$_SESSION[$ip][$key] = [];
		}
		if (isset($_SESSION[$ip][$key][0])) {
			$_SESSION[$ip][$key][] = time();
			$requestFir = time() - $_SESSION[$ip][$key][0];
			if ($requestFir > 60) {
				$_SESSION[$ip][$key] = [];
			}
			if (!empty($_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 2])) {
				$requestSec = time() - $_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 2];
				if ($requestSec < 1) {
					$data["status"] = 400;
					$data["msg"] = "两次提交小于1s禁止提交";
					return json($data);
				}
			}
			if (!empty($_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 3])) {
				$requestThi = time() - $_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 3];
				if (isset($_SESSION[$ip][$key][3]) && $requestThi < 10) {
					$data["status"] = 400;
					$data["msg"] = "您在10s内已经提交了3请求，禁止提交";
					return json($data);
				}
			}
			if (!empty($_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 5])) {
				$requestFif = time() - $_SESSION[$ip][$key][count($_SESSION[$ip][$key]) - 5];
				if (isset($_SESSION[$ip][$key][5]) && $requestFif < 60) {
					$data["status"] = 400;
					$data["msg"] = "您在1分钟期间已经提交了5请求，禁止提交";
					return json($data);
				}
			}
		} else {
			$_SESSION[$ip][$key][] = time();
		}
		session_write_close();
		return json($data);
	}
	public function getUser($phone)
	{
		$result = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $phone)->find();
		return $result;
	}
	private function compareLoginPassword(array &$user, string $stored): bool
	{
		$plain = \App\Support\PasswordTransport::forLogin($user["password"], $stored, request()->input("password_transport"));
		if ($plain === null) {
			return false;
		}
		$user["password"] = $plain;
		return true;
	}

	public function getClientByField($field, $value, $fields = "*")
	{
		return db("clients")->where($field, $value)->field($fields)->find();
	}
	public function replaceClientName($id, &$data)
	{
		$res = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $id)->where("status", 1)->find();
		if ($res) {
			$data["companyname"] = $res["company_name"];
			return null;
		}
		$res = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $id)->where("status", 1)->find();
		if ($res) {
			$data["companyname"] = $res["auth_real_name"];
			return null;
		}
		$data["companyname"] = "";
	}
	public function getUserCertifi($user_id, $status = 1)
	{
		$res = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $user_id)->where("status", $status)->find();
		if (!$res) {
			$res = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $user_id)->where("status", $status)->find();
		}
		return $res ?: [];
	}
}
