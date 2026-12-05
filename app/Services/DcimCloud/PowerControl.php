<?php

namespace App\Services\DcimCloud;


final class PowerControl
{
    public function __construct(private readonly CloudContext $context) {}

	public function on($id)
	{
		return $this->changePower($id, "on", "开机成功", "开机失败");
	}
	public function off($id)
	{
		return $this->changePower($id, "off", "关机成功", "关机失败");
	}
	public function reboot($id)
	{
		return $this->changePower($id, "reboot", "发起重启成功", "重启失败");
	}
	public function hardOff($id)
	{
		return $this->changePower($id, "hardoff", "发起硬关机成功", "硬关机失败");
	}
	public function hardReboot($id)
	{
		return $this->changePower($id, "hard_reboot", "发起硬重启成功", "硬重启失败");
	}
	public function changePower($id, string $action, string $success, string $failure): array
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		if (empty($product["dcimid"])) {
			return ["status" => 400, "msg" => "云主机ID错误"];
		}

		$response = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/" . $action);
		if ($response["status"] == "success") {
			$description = sprintf($success . " - Host ID:%d", $id);
			return ["status" => 200, "msg" => $success];
		}

		$message = $failure;
		if ($this->context->cloud->is_admin) {
			$message = $this->context->cloud->log_prefix_error . $message;
			// Preserve the diagnostic when a supplier failure omits its message.
			$description = $this->context->cloud->log_prefix_error . sprintf($failure . ",原因:%s - Host ID:%d", $response["msg"], $id);
		} else {
			$description = sprintf($failure . " - Host ID:%d", $id);
		}

		return ["status" => 400, "msg" => $message];
	}
}
