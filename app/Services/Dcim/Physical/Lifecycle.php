<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\Host;

final class Lifecycle
{
    public function __construct(private readonly DcimContext $context) {}

	public function free($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "该产品未选择接口";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["status"] = 1;
			$post_data["client_id"] = 0;
			$post_data["starttime"] = "";
			$post_data["token"] = "";
			$res = $this->context->driver->post("editServerSales", $post_data);
			if ($res["status"] == "success") {
				$update = ["dcimid" => 0, "reinstall_info" => "", "show_last_act_message" => 1, "dedicatedip" => "", "assignedips" => "", "username" => "", "password" => "", "port" => 0, "dcim_area" => 0];
				DB::table("host")->where("id", $id)->update($update);
				$result["status"] = 200;
				$result["msg"] = "删除成功";
				$description = sprintf("删除设备成功 - Host ID:%d, DCIM ID: %d", $id, $product["dcimid"]);
				$this->context->pushHostInfo($id);
			} else {
				$result["status"] = 400;
				$result["msg"] = "删除失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("删除设备失败,原因:%s - Host ID:%d", $res["msg"], $id);
			}
			$this->context->active_log_final($description, $product["uid"], 2, $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function suspend($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "暂停成功";
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "暂停失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->context->driver->post("ipmiSuspend", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/suspend");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->context->driver->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function unsuspend($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "解除暂停成功";
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "解除暂停失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->context->driver->post("ipmiUnsuspend", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "解除暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/unsuspend");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "解除暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->context->driver->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function terminate($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "删除失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->context->driver->post("ipmiTerminate", $post_data, 60);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "删除成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"], [], "DELETE");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "删除成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->context->driver->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
		}
		return $result;
	}
}
