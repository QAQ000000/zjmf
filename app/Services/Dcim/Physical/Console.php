<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\DcimConsole;

final class Console
{
    public function __construct(private readonly DcimContext $context) {}

	public function novnc($id, $restart = false, $is_common = false, ?int $expectedUid = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api", "whmcs"], true)) {
			return $this->consoleError(lang("ID_ERROR"));
		}
		$remoteId = $host["dcimid"];
		if ($host["api_type"] === "whmcs") {
			$remoteId = $this->context->whmcsHostId($id, $host["productid"]);
		}
		if (empty($remoteId)) {
			return $this->consoleError("服务器ID错误");
		}
		if ($host["api_type"] === "normal") {
			$this->context->driver->setUrl($host["serverid"]);
			if ($this->context->driver->error) {
				return $this->consoleError($this->context->driver->is_admin ? "该产品未选择接口" : "vnc启动失败");
			}
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return $this->consoleError(lang("ID_ERROR"));
		}

		$result = match ($host["api_type"]) {
			"zjmf_api" => HostDriverDispatcher::remote($host, "/dcim/novnc", ["id" => $remoteId, "is_api" => 1, "more" => 1]),
			"whmcs" => $this->whmcsConsole($id),
			default => match ($host["config_option1"]) {
				"rent" => $this->rentalConsole($id, $host, $restart),
				"bms" => $this->bmsConsole($host),
				default => $this->consoleError("产品为机柜租用，不支持该操作"),
			},
		};
		return $is_common ? $result : DcimConsole::launch($result, $host, $this->context->driver->is_admin);
	}
	private function rentalConsole($id, array $host, bool $restart): array
	{
		$response = $this->context->driver->post($restart ? "ipmiVncRestart" : "ipmiVnc", ["id" => $host["dcimid"], "hostid" => $id]);
		if (($response["status"] ?? null) !== "success" || !is_string($response["pass"] ?? null)
			|| !is_scalar($response["house_id"] ?? null) || !is_scalar($response["token"] ?? null)) {
			return $this->consoleError($this->context->driver->is_admin ? ($response["msg"] ?? "") ?: "novnc启动失败" : "novnc启动失败");
		}
		$socket = DcimConsole::socketBase($this->context->driver->url)."/websockify_".$response["house_id"]."?token=".rawurlencode((string) $response["token"]);
		return DcimConsole::connection($socket, $response["pass"]);
	}
	private function bmsConsole(array $host): array
	{
		$response = $this->context->driver->bmsCurl("/bms/source/".$host["dcimid"]."/vnc");
		$socket = $response["url"] ?? null;
		if (!in_array($response["code"] ?? null, [200, "200"], true) || !is_string($socket) || $socket === "") {
			return $this->consoleError(($response["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = is_string($response["vnc_pass"] ?? null) ? $response["vnc_pass"] : "";
		if (!DcimConsole::isSocket($socket)) {
			parse_str(str_replace("+", "%2B", (string) parse_url($socket, PHP_URL_QUERY)), $params);
			$token = $params["token"] ?? $response["token"] ?? null;
			$password = $params["password"] ?? $password;
			$path = $params["path"] ?? "";
			if (!is_string($path) || !is_string($password) || !is_scalar($token) || $token === "") {
				return $this->consoleError(null);
			}
			$socket = rtrim(DcimConsole::socketBase($this->context->driver->url), "/")."/".ltrim($path, "/")."?token=".rawurlencode((string) $token);
		}
		return DcimConsole::connection($socket, $password);
	}
	private function whmcsConsole($id): array
	{
		$result = $this->context->whmcsCurlPost($id, "vnc", [], 120);
		if (!in_array($result["status"] ?? null, [200, "200"], true) || !is_string($result["host"] ?? null)
			|| !is_string($result["vnc_pass"] ?? null) || !is_scalar($result["house"] ?? null) || !is_scalar($result["token"] ?? null)) {
			return $this->consoleError(($result["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = $result["vnc_pass"];
		$socket = (($result["ssl"] ?? null) === "on" ? "wss://" : "ws://").$result["host"]."/websockify_".$result["house"]."?token=".rawurlencode((string) $result["token"]);
		return DcimConsole::connection($socket, $password);
	}
	public function consoleError(mixed $message): array
	{
		$message = is_string($message) ? $message : "vnc启动失败";
		return ["status" => 400, "msg" => ($this->context->driver->is_admin ? $this->context->driver->log_prefix_error : "").$message];
	}
}
