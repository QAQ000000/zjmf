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

		if ($host["api_type"] === "zjmf_api") {
			$result = HostDriverDispatcher::remote($host, "/dcim/novnc", ["id" => $remoteId, "is_api" => 1]);
			if (!$is_common && HostDriverDispatcher::succeeded($result) && !empty($result["data"]["url"])) {
				$result["data"]["host_token"] = DcimConsole::hostToken($host["password"]);
			}
			return $result;
		}
		if ($host["api_type"] === "whmcs") {
			return $this->whmcsConsole($id, $host, $is_common);
		}
		return match ($host["config_option1"]) {
			"rent" => $this->rentalConsole($id, $host, $restart, $is_common),
			"bms" => $this->bmsConsole($host, $is_common),
			default => $this->consoleError("产品为机柜租用，不支持该操作"),
		};
	}
	public function rentalConsole($id, array $host, bool $restart, bool $common): array
	{
		$response = $this->context->driver->post($restart ? "ipmiVncRestart" : "ipmiVnc", ["id" => $host["dcimid"], "hostid" => $id]);
		if (($response["status"] ?? null) !== "success" || !is_string($response["pass"] ?? null)
			|| !is_scalar($response["house_id"] ?? null) || !is_scalar($response["token"] ?? null)) {
			return $this->consoleError($this->context->driver->is_admin ? ($response["msg"] ?? "") ?: "novnc启动失败" : "novnc启动失败");
		}
		$socket = DcimConsole::socketBase($this->context->driver->url)."/websockify_".$response["house_id"]."?token=".$response["token"];
		$result = ["status" => 200, "msg" => $response["msg"] ?? ""];
		if ($common) {
			return $result + ["pass" => $response["pass"], "url" => DcimConsole::pageUrl(
				$socket, $response["pass"], $host["password"], $this->context->driver->is_admin, ["id" => $id, "type" => "dcim"]
			)];
		}

		return $result + ["data" => [
			"password" => $response["pass"], "url" => urlencode(base64_encode($socket)),
			"host_token" => DcimConsole::hostToken($host["password"]),
		]];
	}
	public function bmsConsole(array $host, bool $common): array
	{
		$response = $this->context->driver->bmsCurl("/bms/source/".$host["dcimid"]."/vnc");
		$socket = $response["url"] ?? null;
		if (!in_array($response["code"] ?? null, [200, "200"], true) || !is_string($socket) || $socket === "") {
			return $this->consoleError(($response["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = is_string($response["vnc_pass"] ?? null) ? $response["vnc_pass"] : "";
		if (!DcimConsole::isSocket($socket)) {
			$parts = explode("?", $socket, 2);
			$socket = DcimConsole::socketBase($this->context->driver->url);
			$token = (string) ($response["token"] ?? "");
			foreach (explode("&", $parts[1] ?? "") as $part) {
				if (str_starts_with($part, "path=")) {
					$socket .= "/".substr($part, 5);
				} elseif (str_starts_with($part, "token=")) {
					$token = $part;
				} elseif (str_starts_with($part, "password=")) {
					$password = substr($part, 9);
				}
			}
			$socket = rtrim($socket, "/")."?".$token;
		}
		$result = ["status" => 200, "url" => DcimConsole::pageUrl($socket, $password, $host["password"], $this->context->driver->is_admin)];

		return $common ? $result + ["pass" => $password] : $result;
	}
	public function whmcsConsole($id, array $host, bool $common): array
	{
		$result = $this->context->whmcsCurlPost($id, "vnc", [], 120);
		if (!in_array($result["status"] ?? null, [200, "200"], true) || !is_string($result["host"] ?? null)
			|| !is_string($result["vnc_pass"] ?? null) || !is_scalar($result["house"] ?? null) || !is_scalar($result["token"] ?? null)) {
			return $this->consoleError(($result["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = $result["vnc_pass"];
		$socket = (($result["ssl"] ?? null) === "on" ? "wss://" : "ws://").$result["host"]."/websockify_".$result["house"]."?token=".$result["token"];
		$url = DcimConsole::pageUrl($socket, $password, $host["password"], $this->context->driver->is_admin);
		$result["password"] = $password;
		$result["url"] = $url;
		$result["data"] = ["password" => $password, "url" => $url];
		if ($common) {
			$result["pass"] = $password;
		} else {
			$result["data"]["host_token"] = DcimConsole::hostToken($host["password"]);
		}

		return $result;
	}
	public function consoleError(mixed $message): array
	{
		$message = is_string($message) ? $message : "vnc启动失败";
		return ["status" => 400, "msg" => ($this->context->driver->is_admin ? $this->context->driver->log_prefix_error : "").$message];
	}
}
