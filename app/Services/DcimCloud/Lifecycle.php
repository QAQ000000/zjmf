<?php

namespace App\Services\DcimCloud;

use App\Services\Logic\ClientDcimOperations;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\DcimCloudConfiguration;
use Illuminate\Support\Facades\DB;

final class Lifecycle
{
    public function __construct(private readonly CloudContext $context) {}

	public function sync($id)
	{
		$product = $this->context->findCloudHost($id, false, ["a.serverid", "a.dcimid", "a.uid", "a.productid"]);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 20, "GET");
		$detail = $res["data"] ?? null;
		if (($res["status"] ?? null) === "success" && $this->context->validCloudDetail($detail)) {
			$limit = is_numeric($detail["traffic_quota"] ?? null) ? (float) $detail["traffic_quota"] : 0;
			$extra = is_numeric($detail["tmp_traffic"] ?? null) ? (float) $detail["tmp_traffic"] : 0;
			$update = [
				"dedicatedip" => $detail["mainip"] ?? "",
				"assignedips" => DcimCloudConfiguration::addresses($detail),
				"username" => $detail["osuser"],
				"password" => $this->context->cmf_encrypt($detail["rootpassword"]),
				"bwlimit" => $limit == 0 ? 0 : $limit + $extra,
				"domain" => $detail["hostname"],
			];
			$configoptions = ConfigOptions::osOptionId($product["productid"]);
			if (!empty($configoptions) && is_scalar($detail["system"] ?? null)) {
				$sub = (array) DB::table("product_config_options_sub")
					->where("option_name", "like", $detail["system"] . "|%")
					->where("config_id", $configoptions)->first(["id", "config_id", "option_name"]);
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
			if (is_numeric($detail["port"] ?? null)) {
				$update["port"] = (int) $detail["port"];
			}
			DB::table("host")->where("id", $id)->update($update);
			if (is_string($detail["panel_pass"] ?? null) && $detail["panel_pass"] !== "") {
				$this->context->cloud->savePanelPass($id, $product["productid"], $detail["panel_pass"]);
			}
			$result["status"] = 200;
			$result["msg"] = "同步成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function getCloudStatus($id, ?\Closure $canSend = null)
	{
		$product = $this->context->findCloudHost($id);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->context->cloud->setUrl($product["serverid"]);
		if (empty($product["serverid"]) || $this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "不能执行该操作";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "不能执行该操作";
			return $result;
		}
		if ($canSend !== null && !$canSend()) {
			return ClientDcimOperations::invalidHost();
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/status", [], 20, "GET");
		if (($res["status"] ?? null) === "success" && is_array($res["data"] ?? null)) {
			$res["data"]["status"] ??= "";
			$result["status"] = 200;
			if ($res["data"]["status"] == "on") {
				$result["data"]["status"] = "on";
				$result["data"]["des"] = "开机";
			} elseif ($res["data"]["status"] == "off") {
				$result["data"]["status"] = "off";
				$result["data"]["des"] = "关机";
			} elseif ($res["data"]["status"] == "suspend") {
				$result["data"]["status"] = "suspend";
				$result["data"]["des"] = "暂停";
			} elseif ($res["data"]["status"] == "wait_reboot") {
				$result["data"]["status"] = "waiting";
				$result["data"]["des"] = "等待重启";
			} elseif ($res["data"]["status"] == "task") {
				$result["data"]["status"] = "process";
				$result["data"]["des"] = (is_string($res["data"]["task_name"] ?? null) ? $res["data"]["task_name"] : "任务执行") . "中";
			} elseif ($res["data"]["status"] == "paused") {
				$result["data"]["status"] = "paused";
				$result["data"]["des"] = "挂起";
			} elseif ($res["data"]["status"] == "cold_migrate") {
				$result["data"]["status"] = "cold_migrate";
				$result["data"]["des"] = "冷迁移中";
			} elseif ($res["data"]["status"] == "hot_migrate") {
				$result["data"]["status"] = "hot_migrate";
				$result["data"]["des"] = "热迁移中";
			} else {
				$result["data"]["status"] = "unknown";
				$result["data"]["des"] = "未知";
			}
		} else {
			if ($this->context->cloud->is_admin) {
				$result["status"] = 400;
				$result["msg"] = $res["msg"] ?? "获取状态失败";
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
			} else {
				$result["status"] = 200;
				$result["data"]["status"] = "unknown";
				$result["data"]["des"] = "未知";
			}
		}
		return $result;
	}
	public function suspend($id, $reason_type = "")
	{
		$product = $this->context->findCloudHost($id);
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
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if ($reason_type == "flow") {
			$post_data["type"] = "traffic";
		} elseif ($reason_type == "due") {
			$post_data["type"] = "due";
		} else {
			$post_data["type"] = "other";
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/suspend", $post_data);
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "暂停成功";
		} else {
			$result["msg"] = $res["msg"];
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/status", [], 20, "GET");
			if ($res["status"] == "success") {
				if ($res["data"]["status"] == "suspend") {
					$result["status"] = 200;
					$result["msg"] = "暂停成功";
				} else {
					if ($res["data"]["status"] == "task" && $res["data"]["task"] == "suspend") {
						$result["status"] = 200;
						$result["msg"] = "暂停成功";
					} else {
						$result["status"] = 400;
					}
				}
			} else {
				$result["status"] = 400;
			}
			if ($this->context->cloud->is_admin && $result["status"] != 200) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function unsuspend($id)
	{
		$product = $this->context->findCloudHost($id);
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
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/unsuspend");
		if (($res["status"] ?? null) === "success") {
			return ["status" => 200, "msg" => "解除暂停成功"];
		}
		$msg = is_string($res["msg"] ?? null) ? $res["msg"] : "解除暂停失败";
		$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 20, "GET");
		$status = $detail["data"]["status"] ?? null;
		if (($detail["status"] ?? null) === "success" && (in_array($status, ["on", "off"], true)
			|| ($status === "task" && ($detail["data"]["task"] ?? null) === "unsuspend"))) {
			return ["status" => 200, "msg" => "解除暂停成功"];
		}
		return ["status" => 400, "msg" => $this->context->cloud->is_admin ? $this->context->cloud->log_prefix_error . $msg : $msg];
	}
	public function terminate($id)
	{
		$product = $this->context->findCloudHost($id, false, ["a.serverid", "a.dcimid", "a.uid", "a.productid"]);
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
		$this->context->cloud->setUrl($product["serverid"]);
		if ($this->context->cloud->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "DELETE");
		if ($res["status"] == "success" || $this->context->httpCode() == 404) {
			$this->context->cloud->savePanelPass($id, $product["productid"], "");
			$result["status"] = 200;
			$result["msg"] = "删除成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
}
