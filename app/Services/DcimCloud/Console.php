<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\DcimConsole;
use App\Services\Logic\HostUpstreamBinding;

final class Console
{
    public function __construct(private readonly CloudContext $context) {}

	public function vnc($id, ?int $expectedUid = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcimcloud" || $host["api_type"] !== "normal") {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($host["serverid"])) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		$this->context->cloud->setUrl($host["serverid"]);
		if ($this->context->cloud->error) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "云主机ID错误"];
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		$response = $this->context->cloud->curl("/clouds/".$host["dcimid"]."/vnc");
		$data = $response["data"] ?? null;
		if (($response["status"] ?? null) !== "success" || !is_array($data)) {
			return $this->vncError($response["msg"] ?? null);
		}
		$password = is_string($data["vnc_pass"] ?? null) ? $data["vnc_pass"] : "";
		$page = $data[request()->isSecure() ? "vnc_url_https" : "vnc_url_http"] ?? $data["vnc_url_https"] ?? "";
		$socket = $data["vnc_url"] ?? "";
		if (!is_string($socket)) {
			return $this->vncError();
		}
		if (request()->isSecure() && str_starts_with($socket, "ws://") && is_string($page) && str_starts_with($page, "https://")) {
			return DcimConsole::connection($page, $password);
		}
		if (!DcimConsole::isSocket($socket)) {
			if (is_string($page) && $page !== "") {
				return DcimConsole::connection($page, $password);
			}
			if (str_starts_with($socket, "https://") || str_starts_with($socket, "http://")) {
				return DcimConsole::connection($socket, $password);
			}
			if (!is_scalar($data["token"] ?? null)) {
				return $this->vncError();
			}
			$socket = rtrim(DcimConsole::socketBase($this->context->cloud->url), "/");
			if (substr_count($socket, "/") > 2) {
				$socket = substr($socket, 0, strrpos($socket, "/"));
			}
			$socket .= "/cloud_ws1?token=".rawurlencode((string) $data["token"]);
		}

		return DcimConsole::connection($socket, $password);
	}
	public function vncError(mixed $message = null): array
	{
		$message = is_string($message) && $message !== "" ? $message : "vnc启动失败";
		return ["status" => 400, "msg" => ($this->context->cloud->is_admin ? $this->context->cloud->log_prefix_error : "").$message];
	}
}
