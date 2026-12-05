<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\Host;

final class Snapshots
{
    public function __construct(private readonly DcimContext $context) {}

	public function createSnap($id)
	{
		$post = input("post.");
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal", "zjmf_api"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"]) || $product["config_option1"] != "bms") {
				$result["status"] = 400;
				$result["msg"] = "裸金属ID错误";
				return $result;
			}
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$res = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap", ["disk_id" => $post["id"], "remarks" => $post["name"]]);
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照创建任务发起成功，请稍后查看";
			$description = sprintf("快照创建任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照创建失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("快照创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照创建失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function deleteSnap($id)
	{
		$post = input("post.");
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal", "zjmf_api"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"]) || $product["config_option1"] != "bms") {
				$result["status"] = 400;
				$result["msg"] = "裸金属ID错误";
				return $result;
			}
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$list = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "快照不存在";
					return $result;
				}
				$res = $this->context->driver->bmsCurl("/bms/snap/" . $post["id"], [], "DELETE");
			} else {
				$res["msg"] = $list["msg"] ?: "快照删除失败";
			}
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照删除任务发起成功，请稍后查看";
			$description = sprintf("快照删除任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照删除失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("快照删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照删除失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function restoreSnap($id)
	{
		$post = input("post.");
		$product = (array) $this->context->physicalHostQuery($id, ["a.serverid", "a.dcimid", "a.uid"],
			["normal", "zjmf_api"])->first();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"]) || $product["config_option1"] != "bms") {
				$result["status"] = 400;
				$result["msg"] = "裸金属ID错误";
				return $result;
			}
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$list = $this->context->driver->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "快照不存在";
					return $result;
				}
				$res = $this->context->driver->bmsCurl("/bms/snap/" . $post["id"] . "/restore");
			} else {
				$res["msg"] = $list["msg"] ?: "快照恢复失败";
			}
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照恢复任务发起成功，请稍后查看";
			$description = sprintf("快照恢复任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照恢复失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("快照恢复失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照恢复失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
}
