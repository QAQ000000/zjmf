<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\ClientDcimOperations;

final class PowerStatus
{
    public function __construct(private readonly DcimContext $context) {}

	public function refreshPowerStatus($id, ?\Closure $canSend = null)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.reinstall_info", "a.uid", "c.reinstall_times", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])
			->leftJoin("dcim_servers as c", "a.serverid", "=", "c.serverid")->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = $this->context->whmcsHostId($id, $product["productid"]);
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			$result = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/refresh_power_status", ["id" => $product["dcimid"], "is_api" => 1]);
		} elseif ($product["api_type"] == "whmcs") {
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			$res = $this->context->whmcsCurlPost($id, "status", ["type" => "host"]);
			if ($res["status"] == 200) {
				$result["status"] = 200;
				if ($res["power"] == "on") {
					$result["data"]["status"] = "on";
					$result["data"]["des"] = "开机";
				} elseif ($res["power"] == "off") {
					$result["data"]["status"] = "off";
					$result["data"]["des"] = "关机";
				} elseif ($res["power"] == "suspend") {
					$result["data"]["status"] = "suspend";
					$result["data"]["des"] = "暂停";
				} elseif ($res["power"] == "wait_reboot") {
					$result["data"]["status"] = "waiting";
					$result["data"]["des"] = "等待重启";
				} elseif ($res["power"] == "task") {
					$result["data"]["status"] = "process";
					$result["data"]["des"] = $res["task_name"] . "中";
				} elseif ($res["power"] == "paused") {
					$result["data"]["status"] = "paused";
					$result["data"]["des"] = "挂起";
				} else {
					$result["data"]["status"] = "unknown";
					$result["data"]["des"] = "未知";
				}
			} else {
				if ($this->context->driver->is_admin) {
					$result["status"] = 400;
					$result["msg"] = $res["msg"];
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				} else {
					$result["status"] = 200;
					$result["data"]["status"] = "unknown";
					$result["data"]["des"] = "未知";
				}
			}
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "刷新失败";
				}
				return $result;
			}
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiPowerSync", $post_data, 20);
				$reply = is_string($res["msg"] ?? null) ? $res["msg"] : "";
				if (($res["status"] ?? null) === "success") {
					$result["status"] = 200;
					$result["data"]["msg"] = $res["power_msg"] ?? "";
					if ($reply === "on") {
						$result["data"]["power"] = "on";
					} elseif ($reply === "off") {
						$result["data"]["power"] = "off";
					} else {
						$result["data"]["power"] = "error";
					}
				} else {
					if ($reply === "nonsupport") {
						$result["status"] = 200;
						$result["data"]["power"] = "not_support";
						$result["data"]["msg"] = $res["power_msg"] ?? "";
					} else {
						$result["status"] = 400;
						$result["msg"] = ($res["power_msg"] ?? "") ?: ($reply ?: "刷新失败");
					}
				}
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/status", [], "GET", 20);
				if ($res["code"] == 200) {
					$result["status"] = 200;
					if ($res["status"] == "on") {
						$result["data"]["status"] = "on";
						$result["data"]["des"] = "开机";
					} elseif ($res["status"] == "off") {
						$result["data"]["status"] = "off";
						$result["data"]["des"] = "关机";
					} elseif ($res["status"] == "suspend") {
						$result["data"]["status"] = "suspend";
						$result["data"]["des"] = "暂停";
					} elseif ($res["status"] == "wait_reboot") {
						$result["data"]["status"] = "waiting";
						$result["data"]["des"] = "等待重启";
					} elseif ($res["status"] == "task") {
						$result["data"]["status"] = "process";
						$result["data"]["des"] = $res["task_name"] . "中";
					} elseif ($res["status"] == "paused") {
						$result["data"]["status"] = "paused";
						$result["data"]["des"] = "挂起";
					} else {
						$result["data"]["status"] = "unknown";
						$result["data"]["des"] = "未知";
					}
				} else {
					if ($this->context->driver->is_admin) {
						$result["status"] = 400;
						$result["msg"] = $res["msg"];
						$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
					} else {
						$result["status"] = 200;
						$result["data"]["status"] = "unknown";
						$result["data"]["des"] = "未知";
					}
				}
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
			}
		}
		return $result;
	}
}
