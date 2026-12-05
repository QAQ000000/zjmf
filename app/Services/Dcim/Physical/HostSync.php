<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\Host;

final class HostSync
{
    public function __construct(private readonly DcimContext $context) {}

	public function sync($id)
	{
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid", "a.productid", "a.nextduedate", "a.regdate", "a.domainstatus", "b.host"],
			["normal"], ["config_option1"])->first();
		if (empty($product)) {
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
		if ($product["config_option1"] == "bms") {
			$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"], [], "GET");
			$detail = $res["data"] ?? null;
			if (($res["code"] ?? null) == 200 && is_array($detail)
				&& is_string($detail["name"] ?? null) && is_string($detail["username"] ?? null)
				&& is_string($detail["password"] ?? null)) {
				$update["dedicatedip"] = is_string($detail["ip"] ?? null) ? $detail["ip"] : "";
				if (is_array($detail["float_ip"] ?? null)) {
					$update["assignedips"] = implode(",", array_filter(array_column($detail["float_ip"], "ipaddress"), "is_string"));
				}
				$update["domain"] = $res["data"]["name"];
				$update["username"] = $res["data"]["username"];
				$update["password"] = cmf_encrypt($res["data"]["password"]);
				$configoptions = DB::table("product_config_links as a")->leftJoin("product_config_options as b", "a.gid", "=", "b.gid")->where("a.pid", $product["productid"])->where("b.option_type", 5)->value("b.id");
				if (!empty($configoptions) && is_scalar($detail["os_id"] ?? null)) {
					$sub = (array) DB::table("product_config_options_sub")->select("id", "config_id", "option_name")->whereLike("option_name", $res["data"]["os_id"] . "|%")->where("config_id", $configoptions)->first();
					if (!empty($sub)) {
						DB::table("host_config_options")->where("relid", $id)->where("configid", $configoptions)->update(["optionid" => $sub["id"], "qty" => 0]);
						$os = explode("|", $sub["option_name"], 2)[1] ?? "";
						if (strpos($os, "^") !== false) {
							$os_arr = explode("^", $os);
							$update["os_url"] = $os_arr[0] ?: "";
							$update["os"] = $os_arr[1] ?: "";
						} else {
							$update["os"] = $os;
						}
					}
				}
				DB::table("host")->where("id", $id)->update($update);
				$result["status"] = 200;
				$result["msg"] = "同步成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
				if ($this->context->driver->is_admin) {
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				}
			}
		} else {
			$dcim_server = (array) DB::table("dcim_servers")->where("serverid", $product["serverid"])->first();
			$serverAuth = json_decode($dcim_server["auth"] ?? "", true);
			$customIps = ($serverAuth["enable_ip_custom"] ?? "") === "on";
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$post_data["user_id"] = $this->context->driver->user_prefix . $product["uid"];
			$post_data["domainstatus"] = $product["domainstatus"];
			if ($product["nextduedate"] > 0) {
				$post_data["expiretime"] = $this->context->date("Y-m-d H:i:s", $product["nextduedate"]);
			}
			$post_data["starttime"] = $this->context->date("Y-m-d H:i:s", $product["regdate"]);
			$post_data["token"] = configuration("system_token") ?? "";
			if ($customIps) {
				$post_data["ip_customid"] = (int) ($dcim_server["ip_customid"] ?? 0);
			}
			$res = $this->context->driver->post("ipmiSync", $post_data);
			if (($res["status"] ?? null) === "success" && is_string($res["password"] ?? null)) {
				$params = app(\App\Models\Host::class)->getProvisionParams($id);
				$update["dcimid"] = $product["dcimid"];
				$update["dedicatedip"] = is_string($res["zhuip"] ?? null) ? $res["zhuip"] : "";
				$ips = explode("\r\n", is_string($res["ips"] ?? null) ? $res["ips"] : "");
				if (!$customIps) {
					foreach ($ips as $k => $v) {
						if (empty($v) || $v == $update["dedicatedip"]) {
							unset($ips[$k]);
						}
					}
				} else {
					foreach ($ips as $k => $v) {
						$ips[$k] = str_replace(",", "，", $v);
					}
				}
				$update["assignedips"] = implode(",", $ips);
				$update["os"] = is_string($res["os"] ?? null) ? $res["os"] : "";
				$update["username"] = is_string($res["username"] ?? null) ? $res["username"] : "";
				$update["password"] = cmf_encrypt($res["password"]);
				$update["port"] = (int) ($res["port"] ?? 0);
				if (is_numeric($res["os_id"] ?? null) && $res["os_id"] > 0) {
					$update["dcim_os"] = (int) $res["os_id"];
				}
				$update["dcim_area"] = (int) ($res["house"] ?? 0);
				$update["bwlimit"] = (int) ($params["configoptions"]["bwt"] ?? 0);
				$update["bwusage"] = 0;
				$update["lastupdate"] = $this->context->time();
				$product_host_rule = json_decode($product["host"] ?? "", true);
				if (empty($product_host_rule) || ($product_host_rule["show"] ?? 0) != 1) {
					$update["domain"] = is_string($res["wltag"] ?? null) ? $res["wltag"] : "";
				}
				DB::table("host")->where("id", $id)->update($update);
				if (is_string($res["ippassword"] ?? null)) {
					$this->context->driver->savePanelPass($id, $product["productid"], $res["ippassword"]);
				}
				$result = [];
				$result["status"] = 200;
				$result["msg"] = "同步成功";
				$description = sprintf("同步成功#Host ID:%s", $id);
				$this->context->pushHostInfo($id);
			} else {
				$result["status"] = 400;
				$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
				$description = sprintf("同步失败#Host ID:%s 失败原因:%s", $id, $result["msg"]);
				if ($this->context->driver->is_admin) {
					$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
					$description = $this->context->driver->log_prefix_error . $description;
				}
			}
			$this->context->active_log_final($description, $product["uid"], 2, $id);
		}
		return $result;
	}
}
