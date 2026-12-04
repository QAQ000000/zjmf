<?php

namespace App\Http\Controllers\Admin;

use App\Services\Captcha\CaptchaManager;
use App\Jobs\SendMailJob;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Support\AdminAccess;
use App\Support\AdminSession;
use App\Support\ResourcePoolEndpoint;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;

/**
 * @title 后台登录
 * @description 接口说明
 */
class PublicController extends BaseController
{
	private $num = 3;
	private $expire = 300;
	private $login_expire = 7200;
	private $disable_login_expire = 1800;
	public function initialize()
	{
		sessionInit();
	}
	/**
	 * @title 异步批量发送
	 * @description 接口说明:异步批量发送
	 * @author xiong
	 * @url /admin/async_curl_multi
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncCurlMulti()
	{
		$url = rtrim((string) configuration("domain"), "/") . "/" . adminAddress() . "/";
		$input = file_get_contents("php://input");
		$data = json_decode($input, true);
		$sign = $data["sign"] ?? null;
		$token = $data["token"] ?? null;
		if (!is_string($token) || $token === "" || !is_string($sign)) {
			exit("fail");
		}
		unset($data["sign"], $data["token"]);
		ksort($data);
		$key = md5(json_encode($data));
		$lock = Cache::lock("legacy-async-dispatch:" . $key, 10);
		$authenticated = $lock->get(static function () use ($key, $token) {
			$expected = \think\facade\Cache::get($key);
			if (!is_string($expected) || !hash_equals($expected, $token)) {
				return false;
			}
			\think\facade\Cache::rm($key);
			return true;
		});
		if (!$authenticated) {
			exit("fail");
		}
		if (!hash_equals(legacyAsyncPayloadSign($data), $sign)) {
			return json(["status" => 400, "msg" => "error"]);
		}
		if (count($data) === 1 && ($data[0]["url"] ?? null) === "paid_invoice_effects") {
			$results = [];
			foreach ($data[0]["data"] as $key => $task) {
				try {
					$results[$key] = \App\Services\Logic\PaidInvoiceEffects::deliver($task);
				} catch (\Throwable $e) {
					report($e);
					$results[$key] = false;
				}
			}
			return json(["status" => in_array(false, $results, true) ? 400 : 200, "data" => $results]);
		}
		$queue = curl_multi_init();
		$map = [];
		foreach ($data as $k => $v) {
			$data_v = $v["data"];
			ksort($data_v);
			$send_data = $data_v;
			$token = md5(microtime(true) . rand(10000, 99999) . $k);
			\think\facade\Cache::set(md5(json_encode($send_data)), $token, 3600);
			$data_v["token"] = $token;
			$data_v["sign"] = legacyAsyncPayloadSign($send_data);
			$v["data"] = json_encode($data_v);
			$v["url"] = $url . $v["url"];
			$ch = curl_init();
			$ssl = substr($url, 0, 8) == "https://" ? true : false;
			curl_setopt($ch, CURLOPT_URL, $v["url"]);
			if ($ssl) {
				curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
				curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 1);
			}
			curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"] ?? "ZJMF Async Worker");
			curl_setopt($ch, CURLOPT_HEADER, 0);
			curl_setopt($ch, CURLOPT_TIMEOUT, 30);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
			curl_setopt($ch, CURLOPT_NOSIGNAL, true);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($ch, CURLOPT_POST, 1);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $v["data"]);
			if (!empty($v["header"])) {
				curl_setopt($ch, CURLOPT_HTTPHEADER, $v["header"]);
			}
			curl_multi_add_handle($queue, $ch);
			$map[$k] = $ch;
		}
		$active = null;
		do {
			$mrc = curl_multi_exec($queue, $active);
		} while ($mrc == CURLM_CALL_MULTI_PERFORM);
		while ($active > 0 && $mrc == CURLM_OK) {
			if (curl_multi_select($queue, 1) != -1) {
				do {
					$mrc = curl_multi_exec($queue, $active);
				} while ($mrc == CURLM_CALL_MULTI_PERFORM);
			}
		}
		$responses = [];
		$success = true;
		foreach ($map as $k => $ch) {
			$res = curl_multi_getcontent($ch);
			$info = curl_getinfo($ch);
			$error = curl_error($ch);
			$curl_errno = curl_errno($ch);
			$httpCode = (int) $info["http_code"];
			$reply = is_string($res) ? json_decode($res, true) : null;
			$accepted = $curl_errno === 0 && $httpCode >= 200 && $httpCode < 300
				&& $res !== "fail" && (!is_array($reply) || (int) ($reply["status"] ?? 200) === 200);
			$success = $success && $accepted;
			$responses[$k] = ["status" => $accepted ? 200 : 400, "http_code" => $httpCode,
				"curl_errno" => $curl_errno, "msg" => $error, "data" => $reply ?? []];
			curl_multi_remove_handle($queue, $ch);
			curl_close($ch);
		}
		curl_multi_close($queue);
		return json(["status" => $success ? 200 : 400, "data" => $responses]);
	}
	/**
	 * @title 短信推送
	 * @description 接口说明:异步短信推送
	 * @author wyh
	 * @url /admin/async_sms_message
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncSmsMessage()
	{
		$input = request()->getContent();
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$delay_time = $data["delay_time"];
			if ($delay_time >= 100) {
				$delay_time = 100 + ($delay_time - 100) / 100;
			}
			$sms_logic = app(Sms::class);
			$clients = explode(",", trim($data["clients"], ","));
			$clients_get = array_slice($clients, 0, $data["batch_num"]);
			$clients_after = array_slice($clients, $data["batch_num"]);
			if ($data["send_type"] == "clients_and_host") {
				foreach ($this->bulkHostRecipients($clients_get) as $recipient) {
					if (!empty($recipient["mobile"])) {
						$sms_logic->sendSmsBefore([
							"id" => $recipient["id"], "host_id" => $recipient["host_id"], "mobile" => $recipient["mobile"],
						], $data["send_type"], $data["msgid"], $data["template"], $data["template"]["sms_operator"], false, $data["delay_time"]);
					}
				}
			} else {
				$send_clients = \App\Support\ThinkDbBridge::name("clients")->field("id,concat(phone_code,'',phonenumber) as mobile")->whereIn("id", $clients_get)->select()->toArray();
				foreach ($send_clients as $k => $v) {
					if (!empty($v["mobile"])) {
						$sms_logic->sendSmsBefore($v, $data["send_type"], $data["msgid"], $data["template"], $data["template"]["sms_operator"], false, $data["delay_time"]);
					}
				}
			}
			if ($clients) {
				sleep(1);
				$data["clients"] = implode(",", $clients_after);
				if ($data["clients"]) {
					$curl_multi_data[0] = ["url" => "async_sms_message", "data" => $data];
					asyncCurlMulti($curl_multi_data);
				}
			}
		} else {
			echo "fail";
		}
	}
	/**
	 * @title 邮件推送
	 * @description 接口说明:异步邮件推送
	 * @author wyh
	 * @url /admin/async_email_message
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncEmailMessage()
	{
		$input = request()->getContent();
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$delay_time = $data["delay_time"];
			if ($delay_time >= 100) {
				$delay_time = 100 + ($delay_time - 100) / 100;
			}
			$email_logic = app(Email::class);
			$clients = explode(",", trim($data["clients"], ","));
			$clients_get = array_slice($clients, 0, $data["batch_num"]);
			$clients_after = array_slice($clients, $data["batch_num"]);
			if ($data["send_type"] == "clients_and_host") {
				foreach ($this->bulkHostRecipients($clients_get) as $recipient) {
					if (empty($recipient["email"])) {
						continue;
					}
					$vv = [
						"id" => $recipient["id"], "host_id" => $recipient["host_id"], "email" => $recipient["email"],
						"productid" => $recipient["productid"], "invoiceid" => 0,
					];
					$email_message = $email_logic->replaceEmailContentParams($data["email_message"], $vv);
					$email_message = htmlspecialchars_decode($email_message);
					$email_logic->sendEmailDiy($vv["id"], $data["email_subject"], $email_message, $data["email_attachments"], "general", false, "", "", $data["delay_time"]);
				}
			} else {
				$send_clients = \App\Support\ThinkDbBridge::name("clients")->field("id,email")->whereIn("id", $clients_get)->select()->toArray();
				foreach ($send_clients as $k => $vv) {
					if (empty($vv["email"])) {
						continue;
					}
					$email_message = $email_logic->replaceEmailContentParams($data["email_message"], $vv);
					$email_message = htmlspecialchars_decode($email_message);
					$email_logic->sendEmailDiy($vv["id"], $data["email_subject"], $email_message, $data["email_attachments"], "general", false, "", "", $data["delay_time"]);
				}
			}
			if ($clients) {
				sleep(1);
				$data["clients"] = implode(",", $clients_after);
				if ($data["clients"]) {
					$curl_multi_data[0] = ["url" => "async_email_message", "data" => $data];
					asyncCurlMulti($curl_multi_data);
				}
			}
		} else {
			echo "fail";
		}
	}
	private function bulkHostRecipients(array $entries): array
	{
		$pairs = [];
		foreach ($entries as $entry) {
			$parts = explode(":", $entry);
			$clientId = filter_var(trim($parts[0]), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			$hostId = filter_var(trim($parts[1] ?? ""), FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
			if ($clientId !== false && $hostId !== false) {
				$pairs[] = ["id" => $clientId, "host_id" => $hostId];
			}
		}
		if (!$pairs) {
			return [];
		}
		$hosts = ThinkDbBridge::name("host")->alias("h")
			->join("clients c", "c.id=h.uid")
			->field("h.id as host_id,h.productid,c.id,c.email,c.phone_code,c.phonenumber")
			->whereIn("h.id", array_column($pairs, "host_id"))->select()->toArray();
		$byHost = array_column($hosts, null, "host_id");
		$recipients = [];
		foreach ($pairs as $pair) {
			$host = $byHost[$pair["host_id"]] ?? null;
			if ($host && (int) $host["id"] === $pair["id"]) {
				$mobile = $host["phonenumber"] ? $host["phone_code"] . $host["phonenumber"] : "";
				$recipients[] = $pair + ["productid" => $host["productid"], "email" => $host["email"], "mobile" => $mobile];
			}
		}
		return $recipients;
	}
	/**
	 * @title 异步发送站内信
	 * @description 接口说明:异步发送站内信
	 * @author wyh
	 * @url /admin/async_system_message
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncSystemMessage()
	{
		$input = file_get_contents("php://input");
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$effective_data["title"] = $data["system_subject"];
			$effective_data["attachment"] = $data["system_attachments"];
			$effective_data["content"] = $data["system_message"];
			$effective_data["obj"] = "";
			$effective_data["type"] = 3;
			$effective_data["is_market"] = $data["is_market"] ?? 0;
			$effective_data["create_time"] = time();
			$delay_time = $data["delay_time"];
			if ($delay_time >= 100) {
				$delay_time = 100;
			}
			$data["batch_num"] = 200;
			$clients = explode(",", trim($data["clients"], ","));
			$clients_get = array_slice($clients, 0, $data["batch_num"]);
			$clients_after = array_slice($clients, $data["batch_num"]);
			if ($data["send_type"] == "clients_and_host") {
				$clients_and_host = [];
				foreach ($clients_get as $k => $v) {
					$list = explode(":", $v);
					$_clients_get[] = $list[0];
				}
				$clients_get = $_clients_get;
			}
			$insert_all = [];
			foreach ($clients_get as $client_id) {
				$insert_one = $effective_data;
				$insert_one["uid"] = $client_id;
				$insert_all[] = $insert_one;
			}
			\App\Support\ThinkDbBridge::name("system_message")->insertAll($insert_all);
			if ($clients) {
				sleep(1);
				$data["clients"] = implode(",", $clients_after);
				if ($data["clients"]) {
					$curl_multi_data[0] = ["url" => "async_system_message", "data" => $data];
					asyncCurlMulti($curl_multi_data);
				}
			}
		} else {
			echo "fail";
		}
	}
	/**
	 * @title 异步开通,TODO 安全校验
	 * @description 接口说明:发送短信，异步调用(前后台通用接口)
	 * @author wyh
	 * @url /admin/async_create
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncCreateAccount()
	{
		$input = file_get_contents("php://input");
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$batch_num = 1;
			$get = array_slice($data, 0, $batch_num);
			$after = array_slice($data, $batch_num);
			$data = $get[0]["data"];
			$host_logic = new \app\common\logic\Host();
			$host_logic->is_admin = $data["is_admin"] ? true : false;
			$result = $host_logic->create($data["hid"], $data["ip"]);
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$data_i = [];
			$data_i["host_id"] = $data["hid"];
			$data_i["active_type_param"] = [$data["hid"], $data["ip"]];
			$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
			if ($result["status"] == 200) {
				$data_i["description"] = "订单 - 开通 Host ID:{$data_i["host_id"]}的产品成功";
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 1, 300, 1);
				}
			} else {
				$data_i["description"] = "订单 - 开通 Host ID:{$data_i["host_id"]}的产品失败。原因:{$result["msg"]}";
				if ($is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 400, 1);
				}
				if (!$is_zjmf) {
					$logic_run_map->saveMap($data_i, 0, 300, 1);
				}
			}
			sleep(1);
			if ($after) {
				asyncCurlMulti($after);
			}
		} else {
			echo "fail";
		}
	}
	/**
	 * @title 异步发送短信
	 * @description 接口说明:发送短信，异步调用(前后台通用接口)
	 * @author wyh
	 * @url /admin/async_sms
	 * @method POST
	 * @throws
	 * @return
	 */
	public function asyncSms()
	{
		$input = file_get_contents("php://input");
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$batch_num = 1;
			$get = array_slice($data, 0, $batch_num);
			$after = array_slice($data, $batch_num);
			$data = $get[0]["data"];
			$sms = new \app\common\logic\Sms();
			if (isset($data["params"])) {
				$params = json_decode($data["params"], true);
			}
			$sms->sendSms($data["name"], $data["phone"], $params, $data["sync"], $data["uid"], $data["delay_time"], $data["is_market"]);
			if ($after) {
				asyncCurlMulti($after);
			}
		} else {
			echo "fail";
		}
	}
	/**
	 * @title 异步发送邮件
	 * @description 接口说明:发送邮件，异步调用(前后台通用接口)
	 * @author wyh
	 * @url /admin/async
	 * @method POST
	 * @param .name:type type:int require:1 default:1 other: desc:发送邮件类型
	 * @throws
	 * @return
	 */
	public function asyncEmail()
	{
		$input = file_get_contents("php://input");
		$data = json_decode($input, true);
		$sign = $data["sign"];
		unset($data["sign"]);
		$token = $data["token"];
		unset($data["token"]);
		ksort($data);
		$cache_token = \think\facade\Cache::get(md5(json_encode($data)));
		if ($cache_token != $token || empty($token) || empty($cache_token)) {
			exit("fail");
		}
		\think\facade\Cache::rm(md5(json_encode($data)));
		$real_sign = legacyAsyncPayloadSign($data);
		if ($real_sign == $sign) {
			$batch_num = 1;
			$get = array_slice($data, 0, $batch_num);
			$after = array_slice($data, $batch_num);
			$data = $get[0]["data"];
			$email_logic = new \app\common\logic\Email();
			$email_logic->sendEmailBase($data["relid"], $data["name"], $data["type"] ?? "product", $data["sync"] ?? false, $data["admin"] ?? false, $data["cc"] ?? "", $data["bcc"] ?? "", $data["message"] ?? "", $data["attachments"] ?? "", $data["adminid"] ?? "", $data["ip"] ?? "");
			if ($after) {
				asyncCurlMulti($after);
			}
		} else {
			echo "fail";
		}
	}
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
			$result = hook_one("admin_login");
			if (!empty($result)) {
				return $result;
			}
			return "";
		}
	}
	/**
	 * 登录验证(原)
	 */
	public function doLogin()
	{
		if (hook_one("admin_custom_login_open")) {
			$this->error("您已经通过插件自定义后台登录！");
		}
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
		if (hook_one("admin_custom_login_open")) {
			$data["msg"] = "您已经通过插件自定义后台登录";
			$data["status"] = 205;
			return json($data);
		}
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
		$hook_res = hook("auth_admin_login");
		foreach ($hook_res as $v) {
			if ($v["status"] === false) {
				return json(["status" => 400, "msg" => lang($v["msg"])]);
			}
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
				asyncCurlMulti($curl_multi_data);
				session_write_close();
				hook("admin_login", ["adminid" => $result["id"], "admin" => $result["user_login"], "nickname" => $result["user_nickname"]]);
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
			hook("admin_logout", ["adminid" => $adminid]);
		} catch (\Throwable $e) {
			report($e);
		} finally {
			AdminSession::clear(request(), $adminid);
		}
		return json(["status" => 200, "msg" => "退出登录成功"]);
	}
	/**
	 * @title 后台用户列表
	 * @description 接口说明: 后台用户列表
	 * @author liyongjun
	 * @url /admin/getClient
	 * @method get
	 */
	public function getClient()
	{
		if (!AdminAccess::allows((int) cmf_get_current_admin_id(), "app\\admin\\controller\\PublicController::getClient")) {
			return json(["status" => 401, "msg" => "您没有访问该接口的权限"]);
		}
		$admin = \App\Support\AdminRequestRecord::read(cmf_get_current_admin_id()) ?? [];
		$list = \App\Support\AdminClientScope::apply(ThinkDbBridge::name("clients"), $admin)
			->field("id,username")->select();
		return jsonrule(["status" => 200, "msg" => "", "data" => $list]);
	}
	/**
	 * @title 后台工单部门列表
	 * @description 接口说明: 后台工单部门列表
	 * @author liyongjun
	 * @url /admin/getTicketDepartment
	 * @method get
	 */
	public function getTicketDepartment()
	{
		if (!AdminAccess::allows((int) cmf_get_current_admin_id(), "app\\admin\\controller\\PublicController::getTicketDepartment")) {
			return json(["status" => 401, "msg" => "您没有访问该接口的权限"]);
		}
		$ids = model("TicketDepartmentAdmin")->getAllow();
		$list = \App\Support\ThinkDbBridge::name("ticket_department")->field("id,name")->where("id", "in", $ids)->select();
		return jsonrule(["status" => 200, "msg" => "", "data" => $list]);
	}
	/**
	 * @title 验证码图形
	 * @param .name:name type:string require:1 default:1 other: desc:
	 * @description 接口说明:验证码图形
	 * @author lgd
	 * @url verify
	 * @method GET
	 */
	public function verify()
	{
		return app(CaptchaManager::class)->challengeResponse(request(), admin: true);
	}
	/**
	 * 时间 2021-09-02
	 * @title 生成资源池jwt
	 * @desc 生成资源池jwt,并登录资源池
	 * @url /admin/agent/checktoken
	 * @method GET
	 * @author wyh
	 * @return jwt:
	 */
	public function checkToken()
	{
		$token = input("get.token", "");
		$expected = Cache::get("resource_token");
		if (!is_string($token) || $token === "" || !is_string($expected) || $expected === "" || !hash_equals($expected, $token)) {
			return jsonrule(["status" => 400, "msg" => "token错误"]);
		}

		$endpoint = ResourcePoolEndpoint::configured();
		$api = $endpoint === null ? null : ThinkDbBridge::name("zjmf_finance_api")
			->where("is_resource", 1)->where("is_using", 1)->where("hostname", $endpoint)->order("id", "desc")->find();
		if (!$api) {
			return jsonrule(["status" => 400, "msg" => "请配置有效的 HTTPS 资源池地址并重新保存账号"]);
		}

		$loginData = ["username" => $api["username"], "password" => aesPasswordDecode($api["password"]), "type" => "agent"];
		return jsonrule(zjmfApiLogin($api["id"], $endpoint . "/resource_login", $loginData));
	}
}
