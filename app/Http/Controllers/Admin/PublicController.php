<?php

namespace App\Http\Controllers\Admin;

use App\Services\Captcha\CaptchaManager;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Services\Notifications\HostPasswordRedaction;
use App\Services\Tickets\Admin\TicketDepartmentPicker;
use App\Support\AdminAccess;
use App\Support\ResourcePoolEndpoint;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\Cache;

/**
 * @title 后台登录
 * @description 接口说明
 */
class PublicController extends BaseController
{
	use AdminLoginActions;
	private $login_expire = 7200;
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
				// PHP 8 × OpenSSL 3 起 CURLOPT_SSL_VERIFYHOST 只接受 0 或 2，传 1 会抛 ErrorException
				curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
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
	 * Reads the signed async callback payload. A callback without the sign/token
	 * pair never reaches business handling; it ends with the legacy "fail" body.
	 *
	 * @return array{0: array, 1: string, 2: string}
	 */
	private function asyncPayload(string $input): array
	{
		$data = json_decode($input, true);
		if (!is_array($data)) {
			exit("fail");
		}
		$sign = $data["sign"] ?? null;
		$token = $data["token"] ?? null;
		if (!is_string($token) || $token === "" || !is_string($sign)) {
			exit("fail");
		}
		unset($data["sign"], $data["token"]);
		ksort($data);
		return [$data, $sign, $token];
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
				$send_clients = \App\Support\ThinkDbBridge::name("clients")->fieldRaw("id,concat(phone_code,'',phonenumber) as mobile")->whereIn("id", $clients_get)->select()->toArray();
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
					$email_logic->withHostPasswordRedaction(new HostPasswordRedaction(), static function () use ($data, $vv, $email_logic): void {
						$email_message = $email_logic->replaceEmailContentParams($data["email_message"], $vv);
						$email_logic->sendEmailDiy($vv["id"], $data["email_subject"], $email_message, $data["email_attachments"], "general", false, "", "", $data["delay_time"]);
					});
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
			if (\App\Services\Logic\CheckoutHostCreation::orderId($data) > 0) {
				(new \app\queue\job\AutoCreate())->handle($data);
				if ($after) {
					asyncCurlMulti($after);
				}
				return;
			}
			$host_logic = new \app\common\logic\Host();
			$host_logic->is_admin = $data["is_admin"] ? true : false;
			$host_logic->pendingResourceRetry = !empty($data["pending_resource_retry"]);
			$result = $host_logic->create($data["hid"], $data["ip"]);
			if (empty($result["skipped"]) && empty($result["queued"])) {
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
		[$data, $sign, $token] = $this->asyncPayload($input);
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
		$list = app(TicketDepartmentPicker::class)->visibleDepartments(cmf_get_current_admin_id());
		if ($list === null) {
			return json(["status" => 401, "msg" => "您没有访问该接口的权限"]);
		}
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
