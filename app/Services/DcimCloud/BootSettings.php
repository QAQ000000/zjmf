<?php

namespace App\Services\DcimCloud;


final class BootSettings
{
    public function __construct(private readonly CloudContext $context) {}

	public function mountIso($id)
	{
		$post = $this->context->input("post.");
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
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
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/iso", ["iso" => $post["id"]], 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "ISO挂载成功";
			$description = sprintf("ISO挂载成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "挂载失败,请关机后重试";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("ISO挂载失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("ISO挂载失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function unmountIso($id)
	{
		$post = $this->context->input("post.");
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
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
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/iso", ["iso" => $post["id"]], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "ISO卸载成功";
			$description = sprintf("ISO卸载成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "ISO卸载失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("ISO卸载失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("ISO卸载失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function setBootOrder($id)
	{
		$post = $this->context->input("post.");
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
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
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"], ["bootorder" => $post["id"]], 30, "PUT");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "启动项设置成功";
			$description = sprintf("启动项设置成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "启动项设置失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("启动项设置失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("启动项设置失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
}
