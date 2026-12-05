<?php

namespace App\Services\DcimCloud;


final class NatRules
{
    public function __construct(private readonly CloudContext $context) {}

	public function addNatAcl($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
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
			$post_data = ["name" => $this->context->input("post.name"), "ext_port" => $this->context->input("post.ext_port", 0, "intval"), "int_port" => $this->context->input("post.int_port", 0, "intval"), "protocol" => $this->context->input("post.protocol", 0, "intval")];
			if (!$this->context->input("post.protocol")) {
				$post_data["protocol"] = $this->context->input("post.select-protocol", 0, "intval");
			}
			if (empty($post_data["ext_port"])) {
				unset($post_data["ext_port"]);
			}
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_acl", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$nat_acl = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["per_page" => 1], 30, "GET");
			if ($nat_acl["status"] == "success") {
				$protocol = ["", "tcp", "udp", "tcp,udp"];
				$description = sprintf("NAT转发创建成功,名称:%s,转发IP及端口:%s,内部端口:%d,协议:%s - Host ID:%d", $post_data["name"], $nat_acl["data"]["nat_host_ip"] . ":" . $nat_acl["data"]["data"][0]["ext_port"], $nat_acl["data"]["data"][0]["int_port"], $protocol[$nat_acl["data"]["data"][0]["protocol"]], $id);
			} else {
				$description = sprintf("NAT转发创建成功,名称:%s - Host ID:%d", $post_data["name"], $id);
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("NAT转发创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("NAT转发创建失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delNatAcl($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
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
			$acl_id = $this->context->input("post.id", 0, "intval");
			$res = $this->context->cloud->curl("/nat_acl/" . $acl_id . "?hostid=" . $product["dcimid"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("NAT转发删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "删除失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("NAT转发删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("NAT转发删除失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function addNatWeb($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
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
			$post_data = ["domain" => $this->context->input("post.domain"), "ext_port" => $this->context->input("post.ext_port", 0, "intval"), "int_port" => $this->context->input("post.int_port", 0, "intval")];
			$res = $this->context->cloud->curl("/clouds/" . $product["dcimid"] . "/nat_web", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("共享建站创建成功,域名:%s,外部端口:%d,内部端口:%d - Host ID:%d", $post_data["domain"], $post_data["ext_port"], $post_data["int_port"], $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("共享建站创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("共享建站创建失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delNatWeb($id)
	{
		$product = $this->context->findCloudHost($id, true);
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = $this->context->zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $this->context->input("post."));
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
			$web_id = $this->context->input("post.id", 0, "intval");
			$res = $this->context->cloud->curl("/nat_web/" . $web_id . "?hostid=" . $product["dcimid"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("共享建站删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "删除失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("共享建站删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("共享建站删除失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
}
