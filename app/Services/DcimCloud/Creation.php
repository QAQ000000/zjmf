<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\DcimCloudConfiguration;
use App\Services\Logic\DcimCloudCreationPayload;
use App\Services\Logic\DcimCreationAllocation;
use App\Services\Logic\HostUpstreamBinding;

final class Creation
{
    public function __construct(private readonly CloudContext $context) {}

	public function createAccount($hostid)
	{
		$host = HostUpstreamBinding::forHost((int) $hostid);
		$params = app(\App\Models\Host::class)->getProvisionParams($hostid);
		if (($host["type"] ?? null) !== "dcimcloud" || $host["api_type"] !== "normal" || !$params) {
			return ["status" => 400, "msg" => "不支持的类型"];
		}
		$allocation = new DcimCreationAllocation((int) $hostid, $host);
		$pending = $allocation->pending();
		if ($pending !== null && !$allocation->resume($pending)) {
			return DcimCreationAllocation::conflict();
		}
		$cloudId = (int) ($pending->remote_id ?? $host["dcimid"]);
		$state = $pending === null ? $host["domainstatus"] : "Pending";
		if (($state !== "Pending" && $state !== "Active") || ($state === "Active" && $cloudId > 0)) {
			return ["status" => 400, "msg" => "产品状态不允许开通"];
		}
		$this->context->cloud->setUrl($host["serverid"]);
		if ($this->context->cloud->error || empty($host["serverid"])) {
			return ["status" => 400, "msg" => "该产品未选择接口"];
		}
		if ($cloudId > 0) {
			if ($pending === null && !$allocation->reserve()) {
				return DcimCreationAllocation::conflict();
			}
			return $this->finishCloudCreation($hostid, $params, $allocation, $cloudId);
		}

		$customer = $this->createCloudCustomer($params);
		if ($customer["status"] !== 200) {
			return $customer;
		}
		$payload = DcimCloudCreationPayload::build(
			$params, $this->context->cloudOptionSelections($hostid, ["system_disk_size", "data_disk_size", "memory"]),
			$customer["id"], $this->context->cloud->account_type == "agent", $this->context->date("j")
		);
		if ($payload["network_type"] == "vpc") {
			$payload += $this->cloudVpcPlacement($payload);
		}

		return $this->submitCloudCreation($hostid, $params, $allocation, $payload);
	}
	public function createCloudCustomer(array $params): array
	{
		$user = $params["user_info"];
		$username = $this->context->cloud->user_prefix . ($user["email"] ?: $user["phonenumber"]);
		$payload = [
			"username" => $username, "email" => $user["email"] ?: "", "status" => 1,
			"real_name" => $user["username"] ?: "", "password" => $this->context->randStr(8),
		];
		if ($this->context->cloud->account_type == "agent") {
			$payload["rid"] = (int) ($params["configoptions"]["resource_package"] ?? 0);
			if (empty($payload["rid"])) {
				return $this->cloudCreationError("资源包ID错误,创建用户需要配置资源包");
			}
		}
		$this->context->cloud->curl("/user", $payload);
		$response = $this->context->cloud->curl("/user/check", ["username" => $username]);
		if (empty($response["data"]["id"])) {
			return $this->cloudCreationError(($response["msg"] ?? "") ?: "魔方云用户创建失败");
		}

		return ["status" => 200, "id" => $response["data"]["id"]];
	}
	public function cloudVpcPlacement(array $payload): array
	{
		$query = ["user" => $payload["client"], "sort" => "desc", "per_page" => 40, "page" => 1];
		if (!empty($payload["node"])) {
			$query["node"] = $payload["node"];
		} elseif (!empty($payload["node_group"])) {
			$query["node_group"] = $payload["node_group"];
		} else {
			$query["area"] = $payload["area"];
		}
		$response = $this->context->cloud->curl("/vpc_networks", $query, 30, "GET");
		$networks = $response["data"]["data"] ?? null;
		if (is_array($networks) && !empty($networks[0]["id"])) {
			$networks = array_filter($networks, static fn ($network) => count((array) ($network["host"] ?? [])) <= 250);
			usort($networks, static fn ($left, $right) => count((array) ($left["host"] ?? [])) <=> count((array) ($right["host"] ?? [])));
			if (!empty($networks[0]["id"])) {
				return ["vpc" => $networks[0]["id"]];
			}
		}

		return ["vpc_name" => "VPC-" . $this->context->randStr(8)];
	}
	public function submitCloudCreation($hostid, array $params, DcimCreationAllocation $allocation, array $payload): array
	{
		if (!$allocation->reserve()) {
			return DcimCreationAllocation::conflict();
		}
		try {
			$this->context->cloud->curl_error = "";
			$response = $this->context->cloud->curl("/clouds", $payload);
		} catch (\Throwable $error) {
			report($error);
			return DcimCreationAllocation::conflict();
		}
		if (!is_array($response)) {
			return DcimCreationAllocation::conflict();
		}
		if (($response["status"] ?? null) === "success") {
			$cloudId = DcimCreationAllocation::remoteId($response["data"]["id"] ?? null);
			if ($cloudId === 0 || !$allocation->accept($cloudId)) {
				return DcimCreationAllocation::conflict();
			}
			return $this->finishCloudCreation($hostid, $params, $allocation, $cloudId);
		}
		if (($response["status"] ?? null) !== "error" || $this->context->cloud->curl_error
			|| !DcimCreationAllocation::explicitRejection($response + ["http_code" => $this->context->httpCode()])) {
			return DcimCreationAllocation::conflict();
		}

		$allocation->reject();
		$message = is_string($response["msg"] ?? null) && $response["msg"] !== "" ? $response["msg"] : "开通失败";
		$result = $this->cloudCreationError($message);
		$this->context->active_log_final(sprintf("开通失败,原因:%s - Host ID:%d", $result["msg"], $hostid), $params["uid"], 2, $hostid);
		return $result;
	}
	public function cloudCreationError($message): array
	{
		return ["status" => 400, "msg" => $this->context->cloud->is_admin ? $this->context->cloud->log_prefix_error . $message : $message];
	}
	public function finishCloudCreation($hostid, array $params, DcimCreationAllocation $allocation, int $cloudId): array
	{
		try {
			$response = $this->context->cloud->curl("/clouds/" . $cloudId, [], 20, "GET");
			$detail = $response["data"] ?? null;
			if (($response["status"] ?? null) !== "success" || !$this->context->validCloudDetail($detail)) {
				return ["status" => 406, "msg" => "云主机已分配，等待上游详情", "retryable" => true];
			}
			$update = [
				"domainstatus" => "Active",
				"dedicatedip" => $detail["mainip"] ?? "",
				"assignedips" => DcimCloudConfiguration::addresses($detail),
				"domain" => $detail["hostname"],
				"username" => $detail["osuser"],
				"password" => $this->context->cmf_encrypt($detail["rootpassword"]),
				"bwlimit" => is_numeric($detail["traffic_quota"] ?? null) ? (float) $detail["traffic_quota"] : 0,
			];
			$requestedPort = DcimCloudCreationPayload::requestedPort($params);
			if (!empty($requestedPort) && is_numeric($detail["port"] ?? null) && $detail["port"] > 0) {
				$update["port"] = (int) $detail["port"];
			}
			$panelPassword = $detail["panel_pass"] ?? null;
			$updated = $allocation->activate($cloudId, $update, is_string($panelPassword) && $panelPassword !== ""
				? fn () => $this->context->cloud->savePanelPass($hostid, $params["productid"], $panelPassword) : null);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 406, "msg" => "云主机已分配，等待同步详情", "retryable" => true];
		}
		if (!$updated) {
			return DcimCreationAllocation::conflict();
		}
		$this->context->active_log_final(sprintf("开通成功 - Host ID:%d", $hostid), $params["uid"], 2, $hostid);
		return ["status" => 200, "msg" => "开通成功"];
	}
}
