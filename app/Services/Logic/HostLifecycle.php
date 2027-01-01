<?php

namespace App\Services\Logic;

use App\Services\Billing\Core\CreditSuspension;
use App\Services\Renewals\RenewalSuspension;
use App\Services\SecurityGroups\GroupLibrary;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait HostLifecycle
{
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

	/**
	 * 作者: huanghao
	 * 时间: 2019-12-13
	 * 暂停
	 * @param  int     $id     hostid
	 * @param  string  $reason 暂停原因
	 * @param  int     $send   是否发送暂停邮件
	 * @return [type]          [description]
	 */
	public function suspend($id, $reason_type = "other", $reason = "", $send = 0, string $notificationTemplate = '', ?int $creditInvoiceId = null)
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
		$module_res = HostDriverDispatcher::run("suspend", $host, $this->is_admin, ["reason" => $reason ?: "代理商暂停", "reason_type" => $reason_type], $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			// The local credit invoice ID must not be forwarded to the provider.
			if ($creditInvoiceId !== null) {
				$reason = CreditSuspension::reason($creditInvoiceId);
			}
			DB::transaction(static function () use ($id, $host, $reason_type, $reason): void {
				$suspendReason = $reason_type . "-" . $reason;
				DB::table("host")->where("id", $id)->update([
					"domainstatus" => "Suspended", "suspendreason" => $suspendReason, "suspend_time" => time(),
				]);
				active_log_final(sprintf("模块命令:暂停host - User ID:%d - Host ID:%s - 原因：%s", $host["uid"], $id, $suspendReason),
					$host["uid"], 2, $id, afterCommit: true);
			});
			$this->afterHostCommit(
				fn () => app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'suspended', 'host:suspended:'.$id.':'.\Illuminate\Support\Str::uuid(),
					$host + ['bot_template_name' => $notificationTemplate]),
				fn () => $send ? app(Email::class)->sendEmailBase($id, "Service_Suspension_Notification", "product", true) : null,
				function () use ($host, $reason, $creditInvoiceId): void {
					// CreditEnforcement sends its own SMS when the suspension commits.
					if ($creditInvoiceId !== null) {
						return;
					}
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
			active_log_final(sprintf("模块命令:暂停host - User ID:%d - Host ID:%s - 失败：%s", $host["uid"], $id, $module_res["msg"] . "-" . $reason), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}

	public function unsuspend($id, $send = 0, $type = "", $force_success = false, ?int $creditInvoiceId = null)
	{
		if ($type === "self") {
			$this->requireManagementPermission();
		}
		$query = DB::table("host as a")->select("a.id", "a.productid", "a.domainstatus", "a.dcimid", "b.server_type", "b.type", "c.email", "a.uid", "a.domain", "a.nextinvoicedate", "a.suspendreason", "b.api_type", "b.zjmf_api_id", "b.server_group", "a.dedicatedip", "a.port", "b.name")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id);
		if (in_array($type, ["flow", "用量超额", "due"], true)) {
			$query->addSelect("a.serverid");
		}
		if ($creditInvoiceId !== null) {
			$query->addSelect("a.suspend_time");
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
		$suspensionGuard = $this->unsuspendGuard($id, $host, $type, $creditInvoiceId);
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
		if ($suspensionGuard !== null && !$suspensionGuard->exists()) {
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
			$updated = DB::transaction(static function () use ($suspensionGuard, $id, $host): bool {
				$update = $suspensionGuard ?? DB::table("host")->where("id", $id);
				if ($update->update(["domainstatus" => "Active", "suspendreason" => ""]) !== 1 && $suspensionGuard !== null) {
					return false;
				}
				active_log_final(sprintf("模块命令:解除暂停成功 - Host ID:%d", $id), $host["uid"], 2, $id, afterCommit: true);
				return true;
			});
			if (!$updated) {
				return ["status" => 409, "msg" => "实例暂停状态已变化，请核对"];
			}
			$this->afterHostCommit(
				fn () => app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'unsuspended', 'host:unsuspended:'.$id.':'.\Illuminate\Support\Str::uuid(), $host),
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
			active_log_final(sprintf("模块命令:解除暂停失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}

	private function unsuspendGuard($id, array $host, $type, ?int $creditInvoiceId): ?Builder
	{
		$suspensionGuard = null;
		if ($type === "due") {
			$suspensionGuard = RenewalSuspension::eligible((int) $id, (int) $host["uid"], $creditInvoiceId)
				->where("serverid", $host["serverid"])->where("dcimid", $host["dcimid"])
				->where("suspendreason", $host["suspendreason"]);
			if ($creditInvoiceId !== null) {
				$suspensionGuard->where("suspend_time", $host["suspend_time"]);
			}
		} elseif (in_array($type, ["flow", "用量超额"], true)) {
			$suspensionGuard = DB::table("host")->where("id", $id)->where("uid", $host["uid"])
				->where("serverid", $host["serverid"])->where("dcimid", $host["dcimid"])->where("domainstatus", "Suspended")
				->where("suspendreason", $host["suspendreason"])
				->where(function (Builder $query): void {
					$query->where("nextduedate", 0)->orWhere("nextduedate", ">", time());
				});
		}
		return $suspensionGuard;
	}

	public function terminate($id, $cron = "")
	{
		$host = (array) DB::table("host as a")->select("a.id", "a.uid", "a.orderid", "a.nextduedate", "a.productid", "a.domainstatus", "a.dcimid", "a.domain", "a.dedicatedip", "a.assignedips", "a.username", "a.password", "a.os", "a.port", "b.name", "b.server_type", "b.type", "b.api_type", "b.zjmf_api_id", "c.email", "b.auto_terminate_email", "b.api_type", "b.zjmf_api_id", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
		if (empty($host)) {
			$result["status"] = 406;
			$result["msg"] = "ID错误";
			return $result;
		}
		$host = HostUpstreamBinding::apply($host);
		$binding = UpstreamTermination::binding($host);
		if ($binding !== null && $host['domainstatus'] === 'Deleted') {
			return ['status' => 200, 'msg' => '实例已删除'];
		}
		if (!HostDriverDispatcher::supports($host, "terminate")) {
			return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
		}
		$provision = new Provision();
		$provision->is_admin = $this->is_admin;
		$module_res = HostDriverDispatcher::run("terminate", $host, $this->is_admin, provision: $provision);
		if ($binding !== null) {
			$module_res = UpstreamTermination::result($module_res, (int) $host['dcimid']);
			if ($module_res['status'] === 202) {
				return $module_res + ['termination_binding' => $binding];
			}
		}
		return $this->finishTermination($host, $cron, $module_res, $binding);
	}

	/** Called only after verification of a signed finance Deleted notification. */
	public function confirmUpstreamDeletion(array $before): array
	{
		return DB::transaction(function () use ($before): array {
			$id = (int) $before['id'];
			$review = ['status' => 409, 'msg' => '释放申请或实例绑定未确认，请核查'];
			$row = DB::table('host')->where('id', $id)->lockForUpdate()->first();
			if (!$row || $row->stream_info !== $before['stream_info'] || (int) $row->dcimid !== (int) $before['dcimid']
				|| !in_array($row->domainstatus, ['Active', 'Suspended'], true)) {
				return $review;
			}
			$host = HostUpstreamBinding::apply((array) $row);
			$binding = UpstreamTermination::binding($host);
			if (!$binding || $binding['supplier'] <= 0) {
				return $review;
			}
			$task = DB::table('run_maping')->where('host_id', $id)->where('active_type', 4)->where('status', 0)
				->where('user_id', $host['uid'])->orderByDesc('id')->lockForUpdate()->first();
			$args = json_decode($task->active_type_param ?? '', true);
			if (($args['termination_binding'] ?? null) !== $binding || !ClientHostDetails::positiveId($args['cancel_request_id'] ?? null)) {
				return $review;
			}
			$host += (array) DB::table('products')->where('id', $host['productid'])->first(['name', 'auto_terminate_email']);
			$result = $this->finishTermination($host, $args[1] ?? '', ['status' => 200], $binding);
			if ($result['status'] === 200) {
				DB::table('run_maping')->where('id', $task->id)->update(['status' => 1, 'last_execute_time' => time(),
					'description' => "上游确认删除 Host ID:{$id}，释放申请 #{$args['cancel_request_id']} 已完成"]);
				DB::table('cancel_requests')->where('relid', $id)->where('delete_time', 0)->update(['delete_time' => time(), 'status' => 1]);
			}
			return $result;
		});
	}

	private function finishTermination(array $host, string $cron, array $module_res, ?array $binding): array
	{
		$id = $host['id'];
		$str = "";
		if ($cron == "cron") {
			$str = "原因:产品到期后未续费,自动删除";
		}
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
			$note = ["产品名称：" . $host["name"], "IP地址：" . $host["dedicatedip"], "附加IP：" . str_replace(",", "/", (string) ($host["assignedips"] ?? "")), "主机名：" . $host["domain"], "用户名：" . $host["username"], "操作系统：" . $host["os"], "端口：" . $host["port"], "ID：" . $host["dcimid"]];
			$update["notes"] = implode("\r\n", $note);
			$stream = DB::transaction(static function () use ($id, $host, $update, $cron, $str, $binding): ?string {
				$row = DB::table("host")->where("id", $id)->lockForUpdate()->first();
				if (!$row || ($binding !== null && ($row->domainstatus !== $host['domainstatus']
					|| UpstreamTermination::binding(HostUpstreamBinding::apply((array) $row)) !== $binding))) {
					return null;
				}
				if ($binding !== null) {
					GroupLibrary::archiveReleasedHost((int) $id, $binding);
				}
				DB::table("host")->where("id", $id)->update($update + ["stream_info" => ""]);
				DB::table("dcim_buy_record")->where("show_status", 0)->where("status", 1)->where("hostid", $id)->update(["show_status" => 1]);
				if ($row && in_array($row->domainstatus, ["Pending", "Active", "Suspended"], true)) {
					DB::table("products")->where("id", $host["productid"])->increment("qty", 1);
				}
				$message = $cron === "cron" ? "删除成功#User ID:%d - Host ID:%d - %s" : "模块命令:删除成功#User ID:%d - Host ID:%d - %s";
				active_log_final(sprintf($message, $host["uid"], $id, $str), $host["uid"], 2, $id, afterCommit: true);
				return (string) ($row->stream_info ?? "");
			});
			if ($stream === null) {
				return ['status' => 409, 'msg' => '实例状态、到期时间或绑定已变更，请核对上游释放结果', 'termination_binding' => $binding];
			}
			$this->afterHostCommit(
				fn () => app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'terminated', 'host:terminated:'.$id.':'.\Illuminate\Support\Str::uuid(), $host),
				fn () => $host["auto_terminate_email"] ? app(Email::class)->sendEmail($host["auto_terminate_email"], $id) : null,
				fn () => $stream !== "" ? pushHostInfo($id, streamOverride: $stream) : null,
			);
			$result["status"] = 200;
			$result["msg"] = ($module_res["msg"] ?? "") ?: "删除成功";
		} else {
			if ($cron == "cron") {
				active_log_final(sprintf("删除失败#User ID:%d - Host ID:%d - 原因:%s", $host["uid"], $id, $module_res["msg"]), $host["uid"], 2, $id);
			} else {
				active_log_final(sprintf("模块命令:删除失败#User ID:%d - Host ID:%d - 原因:%s", $host["uid"], $id, $module_res["msg"]), $host["uid"], 2, $id);
			}
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
			if ($binding !== null) {
				$result['termination_binding'] = $binding;
			}
		}
		return $result;
	}
}
