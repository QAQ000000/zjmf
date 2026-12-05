<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\Host;
use App\Services\Logic\PhysicalDcimPayload;
use App\Services\Logic\DcimUpgradeProgress;
use App\Services\Logic\DcimUpgradeException;

final class Upgrade
{
    public function __construct(private readonly DcimContext $context) {}

	public function upgrade($id, ?DcimUpgradeProgress $progress = null)
	{
		try {
			$progress ??= DcimUpgradeProgress::forHost((int) $id);
			$progress->guard();
			$params = (new \app\common\model\HostModel())->getProvisionParams($id);
			if (empty($params["dcimid"]) || ($params["type"] ?? null) !== "dcim" || ($params["api_type"] ?? null) !== "normal") {
				throw DcimUpgradeException::rejected("数据获取失败");
			}
			$this->context->driver->setUrl($params["serverid"]);
			if ($this->context->driver->error) {
				throw DcimUpgradeException::rejected("接口错误");
			}

			if ($params["config_option1"] === "rent") {
				$this->upgradeRent($progress, (int) $id, $params);
			} elseif ($params["config_option1"] === "bms") {
				$this->upgradeBms($progress, (int) $id, $params);
			} else {
				throw DcimUpgradeException::rejected("该产品不支持升降级");
			}

			return ["status" => "success"];
		} catch (DcimUpgradeException $error) {
			return $error->result();
		}
	}
	public function upgradeRent(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		$remoteId = (int) $params["dcimid"];
		$enabled = $params["configoptions_upgrade"];
		if (!$progress->mutationsComplete()) {
			$this->submitRentalUpgrade($progress, $remoteId, $params["configoptions"], $enabled);
		}

		$changeTraffic = isset($enabled["bwt"]);
		$changeIp = isset($enabled["ip_num"]);
		if (!$changeTraffic && !$changeIp) {
			return;
		}

		$settings = (array) DB::table("dcim_servers")->where("serverid", $params["serverid"])->first();
		$update = $changeTraffic
			? $this->readRentUpgradeTraffic($progress, $id, $remoteId, ($settings["bill_type"] ?? "") ?: "month") : [];
		if ($changeIp) {
			$update += $this->readRentUpgradeIps($progress, $remoteId, $settings);
		}
		$progress->sync(fn () => DB::table("host")->where("id", $id)->update($update));
	}
	public function submitRentalUpgrade(DcimUpgradeProgress $progress, int $remoteId, array $config, array $enabled): void
	{
		if (isset($enabled["bwt"])) {
			$this->rentUpgradeWrite($progress, "modifyServerTraffic", ["id" => $remoteId, "traffic" => $config["bwt"]]);
		}
		if (isset($enabled["bw"])) {
			foreach (PhysicalDcimPayload::rentalUpgradeBandwidth($config["bw"], $remoteId) as $action => $payload) {
				$this->rentUpgradeWrite($progress, $action, $payload, 5);
			}
		}
		if (isset($enabled["ip_num"])) {
			$this->rentUpgradeWrite($progress, "setServerIp", PhysicalDcimPayload::rentalUpgradeIp($config, $remoteId));
		}
		$progress->markMutationsComplete();
	}
	public function readRentUpgradeTraffic(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType): array
	{
		$response = $this->readUpgradeResponse($progress, 15, "等待同步上游流量用量",
			fn (int $timeout) => $this->context->driver->post("serverDetailflowData", ["id" => $remoteId, "hostid" => $id, "unit" => "GB"], $timeout));
		$traffic = PhysicalDcimPayload::rentalUpgradeTrafficDetails($response, $billType);
		$update = $traffic["fields"] + ["lastupdate" => $this->context->time()];
		$this->upgradeRentTrafficStatus($progress, $id, $remoteId, $billType, $traffic["used_percent"]);

		return $update;
	}
	public function rentUpgradeWrite(DcimUpgradeProgress $progress, string $action, array $payload, int $limit = 20): void
	{
		$progress->run("rent." . $action, $payload, fn (int $timeout) => $this->context->driver->post($action, $payload, min($timeout, $limit)));
	}
	public function upgradeRentTrafficStatus(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType, float $percent): void
	{
		$instance = DB::table("host")->where("id", $id);
		$current = (array) $instance->select("domainstatus", "suspendreason")->first();
		$reason = explode("-", (string) ($current["suspendreason"] ?? ""), 2)[0];
		if (($current["domainstatus"] ?? null) === "Suspended" && in_array($reason, ["用量超额", "flow"], true) && $percent < 100) {
			$payload = ["id" => $remoteId];
			$progress->run("rent.serverResume", $payload, function (int $timeout) use ($instance, $current, $payload) {
				if ((array) $instance->first() !== $current) {
					return ["status" => "success"];
				}
				return $this->context->driver->post("serverResume", $payload, min($timeout, 5));
			});
		}
		if (($current["domainstatus"] ?? null) !== "Active" || $percent < 100) {
			return;
		}

		$payload = ["id" => $remoteId, "type" => $billType, "hostid" => $id];
		$suspend = $progress->run(
			"rent.overTraffic",
			$payload,
			fn (int $timeout) => $this->context->driver->post("overTraffic", $payload, $timeout),
			receipt: static fn (array $response): bool => ($response["act"] ?? null) == 1,
		);
		if ($suspend) {
			if ($progress->remaining(30) < 30) {
				throw DcimUpgradeException::pendingSync("等待处理上游流量超额暂停");
			}
			$progress->run("rent.suspend", ["hostid" => $id], function () use ($id, $instance, $current) {
				if ((array) $instance->first() !== $current) {
					return ["status" => "success"];
				}
				$host = app(Host::class);
				$host->is_admin = true;
				$result = $host->suspend($id, "flow", "流量使用超额");
				if (($result["status"] ?? null) !== 200) {
					$result["uncertain"] = true;
				}
				return $result;
			});
		}
	}
	public function readRentUpgradeIps(DcimUpgradeProgress $progress, int $remoteId, array $settings): array
	{
		$auth = json_decode((string) ($settings["auth"] ?? ""), true);
		$custom = ($auth["enable_ip_custom"] ?? null) === "on";
		$payload = $custom ? ["ip_customid" => $settings["ip_customid"] ?? 0, "custom_type" => "api"] : [];
		$response = $this->readUpgradeResponse($progress, 20, "等待同步上游 IP",
			fn (int $timeout) => $this->context->driver->post("getServerIp&id=" . $remoteId, $payload, $timeout));
		return PhysicalDcimPayload::rentalUpgradeIpDetails($response, $custom);
	}
	public function upgradeBms(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		$path = "/bms/source/" . $params["dcimid"];
		if (!$progress->mutationsComplete()) {
			$target = PhysicalDcimPayload::bmsUpgrade($params["configoptions"], $params["configoptions_upgrade"]);
			$this->submitBmsUpgrade($progress, $path, $target);
		}
		$this->syncBmsUpgrade($progress, $id, $path);
	}
	public function submitBmsUpgrade(DcimUpgradeProgress $progress, string $path, array $target): void
	{
		if ($target["limits"] !== []) {
			$this->bmsUpgradeWrite($progress, "limits", $path, $target["limits"], "PUT", 5);
		}
		if (isset($target["ip"])) {
			$this->bmsUpgradeWrite($progress, "ip", $path . "/ip", $target["ip"], "PUT", 10);
		}
		if (isset($target["data_disk_size"])) {
			$disk = $progress->remembered("bms_disk_request");
			if ($disk === null) {
				$detail = $this->readBmsUpgradeDetail($progress, $path);
				$disk = PhysicalDcimPayload::bmsUpgradeDisk($path, $detail["disk"] ?? null, $target["data_disk_size"]);
				$progress->remember("bms_disk_request", $disk);
			}
			$this->bmsUpgradeWrite($progress, "disk", $disk["path"], $disk["data"], $disk["method"]);
		}
		$progress->markMutationsComplete();
	}
	public function syncBmsUpgrade(DcimUpgradeProgress $progress, int $id, string $path): void
	{
		$detail = $this->readBmsUpgradeDetail($progress, $path);
		$update = PhysicalDcimPayload::bmsUpgradeDetails($detail);
		$update["password"] = cmf_encrypt($update["password"]);
		if (($detail["status"] ?? null) === "wait_reboot" || $progress->remembered("bms_restart", false)) {
			$progress->remember("bms_restart", true);
			$this->bmsUpgradeWrite($progress, "restart", $path . "/restart", [], "POST", 10);
		}
		$progress->sync(fn () => DB::table("host")->where("id", $id)->update($update));
	}
	public function readBmsUpgradeDetail(DcimUpgradeProgress $progress, string $path): array
	{
		$response = $this->readUpgradeResponse($progress, 20, "等待同步上游实例详情",
			fn (int $timeout) => $this->context->driver->bmsCurl($path, [], "GET", $timeout));
		if (!in_array($response["code"] ?? null, [200, "200"], true) || !is_array($response["data"] ?? null)) {
			throw DcimUpgradeException::pendingSync("等待同步上游实例详情");
		}

		return $response["data"];
	}
	public function readUpgradeResponse(DcimUpgradeProgress $progress, int $limit, string $message, \Closure $request): array
	{
		$progress->guard();
		$timeout = $progress->remaining($limit);
		try {
			$response = $request($timeout);
		} catch (\Throwable $error) {
			report($error);
			throw DcimUpgradeException::pendingSync($message);
		}
		if (!is_array($response)) {
			throw DcimUpgradeException::pendingSync($message);
		}
		return $response;
	}
	public function bmsUpgradeWrite(DcimUpgradeProgress $progress, string $key, string $path, array $data, string $method, int $limit = 20): void
	{
		$progress->run("bms." . $key, [$path, $method, $data],
			fn (int $timeout) => $this->context->driver->bmsCurl($path, $data, $method, min($timeout, $limit)), "code");
	}
}
