<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\Host;
use App\Services\Logic\HostReinstallState;
use App\Services\Logic\Shop;

final class Reinstall
{
    public function __construct(private readonly DcimContext $context) {}

	public function reinstall($id, $params = [], ?int $expectedUid = null)
	{
		$params += ["check_disk_size" => 0, "disk" => 0, "part_type" => 0, "port" => 0];
		if (empty($params["rootpass"])) {
			return ["status" => 400, "msg" => "密码不能为空"];
		}

		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api", "whmcs"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($expectedUid !== null && (int) $host["uid"] !== $expectedUid) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->context->driver->is_admin, ["status" => 400, "msg" => "没有权限"],
			fn (array $current): array => $this->reinstallDedicated($current, $params));
	}
	public function reinstallDedicated(array $host, array $params): array
	{
		$id = $host["id"];
		$type = $host["api_type"];
		$productId = $host["productid"];
		if ($type === "whmcs") {
			$host["dcimid"] = $this->context->whmcsHostId($id, $productId);
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}

		$check = (new Shop(0, false))->checkHostPassword($params["rootpass"], $productId);
		if ($check["status"] != 200) {
			return $check;
		}
		if ($type === "whmcs") {
			$result = $this->context->whmcsCurlPost($id, "reinstall", ["os_id" => $params["mos"], "dcim" => [
				"password" => $params["rootpass"], "port" => $params["port"], "part_type" => $params["part_type"],
			]], 120);
			if (($result["status"] ?? null) == 200) {
				(new Host())->sync($id);
			}
			return $result;
		}

		$selection = DB::table("product_config_options_sub as a")->select("a.*")
			->leftJoin("product_config_options as b", "a.config_id", "=", "b.id")->leftJoin("product_config_links as c", "b.gid", "=", "c.gid")
			->where("c.pid", $productId)->where("b.option_type", 5)->where("a.id", $params["mos"] ?? 0)->first();
		if ($selection === null) {
			return ["status" => 406, "msg" => "操作系统错误"];
		}
		$selection = (array) $selection;
		[$remoteOs, $label] = array_pad(explode("|", $selection["option_name"], 2), 2, $host["os"]);
		$os = explode("^", $label, 2);
		$name = $os[1] ?? $label;
		$group = isset($os[1]) ? $os[0] : "";

		if ($type === "zjmf_api") {
			if ((int) ($selection["upstream_id"] ?? 0) <= 0) {
				return ["status" => 400, "msg" => "上游操作系统未映射"];
			}
			$result = $this->reinstallSupplier($host, $selection, $params);
			if (HostDriverDispatcher::succeeded($result)) {
				$this->saveDedicatedReinstall($host, $selection, $name, $group, []);
				return $result;
			}
			if (($result["status"] ?? null) == 400 && empty($result["confirm"]) && !isset($result["price"])) {
				return $this->dedicatedReinstallFailure($host, $result);
			}
			return $result;
		}

		$settings = (array) DB::table("dcim_servers")->where("serverid", $host["serverid"])->first();
		if (!$this->context->driver->is_admin) {
			$auth = json_decode((string) ($settings["auth"] ?? ""), true);
			if (($auth["reinstall"] ?? null) !== "on") {
				return ["status" => 403, "msg" => "没有权限"];
			}
			$allowance = HostReinstallState::allowance($host, $settings);
			if ($allowance["status"] !== 200) {
				return $allowance;
			}
		}

		$this->context->driver->setUrl($host["serverid"]);
		if ($this->context->driver->error) {
			return ["status" => 400, "msg" => $this->context->driver->is_admin ? "该产品未选择接口" : "重装系统失败"];
		}
		if ($host["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		$params["mos"] = $remoteOs;
		$response = $this->context->driver->post("reinstallSystem", ["id" => $host["dcimid"], "hostid" => $id] + $params);
		if (($response["status"] ?? null) === "confirm") {
			return ["status" => 400, "msg" => $response["msg"] ?? "", "confirm" => true];
		}
		if (($response["status"] ?? null) !== "success") {
			return $this->dedicatedReinstallFailure($host, ["status" => 400, "confirm" => false,
				"msg" => $response["msg"] ?? "重装系统发起失败"]);
		}

		$update = HostReinstallState::countedFields($host, $settings, $this->context->driver->is_admin);
		if ($update !== []) {
			$update["show_last_act_message"] = 1;
			HostReinstallState::notify(fn () => \think\facade\Cache::set("show_last_act_message_" . $id, $host["show_last_act_message"]));
		}
		$update["password"] = cmf_encrypt($params["rootpass"]);
		if ($params["port"] > 0 && $params["port"] <= 65535) {
			$update["port"] = $params["port"];
		}
		if (is_string($response["username"] ?? null) && $response["username"] !== "") {
			$update["username"] = $response["username"];
		}
		$this->saveDedicatedReinstall($host, $selection, $name, $group, $update);

		return ["status" => 200, "msg" => "重装发起成功"];
	}
	public function reinstallSupplier(array $host, array $selection, array $params): array
	{
		$result = HostDriverDispatcher::remote($host, "/dcim/reinstall", [
			"id" => $host["dcimid"], "os" => $selection["upstream_id"], "password" => $params["rootpass"],
			"action" => $params["action"] ?? 0, "mcon" => $params["mcon"] ?? "", "port" => $params["port"],
			"disk" => $params["disk"], "check_disk_size" => $params["check_disk_size"], "part_type" => $params["part_type"],
			"confirm" => $params["confirm"] ?? 0, "format_data_disk" => $params["format_data_disk"] ?? 0, "is_api" => 1,
		]);
		if (($result["status"] ?? null) == 400 && is_numeric($result["price"] ?? null)) {
			$pricing = (array) DB::table("products")->where("id", $host["productid"])
				->select("upstream_price_type", "upstream_price_value")->first();
			if (($pricing["upstream_price_type"] ?? null) === "percent" && is_numeric($pricing["upstream_price_value"])) {
				$result["price"] = round($result["price"] * $pricing["upstream_price_value"] / 100, 2);
			}
		}

		return $result;
	}
	public function saveDedicatedReinstall(array $host, array $selection, string $os, string $group, array $update): void
	{
		$id = $host["id"];
		HostReinstallState::save($host, $update + ["os" => $os, "os_url" => $group], $selection);
		HostReinstallState::notify(fn () => $this->context->active_log_final(sprintf("模块命令:重装系统为%s发起成功 - Host ID:%d", $os, $id), $host["uid"], 2, $id));
		if ($host["os"] !== $os || isset($update["password"])) {
			HostReinstallState::notify(fn () => $this->context->pushHostInfo($id));
		}
	}
	public function dedicatedReinstallFailure(array $host, array $result): array
	{
		$result["msg"] = $this->context->driver->is_admin ? $this->context->driver->log_prefix_error . $result["msg"] : "重装系统发起失败";
		$description = sprintf("模块命令:重装系统发起失败 - Host ID:%d", $host["id"]);
		if ($this->context->driver->is_admin) {
			$description .= " - 原因:" . $result["msg"];
		}
		HostReinstallState::notify(fn () => $this->context->active_log_final($description, $host["uid"], 2, $host["id"]));

		return $result;
	}
	public function getMirrorOsConfig($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.reinstall_info", "a.uid", "c.reinstall_times"],
			["normal"], ["config_option1"])
			->leftJoin("dcim_servers as c", "a.serverid", "=", "c.serverid")->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$res = $this->context->driver->post("getMirrorOsConfig", $post_data);
			$result["status"] = "success";
			$result["data"] = $res["config"];
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function unsuspendReload($id, $disk_part)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.reinstall_info", "a.uid", "c.reinstall_times"],
			["normal"], ["config_option1"])
			->leftJoin("dcim_servers as c", "a.serverid", "=", "c.serverid")->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$post_data["disk_part"] = $disk_part;
			$res = $this->context->driver->post("unsuspendReloadByServer", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "操作成功";
				$description = sprintf("重装解除暂停成功 - Host ID:%d", $id);
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->context->driver->is_admin) {
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
					$description = $this->context->driver->log_prefix_error . sprintf("重装解除暂停失败,原因:%s - Host ID:%d", $res["msg"], $id);
				} else {
					$description = sprintf("重装解除暂停失败 - Host ID:%d", $id);
				}
			}
			$this->context->active_log_final($description, $product["uid"], 2, $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function cancelReinstall($id)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->context->driver->is_admin, ["status" => 400, "msg" => lang("ID_ERROR")],
			fn (array $current): array => $this->cancelReinstallTask($current));
	}
	public function cancelReinstallTask(array $host): array
	{
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		$local = $host["api_type"] === "normal";
		$payload = ["id" => $host["dcimid"]];
		if (!$local) {
			$response = HostDriverDispatcher::remote($host, "/dcim/cancel_task", $payload + ["is_api" => 1]);
		} else {
			$this->context->driver->setUrl($host["serverid"]);
			if ($this->context->driver->error) {
				return ["status" => 400, "msg" => $this->context->driver->is_admin ? "该产品未选择接口" : "取消失败"];
			}
			if ($host["config_option1"] !== "rent") {
				return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
			}
			$response = $this->context->driver->post("cancellReinstallByServer", $payload);
		}

		$id = $host["id"];
		$task = $response["task_type"] ?? null;
		$status = $response["status"] ?? null;
		$labels = ["重装系统", "救援系统", "重置密码", "获取硬件信息"];
		$label = is_int($task) || is_string($task) ? ($labels[$task] ?? "操作") : "操作";
		if (in_array($status, [200, "200", "success"], true)) {
			if (!$this->context->driver->is_admin && $local && $status === "success" && in_array($task, [0, "0"], true)) {
				$limit = DB::table("dcim_servers")->where("serverid", $host["serverid"])->value("reinstall_times");
				if ((int) $limit > 0) {
					$update = HostReinstallState::refundedFields($host);
					$lastMessage = \think\facade\Cache::get("show_last_act_message_" . $id);
					if ($update !== [] && is_numeric($lastMessage)) {
						$update["show_last_act_message"] = $lastMessage;
					}
					HostReinstallState::save($host, $update);
				}
			}
			$message = sprintf("取消%s成功 - Host ID:%d", $label, $id);
			$result = ["status" => 200, "msg" => "取消成功", "task_type" => $task];
		} else {
			$error = $response["msg"] ?? "取消失败";
			$message = sprintf("取消%s失败 - Host ID:%d", $label, $id);
			if ($this->context->driver->is_admin) {
				$error = $this->context->driver->log_prefix_error . $error;
				$message .= " - 原因:" . $error;
			}
			$result = ["status" => 400, "msg" => $error];
		}
		HostReinstallState::notify(fn () => $this->context->active_log_final($message, $host["uid"], 2, $id));

		return $result;
	}
	public function reinstallStatus($id, ?\Closure $canSend = null)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.show_last_act_message"],
			["normal", "zjmf_api"])->first();
		if (!$product || ($canSend !== null && !$canSend())) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($product["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		if ($product["api_type"] === "zjmf_api") {
			return $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/resintall_status", ["id" => $product["dcimid"], "is_api" => 1], 30, "GET");
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			return ["status" => 400, "msg" => $this->context->driver->is_admin ? "该产品未选择接口" : "获取状态失败"];
		}
		if ($product["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		if ($canSend !== null && !$canSend()) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$response = $this->context->driver->post("getReinstallStatus", ["id" => $product["dcimid"], "hostid" => $id]);
		if (!is_array($response) || ($response["status"] ?? null) !== "success") {
			return ["status" => 400, "msg" => $response["msg"] ?? "获取状态失败"];
		}

		return $this->rentalReinstallStatus($id, $response, (bool) $product["show_last_act_message"]);
	}
	public function rentalReinstallStatus($id, array $response, bool $showLast): array
	{
		$task = $response["data"] ?? [];
		if (!is_array($task)) {
			return ["status" => 400, "msg" => "获取状态失败"];
		}
		if ($task === []) {
			$data = [];
			$last = $response["last_result"] ?? null;
			if ($showLast && is_array($last) && in_array($last["type"] ?? null, [1, "1", 2, "2"], true)) {
				$actions = [1 => "救援系统", 2 => "重置密码", 3 => "获取硬件信息"];
				$data["last_result"] = ["act" => $actions[(int) ($last["task_type"] ?? 0)] ?? "重装系统",
					"status" => $last["type"], "msg" => $last["type"] == 1 ? "成功" : "失败"];
			}
			return ["status" => 200, "data" => $data];
		}
		if (!empty($task["windows_finish"])) {
			return ["status" => 200, "data" => ["last_result" => ["act" => "重装系统", "status" => 1, "msg" => "请稍候尝试远程桌面连接"]]];
		}

		$taskType = $task["task_type"] ?? 0;
		$part = ["全盘格式化", "第一分区格式化"][(int) ($task["part_type"] ?? 0)] ?? "";
		$name = is_string($task["name"] ?? null) ? $task["name"] : "";
		$disk = is_scalar($task["disk"] ?? null) ? $task["disk"] : 0;
		$description = in_array((int) $taskType, [1, 2, 3], true) ? ""
			: $name . ",安装磁盘：disk" . $disk . ",分区类型:" . $part;
		return ["status" => 200, "msg" => "获取成功", "data" => [
			"disk_check" => self::reinstallStatusArray($task["disk_check"] ?? null), "crackPwd" => $response["crackPwd"] ?? [],
			"error_type" => $task["error_type"] ?? 0, "error_msg" => $task["error_msg"] ?? "",
			"disk_info" => self::reinstallStatusArray($task["disk_info"] ?? null), "progress" => $task["progress"] ?? 0,
			"windows_finish" => false, "hostid" => $id, "task_type" => $taskType,
			"reinstall_msg" => $description, "step" => $task["step"] ?? "",
		]];
	}
	public static function reinstallStatusArray(mixed $value): array
	{
		$decoded = is_string($value) ? json_decode($value, true) : $value;
		return is_array($decoded) ? $decoded : [];
	}
	public function bmsReinstall($id, $os, $os_name)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || $host["api_type"] !== "normal" || $host["config_option1"] !== "bms") {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->context->driver->is_admin, ["status" => 400, "msg" => "没有权限"],
			fn (array $current): array => $this->reinstallBms($current, $os, $os_name));
	}
	public function reinstallBms(array $host, mixed $os, string $name): array
	{
		$this->context->driver->setUrl($host["serverid"]);
		if ($this->context->driver->error) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "云主机ID错误"];
		}
		$settings = (array) DB::table("dcim_servers")->where("serverid", $host["serverid"])->first();
		if (!$this->context->driver->is_admin) {
			$allowance = HostReinstallState::allowance($host, $settings);
			if ($allowance["status"] !== 200) {
				return $allowance;
			}
		}
		$response = $this->context->driver->bmsCurl("/bms/source/" . $host["dcimid"] . "/reinstall", [
			"os_id" => $os, "password" => cmf_decrypt($host["password"]),
		]);
		if (!in_array($response["code"] ?? null, [200, "200"], true)) {
			return ["status" => 400, "msg" => ($this->context->driver->is_admin ? $this->context->driver->log_prefix_error : "") . "重装失败"];
		}

		$update = HostReinstallState::countedFields($host, $settings, $this->context->driver->is_admin);
		$update["username"] = stripos($name, "win") !== false ? "administrator" : "root";
		HostReinstallState::save($host, $update);

		return ["status" => 200, "msg" => "重装发起成功"];
	}
}
