<?php

namespace App\Services\DcimCloud;


final class SecurityGroups
{
    public function __construct(private readonly CloudContext $context) {}

	public function createSecurityGroup($id)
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
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if ($detail["status"] != "success") {
				$result["status"] = 400;
				$result["msg"] = $detail["msg"] ?: "创建失败";
				return $result;
			}
			$post_data["uid"] = $detail["data"]["user_id"];
			$post_data["name"] = $post["name"];
			$post_data["description"] = $post["description"];
			$post_data["type"] = $detail["data"]["type"] ?? "host";
			$res = $this->context->cloud->curl("/security_groups", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("安全组创建成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("安全组创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组创建失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function showSecurityRules($id)
	{
		$security_group_id = $this->context->input("post.id");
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
			$res = $this->context->cloud->curl("/security_groups/" . $security_group_id . "/rules", ["per_page" => 9999], 30, "GET");
		}
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["list"] = $res["data"]["data"];
			foreach ($result["list"] as $k => $v) {
				if ($v["lock"] == 1) {
					unset($result["list"][$k]);
				}
			}
			$result["list"] = array_values($result["list"]);
		} elseif ($res["status"] == 200) {
			$result = $res;
		} else {
			$result["status"] = 400;
			$result["msg"] = "获取失败";
		}
		return $result;
	}
	public function createSecurityRule($id)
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
			$security_group_id = $this->context->input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$post_data = ["port" => $post["port"], "ip" => $post["ip"], "protocol" => $post["protocol"], "direction" => $post["direction"], "description" => $post["description"], "start_port" => $post["start_port"], "end_port" => $post["end_port"], "start_ip" => $post["start_ip"], "end_ip" => $post["end_ip"], "priority" => $post["priority"], "action" => $post["action"]];
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->context->cloud->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
				$list = $data["data"]["data"] ?: [];
			} else {
				$list = [];
			}
			$arr = array_column($list, "id");
			if (!in_array($security_group_id, $arr)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/security_groups/" . $security_group_id . "/rules", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("安全组规则创建成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("安全组规则创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组规则创建失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delSecurityGroup($id)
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
			$security_group_id = $this->context->input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->context->cloud->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
				$list = $data["data"]["data"] ?: [];
			} else {
				$list = [];
			}
			$arr = array_column($list, "id");
			if (!in_array($security_group_id, $arr)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/security_groups/" . $security_group_id, [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("安全组删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("安全组删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组删除失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delSecurityRule($id)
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
			$security_group_id = $this->context->input("post.group");
			$rule_id = $this->context->input("post.id");
			if (empty($security_group_id) || empty($rule_id)) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$detail = $this->context->cloud->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->context->cloud->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
				$list = $data["data"]["data"] ?: [];
			} else {
				$list = [];
			}
			$arr = array_column($list, "id");
			if (!in_array($security_group_id, $arr)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$rules = $this->context->cloud->curl("/security_groups/" . $security_group_id . "/rules", ["per_page" => 9999], 30, "GET");
			$arr = array_column($rules["data"]["data"], "id");
			if (!in_array($rule_id, $arr)) {
				$result["status"] = 400;
				$result["msg"] = "安全组策略错误";
				return $result;
			}
			$res = $this->context->cloud->curl("/security_group_rules/" . $rule_id, [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("安全组规则删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("安全组规则删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组规则删除失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function linkSecurityGroup($id)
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
			$security_group_id = $this->context->input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$post_data["cloud"] = $product["dcimid"];
			$post_data["type"] = 1;
			$res = $this->context->cloud->curl("/security_groups/" . $security_group_id . "/links", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "应用成功";
			$description = sprintf("安全组应用成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "应用失败";
			if ($this->context->cloud->is_admin) {
				$result["msg"] = $this->context->cloud->log_prefix_error . $result["msg"];
				$description = $this->context->cloud->log_prefix_error . sprintf("安全组应用失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组应用失败 - Host ID:%d", $id);
			}
		}
		$this->context->active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
}
