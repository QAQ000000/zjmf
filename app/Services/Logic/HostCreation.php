<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

trait HostCreation
{
	public bool $pendingResourceRetry = false;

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
			$data = ["hid" => $id, "ip" => $ip];
			if ($this->pendingResourceRetry) {
				$data["pending_resource_retry"] = true;
			}
			\app\queue\job\AutoCreate::push($data);
			return ["status" => 200, "msg" => lang("MODULE_CREATE_SUCCESS")]
				+ ($this->pendingResourceRetry ? ["queued" => true] : []);
		}
		return $this->createFinal($id, $ip);
	}

	public function retryCreation(int $id, string $ip, int $owner, bool $fromQueue = false): array
	{
		if (!$fromQueue) {
			$host = HostUpstreamBinding::forHost($id);
			if (($host['api_type'] ?? null) !== 'zjmf_api') {
				return $this->create($id, $ip);
			}
			if (configuration('shd_allow_auto_create_queue')) {
				\app\queue\job\AutoCreate::push(['hid' => $id, 'ip' => $ip, 'retry_owner' => $owner, 'is_admin' => true]);
				return ['status' => 200, 'pending' => true, 'msg' => '已提交开通重试，等待队列处理'];
			}
		}
		return $this->createLocked($id, $ip, retryOwner: $owner);
	}

	public function createFinal($id, $ip = "")
	{
		return $this->createLocked($id, $ip);
	}

	public function createForCheckout(int $id, string $ip, int $orderId, bool $fromQueue = false): array
	{
		// An admin-originated automatic delivery is not an explicit supplier retry.
		return $this->createLocked($id, $ip, $orderId, adminRetry: $this->is_admin && !$fromQueue);
	}

	private function createLocked($id, $ip, ?int $orderId = null, ?int $retryOwner = null, bool $adminRetry = false)
	{
		$createLock = Cache::lock("HOST_DEFAULT_ACTION_CREATE_" . $id, 300);
		if (!$createLock->get()) {
			$result["status"] = 406;
			$result["msg"] = "产品正在开通中";
			return $result;
		}
		try {
			$host = (array) DB::table("host as a")->select("a.orderid", "b.server_group", "a.id", "a.uid", "a.productid", "a.domainstatus", "a.regdate", "a.dcimid", "b.welcome_email", "b.type", "c.email", "a.billingcycle", "b.pay_type", "b.name", "a.nextduedate", "a.billingcycle", "a.dedicatedip", "a.domain", "a.username", "a.password", "a.os", "a.assignedips", "a.create_time", "a.stream_info", "b.api_type", "b.zjmf_api_id", "b.upstream_pid", "b.server_group")->leftJoin("products as b", "a.productid", "=", "b.id")->leftJoin("clients as c", "a.uid", "=", "c.id")->where("a.id", $id)->first();
			if ($orderId !== null) {
				$host = $host ? HostUpstreamBinding::apply($host) : [];
				return app(CheckoutHostCreation::class)->execute($id, $orderId, $ip, $host,
					fn () => $this->provisionLocked($id, $ip, $host, $adminRetry && $host['api_type'] === 'zjmf_api'),
					adminRetry: $adminRetry);
			}
			if (!$host) {
				return $this->pendingResourceRetry
					? ["status" => 200, "msg" => "实例已删除，跳过重试", "skipped" => true]
					: ["status" => 406, "msg" => lang("ID_ERROR")];
			}
			$host = HostUpstreamBinding::apply($host);
			if ($retryOwner !== null) {
				if ($host['api_type'] !== 'zjmf_api' || $retryOwner !== (int) $host['uid']
					|| !in_array($host['domainstatus'], ['Pending', 'Active'], true)) {
					return ['status' => 409, 'msg' => '实例归属或状态已变更，请核查'];
				}
				if ($host['domainstatus'] === 'Active') {
					return ['status' => 200, 'msg' => '主机已激活'];
				}
			}
			if ($this->pendingResourceRetry && ($host["domainstatus"] !== "Pending" || (int) $host["dcimid"] !== 0
				|| ($host["billingcycle"] === "free" && !CheckoutHostCreation::freeHostEligible((int) $id))
				|| $host["api_type"] !== "resource" || !HostUpstreamBinding::resourceMatchesProduct($host))) {
				return ["status" => 200, "msg" => "实例绑定或状态已变更，跳过重试", "skipped" => true];
			}
			if (!DcimCreationAllocation::tracks($host) && DcimCreationAllocation::hasPending((int) $id)) {
				return DcimCreationAllocation::conflict();
			}
			if (!HostDriverDispatcher::supports($host, "create")) {
				return ["status" => 406, "msg" => lang("NO_SUPPORT_FUNCTION")];
			}
			return $this->provisionLocked($id, $ip, $host, $retryOwner !== null);
		} finally {
			$createLock->release();
		}
	}

	private function provisionLocked($id, $ip, array $host, bool $financeRetry = false): array
	{
		$result = $this->createWithModule($id, $ip, $host, $financeRetry);
		if ($financeRetry && isset($result['pending_finance_id'])) {
			return UpstreamHostActivation::afterRetry($host, $result['pending_finance_id']);
		}
		unset($result['pending_finance_id']);
		$occurrence = 'host:create:'.$id.':'.\Illuminate\Support\Str::uuid();
		if (($result['status'] ?? 0) === 200) {
			app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'created', $occurrence, $host);
		} elseif (empty($result['retryable']) && ($result['status'] ?? 0) === 406) {
			app(\App\Services\Bots\BotNotifications::class)->hostCreateFailed((int) $id, $occurrence, (string) ($result['msg'] ?? ''));
		}
		return $result;
	}

	private function createWithModule($id, $ip, array $host, bool $financeRetry)
	{
		$binding = HostUpstreamBinding::snapshot($host);
		$provision = app(Provision::class);
		$provision->is_admin = $this->is_admin;
		$module_res = HostDriverDispatcher::run("create", $host, $this->is_admin, [
			"finance_retry" => $financeRetry,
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
			if ($host['api_type'] === 'zjmf_api' && isset($module_res['pending_finance_id'])) {
				return $module_res;
			}
			if ($binding && $host["api_type"] !== "zjmf_api" && !DcimCreationAllocation::tracks($host)) {
				DB::table("host")->where("id", $id)->where("productid", $host["productid"])->update($binding);
			}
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
				->where("productid", $host["productid"])->where("uid", $host["uid"])->where("orderid", $host["orderid"])->lockForUpdate()->first();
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
}
