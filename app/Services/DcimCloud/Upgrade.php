<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\DcimCloudConfiguration;
use App\Services\Logic\DcimCloudUpgradePlan;
use App\Services\Logic\DcimCreationAllocation;
use App\Services\Logic\DcimUpgradeException;
use App\Services\Logic\DcimUpgradeProgress;
use Illuminate\Support\Facades\DB;

final class Upgrade
{
    public function __construct(private readonly CloudContext $context) {}

	public function upgrade($id, $old, ?DcimUpgradeProgress $progress = null)
	{
		try {
			$progress ??= DcimUpgradeProgress::forHost((int) $id);
			$progress->guard();
			$params = (new \app\common\model\HostModel())->getProvisionParams($id);
			if (empty($params["dcimid"]) || empty($params["serverid"])) {
				throw DcimUpgradeException::rejected("数据获取失败");
			}
			$this->context->cloud->setUrl($params["serverid"]);
			if ($this->context->cloud->error) {
				throw DcimUpgradeException::rejected("接口错误");
			}
			$path = "/clouds/" . $params["dcimid"];
			$this->runCloudUpgradeMutations($id, $path, $params, $old, $progress);

			$detail = $this->readUpgradeCloud($progress, $path);
			$this->syncCloudUpgrade($id, $params, $detail, $progress);
		} catch (DcimUpgradeException $error) {
			return $error->result();
		}

		try {
			$this->context->active_log_final("魔方云产品升降级成功 - Host ID:" . $id, $params["uid"], 2, $id);
		} catch (\Throwable $error) {
			report($error);
		}
		return ["status" => "success"];
	}
	public function runCloudUpgradeMutations(int $id, string $path, array $params, mixed $old, DcimUpgradeProgress $progress): void
	{
		if ($progress->mutationsComplete()) {
			return;
		}

		$plan = $progress->remembered("cloud_plan");
		$resuming = $plan !== null;
		if (!$resuming) {
			$plan = $this->prepareCloudUpgradePlan($id, $path, $params, $old["configoptions"] ?? [], $progress);
			$progress->remember("cloud_plan", $plan);
		}
		if (!$progress->remembered("cloud_config_complete", false)) {
			if ($plan["power"] !== null) {
				$this->confirmCloudOff($progress, $path, $plan["power"], $resuming);
			}
			$this->applyCloudUpgradePlan($progress, $path, $plan["steps"]);
			$progress->remember("cloud_config_complete", true);
		}

		$this->restoreCloudPower($progress, $path, $plan["power"]);
		$progress->markMutationsComplete();
	}
	public function prepareCloudUpgradePlan(int $id, string $path, array $params, array $old, DcimUpgradeProgress $progress): array
	{
		$enabled = $params["configoptions_upgrade"];
		if (!$enabled) {
			throw DcimUpgradeException::rejected("没有可配置升级项");
		}
		$detail = $this->readUpgradeCloud($progress, $path);
		$optionNames = array_filter(["memory", "data_disk_size"], static fn (string $option): bool => isset($enabled[$option]));
		$options = $this->context->cloudOptionSelections($id, $optionNames);
		$plan = DcimCloudUpgradePlan::build($path, $params["configoptions"], $enabled, $old, $detail, $options);
		if (($plan["steps"]["create_disk"][1]["store"] ?? null) === 0) {
			$stores = $this->readUpgradeCloud($progress, $path . "/stores");
			$store = DcimCreationAllocation::remoteId($stores[0]["id"] ?? null);
			if ($store === 0) {
				throw DcimUpgradeException::rejected("未找到云主机数据盘存储池");
			}
			$plan["steps"]["create_disk"][1]["store"] = $store;
		}

		return $plan;
	}
	public function restoreCloudPower(DcimUpgradeProgress $progress, string $path, ?string $initialPower): void
	{
		if ($progress->accepted("cloud_power_off") && in_array($initialPower, ["on", "wait_reboot", "paused"], true)) {
			$this->writeUpgradeCloud($progress, "power_on", $path . "/on", [], "POST");
		}
	}
	public function confirmCloudOff(DcimUpgradeProgress $progress, string $path, string $initialPower, bool $resuming): void
	{
		if (!$resuming && $initialPower === "off") {
			return;
		}
		if ($resuming) {
			$status = $this->readUpgradeCloud($progress, $path . "/status", 5)["status"] ?? null;
			if ($status === "off") {
				return;
			}
			if ($initialPower === "off") {
				throw DcimUpgradeException::pendingSync("云主机电源状态已变化，等待关机");
			}
		}
		if ($initialPower !== "task") {
			$power = $initialPower === "paused" ? "/hardoff" : "/off";
			$this->writeUpgradeCloud($progress, "power_off", $path . $power, [], "POST");
		}
		$this->waitForCloudOff($progress, $path);
	}
	public function waitForCloudOff(DcimUpgradeProgress $progress, string $path): void
	{
		for ($attempt = 0; $attempt < 5; $attempt++) {
			$status = $this->readUpgradeCloud($progress, $path . "/status", 5)["status"] ?? null;
			if ($status === "off") {
				return;
			}
			if (!in_array($status, ["on", "paused", "wait_reboot", "task"], true)) {
				break;
			}
			if ($attempt < 4) {
				\Illuminate\Support\Sleep::for(2)->seconds();
			}
		}

		throw DcimUpgradeException::pendingSync("云主机关机状态待确认");
	}
	public function applyCloudUpgradePlan(DcimUpgradeProgress $progress, string $path, array $steps): void
	{
		$newDiskId = $progress->remembered("cloud_new_disk_id");
		foreach ($steps as $name => [$endpoint, $payload, $method]) {
			if ($name === "create_disk") {
				$receipt = $this->writeUpgradeCloud($progress, $name, $endpoint, $payload, $method,
					static fn (array $response): int => DcimCreationAllocation::remoteId(is_array($response["data"] ?? null) ? ($response["data"]["diskid"] ?? null) : null));
				$newDiskId = $receipt ?: $newDiskId;
				continue;
			}
			if ($name === "new_disk_io") {
				if (!$newDiskId) {
					$disks = DcimCloudUpgradePlan::disks($this->readUpgradeCloud($progress, $path));
					$newDisks = array_values(array_filter($disks, static fn (array $disk): bool => $disk["type"] === "data"));
					if (count($newDisks) !== 1) {
						throw DcimUpgradeException::pendingSync("云主机新增磁盘待同步");
					}
					$newDiskId = (int) $newDisks[0]["id"];
					$progress->remember("cloud_new_disk_id", $newDiskId);
				}
				$endpoint = "/disks/" . $newDiskId;
			}
			$this->writeUpgradeCloud($progress, $name, $endpoint, $payload, $method);
		}
	}
	public function readUpgradeCloud(DcimUpgradeProgress $progress, string $path, int $limit = 20): array
	{
		$progress->guard();
		$timeout = $this->cloudUpgradeTimeout($progress, $limit);
		try {
			$response = $this->context->cloud->curl($path, [], $timeout, "GET", false);
		} catch (\Throwable $error) {
			report($error);
			$response = null;
		}
		if (!is_array($response) || ($response["status"] ?? null) !== "success" || !is_array($response["data"] ?? null)) {
			throw DcimUpgradeException::pendingSync("无法读取云主机升级状态，等待同步");
		}

		return $response["data"];
	}
	public function writeUpgradeCloud(DcimUpgradeProgress $progress, string $name, string $path, array $payload, string $method, ?\Closure $receipt = null): mixed
	{
		$limit = $this->cloudUpgradeTimeout($progress, match ($name) {
			"configuration", "bandwidth" => 5,
			"power_off", "power_on" => 10,
			default => 20,
		});
		return $progress->run("cloud_" . $name, [$method, $path, $payload], function (int $timeout) use ($path, $payload, $method, $limit) {
			$this->context->setHttpCode(0);
			$this->context->cloud->curl_error = "";
			$response = $this->context->cloud->curl($path, $payload, min($limit, $timeout), $method, false);
			if (is_array($response)) {
				$body = $response["data"] ?? null;
				if (($response["status"] ?? null) === "success" && is_array($body)
					&& in_array($body["status"] ?? null, ["error", "fail", "failed"], true)) {
					$response["status"] = $body["status"];
					$response["msg"] = $body["msg"] ?? "";
				}
				if ($this->context->httpCode() > 0) {
					$response["http_code"] ??= $this->context->httpCode();
				}
				if ($this->context->cloud->curl_error !== "" || (is_string($response["origin"] ?? null) && trim($response["origin"]) !== "" && !json_validate($response["origin"]))) {
					$response["uncertain"] = true;
					$response["status"] = "error";
				}
			}
			return $response;
		}, "status", $receipt);
	}
	public function cloudUpgradeTimeout(DcimUpgradeProgress $progress, int $limit): int
	{
		// curl() may fetch a fresh token first, with its own 30-second timeout.
		$timeout = $progress->remaining(30 + $limit) - 30;
		if ($timeout < 1) {
			throw DcimUpgradeException::pendingSync("云主机升级执行时间不足，等待续跑");
		}

		return $timeout;
	}
	public function syncCloudUpgrade(int $id, array $params, array $detail, DcimUpgradeProgress $progress): void
	{
		$quota = $detail["traffic_quota"] ?? 0;
		$temporary = $detail["tmp_traffic"] ?? 0;
		$panelPassword = $detail["panel_pass"] ?? "";
		if (!is_string($detail["mainip"] ?? null) || !is_array($detail["ip"] ?? null)
			|| (array_key_exists("ipv6", $detail) && !is_array($detail["ipv6"]))
			|| !is_numeric($quota) || !is_numeric($temporary)
			|| !is_finite((float) $quota + (float) $temporary) || !is_string($panelPassword)) {
			throw DcimUpgradeException::pendingSync("云主机地址或流量详情无效，等待同步");
		}
		foreach (["ip" => "ipaddress", "ipv6" => "ipv6"] as $list => $field) {
			foreach ($detail[$list] ?? [] as $address) {
				if (!is_array($address) || !is_string($address[$field] ?? null)) {
					throw DcimUpgradeException::pendingSync("云主机地址详情无效，等待同步");
				}
			}
		}

		$progress->sync(function () use ($id, $params, $detail, $quota, $temporary, $panelPassword): void {
			DB::table("host")->where("id", $id)->update([
				"dedicatedip" => $detail["mainip"],
				"assignedips" => DcimCloudConfiguration::addresses($detail),
				"bwlimit" => $quota == 0 ? 0 : $quota + $temporary,
			]);
			if ($panelPassword !== "") {
				$this->context->cloud->savePanelPass($id, $params["productid"], $panelPassword);
			}
		});
	}
}
