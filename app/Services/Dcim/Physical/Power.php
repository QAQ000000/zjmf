<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\Host;

final class Power
{
    public function __construct(private readonly DcimContext $context) {}

	public function on($id, $log = true)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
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
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/on", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = $this->context->whmcsCurlPost($id, "on");
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "开机失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiOn", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/boot");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "开机成功";
			$description = sprintf("开机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "开机失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("开机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "开机失败";
				$description = sprintf("开机失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function off($id, $log = true)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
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
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/off", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = $this->context->whmcsCurlPost($id, "off");
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "关机失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiOff", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/shutdown");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "关机成功";
			$description = sprintf("关机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "关机失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("关机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "关机失败";
				$description = sprintf("关机失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function reboot($id, $log = true)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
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
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/reboot", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = $this->context->whmcsCurlPost($id, "reboot");
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "重启失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiReboot", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/reboot");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "重启成功";
			$description = sprintf("重启成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "重启失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("重启失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "重启失败";
				$description = sprintf("重启失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function bmc($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "b.id as productid"],
			["normal", "zjmf_api", "whmcs"])->first();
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
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/bmc", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = $this->context->whmcsCurlPost($id, "bmc");
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "重置BMC失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiMcresetcold", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "重置成功";
			$description = sprintf("重置BMC成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "重置BMC失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("重置BMC失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "重置BMC失败";
				$description = sprintf("重置BMC失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function bmsHardOff($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product) || $product["config_option1"] != "bms") {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "裸金属ID错误";
			return $result;
		}
		$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/destroy");
		if ($res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起硬关机成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬关机失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function bmsHardReboot($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product) || $product["config_option1"] != "bms") {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/restart");
		if ($res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起硬重启成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬重启失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
}
