<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\DcimCloudConfiguration;
use App\Services\Logic\HostReinstallState;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Support\Facades\DB;

final class Reinstallation
{
    public function __construct(private readonly CloudContext $context) {}

	public function reinstall($id, $os, $port = 0, int $formatDataDisk = 0)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcimcloud" || $host["api_type"] !== "normal") {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->context->cloud->is_admin, ["status" => 400, "msg" => "没有权限"],
			fn (array $current): array => $this->reinstallCloud($current, $os, $port, $formatDataDisk));
	}
	public function reinstallCloud(array $host, mixed $os, int $port, int $formatDataDisk): array
	{
		$this->context->cloud->setUrl($host["serverid"]);
		if ($this->context->cloud->error) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "云主机ID错误"];
		}
		$settings = (array) DB::table("dcim_servers")->where("serverid", $host["serverid"])->first();
		if (!$this->context->cloud->is_admin) {
			$allowance = HostReinstallState::allowance($host, $settings);
			if ($allowance["status"] !== 200) {
				return $allowance;
			}
		}

		$payload = ["os" => $os];
		if ($port > 0 && $port <= 65535) {
			$payload["port"] = $port;
		}
		$payload["format_data_disk"] = $formatDataDisk;
		$selection = $this->context->cloudOptionSelections($host["id"], ["system_disk_size"])["system_disk_size"] ?? [];
		$diskSize = DcimCloudConfiguration::reinstallSystemDiskSize($selection);
		if ($diskSize !== null) {
			$payload["system_disk_size"] = $diskSize;
		}

		$response = $this->context->cloud->curl("/clouds/" . $host["dcimid"] . "/reinstall", $payload, 20, "PUT");
		if (($response["status"] ?? null) !== "success") {
			$message = $this->context->cloud->is_admin ? $this->context->cloud->log_prefix_error . "重装失败原因:" . ($response["msg"] ?? "")
				: "重装失败,请确认是否有其他任务正在执行";

			return ["status" => 400, "msg" => $message];
		}

		$update = HostReinstallState::countedFields($host, $settings, $this->context->cloud->is_admin);
		if (is_string($response["data"]["password"] ?? null) && $response["data"]["password"] !== ""
			&& is_string($response["data"]["user"] ?? null) && $response["data"]["user"] !== "") {
			$update += ["password" => $this->context->cmf_encrypt($response["data"]["password"]), "username" => $response["data"]["user"]];
			if (isset($payload["port"])) {
				$update["port"] = $port;
			}
		}
		HostReinstallState::save($host, $update);

		return ["status" => 200, "msg" => "重装发起成功"];
	}
	public function rescue($id, $system, $temp_pass)
	{
		if (!in_array($system, [1, 2])) {
			$result["status"] = 400;
			$result["msg"] = "救援系统类型错误";
			return $result;
		}
		if (empty($temp_pass)) {
			$result["status"] = 400;
			$result["msg"] = "请输入临时密码";
			return $result;
		}
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "救援成功";
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/rescue", ["type" => $system, "temp_pass" => $temp_pass], 30, "POST");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起救援系统成功";
		} else {
			$result["status"] = 400;
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $res["msg"];
			} else {
				$result["msg"] = "发起救援系统失败";
			}
		}
		return $result;
	}
	public function exitRescue($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
		} else {
			$this->context->cloud->setUrl($product["serverid"]);
			if ($this->context->cloud->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/rescue", [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "退出救援系统发起成功";
			$description = sprintf("退出救援系统发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "退出失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("退出救援系统失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("退出救援系统失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function CrackPassword($id, $new_pass)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "重置成功";
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/password", ["password" => $new_pass], 30, "PUT");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起重置密码成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
}
