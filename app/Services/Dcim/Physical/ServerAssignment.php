<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;
use App\Services\Logic\HostUpstreamBinding;
use App\Services\Logic\Host;
use App\Services\Logic\DcimCreationAllocation;

final class ServerAssignment
{
    public function __construct(private readonly DcimContext $context) {}

	public function assignServer($id, $dcimid)
	{
		if (empty($dcimid)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.regdate", "a.dcimid", "a.uid", "a.nextduedate", "b.host"],
			["normal"], ["config_option1", "api_type"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] != "normal") {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (!empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "该产品不能重复分配";
			return $result;
		}
		$this->context->driver->setUrl($product["serverid"]);
		if ($this->context->driver->error) {
			$result["status"] = 400;
			$result["msg"] = "该产品未选择接口";
			return $result;
		}
		$query = DB::table("host as h")->select("h.domain")
			->leftJoin("products as p", "h.productid", "=", "p.id")->where("h.serverid", $product["serverid"])->where("h.dcimid", $dcimid);
		HostUpstreamBinding::where($query, "h", "p", "api_type", "normal");
		HostUpstreamBinding::where($query, "h", "p", "type", "dcim");
		$is_assign = (array) $query->first();
		if (!empty($is_assign)) {
			$result["status"] = 400;
			$result["msg"] = "DCIM ID:" . $dcimid . "已分配给产品" . $is_assign["domain"] . ",请去确认产品状态";
			return $result;
		}
		if (DB::table("dcim_creation_allocations")->where(function ($query) use ($id, $dcimid, $product): void {
			$query->where("host_id", $id)->orWhere(fn ($allocation) => $allocation
				->where("server_id", $product["serverid"])->where("remote_id", $dcimid));
		})->exists()) {
			return DcimCreationAllocation::conflict();
		}
		$lock = \Illuminate\Support\Facades\Cache::lock("HOST_DEFAULT_ACTION_CREATE_" . $id, 300);
		if (!$lock->get()) {
			return ["status" => 406, "msg" => "产品正在开通中"];
		}
		try {
			$description = "";
			if ($product["config_option1"] == "rent") {
				$dcim_server = (array) DB::table("dcim_servers")->where("serverid", $product["serverid"])->first();
				$dcim_server["auth"] = json_decode($dcim_server["auth"], true);
				$post_data["id"] = $dcimid;
				$post_data["hostid"] = $id;
				$post_data["user_id"] = $this->context->driver->user_prefix . $product["uid"];
				$post_data["remote_user_id"] = $product["uid"];
				$post_data["domainstatus"] = "Active";
				if ($product["nextduedate"] > 0) {
					$post_data["expiretime"] = $this->context->date("Y-m-d H:i:s", $product["nextduedate"]);
				}
				$post_data["starttime"] = $this->context->date("Y-m-d H:i:s", $product["regdate"]);
				$post_data["token"] = configuration("system_token") ?? "";
				if ($dcim_server["auth"]["enable_ip_custom"] == "on") {
					$post_data["ip_customid"] = \intval($dcim_server["ip_customid"]);
				}
				$res = $this->context->driver->post("ipmiSync", $post_data);
				if ($res["status"] == "success") {
					$mod = new \app\common\model\HostModel();
					$params = $mod->getProvisionParams($id);
					$update["dcimid"] = $dcimid;
					$update["dedicatedip"] = $res["zhuip"] ?: "";
					$ips = explode("\r\n", $res["ips"]);
					if ($dcim_server["auth"]["enable_ip_custom"] != "on") {
						foreach ($ips as $k => $v) {
							if (empty($v) || $v == $res["zhuip"]) {
								unset($ips[$k]);
							}
						}
					} else {
						foreach ($ips as $k => $v) {
							$ips[$k] = str_replace(",", "，", $v);
						}
					}
					$update["assignedips"] = implode(",", $ips);
					$update["domainstatus"] = "Active";
					$update["os"] = $res["os"] ?? "";
					$update["username"] = $res["username"];
					$update["password"] = cmf_encrypt($res["password"]);
					$update["port"] = $res["port"];
					if (!empty($res["os_id"])) {
						$update["dcim_os"] = $res["os_id"];
					}
					$update["dcim_area"] = intval($res["house"]);
					$update["bwlimit"] = intval($params["configoptions"]["bwt"]);
					$update["bwusage"] = 0;
					$update["lastupdate"] = $this->context->time();
					$product_host_rule = json_decode($product["host"], true);
					if (empty($product_host_rule) || $product_host_rule["show"] != 1) {
						$update["domain"] = $res["wltag"] ?: "";
					}
					DB::table("host")->where("id", $id)->update($update);
					$this->context->driver->savePanelPass($id, $params["productid"], $res["ippassword"]);
					$result = [];
					$result["status"] = 200;
					$result["msg"] = "分配成功";
					$description .= sprintf("分配成功#Host ID:%s, DCIM ID: %d", $id, $dcimid);
					$this->context->pushHostInfo($id);
				} else {
					$result["status"] = 400;
					$result["msg"] = $res["msg"] ?: "分配失败";
					$description .= sprintf("分配失败#Host ID:%s 失败原因:%s", $id, $res["msg"]);
					if ($this->context->driver->is_admin) {
						$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
						$description = $this->context->driver->log_prefix_error . $description;
					}
				}
				$this->context->active_log_final($description, $product["uid"], 2, $id);
			} elseif ($product["config_option1"] == "bms") {
				$result["status"] = 400;
				$result["msg"] = "产品为裸金属，不支持该操作";
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
			}
			return $result;
		} finally {
			$lock->release();
		}
	}
}
