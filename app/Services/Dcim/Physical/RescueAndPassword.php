<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\Host;

final class RescueAndPassword
{
    public function __construct(private readonly DcimContext $context) {}

	public function rescue($id, $system = 1)
	{
		if (!in_array($system, [1, 2])) {
			$result["status"] = 400;
			$result["msg"] = "操作系统错误";
			return $result;
		}
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal", "zjmf_api"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$post_data["id"] = $product["dcimid"];
			$post_data["system"] = $system;
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/rescue", $post_data);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "救援系统失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$post_data["system"] = $system;
				$res = $this->context->driver->post("ipmiRescueSystem", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起救援系统成功";
			$description = sprintf("发起救援系统成功 - Host ID:%d", $id);
			if (!$this->context->driver->is_admin) {
				\think\facade\Cache::set("show_last_act_message_" . $id, $product["show_last_act_message"]);
				DB::table("host")->where("id", $id)->update(["show_last_act_message" => 1]);
			}
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "救援系统发起失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("发起救援系统失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "救援系统发起失败";
				$description = sprintf("发起救援系统失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function crackPass($id, $params = [])
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.show_last_act_message", "a.uid", "b.password", "a.productid"],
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
			$post_data["password"] = $params["crack_password"];
			$post_data["other_user"] = $params["other_user"];
			$post_data["user"] = $params["user"];
			$post_data["action"] = $params["action"];
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/crack_pass", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = $this->context->whmcsCurlPost($id, "repassword", ["password" => $params["crack_password"]]);
			if ($res["status"] == 200) {
				$host_logic = new Host();
				$host_logic->sync($id);
			}
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "重置密码失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$post_data = array_merge($post_data, $params);
				$res = $this->context->driver->post("ipmiCrackPwd", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起成功";
			$description = sprintf("发起重置密码成功 - Host ID:%d", $id);
			if (!$this->context->driver->is_admin) {
				\think\facade\Cache::set("show_last_act_message_" . $id, $product["show_last_act_message"]);
				DB::table("host")->where("id", $id)->update(["show_last_act_message" => 1]);
			}
		} elseif ($res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起成功";
			$description = sprintf("发起重置密码成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->context->driver->is_admin) {
				$result["msg"] = $res["msg"] ?: "发起重置密码失败";
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("发起重置密码失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "发起重置密码失败";
				$description = sprintf("发起重置密码失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function execCustomButton($host_data, $func = "")
	{
		if (empty($host_data["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$this->context->driver->setUrl($host_data["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$id = $host_data["id"];
		if ($func == "rescue") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $host_data["dcimid"] . "/rescue");
			if ($res["code"] == 200) {
				$this->context->active_log_final(sprintf("模块命令:救援系统发起成功#Host ID:%d", $id), $host_data["uid"], 2, $id);
				$result["status"] = 200;
				$result["msg"] = "救援系统发起成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->context->driver->is_admin) {
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
					$res["msg"] = $this->context->driver->log_prefix_error . $res["msg"];
					$this->context->active_log_final(sprintf("救援系统发起失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
				} else {
					$this->context->active_log_final(sprintf("救援系统发起失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
					$result["msg"] = "救援系统发起失败";
				}
			}
		} elseif ($func == "exit_rescue") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $host_data["dcimid"] . "/rescue", [], "DELETE");
			if ($res["code"] == 200) {
				$this->context->active_log_final(sprintf("模块命令:退出救援系统发起成功#Host ID:%d", $id), $host_data["uid"], 2, $id);
				$result["status"] = 200;
				$result["msg"] = "退出救援系统发起成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->context->driver->is_admin) {
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
					$res["msg"] = $this->context->driver->log_prefix_error . $res["msg"];
					$this->context->active_log_final(sprintf("退出救援系统失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
				} else {
					$this->context->active_log_final(sprintf("退出救援系统失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
					$result["msg"] = "退出救援系统失败";
				}
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		}
		return $result;
	}
	public function bmsCrackPassword($id, $new_pass)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal"], ["config_option1"])->first();
		if (empty($product) || $product["config_option1"] != "bms") {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "重置成功";
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/crackPwd", ["password" => $new_pass]);
		if ($res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起重置密码成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
}
