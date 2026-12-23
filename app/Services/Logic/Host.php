<?php

namespace App\Services\Logic;

use App\Support\ContactPermissions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Host
{
	use HostConsole;
	use HostLifecycle;
	use HostCreation;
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

	public function clientDueSummary(int $uid, int $now): array
	{
		return (array) DB::table("host")->where("uid", $uid)
			->where("nextduedate", ">", 0)->where("nextduedate", "<=", $now + 604800)
			->selectRaw("COUNT(id) AS upcoming_count, SUM(firstpaymentamount) AS upcoming_amount")
			->selectRaw("COUNT(CASE WHEN nextduedate <= ? AND domainstatus <> ? THEN id END) AS overdue_count", [$now, "Pending"])
			->selectRaw("SUM(CASE WHEN nextduedate <= ? AND domainstatus <> ? THEN firstpaymentamount END) AS overdue_amount", [$now, "Pending"])
			->first();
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
			app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $id, 'created', 'host:sync:'.$id, $host);
			active_log_final(sprintf("模块命令:同步成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = ($module_res["msg"] ?? "") ?: "同步成功";
			pushHostInfo($id);
		} else {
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

		$finance = $params["finance_progress"] ?? null;
		unset($params["finance_progress"]);
		if ($finance && ($host["api_type"] !== "zjmf_api" || !$finance->matches($host))) {
			return ["status" => 409, "msg" => "原升降级绑定已变更"];
		}
		$options = ["previous" => $params, "dcim_progress" => $dcimProgress, "finance_progress" => $finance];
		if ($upstream) {
			$payload = ["hid" => $host["dcimid"]];
			if ($is_config) {
				$payload["configoption"] = $finance && isset($params["finance_config"]) ? $params["finance_config"] : self::upstreamUpgradeOptions((int) $id);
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
			return ["status" => 406, "msg" => $message] + array_intersect_key($moduleResult, ["upgrade_state" => true, "uncertain" => true]);
		}
		if ($acknowledge !== null && !$acknowledge()) {
			return ["status" => 409, "msg" => "模块已完成，实例绑定已变更，请核对后处理"];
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

	public static function upstreamUpgradeOptions(int $hostId): array
	{
		$options = DB::table("host_config_options as a")
			->select("a.qty", "b.option_type", "b.upstream_id as config_upstream", "c.upstream_id")
			->leftJoin("product_config_options as b", "a.configid", "=", "b.id")
			->leftJoin("product_config_options_sub as c", "a.optionid", "=", "c.id")
			->where("a.relid", $hostId)->where("b.upstream_id", ">", 0)->where("c.upstream_id", ">", 0)
			->where("b.upgrade", 1)->orderBy("b.upstream_id")->get()->map(static fn ($row) => (array) $row)->all();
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
		$module_res = HostDriverDispatcher::run("crackPass", $host, $this->is_admin,
			$new_pass === "" ? [] : ["password" => $new_pass], $provision);
		if (HostDriverDispatcher::succeeded($module_res)) {
			if ($new_pass !== "") {
				DB::table("host")->where("id", $id)->update(["password" => cmf_encrypt($new_pass)]);
			}
			active_log_final(sprintf("模块命令:重置密码成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "重置密码成功";
		} else {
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
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "模块续费后操作执行成功";
		} else {
			$result["status"] = ($module_res["status"] ?? null) === 409 ? 409 : 406;
			$result["msg"] = $module_res["msg"];
			if (($module_res["uncertain"] ?? false) === true) {
				$result["uncertain"] = true;
			}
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
		$module_res = $host["api_type"] === "normal" && $host["type"] === "dcim" && !$this->is_admin
			? check_dcim_auth($id, $host["uid"], "rescue")
			: ["status" => 200];
		if (HostDriverDispatcher::succeeded($module_res)) {
			$module_res = HostDriverDispatcher::run("rescueSystem", $host, $this->is_admin, [
				"system" => $system, "temp_pass" => (string) input("post.temp_pass", ""),
			], $provision);
		}
		if (HostDriverDispatcher::succeeded($module_res)) {
			active_log_final(sprintf("模块命令:救援系统发起成功#Host ID:%d", $id), $host["uid"], 2, $id);
			$result["status"] = 200;
			$result["msg"] = $module_res["msg"] ?: "救援系统发起成功";
		} else {
			active_log_final(sprintf("模块命令:救援系统发起失败#Host ID:%d - 原因:%s", $id, $module_res["msg"]), $host["uid"], 2, $id);
			$result["status"] = 406;
			$result["msg"] = $module_res["msg"];
		}
		return $result;
	}
}
