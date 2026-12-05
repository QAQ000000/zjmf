<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\DcimCreationAllocation;
use App\Services\Logic\PhysicalDcimPayload;

final class AccountCreation
{
    public function __construct(private readonly DcimContext $context) {}

	public function createAccount($hostid)
	{
		$host = HostUpstreamBinding::forHost((int) $hostid);
		if (!$host || $host["type"] !== "dcim" || $host["api_type"] !== "normal") {
			return ["status" => 400, "msg" => "不支持的类型"];
		}
		$allocation = new DcimCreationAllocation((int) $hostid, $host);
		$pending = $allocation->pending();
		if ($pending !== null && !$allocation->resume($pending)) {
			return DcimCreationAllocation::conflict();
		}
		if (!in_array($host["domainstatus"], ["Pending", "Active"], true) || ($pending === null && $host["domainstatus"] === "Active" && $host["dcimid"] > 0)) {
			return ["status" => 400, "msg" => "产品状态不允许开通"];
		}
		$params = app(\App\Models\Host::class)->getProvisionParams($hostid);
		$mode = $host["config_option1"];
		if ($mode === "cabinet") {
			return ["status" => 400, "msg" => "产品为机柜租用，请直接将机柜ID输入到ipmi_id中"];
		}
		if (!in_array($mode, ["rent", "bms"], true)) {
			return ["status" => 400, "msg" => "不支持的类型"];
		}
		$this->context->driver->setUrl($host["serverid"]);
		if ($this->context->driver->error) {
			return ["status" => 400, "msg" => "该产品未选择接口"];
		}
		$dcimServer = (array) DB::table("dcim_servers")->where("serverid", $host["serverid"])->first();
		$auth = json_decode($dcimServer["auth"] ?? "", true);
		$customIps = ($auth["enable_ip_custom"] ?? null) === "on";
		$remoteId = (int) ($pending->remote_id ?? $host["dcimid"]);
		if ($remoteId > 0) {
			if ($pending === null && !$allocation->reserve()) {
				return DcimCreationAllocation::conflict();
			}
			return $mode === "rent"
				? $this->finishRentalCreation($hostid, $host, $params, $customIps, $allocation, $remoteId)
				: $this->finishBmsCreation($allocation, $remoteId);
		}

		return $mode === "rent"
			? $this->requestRentalCreation($hostid, $host, $params, $customIps ? (int) ($dcimServer["ip_customid"] ?? 0) : null, $allocation)
			: $this->requestBmsCreation($params, $allocation);
	}
	public function requestRentalCreation(int|string $hostId, array $host, array $params, ?int $customIpId, DcimCreationAllocation $allocation): array
	{
		try {
			$payload = PhysicalDcimPayload::rentalCreation($hostId, $params, $this->context->driver->user_prefix, configuration("system_token") ?? "", $customIpId);
		} catch (\InvalidArgumentException $error) {
			return ["status" => 400, "msg" => $error->getMessage()];
		}
		if (!$allocation->reserve()) {
			return DcimCreationAllocation::conflict();
		}
		try {
			$this->context->driver->curl_error = "";
			$response = $this->context->driver->post("ipmiCreate", $payload, 180);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::conflict();
		}
		if (!is_array($response)) {
			return DcimCreationAllocation::conflict();
		}
		if (($response["status"] ?? null) !== "success") {
			if (($response["status"] ?? null) === "error" && !$this->context->driver->curl_error && DcimCreationAllocation::explicitRejection($response)) {
				$allocation->reject();
				return $this->creationRejected($response);
			}
			return DcimCreationAllocation::conflict();
		}
		$data = $response["data"] ?? null;
		$remoteId = DcimCreationAllocation::remoteId($data["id"] ?? null);
		if ($remoteId === 0 || !$allocation->accept($remoteId)) {
			return DcimCreationAllocation::conflict();
		}
		$message = "开通成功";
		foreach (["ip_error" => "IP分配失败", "in_bw_error" => "进带宽设置失败", "out_bw_error" => "出带宽设置失败"] as $key => $label) {
			if (is_string($response[$key] ?? null) && $response[$key] !== "") {
				$message .= ", " . $label . ",原因: " . $response[$key];
			}
		}
		return $this->finishRentalCreation($hostId, $host, $params, $customIpId !== null, $allocation, $remoteId, $data, $message);
	}
	public function requestBmsCreation(array $params, DcimCreationAllocation $allocation): array
	{
		$password = $params["password"];
		if (empty($password)) {
			$password = "abcdefghijklmnopqrstuvwxyz"[mt_rand(0, 23)];
			$password .= "ABCDEFGHIJKLMNOPQRSTUVWXYZ"[mt_rand(0, 23)];
			$password .= mt_rand(0, 9);
			$password .= randStr(5);
		}
		$payload = PhysicalDcimPayload::bmsCreation($params, $password);
		if (!$allocation->reserve()) {
			return DcimCreationAllocation::conflict();
		}
		try {
			$response = $this->context->driver->bmsCurl("/bms/source", $payload);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::conflict();
		}
		if (!is_array($response)) {
			return DcimCreationAllocation::conflict();
		}
		$code = $response["code"] ?? null;
		if (!in_array($code, [200, "200"], true)) {
			if (is_numeric($code) && (int) $code >= 400 && (int) $code < 500 && !in_array((int) $code, [408, 409], true)
				&& DcimCreationAllocation::explicitRejection($response)) {
				$allocation->reject();
				return $this->creationRejected($response);
			}
			return DcimCreationAllocation::conflict();
		}
		$remoteId = DcimCreationAllocation::remoteId($response["data"] ?? null);
		if ($remoteId === 0 || !$allocation->accept($remoteId)) {
			return DcimCreationAllocation::conflict();
		}
		return $this->finishBmsCreation($allocation, $remoteId, $response["msg"] ?? null);
	}
	public function creationRejected(array $response): array
	{
		$message = is_string($response["msg"] ?? null) && $response["msg"] !== "" ? $response["msg"] : "开通失败";

		return ["status" => 400, "msg" => ($this->context->driver->is_admin ? $this->context->driver->log_prefix_error : "") . $message];
	}
	public function finishBmsCreation(DcimCreationAllocation $allocation, int $remoteId, mixed $message = null): array
	{
		try {
			$response = $this->context->driver->bmsCurl("/bms/source/" . $remoteId, [], "GET", 20);
			$detail = $response["data"] ?? null;
			$update = is_array($detail) ? PhysicalDcimPayload::bmsCreationDetails($detail) : null;
			if (!in_array($response["code"] ?? null, [200, "200"], true) || $update === null) {
				return DcimCreationAllocation::waitingForDetails();
			}
			$update["password"] = cmf_encrypt($update["password"]);
			$updated = $allocation->activate($remoteId, $update);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::waitingForDetails();
		}

		return $updated ? ["status" => 200, "msg" => is_string($message) && $message !== "" ? $message : "开通成功"]
			: DcimCreationAllocation::conflict();
	}
	public function finishRentalCreation(int $hostId, array $host, array $params, bool $customIps, DcimCreationAllocation $allocation, int $remoteId, mixed $data = null, string $message = "开通成功"): array
	{
		try {
			if ($data === null) {
				$response = $this->context->driver->post("serverDetailed", ["id" => $remoteId, "hostid" => $hostId], 10);
				if (($response["status"] ?? null) !== "success") {
					return DcimCreationAllocation::waitingForDetails();
				}
				$data = $response["server"] ?? $response["data"] ?? $response;
				if (is_array($data)) {
					$data += $response;
				}
			}
			$update = is_array($data)
				? PhysicalDcimPayload::rentalCreationDetails($data, $customIps, $params["configoptions"]["bwt"] ?? 0)
				: null;
			if ($update === null) {
				return DcimCreationAllocation::waitingForDetails();
			}
			$update["password"] = cmf_encrypt($update["password"]);
			$update["lastupdate"] = $this->context->time();
			$rule = DB::table("products")->where("id", $host["productid"])->value("host");
			if (is_string($data["wltag"] ?? null) && (json_decode((string) $rule, true)["show"] ?? 0) != 1) {
				$update["domain"] = $data["wltag"];
			}
			$panelPassword = $data["ippassword"] ?? null;
			$updated = $allocation->activate($remoteId, $update, is_string($panelPassword)
				? fn () => $this->context->driver->savePanelPass($hostId, $host["productid"], $panelPassword) : null);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::waitingForDetails();
		}

		return $updated ? ["status" => 200, "msg" => $message] : DcimCreationAllocation::conflict();
	}
}
