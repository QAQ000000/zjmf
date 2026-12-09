<?php

namespace App\Services\Dcim\Physical;

use App\Services\Logic\Host;

final class LegacyConsole
{
    public function __construct(private readonly DcimContext $context) {}

	public function kvm($id)
	{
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
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/kvm", $post_data);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "获取kvm失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiKvm", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success") {
			$data = $this->context->driver->curl_get($res["url"]);
			$url_parts = explode("/", $res["url"]);
			$name = array_pop($url_parts);
			$save_path = UPLOAD_PATH . "common/default/" . $name;
			$this->context->file_put_contents($save_path, $data);
			$result["status"] = 200;
			$result["name"] = str_replace(".jnlp", "", $name);
			$result["token"] = \App\Support\DcimDownloadToken::make((int) $product["uid"], $result["name"], (int) $this->context->time());
			$result["data"]["content"] = $data;
			$description = sprintf("获取kvm成功 - Host ID:%d", $id);
		} elseif ($res["status"] == 200) {
			$name = trim($res["name"], "./");
			$save_path = UPLOAD_PATH . "common/default/" . $name . ".jnlp";
			$this->context->file_put_contents($save_path, $res["data"]["content"]);
			$result["status"] = 200;
			$result["name"] = $name;
			$result["token"] = \App\Support\DcimDownloadToken::make((int) $product["uid"], $name, (int) $this->context->time());
			$result["data"]["content"] = $res["data"]["content"];
			$description = sprintf("获取kvm成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "下载java失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("获取kvm失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("获取kvm失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function ikvm($id)
	{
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
			$post_data["is_api"] = 1;
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/dcim/ikvm", $post_data);
		} else {
			$this->context->driver->setUrl($product["serverid"]);
			if ($this->context->driver->error) {
				$result["status"] = 400;
				if ($this->context->driver->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "获取ikvm失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->context->driver->post("ipmiIkvm", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success") {
			$data = $this->context->driver->curl_get($res["url"]);
			$url_parts = explode("/", $res["url"]);
			$name = array_pop($url_parts);
			$save_path = UPLOAD_PATH . "common/default/" . $name;
			$this->context->file_put_contents($save_path, $data);
			$result["status"] = 200;
			$result["name"] = str_replace(".jnlp", "", $name);
			$result["data"]["content"] = $data;
			$result["token"] = \App\Support\DcimDownloadToken::make((int) $product["uid"], $result["name"], (int) $this->context->time());
			$description = sprintf("获取ikvm成功 - Host ID:%d", $id);
		} elseif ($res["status"] == 200) {
			$name = trim($res["name"], "./");
			$save_path = UPLOAD_PATH . "common/default/" . $name . ".jnlp";
			$this->context->file_put_contents($save_path, $res["data"]["content"]);
			$result["status"] = 200;
			$result["name"] = $name;
			$result["data"]["content"] = $res["data"]["content"];
			$result["token"] = \App\Support\DcimDownloadToken::make((int) $product["uid"], $result["name"], (int) $this->context->time());
			$description = sprintf("获取ikvm成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "下载java失败";
			if ($this->context->driver->is_admin) {
				$result["msg"] = $this->context->driver->log_prefix_error . $result["msg"];
				$description = $this->context->driver->log_prefix_error . sprintf("获取ikvm失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("获取ikvm失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
}
