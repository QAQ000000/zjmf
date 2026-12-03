<?php

namespace App\Services\Logic;

use App\Support\ContactPermissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Host
{
	public $is_admin = false;
	public $lang;
	public function initialize()
	{
		$this->lang = get_system_langs();
	}

	private function requireManagementPermission(): void
	{
		if (!$this->is_admin) {
			ContactPermissions::require(request(), 'manageproducts');
		}
	}

	private function afterHostCommit(callable ...$effects): void
	{
		DB::afterCommit(static function () use ($effects): void {
			foreach ($effects as $effect) {
				try {
					$effect();
				} catch (\Throwable $error) {
					report($error);
				}
			}
		});
	}

	public function clientDueSummary(int $uid, int $now): array
	{
		return (array) DB::table("host")->where("uid", $uid)
			->where("nextduedate", ">", 0)->where("nextduedate", "<=", $now + 604800)
			->selectRaw("COUNT(id) AS upcoming_count, SUM(firstpaymentamount) AS upcoming_amount")
			->selectRaw("COUNT(CASE WHEN nextduedate <= ? AND domainstatus <> ? THEN id END) AS overdue_count", [$now, "Pending"])
			->selectRaw("SUM(CASE WHEN nextduedate <= ? AND domainstatus <> ? THEN firstpaymentamount END) AS overdue_amount", [$now, "Pending"])
			->first();
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-13
	 * 开通
	 * @param  int    $id hostid
	 * @param  string $ip 客户端ip地址:异步开通,socket需要
	 * @return [type]     [description]
	 */
	public function create($id, $ip = "")
	{
		if (configuration("shd_allow_auto_create_queue")) {
			\app\queue\job\AutoCreate::push(["hid" => $id, "ip" => $ip]);
			return ["status" => 200, "msg" => lang("MODULE_CREATE_SUCCESS")];
		}
		return $this->createFinal($id, $ip);
	}
	public function createFinal($id, $ip = "")
	{
		$createLock = Cache::lock("HOST_DEFAULT_ACTION_CREATE_" . $id, 300);
		if (!$createLock->get()) {
			$result["status"] = 406;
			$result["msg"] = "产品正在开通中";
			return $result;
		}
		try {
			$host = (array) DB::table("host as a")->select("a.orderid", "b.server_group", "a.id", "a.uid", "a.productid", "a.domainstatus", "a.regdate", "a.dcimid", "b.welcome_email", "b.type", "c.email", "a.billingcycle", "b.pay_type", "b.name", "a.nextduedate", "a.billingcycle", "a.dedicatedip", "a.domain", "a.username", "a.password", "a.os", "a.assignedips", "a.create_time", "a.stream_info", "b.api_type", "b.zjmf_api_id", "b.upstream_pid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
			if (!$host) {
				return ["status" => 406, "msg" => lang("ID_ERROR")];
			}
			$host = HostUpstreamBinding::apply($host);
			if (!DcimCreationAllocation::tracks($host) && DcimCreationAllocation::hasPending((int) $id)) {
				return DcimCreationAllocation::conflict();
			}
			if (!HostDriverDispatcher::supports($host, "create")) {
				return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
			}
			return $this->createWithModule($id, $ip, $host);
		} finally {
			$createLock->release();
		}
	}
	private function createWithModule($id, $ip, array $host)
	{
		$binding = HostUpstreamBinding::snapshot($host);
		$provision = app(Provision::class);
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_create", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"] ?? false) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$module_res = HostDriverDispatcher::run("create", $host, $this->is_admin, [
			"downstream" => fn () => $this->prepareZjmfDownstream($id),
			"remember" => fn (int $remoteId, bool $active) => $this->rememberZjmfHost($id, $host, $binding, $remoteId, $active),
		], $provision);
		if (($module_res["retryable"] ?? false) === true) {
			return $module_res;
		}
		$hostid = 0;
		if ($host["api_type"] === "resource") {
			$hostid = is_numeric($module_res["hostid"] ?? null) ? (int) $module_res["hostid"] : 0;
			if ($hostid > 0 && ($module_res["domainstatus"] ?? null) === "Active") {
				DB::table("host")->where("id", $id)->where("domainstatus", $host["domainstatus"])
					->where("dcimid", $host["dcimid"])->update(["dcimid" => $hostid, "domainstatus" => "Active"] + $binding);
			}
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			if ($binding && $host["api_type"] !== "zjmf_api" && !DcimCreationAllocation::tracks($host)) {
				DB::table("host")->where("id", $id)->where("productid", $host["productid"])->update($binding);
			}
			hook("after_module_create", ["params" => $hook_data]);
			$host1 = (array) DB::table("host as a")->select("a.id", "a.uid", "a.productid", "a.domainstatus", "a.regdate", "b.welcome_email", "b.type", "c.email", "a.billingcycle", "b.pay_type", "b.name", "a.nextduedate", "a.billingcycle", "a.dedicatedip", "a.port", "a.username", "a.password", "a.os", "a.assignedips", "a.create_time")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: lang("MODULE_CREATE_SUCCESS");
			if ($host["api_type"] == "resource" && $hostid > 0) {
				$post_data = [];
				$post_data["host_id"] = $hostid;
				$module_res = HostUpstreamBinding::resourceCall($host, "/host/header", $post_data, 30, "GET");
				$data = is_array($module_res) ? ($module_res["data"] ?? null) : null;
				$detail = is_array($data) ? ($data["host_data"] ?? null) : null;
				$cost = is_array($detail) ? ($detail["order_amount"] ?? null) : null;
				if (is_scalar($cost) && ($module_res["status"] ?? null) == 200 && preg_match('/^\d+(?:\.\d+)?$/D', (string) $cost)) {
					$current_rate = DB::table("host as a")->leftJoin("res_products as b", "a.productid", "=", "b.productid")->where("a.id", $id)->value("b.current_rate");
					if (is_scalar($current_rate) && preg_match('/^\d+(?:\.\d+)?$/D', (string) $current_rate)) {
						DB::table("invoices as a")->leftJoin("orders as b", "b.invoiceid", "=", "a.id")->where("b.id", $host["orderid"])->update(["cost" => bcmul((string) $cost, (string) $current_rate, 20)]);
					}
				}
			}
			if (!in_array($host["api_type"], ["zjmf_api", "resource"])) {
				$message_template_type = array_column(config("message_template_type"), "id", "name");
				$sms = new Sms();
				$client = check_type_is_use($message_template_type[strtolower("Default_Product_Welcome")], $host1["uid"], $sms);
				if ($client) {
					$billing_cycle = config("billing_cycle");
					if ($billing_cycle[$host1["billingcycle"]] == "免费" || $billing_cycle[$host1["billingcycle"]] == "一次性") {
						$time = "不到期";
					} else {
						$time = date("Y-m-d H:i:s", $host1["nextduedate"]);
					}
					$params = ["product_name" => $host1["name"], "product_mainip" => $host1["dedicatedip"], "product_user" => $host1["username"], "product_passwd" => cmf_decrypt($host1["password"]), "product_dcimbms_os" => $host1["os"], "product_addonip" => $host1["assignedips"], "product_first_time" => date("Y-m-d H:i:s", $host1["create_time"]), "product_end_time" => $time, "product_binlly_cycle" => $billing_cycle[$host1["billingcycle"]]];
					$params["product_mainip"] .= !empty($host1["port"]) ? ":" . $host1["port"] : "";
					$sms->sendSms($message_template_type[strtolower("Default_Product_Welcome")], $client["phone_code"] . $client["phonenumber"], $params, false, $host1["uid"]);
				}
				if (!DcimCreationAllocation::tracks($host)
					&& (HostDriverCapabilities::isLocalOnly($host, "create") || $host["type"] !== "dcimcloud")) {
					DB::table("host")->where("id", $id)->update(["domainstatus" => "Active"] + $binding);
				}
				if ($host["welcome_email"] > 0) {
					$email = new Email();
					$email->sendEmail($host["welcome_email"], $id, !empty($ip) ? $ip : get_client_ip6());
				}
				$host = (array) DB::table("host as a")->select("a.id", "a.uid", "a.dedicatedip", "a.serverid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $id)->first();
				$server_groups = (array) DB::table("server_groups")->where("id", $host["server_group"])->first();
				$servers = (array) DB::table("servers")->where("id", $host["serverid"])->first();
				active_log_final(sprintf("开通host - User ID:%d - Host ID:%d - 服务器模块:%s - 接口:%s - IP:%s - 成功", $host["uid"], $id, $server_groups["name"] ?? "", $servers["name"] ?? "", $host["dedicatedip"]), $host["uid"], 2, $id);
				pushHostInfo($id, "domainstatus", "create");
			}
		} else {
			hook("after_module_create_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			if (!empty($host["server_group"])) {
				active_log_final(sprintf("模块命令:开通host - User ID:%d - Host ID:%d - 失败 - 原因：%s", $host["uid"], $id, $module_res["msg"]), $host["uid"], 2, $id);
			}
			pushHostInfo($id, "domainstatus", "create");
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	private function prepareZjmfDownstream($id): array
	{
		$stored = DB::table("host")->where("id", $id)->value("stream_info");
		$stream = json_decode((string) $stored, true);
		$stream = is_array($stream) ? $stream : [];
		if (!is_string($stream["token"] ?? null) || $stream["token"] === "") {
			$stream["token"] = md5(randStr(16) . time() . $id);
			DB::table("host")->where("id", $id)->update(["stream_info" => json_encode($stream)]);
		}

		return [
			"downstream_url" => getDomain() . getRootUrl(),
			"downstream_token" => $stream["token"],
			"downstream_id" => $id,
		];
	}

	private function rememberZjmfHost($id, array $host, array $binding, int $remoteId, bool $active): bool
	{
		return DB::transaction(function () use ($id, $host, $binding, $remoteId, $active): bool {
			$current = (array) DB::table("host")->where("id", $id)
				->where("productid", $host["productid"])->lockForUpdate()->first();
			$allowedStatus = $host["domainstatus"] === "Pending" ? ["Pending", "Active"] : [$host["domainstatus"]];
			if (!$current || !in_array($current["domainstatus"], $allowedStatus, true)
				|| !in_array((int) $current["dcimid"], [0, $remoteId], true)) {
				return false;
			}
			if (!empty($current["binding_api_type"]) && array_intersect_key($current, $binding) != $binding) {
				return false;
			}
			$update = ["dcimid" => $remoteId] + $binding;
			if ($active) {
				$update["domainstatus"] = "Active";
			}
			DB::table("host")->where("id", $id)->update($update);

			return true;
		});
	}
	/**
	 * 作者: huanghao
	 * 时间: 2019-12-13
	 * 暂停
	 * @param  int     $id     hostid
	 * @param  string  $reason 暂停原因
	 * @param  int     $send   是否发送暂停邮件
	 * @return [type]          [description]
	 */
	public function suspend($id, $reason_type = "other", $reason = "", $send = 0)
	{
		if ($reason_type === "self") {
			$this->requireManagementPermission();
		}
		$host = (array) DB::table("host as a")->select("a.nextduedate", "a.id", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type", "b.type", "c.email", "b.name", "a.uid", "a.domain", "a.nextinvoicedate", "b.api_type", "b.zjmf_api_id", "b.server_group", "a.dedicatedip")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (!$this->is_admin) {
			if (request()->uid != $host["uid"]) {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return $result;
			}
		}
		if ($reason_type == "self" && $host["domainstatus"] != "Active") {
			if (request()->is_api && $host["domainstatus"] == "Suspended") {
				$result["status"] = 200;
				$result["msg"] = lang("MODULE_SUSPEND_SUCCESS");
				return $result;
			}
			$result["status"] = 406;
			$result["msg"] = "只有激活和暂停状态才能暂停";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "suspend")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_suspend", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$module_res = HostDriverDispatcher::run("suspend", $host, $this->is_admin, ["reason" => $reason ?: "代理商暂停", "reason_type" => $reason_type], $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			DB::transaction(static function () use ($id, $host, $reason_type, $reason): void {
				$suspendReason = $reason_type . "-" . $reason;
				DB::table("host")->where("id", $id)->update([
					"domainstatus" => "Suspended", "suspendreason" => $suspendReason, "suspend_time" => time(),
				]);
				active_log_final(sprintf("模块命令:暂停host - User ID:%d - Host ID:%s - 原因：%s", $host["uid"], $id, $suspendReason),
					$host["uid"], 2, $id, afterCommit: true);
			});
			$this->afterHostCommit(
				fn () => hook("after_module_suspend", ["params" => $hook_data]),
				fn () => $send ? app(Email::class)->sendEmailBase($id, "Service_Suspension_Notification", "product", true) : null,
				function () use ($host, $reason): void {
					$template = array_column(config("message_template_type"), "id", "name")["host_suspend"];
					$sms = app(Sms::class);
					$client = check_type_is_use($template, $host["uid"], $sms);
					if ($client) {
						$params = ["product_name" => $host["name"], "hostname" => $host["domain"], "description" => $reason,
							"product_end_time" => date("Y-m-d H:i:s", $host["nextduedate"]), "product_mainip" => $host["dedicatedip"] ?: ""];
						$sms->sendSms($template, $client["phone_code"] . $client["phonenumber"], $params, false, $host["uid"]);
					}
				},
				fn () => $reason_type === "flow" ? pushHostInfo($id, "domainstatus,suspendreason") : null,
			);
			$result["status"] = 200;
			$result["msg"] = ($module_res["msg"] ?? "") ?: lang("MODULE_SUSPEND_SUCCESS");
		} else {
			hook("after_module_suspend_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			active_log_final(sprintf("模块命令:暂停host - User ID:%d - Host ID:%s - 失败：%s", $host["uid"], $id, $module_res["msg"] . "-" . $reason), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	public function unsuspend($id, $send = 0, $type = "", $force_success = false)
	{
		if ($type === "self") {
			$this->requireManagementPermission();
		}
		$query = DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type", "b.type", "c.email", "a.uid", "a.domain", "a.nextinvoicedate", "a.suspendreason", "b.api_type", "b.zjmf_api_id", "b.server_group", "a.dedicatedip", "a.port", "b.name")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id);
		if (in_array($type, ["flow", "用量超额"], true)) {
			$query->addSelect("a.serverid");
		}
		$host = (array) $query->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (!$this->is_admin) {
			if (request()->uid != $host["uid"]) {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return $result;
			}
		}
		$flowSuspension = null;
		if (in_array($type, ["flow", "用量超额"], true)) {
			$flowSuspension = DB::table("host")->where("id", $id)->where("uid", $host["uid"])
				->where("serverid", $host["serverid"])->where("dcimid", $host["dcimid"])->where("domainstatus", "Suspended")
				->where("suspendreason", $host["suspendreason"])
				->where(function (Builder $query): void {
					$query->where("nextduedate", 0)->orWhere("nextduedate", ">", time());
				});
		}
		if (!empty($type)) {
			$host["suspendreason"] = explode("-", (string) ($host["suspendreason"] ?? ""))[0];
			if ($host["suspendreason"] != $type) {
				$result["status"] = 400;
				$result["msg"] = "不能解除该暂停";
				return $result;
			}
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "unsuspend")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_unsuspend", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		if ($flowSuspension !== null && !$flowSuspension->exists()) {
			return ["status" => 400, "msg" => "不能解除该暂停"];
		}
		$module_res = HostDriverDispatcher::run("unsuspend", $host, $this->is_admin, provision: $provision);
		if (HostDriverDispatcher::succeeded($module_res) || $force_success) {
			$suspendreason = explode("-", (string) ($host["suspendreason"] ?? ""))[0];
			if ($suspendreason == "flow" || $suspendreason == "uncertifi" || $suspendreason == "due") {
				$sms_template = "Resume_Use";
			} else {
				$sms_template = "Service_Unsuspension_Notification";
			}
			$updated = DB::transaction(static function () use ($flowSuspension, $id, $host): bool {
				$update = $flowSuspension ?? DB::table("host")->where("id", $id);
				if ($update->update(["domainstatus" => "Active", "suspendreason" => ""]) !== 1 && $flowSuspension !== null) {
					return false;
				}
				active_log_final(sprintf("模块命令:解除暂停成功 - Host ID:%d", $id), $host["uid"], 2, $id, afterCommit: true);
				return true;
			});
			if (!$updated) {
				return ["status" => 409, "msg" => "实例暂停状态已变化，请核对"];
			}
			$this->afterHostCommit(
				fn () => hook("after_module_unsuspend", ["params" => $hook_data]),
				fn () => $send ? app(Email::class)->sendEmailBase($id, $sms_template, "product", true) : null,
				function () use ($host, $sms_template): void {
					$template = array_column(config("message_template_type"), "id", "name")[strtolower($sms_template)];
					$sms = app(Sms::class);
					$client = check_type_is_use($template, $host["uid"], $sms);
					if ($client) {
						$params = ["product_name" => $host["name"], "product_end_time" => date("Y-m-d H:i:s", $host["nextinvoicedate"]),
							"product_mainip" => $host["dedicatedip"] . ($host["port"] ? ":" . $host["port"] : "")];
						$sms->sendSms($template, $client["phone_code"] . $client["phonenumber"], $params, false, $host["uid"]);
					}
				},
				fn () => $host["domainstatus"] === "Suspended" && in_array($suspendreason, ["用量超额", "flow"], true)
					? pushHostInfo($id, "domainstatus,suspendreason") : null,
			);
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "解除暂停成功";
		} else {
			hook("after_module_unsuspend_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			active_log_final(sprintf("模块命令:解除暂停失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	public function terminate($id, $cron = "")
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.uid", "a.productid", "a.domainstatus", "a.dcimid", "a.domain", "a.dedicatedip", "a.assignedips", "a.username", "a.password", "a.os", "a.port", "b.name", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.auto_terminate_email", "b.api_type", "b.zjmf_api_id", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "terminate")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_terminate", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$str = "";
		if ($cron == "cron") {
			$str = "原因:产品到期后未续费,自动删除";
		}
		$module_res = HostDriverDispatcher::run("terminate", $host, $this->is_admin, provision: $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			$update["domainstatus"] = "Deleted";
			$update["termination_date"] = time();
			$update["dedicatedip"] = "";
			$update["assignedips"] = "";
			$api = (array) DB::table("zjmf_finance_api")->where("id", $host["zjmf_api_id"])->first();
			if ($host["api_type"] != "resource" && ($api["is_resource"] ?? 0) != 1) {
				$update["dcimid"] = 0;
			}
			$update["username"] = "";
			$update["password"] = "";
			$update["port"] = 0;
			$update["dcim_area"] = 0;
			$note = ["产品名称：" . $host["name"], "IP地址：" . $host["dedicatedip"], "附加IP：" . str_replace(",", "/", (string) ($host["assignedips"] ?? "")), "主机名：" . $host["domain"], "用户名：" . $host["username"], "密码：" . cmf_decrypt($host["password"]), "操作系统：" . $host["os"], "端口：" . $host["port"], "ID：" . $host["dcimid"]];
			$update["notes"] = implode("\r\n", $note);
			$stream = DB::transaction(static function () use ($id, $host, $update, $cron, $str): string {
				$row = DB::table("host")->where("id", $id)->lockForUpdate()->first(["domainstatus", "stream_info"]);
				DB::table("host")->where("id", $id)->update($update + ["stream_info" => ""]);
				DB::table("dcim_buy_record")->where("show_status", 0)->where("status", 1)->where("hostid", $id)->update(["show_status" => 1]);
				if ($row && in_array($row->domainstatus, ["Pending", "Active", "Suspended"], true)) {
					DB::table("products")->where("id", $host["productid"])->increment("qty", 1);
				}
				$message = $cron === "cron" ? "删除成功#User ID:%d - Host ID:%d - %s" : "模块命令:删除成功#User ID:%d - Host ID:%d - %s";
				active_log_final(sprintf($message, $host["uid"], $id, $str), $host["uid"], 2, $id, afterCommit: true);
				return (string) ($row->stream_info ?? "");
			});
			$this->afterHostCommit(
				fn () => hook("after_module_terminate", ["params" => $hook_data]),
				fn () => $host["auto_terminate_email"] ? app(Email::class)->sendEmail($host["auto_terminate_email"], $id) : null,
				fn () => $stream !== "" ? pushHostInfo($id, streamOverride: $stream) : null,
			);
			$result["status"] = 200;
			$result["msg"] = ($module_res["msg"] ?? "") ?: "删除成功";
		} else {
			hook("after_module_terminate_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			if ($cron == "cron") {
				active_log_final(sprintf("删除失败#User ID:%d - Host ID:%d - 原因:%s", $host["uid"], $id, $module_res["msg"]), $host["uid"], 2, $id);
			} else {
				active_log_final(sprintf("模块命令:删除失败#User ID:%d - Host ID:%d - 原因:%s", $host["uid"], $id, $module_res["msg"]), $host["uid"], 2, $id);
			}
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	public function sync($id)
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.uid", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.auto_terminate_email", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "sync")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_sync", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if (!empty($hook_data["exit_module"])) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$module_res = HostDriverDispatcher::run("sync", $host, $this->is_admin, provision: $provision);
		if (in_array($host["api_type"], ["zjmf_api", "resource", "whmcs"], true)) {
			if ($host["api_type"] === "whmcs" && is_array($module_res["data"] ?? null)) {
				if (($module_res["data"]["port"] ?? null) === "") {
					$module_res["data"]["port"] = 0;
				}
				$module_res["data"] = ["host_data" => $module_res["data"]];
			}
			$module_res = $this->syncUpstreamDetails($host, $module_res);
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			hook("after_module_sync", ["params" => $hook_data]);
			active_log_final(sprintf("模块命令:同步成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = ($module_res["msg"] ?? "") ?: "同步成功";
			pushHostInfo($id);
		} else {
			hook("after_module_sync_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			active_log_final(sprintf("模块命令:同步失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	private function syncUpstreamDetails(array $host, mixed $response): array
	{
		$fallback = ["status" => 400, "msg" => "拉取信息失败"];
		if (!is_array($response)) {
			return $fallback;
		}
		$data = $response["data"] ?? null;
		$details = is_array($data) ? ($data["host_data"] ?? null) : null;
		if (($response["status"] ?? null) != 200 || !is_array($details)) {
			if (is_string($response["msg"] ?? null) && $response["msg"] !== "") {
				$fallback["msg"] = $response["msg"];
			}
			return $fallback;
		}
		$update = [];
		foreach (["dedicatedip", "domain", "username", "os"] as $key) {
			if (is_string($details[$key] ?? null)) {
				$update[$key] = $details[$key];
			}
		}
		if (is_array($details["assignedips"] ?? null)) {
			$update["assignedips"] = implode(",", array_filter($details["assignedips"], "is_string"));
		} elseif (is_string($details["assignedips"] ?? null)) {
			$update["assignedips"] = $details["assignedips"];
		}
		if (is_string($details["password"] ?? null)) {
			$update["password"] = cmf_encrypt($details["password"]);
		}
		foreach (["port", "bwlimit", "bwusage"] as $key) {
			if (is_numeric($details[$key] ?? null)) {
				$update[$key] = $key === "bwusage" ? (float) $details[$key] : (int) $details[$key];
			}
		}
		if (!$update) {
			return $fallback;
		}
		if ($host["domainstatus"] === "Pending" && ($details["domainstatus"] ?? null) === "Active") {
			$update["domainstatus"] = "Active";
		}
		DB::table("host")->where("id", $host["id"])->where("dcimid", $host["dcimid"])
			->where("domainstatus", $host["domainstatus"])->update($update);
		return ["status" => 200, "msg" => is_string($response["msg"] ?? null) ? $response["msg"] : "同步成功"];
	}
	public function on($id)
	{
		return $this->power($id, "on", "on", "开机");
	}

	public function off($id)
	{
		return $this->power($id, "off", "off", "关机");
	}

	public function reboot($id)
	{
		return $this->power($id, "reboot", "reboot", "重启");
	}

	public function hardOff($id)
	{
		return $this->power($id, "hardOff", "hard_off", "硬关机");
	}

	public function hardReboot($id)
	{
		return $this->power($id, "hardReboot", "hard_reboot", "硬重启");
	}

	private function power($id, string $action, string $event, string $label): array
	{
		$this->requireManagementPermission();
		if (is_array($id)) {
			$result = ["status" => 200];
			foreach ($id as $value) {
				$result["data"][$value] = $this->power($value, $action, $event, $label);
			}
			return $result;
		}
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host) {
			return ["status" => 406, "msg" => "ID错误"];
		}
		if (!$this->is_admin && ($host["domainstatus"] !== "Active" || (int) request()->uid !== (int) $host["uid"])) {
			return ["status" => 406, "msg" => "不能执行该操作"];
		}
		if (!HostDriverDispatcher::supports($host, $action)) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hookData = $provision->getParams($id);
		foreach (hook("before_module_" . $event, ["params" => $hookData]) ?: [] as $response) {
			if (is_array($response)) {
				$hookData = array_merge($hookData, $response);
			}
		}
		if (!empty($hookData["exit_module"])) {
			return ["status" => 406, "msg" => "当前操作被HOOK代码中断"];
		}
		$result = HostDriverDispatcher::run($action, $host, $this->is_admin, provision: $provision);
		if (HostDriverDispatcher::succeeded($result)) {
			hook("after_module_" . $event, ["params" => $hookData]);
			active_log_final(sprintf("模块命令:%s成功#Host ID:%d", $label, $id), $host["uid"], 2, $id);
			return ["status" => 200, "msg" => $result["msg"] ?: $label . "成功"];
		}
		hook("after_module_" . $event . "_failed", ["params" => $hookData, "msg" => $result["msg"]]);
		active_log_final(sprintf("模块命令:%s失败#Host ID:%d - 原因:%s", $label, $id, $result["msg"]), $host["uid"], 2, $id);

		return ["status" => 406, "msg" => $result["msg"]];
	}

	public function vnc($id)
	{
		$this->requireManagementPermission();
		$id = (int) $id;
		$request = request();
		$expectedUid = $this->is_admin ? null : (int) $request->attributes->get('uid');
		$host = $this->is_admin ? HostUpstreamBinding::forHost($id) : ClientHostDetails::operationHost($request, $id, 'manageproducts');
		if (!$host) {
			return ["status" => 406, "msg" => "ID错误"];
		}
		if (!$this->is_admin && ($host["domainstatus"] !== "Active" || !ClientHostDetails::stillOwned($id, $expectedUid))) {
			return ["status" => 406, "msg" => "不能执行该操作"];
		}
		if (!$this->is_admin && $host["api_type"] === "normal" && $host["type"] === "dcim" && $host["config_option1"] === "rent") {
			$access = check_dcim_auth($id, $expectedUid, "novnc");
			if ($access["status"] !== 200) {
				return ["status" => 406, "msg" => $access["msg"]];
			}
		}
		if (!HostDriverDispatcher::supports($host, "vnc")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$moduleResult = HostDriverDispatcher::run("vnc", $host, $this->is_admin, ["expected_uid" => $expectedUid]);
		if (!HostDriverDispatcher::succeeded($moduleResult)) {
			active_log_final(sprintf("模块命令:vnc启动失败#Host ID:%d - 原因:%s", $id, $moduleResult["msg"]), $host["uid"], 2, $id);
			return ["status" => 406, "msg" => $moduleResult["msg"]];
		}
		active_log_final(sprintf("模块命令:vnc启动成功#Host ID:%d", $id), $host["uid"], 2, $id);
		if (in_array($host["api_type"], ["zjmf_api", "resource"], true)) {
			$data = $moduleResult["data"] ?? null;
			if ($host["api_type"] === "zjmf_api" && $host["type"] === "dcimcloud" && is_array($data)
				&& empty($data["zjmfcloud_out_vnc"]) && is_string($data["url"] ?? null)) {
				$query = strpos($data["url"], "?url=");
				if ($query !== false) {
					$moduleResult["data"]["url"] = $request->domain().DcimConsole::pagePath($this->is_admin).substr($data["url"], $query);
				}
			}
			return $moduleResult;
		}

		$data = ["url" => $moduleResult["url"] ?? "", "pass" => $moduleResult["pass"] ?? ""];
		if ($host["type"] === "dcimcloud") {
			$data["zjmfcloud_out_vnc"] = $moduleResult["out"] ?? false;
		}
		return ["status" => 200, "msg" => $moduleResult["msg"] ?: "vnc启动成功", "data" => $data];
	}
	public function reinstall($id, $os, $port = 0, ?int $confirm = null, ?int $formatDataDisk = null)
	{
		$this->requireManagementPermission();
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.serverid", "a.dcimid", "a.os", "a.username", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "b.upstream_price_type", "b.upstream_price_value", "c.email", "a.uid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$denied = ["status" => 406, "msg" => "不能执行该操作"];
		if (!HostReinstallState::permitted($host, $this->is_admin)) {
			return $denied;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "reinstall")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$r = (array) DB::table("product_config_options_sub as a")->select("a.*")->leftJoin("product_config_options as b", "a.config_id", "=", "b.id")->leftJoin("product_config_links as c", "b.gid", "=", "c.gid")->where("c.pid", $host["productid"])->where("b.option_type", 5)->where("a.id", $os)->first();
		if (empty($r)) {
			$result["status"] = 406;
			$result["msg"] = "操作系统错误";
			return $result;
		}
		$configoption_res = DB::table("host_config_options")->where("relid", $id)->get()->map(static fn ($row) => (array) $row)->all();
		$configoption = [];
		foreach ($configoption_res as $k => $v) {
			$configoption[$v["configid"]] = $v["qty"] ?: $v["optionid"];
		}
		$configoption[$r["config_id"]] = $os;
		$senior = new SeniorConf();
		$msg = $senior->checkConf($host["productid"], $configoption);
		if ($msg) {
			$result["status"] = 406;
			$result["msg"] = $msg;
			return $result;
		}
		[$os_id, $label] = array_pad(explode("|", $r["option_name"], 2), 2, $r["option_name"]);
		$osParts = explode("^", $label, 2);
		$os_name = $osParts[1] ?? $label;
		$os_group = isset($osParts[1]) ? $osParts[0] : "";
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_data["reinstall_os"] = $os_id;
		$hook_data["reinstall_os_name"] = $os_name;
		try {
			foreach (hook("before_module_reinstall", ["params" => $hook_data]) as $response) {
				if (is_array($response)) {
					$hook_data = array_merge($hook_data, $response);
				}
			}
		} catch (\Throwable $error) {
			report($error);
			return ["status" => 406, "msg" => "当前操作被HOOK代码中断"];
		}
		if (!empty($hook_data["exit_module"])) {
			return ["status" => 406, "msg" => "当前操作被HOOK代码中断"];
		}
		$options = [
			"os" => $os_id, "name" => $os_name, "upstream_os" => (int) ($r["upstream_id"] ?? 0),
			"port" => (int) $port, "confirm" => $confirm ?? (int) input("post.confirm", 0, "intval"),
			"format_data_disk" => $formatDataDisk ?? (int) input("post.format_data_disk", 0, "intval"),
		];
		$module_res = HostReinstallState::run($host, $this->is_admin, $denied,
			function (array $current) use ($host, $options, $provision, $r, $os_name, $os_group): array {
				$result = HostDriverDispatcher::run("reinstall", $current + $host, $this->is_admin, $options, $provision);
				if (HostDriverDispatcher::succeeded($result)) {
					HostReinstallState::save($current, ["os" => $os_name, "os_url" => $os_group], $r);
				}
				return $result;
			});
		if ($module_res === $denied) {
			return $denied;
		}
		if ($host["api_type"] === "zjmf_api" && !HostDriverDispatcher::succeeded($module_res)
			&& $host["upstream_price_type"] === "percent" && is_numeric($module_res["price"] ?? null)
			&& is_numeric($host["upstream_price_value"])) {
			$module_res["price"] = round($module_res["price"] * $host["upstream_price_value"] / 100, 2);
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			HostReinstallState::notify(fn () => hook("after_module_reinstall", ["params" => $hook_data]));
			HostReinstallState::notify(fn () => active_log_final(sprintf("模块命令:重装系统发起成功,新系统:%s#Host ID:%d", $os_name, $id), $host["uid"], 2, $id));
			HostReinstallState::notify(fn () => pushHostInfo($id));
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "重装系统发起成功";
		} else {
			HostReinstallState::notify(fn () => hook("after_module_reinstall_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]));
			HostReinstallState::notify(fn () => active_log_final(sprintf("模块命令:重装系统发起失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id));
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
			foreach (["price", "confirm"] as $field) {
				if (isset($module_res[$field])) {
					$result[$field] = $module_res[$field];
				}
			}
		}
		return $result;
	}
	public function status($id, $format = false)
	{
		if (!$this->is_admin) {
			ContactPermissions::require(request(), 'products');
		}
		if (is_array($id)) {
			$result["status"] = 200;
			foreach ($id as $v) {
				$result["data"][$v] = $this->status($v, true);
			}
		} else {
			$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
			if (empty($host)) {
				$result["status"] = 406;
				$result["msg"] = "ID错误";
				return $result;
			}
			if (!$this->is_admin) {
				if ($host["domainstatus"] != "Active" || request()->uid != $host["uid"]) {
					$result["status"] = 406;
					$result["msg"] = "不能执行该操作";
					return $result;
				}
			}
			$host = HostUpstreamBinding::apply($host);
			if (!HostDriverDispatcher::supports($host, "status")) {
				return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
			}
			$module_res = HostDriverDispatcher::run("status", $host, $this->is_admin);
			if ($format && $host["api_type"] === "normal" && !empty($host["server_group"]) && HostDriverDispatcher::succeeded($module_res)) {
				if ($host["type"] === "dcim" && isset($module_res["data"]["power"])) {
					$power = $module_res["data"]["power"];
					$message = $module_res["data"]["msg"] ?? "";
					if ($power === "not_support") {
						$module_res = ["status" => 406, "msg" => $message];
					} else {
						$module_res["data"]["des"] = $message;
						$module_res["data"]["status"] = $power === "error" ? "unknown" : $power;
						unset($module_res["data"]["power"], $module_res["data"]["msg"]);
					}
				} elseif (!in_array($host["type"], ["dcim", "dcimcloud"], true) && !isset($module_res["data"]["status"])) {
					$module_res = ["status" => 400, "msg" => lang("NO_SUPPORT_FUNCTION")];
				}
			}
			if (HostDriverDispatcher::succeeded($module_res)) {
				$result["status"] = 200;
				$result["data"] = $module_res["data"] ?? [];
			} else {
				$result["status"] = 406;
				$result["msg"] = $module_res["msg"];
			}
		}
		return $result;
	}
	/**
	 * 时间 2020-07-06
	 * @desc 升降级
	 * @author hh
	 * @param   int $id  HOST Id
	 * @param   array $params 旧配置
	 * @param   bool $is_config 是否配置项升降级
	 * @param   bool $is_upstream_product 是否升降级至上游产品
	 */
	public function changePackage($id, $params, $is_config = false, $is_upstream_product = false, $upgrade_id = 0, ?\Closure $acknowledge = null, ?DcimUpgradeProgress $dcimProgress = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host) {
			return ["status" => 406, "msg" => "ID错误"];
		}
		$source = $params["source_upstream_binding"] ?? null;
		if ($source !== null && $source !== HostUpstreamBinding::identity($host)) {
			return ["status" => 406, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
		}
		$upstream = in_array($host["api_type"], ["zjmf_api", "resource"], true);
		if (!HostDriverDispatcher::supports($host, "changePackage") || ($upstream && !$is_config && !$is_upstream_product)) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}

		$hasTarget = is_array($params) && array_key_exists("target_upstream_binding", $params);
		$target = $hasTarget ? $params["target_upstream_binding"] : null;
		if (is_array($params)) {
			unset($params["source_upstream_binding"], $params["target_upstream_binding"]);
		}
		$resource = $host["api_type"] === "resource";
		$route = $host;
		if ($upstream && !$is_config && $is_upstream_product) {
			$target = $hasTarget ? $target : (array) DB::table("products")->where("id", $host["productid"])->first();
			if (!is_array($target) || (int) ($target["id"] ?? 0) !== (int) $host["productid"]
				|| !Upgrade::canChangeProductBinding($host, $target)) {
				return ["status" => 406, "msg" => Upgrade::INCOMPATIBLE_PRODUCT_BINDING];
			}
			if ($resource) {
				// The resource adapter resolves its upstream route from the local product ID.
				$route = array_replace($host, array_intersect_key($target, HostUpstreamBinding::FIELDS));
			}
		}
		if ($resource && (!function_exists("resourceCurl") || !HostUpstreamBinding::resourceMatchesProduct($route))) {
			return ["status" => 406, "msg" => "资源池接口不可用或商品绑定已变更"];
		}
		if ($upstream && (int) $host["dcimid"] <= 0) {
			return ["status" => 406, "msg" => "实例未绑定上游主机"];
		}

		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hookData = $provision->getParams($id);
		$hookData["old_configoptions"] = $params;
		foreach (hook("before_module_change_package", ["params" => $hookData]) ?: [] as $value) {
			if (is_array($value)) {
				$hookData = array_merge($hookData, $value);
			}
		}
		if (!empty($hookData["exit_module"])) {
			return ["status" => 406, "msg" => "当前操作被HOOK代码中断"];
		}

		$options = ["previous" => $params, "dcim_progress" => $dcimProgress];
		if ($upstream) {
			$payload = ["hid" => $host["dcimid"]];
			if ($is_config) {
				$payload["configoption"] = $this->upstreamUpgradeOptions((int) $id);
				if ($payload["configoption"] === []) {
					return ["status" => 400, "msg" => "没有可升降级配置"];
				}
			} else {
				$payload["pid"] = (int) ($target["upstream_pid"] ?? 0) ?: (int) ($target["resource_pid"] ?? 0);
				$payload["billingcycle"] = $host["billingcycle"];
			}
			$percent = $resource ? $this->resourceUpgradePercent((int) $id, (int) $host["productid"]) : null;
			if ($resource && $percent === null) {
				return ["status" => 400, "msg" => "资源池升降级计费比例无效"];
			}
			$options += ["is_config" => (bool) $is_config, "payload" => $payload, "resource_percent" => $percent];
		}
		$moduleResult = HostDriverDispatcher::run("changePackage", $route, (bool) $this->is_admin, $options, $provision);

		$message = $moduleResult["msg"] ?? "";
		if (!HostDriverDispatcher::succeeded($moduleResult)) {
			hook("after_module_change_package_failed", ["params" => $hookData, "msg" => $message]);
			return ["status" => 406, "msg" => $message] + array_intersect_key($moduleResult, ["upgrade_state" => true]);
		}
		if ($acknowledge !== null && !$acknowledge()) {
			return ["status" => 409, "msg" => "模块已完成，实例绑定已变更，请核对后处理"];
		}

		try {
			hook("after_module_change_package", ["params" => $hookData]);
		} catch (\Throwable $e) {
			report($e);
		}
		if ($resource && (int) $upgrade_id > 0) {
			try {
				$this->saveResourceUpgradeCost($route, (int) $upgrade_id, (int) ($moduleResult["supplier_order_id"] ?? 0));
			} catch (\Throwable $e) {
				report($e);
			}
		}
		try {
			pushHostInfo($id);
		} catch (\Throwable $e) {
			report($e);
		}

		return ["status" => 200, "msg" => $message ?: "成功"];
	}

	private function upstreamUpgradeOptions(int $hostId): array
	{
		$options = DB::table("host_config_options as a")
			->select("a.qty", "b.option_type", "b.upstream_id as config_upstream", "c.upstream_id")
			->leftJoin("product_config_options as b", "a.configid", "=", "b.id")
			->leftJoin("product_config_options_sub as c", "a.optionid", "=", "c.id")
			->where("a.relid", $hostId)->where("b.upstream_id", ">", 0)->where("c.upstream_id", ">", 0)
			->where("b.upgrade", 1)->get()->map(static fn ($row) => (array) $row)->all();
		$payload = [];
		foreach ($options as $option) {
			$payload[$option["config_upstream"]] = judgeQuantity($option["option_type"]) ? $option["qty"] : $option["upstream_id"];
		}
		return $payload;
	}

	private function resourceUpgradePercent(int $hostId, int $productId): ?string
	{
		$product = (array) DB::table("res_products")->where("productid", $productId)
			->select("price_type", "percent_value")->first();
		$percent = match ($product["price_type"] ?? "") {
			"supplier" => $product["percent_value"] ?: 100,
			"handling" => function_exists("handlingPercent") ? handlingPercent($hostId) : null,
			default => 100,
		};

		return self::isPackageDecimal($percent) ? bcdiv((string) $percent, "100", 20) : null;
	}

	private function saveResourceUpgradeCost(array $route, int $upgradeId, int $supplierOrderId): void
	{
		$order = (array) DB::table("orders as a")->select("a.id", "a.supplier_id", "a.invoiceid")
			->leftJoin("upgrades as b", "a.id", "=", "b.order_id")->where("b.id", $upgradeId)->first();
		if (!$order) {
			return;
		}
		$supplierOrders = empty($order["supplier_id"]) ? [] : explode(",", (string) $order["supplier_id"]);
		if ($supplierOrderId > 0 && !in_array((string) $supplierOrderId, $supplierOrders, true)) {
			$supplierOrders[] = $supplierOrderId;
			DB::table("orders")->where("id", $order["id"])->update(["supplier_id" => implode(",", $supplierOrders)]);
		}

		$amount = app(HostPackageChange::class)->resourceOrderAmount($route, $supplierOrders);
		$rate = DB::table("res_products")->where("productid", $route["productid"])->value("current_rate");
		if (self::isPackageDecimal($amount) && self::isPackageDecimal($rate) && bccomp((string) $rate, "0", 20) > 0) {
			DB::table("invoices")->where("id", $order["invoiceid"])
				->update(["cost" => bcmul((string) $amount, (string) $rate, 20)]);
		}
	}

	private static function isPackageDecimal(mixed $value): bool
	{
		return (is_int($value) || is_float($value) || is_string($value))
			&& preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $value) === 1;
	}

	public function crackPass($id, $new_pass = "")
	{
		$this->requireManagementPermission();
		$host = (array) DB::table("host as a")
			->select("a.id", "a.uid", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type",
				"b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.server_group", "b.config_option1")
			->leftJoin("products as b", "a.productid", "=", "b.id")
			->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		if (!$this->is_admin) {
			if ($host["domainstatus"] != "Active" || request()->uid != $host["uid"]) {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return $result;
			}
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "crackPass")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		if ($new_pass !== null && !is_string($new_pass)) {
			return ["status" => 406, "msg" => "密码格式错误"];
		}
		$new_pass ??= "";
		if ($new_pass === "" && !HostDriverDispatcher::resetWithoutPassword($host)) {
			return ["status" => 406, "msg" => "密码不能为空"];
		}
		if ($new_pass !== "") {
			$check = (new Shop(0))->checkHostPassword($new_pass, $host["productid"]);
			if ($check["status"] != 200) {
				return $check;
			}
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_crack_password", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$module_res = HostDriverDispatcher::run("crackPass", $host, $this->is_admin,
			$new_pass === "" ? [] : ["password" => $new_pass], $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			hook("after_module_crack_password", ["hostid" => $id, "oldpassword" => $hook_data["password"], "newspassword" => $new_pass]);
			if ($new_pass !== "") {
				DB::table("host")->where("id", $id)->update(["password" => cmf_encrypt($new_pass)]);
			}
			active_log_final(sprintf("模块命令:重置密码成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "重置密码成功";
		} else {
			hook("after_module_crack_password_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			active_log_final(sprintf("模块命令:重置密码失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
	public function panel($id)
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "panel")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$module_res = HostDriverDispatcher::run("panel", $host, $this->is_admin);
		if (HostDriverDispatcher::succeeded($module_res)) {
			return ["status" => 200, "data" => $module_res["data"] ?? []];
		}
		return ["status" => 406, "msg" => $module_res["msg"] ?? lang("NO_SUPPORT_FUNCTION")];
	}
	public function renew($id, ?int $paidItemId = null, ?string $billingCycle = null)
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "a.billingcycle", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "renew")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		if ($billingCycle !== null) {
			$hook_data["billingcycle"] = $billingCycle;
		}
		$hook_res = hook("before_module_renew", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$options = [];
		if ($host["api_type"] === "resource") {
			if (!function_exists("resourceCurl") || !HostUpstreamBinding::resourceMatchesProduct($host)) {
				return ["status" => 406, "msg" => "资源池接口不可用或商品绑定已变更"];
			}
			$priceType = DB::table("res_products")->where("productid", $host["productid"])->value("price_type");
			if ($priceType === "handling" && function_exists("handlingPercent")) {
				$options["resource_handling"] = handlingPercent($id) / 100;
			}
		}
		$module_res = $paidItemId !== null && PaidUpstreamRenewal::tracks($host)
			? app(PaidUpstreamRenewal::class)->complete($paidItemId, $host, $billingCycle ?? $host["billingcycle"], $options)
			: HostDriverDispatcher::run("renew", $host, $this->is_admin, $options, $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			$this->afterHostCommit(fn () => hook("after_module_renew", ["params" => $hook_data]));
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "模块续费后操作执行成功";
		} else {
			hook("after_module_renew_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			$result["status"] = ($module_res["status"] ?? null) === 409 ? 409 : 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}

	public function createTicket($id, $ticketid)
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "a.billingcycle", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		if ($host["api_type"] == "zjmf_api") {
		} elseif ($host["api_type"] == "normal") {
			if (!empty($host["server_group"])) {
				if ($host["type"] == "dcim") {
				} elseif ($host["type"] == "dcimcloud") {
				} else {
					$ticket_data = (array) DB::table("ticket")->select("id", "tid", "dptid", "host_id", "name", "email", "create_time", "title", "content", "status", "c", "priority", "attachment", "last_reply_time", "client_unread", "admin_unread", "star", "is_auto_reply", "token")->where("id", $ticketid)->first();
					$ticket_data["department"] = $this->ticketDepartment($ticket_data["dptid"]);
					$ticket_data["status_desc"] = DB::table("ticket_status")->where("id", $ticket_data["status"])->value("title");
					$ticket_data["attachment"] = array_filter(explode(",", $ticket_data["attachment"]));
					foreach ($ticket_data["attachment"] as $k => $v) {
						$ticket_data["attachment"][$k] = config("ticket_attachments") . $v;
					}
					$provision = new Provision();
					$provision->createTicket($id, $ticket_data);
				}
			}
		}
	}
	private function ticketDepartment($id): ?array
	{
		$row = DB::table("ticket_department")->where("id", $id)->first(["id", "name", "description", "email"]);
		return $row === null ? null : (array) $row;
	}

	public function replyTicket($id, $reply_data)
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.uid", "a.dcimid", "a.billingcycle", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$params = [];
		$params["ticket"] = (array) DB::table("ticket")->select("id", "tid", "dptid", "host_id", "name", "email", "create_time", "title", "content", "status", "priority", "attachment", "last_reply_time", "client_unread", "admin_unread", "star", "is_auto_reply", "token")->where("id", $reply_data["tid"])->first();
		if (empty($params["ticket"]["token"])) {
			$params["ticket"]["token"] = md5(uniqid() . randStr() . $ticket_data["tid"] . mt_rand(100, 999));
			DB::table("ticket")->where("id", $reply_data["tid"])->update(["token" => $params["ticket"]["token"]]);
		}
		if ($host["api_type"] == "zjmf_api") {
		} elseif ($host["api_type"] == "normal") {
			if (!empty($host["server_group"])) {
				if ($host["type"] == "dcim") {
				} elseif ($host["type"] == "dcimcloud") {
				} else {
					$params["ticket"]["attachment"] = array_filter(explode(",", $params["ticket"]["attachment"]));
					foreach ($params["ticket"]["attachment"] as $k => $v) {
						$params["ticket"]["attachment"][$k] = config("ticket_attachments") . $v;
					}
					$params["ticket"]["department"] = $this->ticketDepartment($params["ticket"]["dptid"]);
					$params["ticket"]["status_desc"] = DB::table("ticket_status")->where("id", $params["ticket"]["status"])->value("title");
					$params["ticket_reply"] = ["id" => \intval($reply_data["id"]), "tid" => $reply_data["tid"], "create_time" => $reply_data["create_time"], "content" => $reply_data["content"], "attachment" => []];
					$attachment = array_filter(explode(",", $reply_data["attachment"]));
					foreach ($attachment as $v) {
						$params["ticket_reply"]["attachment"][] = config("ticket_attachments") . $v;
					}
					if (isset($reply_data["admin_id"])) {
						$params["ticket_reply"]["user_type"] = "admin";
						$params["ticket_reply"]["uid"] = $reply_data["admin_id"];
						$params["ticket_reply"]["name"] = $reply_data["admin"];
					} else {
						$params["ticket_reply"]["user_type"] = "user";
						$params["ticket_reply"]["uid"] = $reply_data["uid"];
						$params["ticket_reply"]["name"] = $params["ticket"]["name"] ?: $params["user_info"]["username"];
					}
					$provision = new Provision();
					$provision->replyTicket($id, $params);
				}
			}
		}
	}
	public function rescueSystem($id, $system)
	{
		$this->requireManagementPermission();
		$host = (array) DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "a.uid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		if (!$this->is_admin) {
			if ($host["domainstatus"] != "Active" || request()->uid != $host["uid"]) {
				$result["status"] = 406;
				$result["msg"] = "不能执行该操作";
				return $result;
			}
		}
		$host = HostUpstreamBinding::apply($host);
		if (!HostDriverDispatcher::supports($host, "rescueSystem")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$hook_data = $provision->getParams($id);
		$hook_res = hook("before_module_rescue_system", ["params" => $hook_data]);
		if (!empty($hook_res)) {
			foreach ($hook_res as $v) {
				if (is_array($v)) {
					$hook_data = array_merge($hook_data, $v);
				}
			}
			if ($hook_data["exit_module"]) {
				$result["status"] = 406;
				$result["msg"] = "当前操作被HOOK代码中断";
				return $result;
			}
		}
		$module_res = $host["api_type"] === "normal" && $host["type"] === "dcim" && !$this->is_admin
			? check_dcim_auth($id, $host["uid"], "rescue")
			: ["status" => 200];
		if (HostDriverDispatcher::succeeded($module_res)) {
			$module_res = HostDriverDispatcher::run("rescueSystem", $host, $this->is_admin, [
				"system" => $system, "temp_pass" => (string) input("post.temp_pass", ""),
			], $provision);
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			hook("after_module_rescue_system", ["params" => $hook_data]);
			active_log_final(sprintf("模块命令:救援系统发起成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "救援系统发起成功";
		} else {
			hook("after_module_rescue_system_failed", ["params" => $hook_data, "msg" => $module_res["msg"]]);
			active_log_final(sprintf("模块命令:救援系统发起失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
}
