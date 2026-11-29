<?php

namespace App\Services\Logic;

class DcimCloud
{
	public $url = "";
	public $username = "";
	public $password = "";
	public $error = false;
	public $link_error_msg = "";
	public $curl_error = "";
	public $is_admin = false;
	public $server_type = "dcimcloud";
	public $serverid = 0;
	public $account_type = "";
	private $dir = CMF_ROOT . "public/vendor/dcimcloud";
	public $user_prefix = "";
	public $log_prefix_error = "魔方云模块错误:";
	private static $supplierDiagnosticSeen = [];
	private $lastHttpCode = 0;
	private function sanitizeSupplierDiagnostic($value, $key = "", $depth = 0)
	{
		if ($key !== "" && preg_match('/(?:pass(?:word)?|pwd|secret|token|api[_-]?key|accesshash|authorization|cookie|credential|crackpwd)/i', $key)) {
			return "[redacted]";
		}
		if ($depth >= 6) {
			return "[truncated]";
		}
		if (is_array($value)) {
			$result = [];
			$count = 0;
			foreach ($value as $itemKey => $itemValue) {
				if (++$count > 100) {
					$result["__truncated__"] = true;
					break;
				}
				$result[$itemKey] = $this->sanitizeSupplierDiagnostic($itemValue, (string) $itemKey, $depth + 1);
			}
			return $result;
		}
		if (is_object($value)) {
			return $this->sanitizeSupplierDiagnostic((array) $value, $key, $depth + 1);
		}
		if (!is_string($value)) {
			return $value;
		}
		$value = preg_replace('#(https?://)[^/@\s]+@#i', '$1[redacted]@', $value);
		return preg_replace('/((?:pass(?:word)?|pwd|secret|token|api[_-]?key|accesshash|authorization|cookie|credential|crackpwd)"?\s*[:=]\s*"?)[^"\s,;&}]+/i', '$1[redacted]', $value);
	}
	private function recordSupplierDiagnostic($response, $action)
	{
		$safeResponse = $this->sanitizeSupplierDiagnostic($response);
		$responseJson = json_encode($safeResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		if ($responseJson === false || $responseJson === "") {
			$responseJson = "无法编码供应商响应";
		}
		if (strlen($responseJson) > 4096) {
			$responseJson = (function_exists("mb_strcut") ? mb_strcut($responseJson, 0, 4096, "UTF-8") : substr($responseJson, 0, 4096)) . "...[truncated]";
		}
		$key = sha1(intval($this->serverid) . "|" . $action . "|" . $responseJson);
		if (isset(self::$supplierDiagnosticSeen[$key])) {
			return;
		}
		self::$supplierDiagnosticSeen[$key] = true;
		$context = json_encode([
			"server_id" => intval($this->serverid),
			"action" => (string) $action,
			"response" => $responseJson,
		], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		try {
			\think\facade\Log::record("DcimCloud supplier request failed: " . $context, "error");
		} catch (\Throwable $e) {
			error_log("Failed to record DcimCloud supplier diagnostic: " . $e->getMessage());
		}
	}
	public function supplierFailureForClient($response, $action)
	{
		$this->recordSupplierDiagnostic($response, $action);
		if ($this->is_admin) {
			return is_array($response) ? $response : ["status" => "error", "msg" => (string) $response];
		}
		return ["status" => "error", "msg" => "操作失败，请稍后重试或联系管理员"];
	}
	public function __construct($serverid = 0)
	{
		$this->setUrl($serverid);
	}
	public function setUrl($serverid)
	{
		if (!empty($serverid)) {
			$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("id", $serverid)->where("server_type", $this->server_type)->find();
			if (empty($server_info)) {
				$this->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->serverid = $serverid;
				$this->url = $url;
				$this->username = $server_info["username"];
				$this->password = aesPasswordDecode($server_info["password"]);
				$this->formatAccesshash($server_info["accesshash"]);
			}
		}
	}
	public function setUrlByHost($hostid)
	{
		if (!empty($hostid)) {
			$server_info = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.dcimid,b.id,b.hostname,b.username,b.password,b.secure,b.port,b.accesshash")->leftJoin("servers b", "a.serverid=b.id")->where("a.id", $hostid)->where("b.server_type", $this->server_type)->find();
			if (empty($server_info)) {
				$this->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->serverid = $server_info["id"];
				$this->url = $url;
				$this->username = $server_info["username"];
				$this->password = aesPasswordDecode($server_info["password"]);
				$this->formatAccesshash($server_info["accesshash"]);
			}
		}
		return \intval($server_info["dcimid"]);
	}
	public function setUrlByServer($server_info = [])
	{
		if (empty($server_info)) {
			$this->error = true;
		} else {
			$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $server_info["hostname"];
			if (!empty($server_info["port"])) {
				$url .= ":" . $server_info["port"];
			}
			$this->serverid = $server_info["serverid"];
			$this->url = $url;
			$this->username = $server_info["username"];
			$this->password = aesPasswordDecode($server_info["password"]);
			$this->formatAccesshash($server_info["accesshash"]);
		}
	}
	public function formatAccesshash($accesshash)
	{
		$accesshash = trim($accesshash ?? '');
		if (!empty($accesshash)) {
			$accesshash = explode(PHP_EOL, $accesshash);
			foreach ($accesshash as $v) {
				$v = explode(":", trim($v));
				if (!empty($v)) {
					$this->{$v[0]} = trim($v[1]);
				}
			}
		}
	}
	public function getOs()
	{
		$result = [];
		if ($this->account_type == "agent") {
		} else {
			$res = $this->curl("/image?per_page=9999&sort=asc", [], 15, "GET");
			if ($res["status"] == "success") {
				$rescue = ["Linux_Rescue.qcow2", "Linux_Rescue.raw", "Windows_Rescue.qcow2", "Windows_Rescue.raw"];
				foreach ($res["data"]["data"] as $v) {
					if ($v["group"]["svg"] == 10 || in_array($v["filename"], $rescue)) {
						continue;
					}
					if ($v["status"] == 1) {
						$result[] = ["name" => $v["id"] . "|" . ($v["group_name"] ?? $v["group"]["name"]) . "^" . $v["name"]];
					}
				}
			}
		}
		return $result;
	}
	public function getArea()
	{
		$result = [];
		if ($this->account_type == "agent") {
		} else {
			$res = $this->curl("/areas?sort=asc&list_type=all", [], 10, "GET");
			if ($res["status"] == "success") {
				foreach ($res["data"]["data"] as $v) {
					$result[] = ["name" => $v["id"] . "|" . $v["country_code"] . "^" . $v["name"]];
				}
			}
		}
		return $result;
	}
	public function moduleClientArea($id)
	{
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (empty($params["dcimid"])) {
			return [];
		}
		$data = [];
		$name = "";
		if (is_numeric($params["configoptions"]["snap_num"]) && $params["configoptions"]["snap_num"] >= 0) {
			$name = "快照";
		}
		if (is_numeric($params["configoptions"]["backup_num"]) && $params["configoptions"]["backup_num"] >= 0) {
			$name = $name ? $name . "/备份" : "备份";
		}
		if (!empty($name)) {
			$data[] = ["name" => $name, "key" => "snapshot"];
		}
		$data[] = ["name" => "安全组", "key" => "security_groups"];
		$data[] = ["name" => "设置", "key" => "setting"];
		if (empty($params["configoptions"]["type"]) || $params["configoptions"]["type"] == "host" || $params["configoptions"]["type"] == "lightHost") {
			if (is_numeric($params["configoptions"]["nat_acl_limit"]) && $params["configoptions"]["nat_acl_limit"] >= 0) {
				$data[] = ["name" => "NAT转发", "key" => "nat_acl"];
			}
			if (is_numeric($params["configoptions"]["nat_web_limit"]) && $params["configoptions"]["nat_web_limit"] >= 0) {
				$data[] = ["name" => "共享建站", "key" => "nat_web"];
			}
		}
		return $data;
	}
	public function moduleClientAreaDetail($id, $key, $api_url = "", $v10 = false)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			return "";
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return "";
		}
		if (empty($product["dcimid"])) {
			return "";
		}
		$cloud = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
		if ($key == "snapshot") {
			$mod = new \app\common\model\HostModel();
			$params = $mod->getProvisionConfigOption($id);
			$support_snap = \intval($params["configoptions"]["snap_num"]) >= 0;
			$support_backup = \intval($params["configoptions"]["backup_num"]) >= 0;
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			$host_type = $detail["data"]["type"] ?: "host";
			if ($host_type == "hyperv") {
				$support_snap = false;
			}
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/snapshots", ["per_page" => 100], 30, "GET");
			$res = ["template" => "snapshot.html", "vars" => ["list" => $res["data"]["data"], "disk" => $cloud["data"]["disk"], "support_snap" => $support_snap, "support_backup" => $support_backup, "host_type" => $host_type]];
			if ($v10) {
				return ["status" => 200, "msg" => "请求成功", "data" => ["list" => $res["vars"]["list"], "disk" => $cloud["data"]["disk"], "support_snap" => $support_snap, "support_backup" => $support_backup, "host_type" => $host_type, "backup_num" => isset($params["configoptions"]["backup_num"]) ? \intval($params["configoptions"]["backup_num"]) : -1, "snap_num" => isset($params["configoptions"]["snap_num"]) ? \intval($params["configoptions"]["snap_num"]) : -1]];
			}
		} elseif ($key == "setting") {
			$res = $this->curl("/node_isos", ["id" => $cloud["data"]["node_id"], "type" => "node"], 30, "GET");
			$iso2 = [];
			foreach ($res["data"] as $k => $v) {
				foreach ($v["info"] as $kk => $vv) {
					$iso2[] = ["id" => $vv["id"], "name" => $vv["name"]];
				}
			}
			if (count($iso2) == 0) {
				$iso2[] = ["id" => "", "name" => "无"];
			}
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			$host_type = $detail["data"]["type"] ?: "host";
			$res = ["template" => "setting.html", "vars" => ["iso" => $cloud["data"]["iso"], "bootorder" => $cloud["data"]["bootorder"], "iso2" => $iso2, "host_type" => $host_type]];
		} elseif ($key == "security_groups") {
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"], "type" => $detail["data"]["type"]], 30, "GET");
				$list = $data["data"]["data"] ?: [];
				$host_type = $detail["data"]["type"] ?: "host";
			} else {
				$list = [];
				$host_type = "host";
			}
			$protocols = $this->curl("/security_group_rule_protocols", [], 15, "GET");
			$protocols = $protocols["data"];
			if (empty($protocols)) {
				$protocols = [["name" => "全部", "port" => "1-65535", "value" => "all"], ["name" => "全部TCP", "port" => "1-65535", "value" => "all_tcp"], ["name" => "全部UDP", "port" => "1-65535", "value" => "all_udp"], ["name" => "自定义TCP", "port" => "", "value" => "tcp"], ["name" => "自定义UDP", "port" => "", "value" => "udp"], ["name" => "ICMP", "port" => "1-65535", "value" => "icmp"], ["name" => "SSH (22)", "port" => "22", "value" => "ssh"], ["name" => "telnet (23)", "port" => "23", "value" => "telnet"], ["name" => "HTTP (80)", "port" => "80", "value" => "http"], ["name" => "HTTPS (443)", "port" => "443", "value" => "https"], ["name" => "MS SQL(1433)", "port" => "1433", "value" => "mssql"], ["name" => "Oracle (1521)", "port" => "1521", "value" => "oracle"], ["name" => "MySQL (3306)", "port" => "3306", "value" => "mysql"], ["name" => "RDP (3389)", "port" => "3389", "value" => "rdp"], ["name" => "PostgreSQL (5432)", "port" => "5432", "value" => "postgresql"], ["name" => "Redis (6379)", "port" => "6379", "value" => "redis"]];
			}
			$res = ["template" => "security_groups.html", "vars" => ["list" => $list, "used" => $detail["data"]["security"], "protocols" => $protocols, "host_type" => $host_type]];
		} elseif ($key == "nat_acl") {
			$data = $this->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["list_type" => "all"], 30, "GET");
			$res = ["template" => "nat_acl.html", "vars" => ["list" => $data["data"]["data"] ?: [], "nat_host_ip" => $data["data"]["nat_host_ip"]]];
		} elseif ($key == "nat_web") {
			$data = $this->curl("/clouds/" . $product["dcimid"] . "/nat_web", ["list_type" => "all"], 30, "GET");
			$res = ["template" => "nat_web.html", "vars" => ["list" => $data["data"]["data"] ?: [], "nat_host_ip" => $data["data"]["nat_host_ip"]]];
		}
		if (file_exists($this->dir . "/" . $res["template"])) {
			$view = new \think\View();
			$view->init("Think");
			foreach ($res["vars"] as $k => $v) {
				$view->assign($k, $v);
			}
			if (!empty($api_url)) {
				$view->assign("MODULE_CUSTOM_API", $api_url);
			} else {
				$view->assign("MODULE_CUSTOM_API", request()->domain() . request()->rootUrl() . "/provision/custom/" . $id);
			}
			$html = $view->fetch($this->dir . "/" . $res["template"]);
		} else {
			$html = "";
		}
		return $html;
	}
	public function getNatInfo($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			return [];
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return [];
		}
		if (empty($product["dcimid"])) {
			return [];
		}
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionConfigOption($id);
		$result["nat_acl"] = "";
		$result["nat_web"] = "";
		if (isset($params["configoptions"]["nat_acl_limit"]) && $params["configoptions"]["nat_acl_limit"] >= 0) {
			$data = $this->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["per_page" => 1, "sort" => "asc"], 15, "GET");
			$result["nat_acl"] = $data["data"]["data"][0] ? $data["data"]["nat_host_ip"] . ":" . $data["data"]["data"][0]["ext_port"] : "";
		}
		if (isset($params["configoptions"]["nat_web_limit"]) && $params["configoptions"]["nat_web_limit"] >= 0) {
			$data = $this->curl("/clouds/" . $product["dcimid"] . "/nat_web", ["per_page" => 1, "sort" => "asc"], 15, "GET");
			$result["nat_web"] = $data["data"]["data"][0] ? $data["data"]["data"][0]["domain"] : "";
		}
		return $result;
	}
	public function supportReinstallRandomPort($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			return false;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return false;
		}
		if (empty($product["dcimid"])) {
			return false;
		}
		$res = $this->curl("/common_config", [], 10, "GET");
		if ($res["status"] == "success" && in_array("random_port", $res["data"]["auth_app"])) {
			return true;
		}
		return false;
	}
	public function moduleAllowFunction()
	{
		return ["listSnapBackup", "createSnap", "deleteSnap", "restoreSnap", "createBackup", "deleteBackup", "restoreBackup", "mountIso", "unmountIso", "setBootOrder", "createSecurityGroup", "delSecurityGroup", "showSecurityRules", "createSecurityRule", "delSecurityRule", "linkSecurityGroup", "addNatAcl", "delNatAcl", "addNatWeb", "delNatWeb", "exitRescue", "remoteInfo"];
	}
	public function listSnapBackup($id)
    {
        $result = ["status" => 200, "msg" => "获取成功", "data" => []];
        $post = input("post.");
        $query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
        HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
        HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
        HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
        $product = $query->find();
        if (empty($product)) {
            return $result;
        }
        if ($product["api_type"] == "zjmf_api") {
            $result = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . (int) $product["dcimid"], $post);
        } else {
            $this->setUrl($product["serverid"]);
            if ($this->error) {
                return $result;
            }
            if (empty($product["dcimid"])) {
                return $result;
            }
            $res = $this->curl("/clouds/" . $product["dcimid"] . "/snapshots", ["page" => 1, "per_page" => 9999], 30, "GET");
            $snapshots = $res["data"]["data"] ?? [];
            foreach ($snapshots as $k => $v) {
                unset($snapshots[$k]["disk_remarks"]);
                unset($snapshots[$k]["diskid"]);
                unset($snapshots[$k]["real_file"]);
                unset($snapshots[$k]["size"]);
            }
            $result["data"] = $snapshots;
        }
        return $result;
    }
	public function createSnap($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (!is_numeric($params["configoptions"]["snap_num"]) || $params["configoptions"]["snap_num"] < 0) {
			$result["status"] = 400;
			$result["msg"] = "不支持创建快照";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/disks/" . $post["id"] . "/snapshots", ["type" => "snap", "name" => $post["name"]]);
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照创建任务发起成功，请稍后查看";
			$description = sprintf("快照创建任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("快照创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function deleteSnap($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/snapshots/" . $post["id"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照删除任务发起成功，请稍后查看";
			$description = sprintf("快照删除任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照删除失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("快照删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function restoreSnap($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/snapshots/" . $post["id"] . "/restore?hostid=" . $product["dcimid"]);
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "快照恢复任务发起成功，请稍后查看";
			$description = sprintf("快照恢复任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "快照恢复失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("快照恢复失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("快照恢复失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function createBackup($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (!is_numeric($params["configoptions"]["backup_num"]) || $params["configoptions"]["backup_num"] < 0) {
			$result["status"] = 400;
			$result["msg"] = "不支持创建备份";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/disks/" . $post["id"] . "/snapshots", ["type" => "backup", "name" => $post["name"]]);
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "备份创建任务发起成功，请稍后查看";
			$description = sprintf("备份创建任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "备份创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("备份创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("备份创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function deleteBackup($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/snapshots/" . $post["id"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "备份删除任务发起成功，请稍后查看";
			$description = sprintf("备份删除任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "备份删除失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("备份删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("备份删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function restoreBackup($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/snapshots/" . $post["id"] . "/restore?hostid=" . $product["dcimid"]);
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "备份还原任务发起成功，请稍后查看";
			$description = sprintf("备份还原任务发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "备份还原失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("备份还原失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("备份还原失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function mountIso($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/iso", ["iso" => $post["id"]], 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "ISO挂载成功";
			$description = sprintf("ISO挂载成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "挂载失败,请关机后重试";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("ISO挂载失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("ISO挂载失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function unmountIso($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/iso", ["iso" => $post["id"]], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "ISO卸载成功";
			$description = sprintf("ISO卸载成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "ISO卸载失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("ISO卸载失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("ISO卸载失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function setBootOrder($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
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
			$res = $this->curl("/clouds/" . $product["dcimid"], ["bootorder" => $post["id"]], 30, "PUT");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "启动项设置成功";
			$description = sprintf("启动项设置成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "启动项设置失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("启动项设置失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("启动项设置失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function createSecurityGroup($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if ($detail["status"] != "success") {
				$result["status"] = 400;
				$result["msg"] = $detail["msg"] ?: "创建失败";
				return $result;
			}
			$post_data["uid"] = $detail["data"]["user_id"];
			$post_data["name"] = $post["name"];
			$post_data["description"] = $post["description"];
			$post_data["type"] = $detail["data"]["type"] ?? "host";
			$res = $this->curl("/security_groups", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("安全组创建成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("安全组创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function showSecurityRules($id)
	{
		$security_group_id = input("post.id");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$res = $this->curl("/security_groups/" . $security_group_id . "/rules", ["per_page" => 9999], 30, "GET");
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
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), $post);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$security_group_id = input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$post_data = ["port" => $post["port"], "ip" => $post["ip"], "protocol" => $post["protocol"], "direction" => $post["direction"], "description" => $post["description"], "start_port" => $post["start_port"], "end_port" => $post["end_port"], "start_ip" => $post["start_ip"], "end_ip" => $post["end_ip"], "priority" => $post["priority"], "action" => $post["action"]];
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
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
			$res = $this->curl("/security_groups/" . $security_group_id . "/rules", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("安全组规则创建成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("安全组规则创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组规则创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delSecurityGroup($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$security_group_id = input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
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
			$res = $this->curl("/security_groups/" . $security_group_id, [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("安全组删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("安全组删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delSecurityRule($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$security_group_id = input("post.group");
			$rule_id = input("post.id");
			if (empty($security_group_id) || empty($rule_id)) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$detail = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
			if (!empty($detail["data"]["user_id"])) {
				$data = $this->curl("/security_groups", ["list_type" => "all", "user" => $detail["data"]["user_id"]], 30, "GET");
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
			$rules = $this->curl("/security_groups/" . $security_group_id . "/rules", ["per_page" => 9999], 30, "GET");
			$arr = array_column($rules["data"]["data"], "id");
			if (!in_array($rule_id, $arr)) {
				$result["status"] = 400;
				$result["msg"] = "安全组策略错误";
				return $result;
			}
			$res = $this->curl("/security_group_rules/" . $rule_id, [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("安全组规则删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("安全组规则删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组规则删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function linkSecurityGroup($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$security_group_id = input("post.id");
			if (empty($security_group_id)) {
				$result["status"] = 400;
				$result["msg"] = "安全组ID错误";
				return $result;
			}
			$post_data["cloud"] = $product["dcimid"];
			$post_data["type"] = 1;
			$res = $this->curl("/security_groups/" . $security_group_id . "/links", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "应用成功";
			$description = sprintf("安全组应用成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "应用失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("安全组应用失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("安全组应用失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function addNatAcl($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$post_data = ["name" => input("post.name"), "ext_port" => input("post.ext_port", 0, "intval"), "int_port" => input("post.int_port", 0, "intval"), "protocol" => input("post.protocol", 0, "intval")];
			if (!input("post.protocol")) {
				$post_data["protocol"] = input("post.select-protocol", 0, "intval");
			}
			if (empty($post_data["ext_port"])) {
				unset($post_data["ext_port"]);
			}
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/nat_acl", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$nat_acl = $this->curl("/clouds/" . $product["dcimid"] . "/nat_acl", ["per_page" => 1], 30, "GET");
			if ($nat_acl["status"] == "success") {
				$protocol = ["", "tcp", "udp", "tcp,udp"];
				$description = sprintf("NAT转发创建成功,名称:%s,转发IP及端口:%s,内部端口:%d,协议:%s - Host ID:%d", $post_data["name"], $nat_acl["data"]["nat_host_ip"] . ":" . $nat_acl["data"]["data"][0]["ext_port"], $nat_acl["data"]["data"][0]["int_port"], $protocol[$nat_acl["data"]["data"][0]["protocol"]], $id);
			} else {
				$description = sprintf("NAT转发创建成功,名称:%s - Host ID:%d", $post_data["name"], $id);
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("NAT转发创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("NAT转发创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delNatAcl($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$acl_id = input("post.id", 0, "intval");
			$res = $this->curl("/nat_acl/" . $acl_id . "?hostid=" . $product["dcimid"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("NAT转发删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "删除失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("NAT转发删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("NAT转发删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function addNatWeb($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$post_data = ["domain" => input("post.domain"), "ext_port" => input("post.ext_port", 0, "intval"), "int_port" => input("post.int_port", 0, "intval")];
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/nat_web", $post_data, 30, "POST");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "创建成功";
			$description = sprintf("共享建站创建成功,域名:%s,外部端口:%d,内部端口:%d - Host ID:%d", $post_data["domain"], $post_data["ext_port"], $post_data["int_port"], $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "创建失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("共享建站创建失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("共享建站创建失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function delNatWeb($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$web_id = input("post.id", 0, "intval");
			$res = $this->curl("/nat_web/" . $web_id . "?hostid=" . $product["dcimid"], [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "删除成功";
			$description = sprintf("共享建站删除成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "删除失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("共享建站删除失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("共享建站删除失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function exitRescue($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/rescue", [], 30, "DELETE");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "退出救援系统发起成功";
			$description = sprintf("退出救援系统发起成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "退出失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("退出救援系统失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("退出救援系统失败 - Host ID:%d", $id);
			}
		}
		active_log_final($description, $product["uid"], 2, $id);
		return $result;
	}
	public function remoteInfo($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::project($query, "a", "b", ["api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$res = zjmfCurl($product["zjmf_api_id"], "/provision/custom/" . \intval($product["dcimid"]), input("post."));
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "操作失败";
				return $result;
			}
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			$res = $this->curl("/clouds/" . $product["dcimid"], [], 30, "GET");
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "获取成功";
			$result["data"] = ["rescue" => \intval($res["data"]["rescue"])];
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "获取失败";
		}
		return $result;
	}
	public function on($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/on");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "开机成功";
			$description = sprintf("开机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "开机失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("开机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("开机失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function off($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/off");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "关机成功";
			$description = sprintf("关机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "关机失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("关机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("关机失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function reboot($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/reboot");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起重启成功";
			$description = sprintf("发起重启成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "重启失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("重启失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("重启失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function hardOff($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/hardoff");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起硬关机成功";
			$description = sprintf("发起硬关机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬关机失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("硬关机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("硬关机失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function hardReboot($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/hard_reboot");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起硬重启成功";
			$description = sprintf("发起硬重启成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬重启失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("硬重启失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("硬重启失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function vnc($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.password")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/vnc");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = $res["msg"];
			$link_url = "";
			if (!empty($res["data"]["vnc_url_http"]) && !empty($res["data"]["vnc_url_https"])) {
				if (request()->scheme() == "https") {
					$result["url"] = $res["data"]["vnc_url_https"];
				} else {
					$result["url"] = $res["data"]["vnc_url_http"];
				}
				$result["out"] = true;
			} else {
				if (strpos($res["data"]["vnc_url"], "wss://") === 0 || strpos($res["data"]["vnc_url"], "ws://") === 0) {
					$link_url = $res["data"]["vnc_url"];
				} else {
					if (strpos($this->url, "https://") !== false) {
						$link_url = str_replace("https://", "wss://", $this->url);
					} else {
						$link_url = str_replace("http://", "ws://", $this->url);
					}
					$link_url = rtrim($link_url, "/");
					if (substr_count($link_url, "/") > 2) {
						$link_url = substr($link_url, 0, strrpos($link_url, "/"));
					}
					$link_url .= "/cloud_ws1?token=" . $res["data"]["token"];
				}
				if ($this->is_admin) {
					$result["url"] = request()->domain() . "/" . config("database.admin_application") . "/dcim/novnc?url=" . urlencode(base64_encode($link_url)) . "&password=" . $res["data"]["vnc_pass"] . "&host_token=" . urlencode(aesPasswordEncode(cmf_decrypt($product["password"])));
				} else {
					$result["url"] = request()->domain() . "/dcim/novnc?url=" . urlencode(base64_encode($link_url)) . "&password=" . $res["data"]["vnc_pass"] . "&host_token=" . urlencode(aesPasswordEncode(cmf_decrypt($product["password"])));
				}
				$result["out"] = false;
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
		}
		if ($this->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function reinstall($id, $os, $port = 0)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,a.reinstall_info")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$dcim_server = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $product["serverid"])->find();
		if (!$this->is_admin && $dcim_server["reinstall_times"] > 0) {
			$reinstall_info = json_decode($product["reinstall_info"], true);
			$num = $reinstall_info["num"] ?? 0;
			if (empty($reinstall_info) || strtotime("this week Monday") > strtotime($reinstall_info["date"])) {
				$num = 0;
			}
			if ($dcim_server["buy_times"] == 1) {
				$buy_times = get_buy_reinstall_times($product["uid"], $id);
			} else {
				$buy_times = 0;
			}
			if ($dcim_server["reinstall_times"] > 0 && $dcim_server["reinstall_times"] + $buy_times <= $num) {
				if ($dcim_server["buy_times"] > 0) {
					$result["status"] = 400;
					$result["msg"] = "可以购买重装次数";
					$result["price"] = $dcim_server["reinstall_price"];
				} else {
					$result["status"] = 400;
					$result["msg"] = "本周重装次数已达最大限额，请下周重试或联系技术支持";
				}
				return $result;
			}
		}
		$post_data["os"] = $os;
		if ($port > 0 && $port <= 65535) {
			$post_data["port"] = $port;
		}
		$post_data["format_data_disk"] = input("post.format_data_disk", 0, "intval");
		$system_disk_size_config_options = \App\Support\ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,b.option_name,b.option_type,c.option_name sub_option,b.upgrade")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $id)->whereLike("b.option_name", "system_disk_size|%")->find();
		if ($system_disk_size_config_options["option_type"] == 1 || $system_disk_size_config_options["option_type"] == 13) {
			$sub_option = explode("|", $system_disk_size_config_options["sub_option"])[0];
			if (strpos($sub_option, ",") !== false) {
				if (strpos($sub_option, "lin:") !== false && strpos($sub_option, "win:") !== false) {
					$sub_option = explode(",", $sub_option);
					foreach ($sub_option as $v) {
						if (strpos($v, "lin:") !== false) {
							$lin_size = \intval(str_replace("lin:", "", $v));
						} elseif (strpos($v, "win:") !== false) {
							$win_size = \intval(str_replace("win:", "", $v));
						}
					}
					$post_data["system_disk_size"] = [$win_size, $lin_size];
				} else {
					$sub_option = explode(",", $sub_option);
					$post_data["system_disk_size"] = \intval($sub_option[0]);
				}
			} else {
				$post_data["system_disk_size"] = \intval($sub_option);
			}
		} else {
			if ($system_disk_size_config_options["option_type"] == 14) {
				$post_data["system_disk_size"] = $system_disk_size_config_options["qty"];
			}
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/reinstall", $post_data, 20, "PUT");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "重装发起成功";
			if (!empty($res["data"]["password"]) && !empty($res["data"]["user"])) {
				$update = [];
				$update["password"] = cmf_encrypt($res["data"]["password"]);
				$update["username"] = $res["data"]["user"];
				if (!empty($post_data["port"])) {
					$update["port"] = $port;
				}
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
			}
			if (!$this->is_admin && $dcim_server["reinstall_times"] > 0) {
				$reinstall_info = json_decode($product["reinstall_info"], true);
				if (empty($reinstall_info)) {
					$d = ["num" => 1, "date" => date("Y-m-d")];
				} else {
					if (strtotime("this week Monday") > strtotime($reinstall_info["date"])) {
						$num = 1;
					} else {
						$num = $reinstall_info["num"] + 1;
					}
					$d = ["num" => $num, "date" => date("Y-m-d")];
				}
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["reinstall_info" => json_encode($d)]);
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "重装失败";
			if ($this->is_admin) {
				$result["msg"] .= "原因:" . $res["msg"];
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("重装系统发起失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] .= ",请确认是否有其他任务正在执行";
				$description = sprintf("重装系统发起失败 - Host ID:%d", $id);
			}
		}
		return $result;
	}
	public function sync($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,a.productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"], [], 20, "GET");
		$detail = $res["data"] ?? null;
		if (($res["status"] ?? null) === "success" && $this->validCloudDetail($detail)) {
			$limit = is_numeric($detail["traffic_quota"] ?? null) ? (float) $detail["traffic_quota"] : 0;
			$extra = is_numeric($detail["tmp_traffic"] ?? null) ? (float) $detail["tmp_traffic"] : 0;
			$update = [
				"dedicatedip" => $detail["mainip"] ?? "",
				"assignedips" => $this->cloudAddresses($detail),
				"username" => $detail["osuser"],
				"password" => cmf_encrypt($detail["rootpassword"]),
				"bwlimit" => $limit == 0 ? 0 : $limit + $extra,
				"domain" => $detail["hostname"],
			];
			$configoptions = \App\Support\ThinkDbBridge::name("product_config_links")->alias("a")->leftJoin("product_config_options b", "a.gid=b.gid")->where("a.pid", $product["productid"])->where("b.option_type", 5)->value("b.id");
			if (!empty($configoptions) && is_scalar($detail["system"] ?? null)) {
				$sub = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("id,config_id,option_name")->whereLike("option_name", $detail["system"] . "|%")->where("config_id", $configoptions)->find();
				if (!empty($sub)) {
					\App\Support\ThinkDbBridge::name("host_config_options")->where("relid", $id)->where("configid", $configoptions)->update(["optionid" => $sub["id"], "qty" => 0]);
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
			\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
			if (is_string($detail["panel_pass"] ?? null) && $detail["panel_pass"] !== "") {
				$this->savePanelPass($id, $product["productid"], $detail["panel_pass"]);
			}
			$result["status"] = 200;
			$result["msg"] = "同步成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		$this->curl_error = "";
		$res = $this->curl("/clouds/" . $params["dcimid"] . "/temp_traffic", ["traffic" => (int) $params["capacity"]], 30, "PUT");
		if (!is_array($res)) {
			return ["status" => "error", "msg" => "上游返回无效", "uncertain" => true];
		}
		if (($res["status"] ?? null) !== "success") {
			$httpCode = (int) ($res["http_code"] ?? $this->lastHttpCode);
			$res["uncertain"] = ($res["uncertain"] ?? false) || !empty($this->curl_error) || $httpCode === 408 || $httpCode >= 500;
			return $res;
		}
		$deliveryAccepted?->__invoke();

		try {
			$info = $this->curl("/net_info?host_id=" . $params["dcimid"], [], 30, "GET");
			if (($info["status"] ?? null) === "success") {
				$usage = $info["data"]["info"]["30_day"] ?? [];
				$meta = $info["data"]["meta"] ?? [];
				if (is_numeric($usage["float"] ?? null) && $usage["float"] < 100) {
					app(DcimFlowPacketRecovery::class)->resume($params, $this->is_admin);
				}
				$metric = [1 => "accept", 2 => "send", 3 => "total"][(int) ($meta["traffic_type"] ?? 0)] ?? null;
				$quota = $meta["traffic_quota"] ?? null;
				$temporary = $meta["tmp_traffic"] ?? 0;
				if (is_numeric($quota) && is_numeric($temporary) && $metric !== null && is_numeric($usage[$metric] ?? null)) {
					app(DcimFlowPacketRecovery::class)->updateUsage(
						$params, $quota == 0 ? 0 : (int) ($quota + $temporary), round($usage[$metric] / pow(1024, 3), 2)
					);
				}
			}
			$uid = \App\Support\ThinkDbBridge::name("host")->where("id", $params["hostid"])->value("uid");
			active_log_final(sprintf("流量包购买成功，已成功附加到产品。- Invoice ID:%d - Host ID:%d", $params["invoiceid"], $params["hostid"]), $uid, 2, $params["hostid"]);
		} catch (\Throwable $e) {
			report($e);
		}
		return $res;
	}
	public function getCloudStatus($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if (empty($product["serverid"]) || $this->error) {
			$result["status"] = 400;
			$result["msg"] = "不能执行该操作";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "不能执行该操作";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/status", [], 20, "GET");
		if ($res["status"] == "success") {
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
				$result["data"]["des"] = $res["data"]["task_name"] . "中";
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
			if ($this->is_admin) {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				$result["msg"] = $this->log_prefix_error . $result["msg"];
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
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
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
		$this->setUrl($product["serverid"]);
		if ($this->error) {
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
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/suspend", $post_data);
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "暂停成功";
		} else {
			$result["msg"] = $res["msg"];
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/status", [], 20, "GET");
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
			if ($this->is_admin && $result["status"] != 200) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function unsuspend($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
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
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/unsuspend");
		if (($res["status"] ?? null) === "success") {
			return ["status" => 200, "msg" => "解除暂停成功"];
		}
		$msg = is_string($res["msg"] ?? null) ? $res["msg"] : "解除暂停失败";
		$detail = $this->curl("/clouds/" . $product["dcimid"], [], 20, "GET");
		$status = $detail["data"]["status"] ?? null;
		if (($detail["status"] ?? null) === "success" && (in_array($status, ["on", "off"], true)
			|| ($status === "task" && ($detail["data"]["task"] ?? null) === "unsuspend"))) {
			return ["status" => 200, "msg" => "解除暂停成功"];
		}
		return ["status" => 400, "msg" => $this->is_admin ? $this->log_prefix_error . $msg : $msg];
	}
	public function terminate($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,a.productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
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
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"], [], 30, "DELETE");
		if ($res["status"] == "success" || $this->lastHttpCode == 404) {
			$this->savePanelPass($id, $product["productid"], "");
			$result["status"] = 200;
			$result["msg"] = "删除成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function moduleClientButton($id)
	{
		if (empty($id)) {
			return ["control" => [], "console" => []];
		}
		$button = ["control" => [["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "rescue_system", "name" => "救援系统"], ["type" => "custom", "func" => "exitRescue", "name" => "退出救援系统"]], "console" => [["type" => "default", "func" => "vnc", "name" => "VNC"]]];
		return $button;
	}
	public function execCustomButton($id, $func = "")
	{
		if (!in_array($func, ["resume", "exit_rescue"])) {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
			return $result;
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.domain,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($func == "resume") {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		} elseif ($func == "download_rdp") {
			if (empty($product["dcimid"])) {
				$result["status"] = 400;
				$result["msg"] = "下载失败";
				return $result;
			}
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				$result["msg"] = "下载失败";
				return $result;
			}
			$res = $this->curl("/clouds/" . $product["dcimid"] . "/download_rdp");
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "获取成功";
				$result["data"]["module_action"] = "download";
				$result["data"]["content"] = $res["origin"];
				$result["data"]["name"] = $product["domain"] ?: "remote.rdp";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($func == "exit_rescue") {
			$result = $this->exitRescue($id);
		} else {
			$result["status"] = 400;
			$result["msg"] = lang("NO_SUPPORT_FUNCTION");
		}
		if ($this->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function upgrade($id, $old, ?DcimUpgradeProgress $progress = null)
	{
		try {
			$progress ??= DcimUpgradeProgress::forHost((int) $id);
			$progress->guard();
			$params = (new \app\common\model\HostModel())->getProvisionParams($id);
			if (empty($params["dcimid"]) || empty($params["serverid"])) {
				throw DcimUpgradeException::rejected("数据获取失败");
			}
			$this->setUrl($params["serverid"]);
			if ($this->error) {
				throw DcimUpgradeException::rejected("接口错误");
			}
			$path = "/clouds/" . $params["dcimid"];
			if (!$progress->mutationsComplete()) {
				$plan = $progress->remembered("cloud_plan");
				$resuming = $plan !== null;
				if (!$resuming) {
					if (empty($params["configoptions_upgrade"])) {
						throw DcimUpgradeException::rejected("没有可配置升级项");
					}
					$detail = $this->readUpgradeCloud($progress, $path);
					$plan = $this->cloudUpgradePlan($id, $path, $params, $old["configoptions"] ?? [], $detail, $progress);
					$progress->remember("cloud_plan", $plan);
				}
				if (!$progress->remembered("cloud_config_complete", false)) {
					if ($plan["power"] !== null) {
						$this->confirmCloudOff($progress, $path, $plan["power"], $resuming);
					}
					$this->applyCloudUpgradePlan($progress, $path, $plan["steps"]);
					$progress->remember("cloud_config_complete", true);
				}
				if ($progress->accepted("cloud_power_off") && in_array($plan["power"], ["on", "wait_reboot", "paused"], true)) {
					$this->writeUpgradeCloud($progress, "power_on", $path . "/on", [], "POST");
				}
				$progress->markMutationsComplete();
			}

			$detail = $this->readUpgradeCloud($progress, $path);
			$this->syncCloudUpgrade($id, $params, $detail, $progress);
		} catch (DcimUpgradeException $error) {
			return $error->result();
		}

		try {
			active_log_final("魔方云产品升降级成功 - Host ID:" . $id, $params["uid"], 2, $id);
		} catch (\Throwable $error) {
			report($error);
		}
		return ["status" => "success"];
	}

	private function cloudUpgradePlan(int $id, string $path, array $params, array $old, array $detail, DcimUpgradeProgress $progress): array
	{
		$config = $params["configoptions"];
		$changed = $params["configoptions_upgrade"];
		$steps = [];
		$configuration = [];
		$requiresOff = false;
		if (isset($changed["cpu"]) && $changed["cpu"] != ($detail["cpu"] ?? null)) {
			$requiresOff = true;
			$configuration["cpu"] = $config["cpu"];
		}
		if (isset($changed["memory"])) {
			$memory = $this->cloudUpgradeMemory($id, $config["memory"]);
			if ($memory / 1024 != ($detail["memory"] ?? null) || $changed["memory"] != ($old["memory"] ?? null)) {
				$requiresOff = true;
				$configuration["memory"] = $memory;
			}
		}
		$bandwidth = [];
		if (isset($changed["bw"])) {
			$bandwidth = ["in_bw" => (int) ($config["in_bw"] ?? $config["bw"]), "out_bw" => (int) $config["bw"]];
		}
		if (isset($changed["in_bw"])) {
			$bandwidth["in_bw"] = (int) $config["in_bw"];
		}
		$configuration += $bandwidth;
		foreach (["flow_limit" => "traffic_quota", "backup_num" => "backup_num", "snap_num" => "snap_num"] as $option => $field) {
			if (isset($changed[$option])) {
				$configuration[$field] = $config[$option];
			}
		}
		if ($configuration) {
			$steps["configuration"] = [$path, $configuration, "PUT"];
		}
		if ($bandwidth) {
			$steps["bandwidth"] = [$path . "/bw", $configuration, "PUT"];
		}

		if (isset($changed["ip_num"]) && ($changed["ip_num"] != ($old["ip_num"] ?? null) || $changed["ip_num"] != ($detail["ip_num"] ?? null))) {
			if (!is_string($detail["network_type"] ?? null) || $detail["network_type"] === "") {
				throw DcimUpgradeException::rejected("无法确认云主机网络类型");
			}
			$requiresOff = $requiresOff || $detail["network_type"] === "normal";
			$steps["ipv4"] = [$path . "/ip", ["num" => $config["ip_num"], "ip_group" => $config["ip_group"] ?? null], "PUT"];
		}

		$diskSizeChanged = isset($changed["data_disk_size"]) && $changed["data_disk_size"] != ($old["data_disk_size"] ?? null);
		$ioChanges = [];
		foreach (["system", "data"] as $type) {
			$field = $type . "_disk_io_limit";
			if (isset($changed[$field]) && $changed[$field] != ($old[$field] ?? null) && !empty($config[$field])) {
				$ioChanges[$type] = $this->cloudUpgradeDiskIo($config[$field]);
				$requiresOff = true;
			}
		}
		$disks = $diskSizeChanged || $ioChanges ? $this->cloudUpgradeDisks($detail) : [];
		$dataDisks = array_values(array_filter($disks, static fn (array $disk): bool => $disk["type"] === "data"));
		$addingDisk = false;
		if ($diskSizeChanged) {
			$size = (int) explode(",", (string) $changed["data_disk_size"], 2)[0];
			if ($size <= 0) {
				throw DcimUpgradeException::rejected("数据盘容量无效");
			}
			if ($dataDisks) {
				$requiresOff = true;
				$steps["resize_disk"] = ["/disks/" . $dataDisks[0]["id"], ["size" => $size], "PUT"];
			} else {
				$storeId = $this->cloudUpgradeStore($id, $path, $disks, $progress);
				$steps["create_disk"] = [$path . "/disks", ["size" => $size, "store" => $storeId, "driver" => "virtio"], "POST"];
				$addingDisk = true;
			}
		}
		if (isset($changed["ipv6_num"]) && ($changed["ipv6_num"] != ($old["ipv6_num"] ?? null) || $changed["ipv6_num"] != ($detail["ipv6_num"] ?? null))) {
			$requiresOff = true;
			$steps["ipv6"] = [$path . "/ipv6", ["num" => $config["ipv6_num"]], "PUT"];
		}
		foreach ($ioChanges as $type => $limits) {
			$matching = array_filter($disks, static fn (array $disk): bool => $disk["type"] === $type);
			foreach ($matching as $disk) {
				$steps["disk_io_" . $disk["id"]] = ["/disks/" . $disk["id"], $limits, "PUT"];
				if ($type === "system") {
					break;
				}
			}
			if ($type === "data" && $addingDisk) {
				$steps["new_disk_io"] = [null, $limits, "PUT"];
			} elseif (!$matching) {
				throw DcimUpgradeException::rejected("未找到可设置 I/O 的云主机磁盘");
			}
		}
		$power = $requiresOff ? ($detail["status"] ?? "") : null;
		if ($requiresOff && !in_array($power, ["off", "on", "wait_reboot", "paused"], true)
			&& !($power === "task" && ($detail["task"] ?? null) === "off")) {
			throw DcimUpgradeException::rejected("无法确认云主机当前电源状态");
		}

		return ["steps" => $steps, "power" => $power];
	}

	private function cloudUpgradeMemory(int $id, mixed $value): int
	{
		$option = (new \app\common\model\HostModel())->getConfigOption($id, "memory");
		$type = (int) ($option["option_type"] ?? 0);
		$parts = explode(",", (string) ($option["sub_option_arr"][0] ?? ""), 2);
		$memory = (int) $value;
		if (in_array($type, [1, 8], true) && isset($parts[1])) {
			$memory = (int) $parts[0];
		} elseif (in_array($type, [9, 17], true)) {
			$memory = (int) $option["qty"];
		}
		if (in_array($type, [1, 8, 9, 17], true) && in_array(strtolower($parts[1] ?? ""), ["g", "gb"], true)) {
			$memory *= 1024;
		}

		return $memory;
	}

	private function cloudUpgradeDiskIo(mixed $value): array
	{
		$parts = array_pad(explode(",", (string) $value, 4), 4, 0);

		return array_combine(["read_bytes_sec", "write_bytes_sec", "read_iops_sec", "write_iops_sec"],
			array_map(static fn ($part): int => max(0, (int) $part), $parts));
	}

	private function cloudUpgradeStore(int $id, string $path, array $disks, DcimUpgradeProgress $progress): int
	{
		$option = (new \app\common\model\HostModel())->getConfigOption($id, "data_disk_size");
		$type = (int) ($option["option_type"] ?? 0);
		$parts = explode(",", (string) ($option["sub_option_arr"][0] ?? ""), 2);
		$store = match ($type) {
			1, 13 => (int) ($parts[1] ?? 0),
			14 => (int) $parts[0],
			default => 0,
		};
		foreach ($disks as $disk) {
			if ($store <= 0 && $disk["type"] === "system") {
				$store = (int) ($disk["store_id"] ?? 0);
			}
		}
		if ($store <= 0) {
			$stores = $this->readUpgradeCloud($progress, $path . "/stores");
			$store = self::cloudUpgradeId($stores[0]["id"] ?? null);
		}
		if ($store <= 0) {
			throw DcimUpgradeException::rejected("未找到云主机数据盘存储池");
		}

		return $store;
	}

	private function cloudUpgradeDisks(array $detail): array
	{
		if (!is_array($detail["disk"] ?? null)) {
			throw DcimUpgradeException::pendingSync("云主机磁盘详情无效，等待同步");
		}
		foreach ($detail["disk"] as $disk) {
			if (!is_array($disk) || !is_string($disk["type"] ?? null) || self::cloudUpgradeId($disk["id"] ?? null) === 0) {
				throw DcimUpgradeException::pendingSync("云主机磁盘详情无效，等待同步");
			}
		}

		return $detail["disk"];
	}

	private static function cloudUpgradeId(mixed $id): int
	{
		return is_int($id) || is_string($id) ? (int) filter_var($id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) : 0;
	}

	private function confirmCloudOff(DcimUpgradeProgress $progress, string $path, string $initialPower, bool $resuming): void
	{
		if (!$resuming && $initialPower === "off") {
			return;
		}
		if ($resuming) {
			$status = $this->readUpgradeCloud($progress, $path . "/status", 5)["status"] ?? null;
			if ($status === "off") {
				return;
			}
			if ($initialPower === "off") {
				throw DcimUpgradeException::pendingSync("云主机电源状态已变化，等待关机");
			}
		}
		if ($initialPower !== "task") {
			$power = $initialPower === "paused" ? "/hardoff" : "/off";
			$this->writeUpgradeCloud($progress, "power_off", $path . $power, [], "POST");
		}
		for ($attempt = 0; $attempt < 5; $attempt++) {
			$status = $this->readUpgradeCloud($progress, $path . "/status", 5)["status"] ?? null;
			if ($status === "off") {
				return;
			}
			if (!in_array($status, ["on", "paused", "wait_reboot", "task"], true)) {
				break;
			}
			if ($attempt < 4) {
				\Illuminate\Support\Sleep::for(2)->seconds();
			}
		}

		throw DcimUpgradeException::pendingSync("云主机关机状态待确认");
	}

	private function applyCloudUpgradePlan(DcimUpgradeProgress $progress, string $path, array $steps): void
	{
		$newDiskId = $progress->remembered("cloud_new_disk_id");
		foreach ($steps as $name => [$endpoint, $payload, $method]) {
			if ($name === "create_disk") {
				$receipt = $this->writeUpgradeCloud($progress, $name, $endpoint, $payload, $method,
					static fn (array $response): int => self::cloudUpgradeId(is_array($response["data"] ?? null) ? ($response["data"]["diskid"] ?? null) : null));
				$newDiskId = $receipt ?: $newDiskId;
				continue;
			}
			if ($name === "new_disk_io") {
				if (!$newDiskId) {
					$disks = $this->cloudUpgradeDisks($this->readUpgradeCloud($progress, $path));
					$newDisks = array_values(array_filter($disks, static fn (array $disk): bool => $disk["type"] === "data"));
					if (count($newDisks) !== 1) {
						throw DcimUpgradeException::pendingSync("云主机新增磁盘待同步");
					}
					$newDiskId = (int) $newDisks[0]["id"];
					$progress->remember("cloud_new_disk_id", $newDiskId);
				}
				$endpoint = "/disks/" . $newDiskId;
			}
			$this->writeUpgradeCloud($progress, $name, $endpoint, $payload, $method);
		}
	}

	private function readUpgradeCloud(DcimUpgradeProgress $progress, string $path, int $limit = 20): array
	{
		$progress->guard();
		$timeout = $this->cloudUpgradeTimeout($progress, $limit);
		try {
			$response = $this->curl($path, [], $timeout, "GET", false);
		} catch (\Throwable $error) {
			report($error);
			$response = null;
		}
		if (!is_array($response) || ($response["status"] ?? null) !== "success" || !is_array($response["data"] ?? null)) {
			throw DcimUpgradeException::pendingSync("无法读取云主机升级状态，等待同步");
		}

		return $response["data"];
	}

	private function writeUpgradeCloud(DcimUpgradeProgress $progress, string $name, string $path, array $payload, string $method, ?\Closure $receipt = null): mixed
	{
		$limit = $this->cloudUpgradeTimeout($progress, match ($name) {
			"configuration", "bandwidth" => 5,
			"power_off", "power_on" => 10,
			default => 20,
		});
		return $progress->run("cloud_" . $name, [$method, $path, $payload], function (int $timeout) use ($path, $payload, $method, $limit) {
			$this->lastHttpCode = 0;
			$this->curl_error = "";
			$response = $this->curl($path, $payload, min($limit, $timeout), $method, false);
			if (is_array($response)) {
				$body = $response["data"] ?? null;
				if (($response["status"] ?? null) === "success" && is_array($body)
					&& in_array($body["status"] ?? null, ["error", "fail", "failed"], true)) {
					$response["status"] = $body["status"];
					$response["msg"] = $body["msg"] ?? "";
				}
				if ($this->lastHttpCode > 0) {
					$response["http_code"] ??= $this->lastHttpCode;
				}
				if ($this->curl_error !== "" || (is_string($response["origin"] ?? null) && trim($response["origin"]) !== "" && !json_validate($response["origin"]))) {
					$response["uncertain"] = true;
					$response["status"] = "error";
				}
			}
			return $response;
		}, "status", $receipt);
	}

	private function cloudUpgradeTimeout(DcimUpgradeProgress $progress, int $limit): int
	{
		// curl() may fetch a fresh token first, with its own 30-second timeout.
		$timeout = $progress->remaining(30 + $limit) - 30;
		if ($timeout < 1) {
			throw DcimUpgradeException::pendingSync("云主机升级执行时间不足，等待续跑");
		}

		return $timeout;
	}

	private function syncCloudUpgrade(int $id, array $params, array $detail, DcimUpgradeProgress $progress): void
	{
		$quota = $detail["traffic_quota"] ?? 0;
		$temporary = $detail["tmp_traffic"] ?? 0;
		$panelPassword = $detail["panel_pass"] ?? "";
		if (!is_string($detail["mainip"] ?? null) || !is_array($detail["ip"] ?? null)
			|| (array_key_exists("ipv6", $detail) && !is_array($detail["ipv6"]))
			|| !is_numeric($quota) || !is_numeric($temporary)
			|| !is_finite((float) $quota + (float) $temporary) || !is_string($panelPassword)) {
			throw DcimUpgradeException::pendingSync("云主机地址或流量详情无效，等待同步");
		}
		foreach (["ip" => "ipaddress", "ipv6" => "ipv6"] as $list => $field) {
			foreach ($detail[$list] ?? [] as $address) {
				if (!is_array($address) || !is_string($address[$field] ?? null)) {
					throw DcimUpgradeException::pendingSync("云主机地址详情无效，等待同步");
				}
			}
		}

		$progress->sync(function () use ($id, $params, $detail, $quota, $temporary, $panelPassword): void {
			\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update([
				"dedicatedip" => $detail["mainip"],
				"assignedips" => $this->cloudAddresses($detail),
				"bwlimit" => $quota == 0 ? 0 : $quota + $temporary,
			]);
			if ($panelPassword !== "") {
				$this->savePanelPass($id, $params["productid"], $panelPassword);
			}
		});
	}
	public function chart($id, $host_id = 0)
	{
		if (empty($id)) {
			return [];
		}
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($host_id);
		if ($params["configoptions"]["type"] == "hyperv") {
			return [];
		}
		return [["title" => "CPU使用量", "type" => "cpu"], ["title" => "硬盘IO", "type" => "disk"], ["title" => "内存用量", "type" => "memory"], ["title" => "网卡", "type" => "flow"]];
	}
	public function getChartData($id, $get)
	{
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (empty($params["dcimid"])) {
			$result["status"] = "error";
			$result["msg"] = "数据获取失败";
			return $result;
		}
		$this->setUrl($params["serverid"]);
		$cloud = $this->curl("/clouds/" . $params["dcimid"], [], 15, "GET");
		if ($cloud["status"] == "error") {
			$result["status"] = "error";
			if ($this->is_admin) {
				$result["msg"] = $cloud["msg"] ?: "数据获取失败";
			} else {
				$result["msg"] = "数据获取失败";
			}
			return $result;
		}
		if ($get["type"] == "cpu") {
			$query = ["node_id" => $cloud["data"]["node_id"], "kvm" => $cloud["data"]["kvmid"], "type" => "kvm_info", "st" => $get["start"], "et" => $get["end"]];
			$res = $this->curl("/statistics", $query, 30, "GET");
			if ($res["status"] == "success") {
				$result["status"] = "success";
				$result["data"] = [];
				$result["data"]["unit"] = "%";
				$result["data"]["chart_type"] = "area";
				$result["data"]["label"] = ["CPU使用率(%)"];
				$result["data"]["list"] = [];
				foreach ($res["data"] as $v) {
					$result["data"]["list"][0][] = ["time" => date("Y-m-d H:i:s", strtotime($v[0])), "value" => round($v[1], 2)];
				}
			} else {
				$result["status"] = "error";
				$result["msg"] = "数据获取失败";
			}
		} elseif ($get["type"] == "disk") {
			$query = ["node_id" => $cloud["data"]["node_id"], "kvm" => $cloud["data"]["kvmid"], "dev_name" => $get["select"] ?: "vda", "type" => "disk_io", "st" => $get["start"], "et" => $get["end"]];
			$res = $this->curl("/statistics", $query, 30, "GET");
			if ($res["status"] == "success") {
				$result["status"] = "success";
				$result["data"] = [];
				$max = 0;
				foreach ($res["data"] as $v) {
					if ($max < $v[1]) {
						$max = $v[1];
					}
					if ($max < $v[2]) {
						$max = $v[2];
					}
				}
				$unit = ["B/s", "KB/s", "MB/s", "GB/s", "TB/s"];
				$i = 0;
				for ($i = 0; $i < count($unit); $i++) {
					if ($max < 1024) {
						break;
					}
					$max /= 1024;
				}
				$result["data"]["unit"] = $unit[$i];
				$result["data"]["chart_type"] = "line";
				$result["data"]["label"] = ["读取速度({$unit[$i]})", "写入速度({$unit[$i]})"];
				$result["data"]["list"] = [];
				$pow = pow(1024, $i);
				foreach ($res["data"] as $v) {
					$date = date("Y-m-d H:i:s", strtotime($v[0]));
					$result["data"]["list"][0][] = ["time" => $date, "value" => round($v[1] / $pow, 2)];
					$result["data"]["list"][1][] = ["time" => $date, "value" => round($v[2] / $pow, 2)];
				}
			} else {
				$result["status"] = "error";
				$result["msg"] = "数据获取失败";
			}
		} elseif ($get["type"] == "memory") {
			$query = ["node_id" => $cloud["data"]["node_id"], "kvm" => $cloud["data"]["kvmid"], "type" => "kvm_info", "st" => $get["start"], "et" => $get["end"]];
			$res = $this->curl("/statistics", $query, 30, "GET");
			if ($res["status"] == "success") {
				$result["status"] = "success";
				$result["data"] = [];
				$max = 0;
				foreach ($res["data"] as $v) {
					if ($max < $v[2]) {
						$max = $v[2];
					}
				}
				$unit = ["B", "KB", "MB", "GB", "TB"];
				$i = 0;
				for ($i = 0; $i < count($unit); $i++) {
					if ($max < 1024) {
						break;
					}
					$max /= 1024;
				}
				$result["data"]["unit"] = $unit[$i];
				$result["data"]["chart_type"] = "bar";
				$result["data"]["label"] = ["总量({$unit[$i]})", "已用({$unit[$i]})"];
				$result["data"]["list"] = [];
				$pow = pow(1024, $i);
				foreach ($res["data"] as $v) {
					$date = date("Y-m-d H:i:s", strtotime($v[0]));
					$result["data"]["list"][0][] = ["time" => $date, "value" => round($v[2] / $pow, 2)];
					$result["data"]["list"][1][] = ["time" => $date, "value" => round($v[3] / $pow, 2)];
				}
			} else {
				$result["status"] = "error";
				$result["msg"] = "数据获取失败";
			}
		} elseif ($get["type"] == "flow") {
			$query = ["node_id" => $cloud["data"]["node_id"], "kvm" => $cloud["data"]["kvmid"], "type" => "net_adapter", "kvm_ifname" => $cloud["data"]["kvmid"] . ".0", "st" => $get["start"], "et" => $get["end"]];
			$res = $this->curl("/statistics", $query, 30, "GET");
			if ($res["status"] == "success") {
				$result["status"] = "success";
				$result["data"] = [];
				$max = 0;
				foreach ($res["data"] as $v) {
					if ($max < $v[1]) {
						$max = $v[1];
					}
					if ($max < $v[2]) {
						$max = $v[2];
					}
				}
				$unit = ["bps", "Kbps", "Mbps", "Gbps", "Tbps"];
				$i = 0;
				for ($i = 0; $i < count($unit); $i++) {
					if ($max < 1024) {
						break;
					}
					$max /= 1024;
				}
				$result["data"]["unit"] = $unit[$i];
				$result["data"]["chart_type"] = "line";
				$result["data"]["label"] = ["进({$unit[$i]})", "出({$unit[$i]})"];
				$result["data"]["list"] = [];
				$pow = pow(1024, $i);
				foreach ($res["data"] as $v) {
					$date = date("Y-m-d H:i:s", strtotime($v[0]));
					$result["data"]["list"][0][] = ["time" => $date, "value" => round($v[1] / $pow, 2)];
					$result["data"]["list"][1][] = ["time" => $date, "value" => round($v[2] / $pow, 2)];
				}
			} else {
				$result["status"] = "error";
				$result["msg"] = "数据获取失败";
			}
		}
		return $result;
	}
	public function CrackPassword($id, $new_pass)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "重置成功";
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/password", ["password" => $new_pass], 30, "PUT");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起重置密码成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function moduleAdminButton($id)
	{
		$button = [["type" => "default", "func" => "create", "name" => "开通"], ["type" => "default", "func" => "suspend", "name" => "暂停"], ["type" => "default", "func" => "unsuspend", "name" => "解除暂停"], ["type" => "default", "func" => "terminate", "name" => "删除"], ["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "rescue_system", "name" => "救援系统"], ["type" => "custom", "func" => "exit_rescue", "name" => "退出救援系统"], ["type" => "default", "func" => "vnc", "name" => "VNC"], ["type" => "default", "func" => "sync", "name" => "拉取信息"]];
		if (!empty($id)) {
			array_shift($button);
		} else {
			$button = [array_shift($button)];
		}
		return $button;
	}
	public function managePanel($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$result["status"] = 200;
		$result["data"]["url"] = $this->url . "/#/cloudsHome?id=" . $product["dcimid"];
		return $result;
	}
	public function createAccount($hostid)
	{
		$host = HostUpstreamBinding::forHost((int) $hostid);
		$params = app(\App\Models\Host::class)->getProvisionParams($hostid);
		if (($host["type"] ?? null) === "dcimcloud" && $host["api_type"] === "normal" && $params) {
			$allocation = new DcimCreationAllocation((int) $hostid, $host);
			$pending = $allocation->pending();
			if ($pending !== null && !$allocation->resume($pending)) {
				return DcimCreationAllocation::conflict();
			}
			$cloudId = (int) ($pending->remote_id ?? $host["dcimid"]);
			$state = $pending === null ? $host["domainstatus"] : "Pending";
			if (($state !== "Pending" && $state !== "Active") || ($state === "Active" && $cloudId > 0)) {
				return ["status" => 400, "msg" => "产品状态不允许开通"];
			}
			$this->setUrl($host["serverid"]);
			if ($this->error || empty($host["serverid"])) {
				return ["status" => 400, "msg" => "该产品未选择接口"];
			}
			if ($cloudId > 0) {
				if ($pending === null && !$allocation->reserve()) {
					return DcimCreationAllocation::conflict();
				}
				return $this->finishCloudCreation($hostid, $params, $allocation, $cloudId);
			}
			$username = $params["user_info"]["email"] ?: $params["user_info"]["phonenumber"];
			$username = $this->user_prefix . $username;
			$user_data = ["username" => $username, "email" => $params["user_info"]["email"] ?: "", "status" => 1, "real_name" => $params["user_info"]["username"] ?: "", "password" => randStr(8)];
			if ($this->account_type == "agent") {
				$user_data["rid"] = \intval($params["configoptions"]["resource_package"]);
				if (empty($user_data["rid"])) {
					$result["status"] = 400;
					$result["msg"] = "资源包ID错误,创建用户需要配置资源包";
					if ($this->is_admin) {
						$result["msg"] = $this->log_prefix_error . $result["msg"];
					}
					return $result;
				}
			}
			$this->curl("/user", $user_data);
			$res = $this->curl("/user/check", ["username" => $username]);
			if (empty($res["data"]["id"])) {
				$result["status"] = 400;
				$result["msg"] = ($res["msg"] ?? "") ?: "魔方云用户创建失败";
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
				}
				return $result;
			}
			$post_data["area"] = $params["configoptions"]["area"];
			$post_data["node"] = $params["configoptions"]["node"];
			$post_data["os"] = $params["configoptions"]["os"];
			$post_data["cpu"] = $params["configoptions"]["cpu"];
			$post_data["memory"] = \intval($params["configoptions"]["memory"]);
			$post_data["node_group"] = $params["configoptions"]["node_group"];
			$post_data["ip_group"] = $params["configoptions"]["ip_group"];
			$post_data["node_priority"] = $params["configoptions"]["node_priority"];
			$post_data["nat_acl_limit"] = isset($params["configoptions"]["nat_acl_limit"]) ? $params["configoptions"]["nat_acl_limit"] : -1;
			$post_data["nat_web_limit"] = isset($params["configoptions"]["nat_web_limit"]) ? $params["configoptions"]["nat_web_limit"] : -1;
			if (isset($params["configoptions"]["advanced_cpu"])) {
				$post_data["advanced_cpu"] = intval($params["configoptions"]["advanced_cpu"]);
			}
			if (isset($params["configoptions"]["advanced_bw"])) {
				$post_data["advanced_bw"] = intval($params["configoptions"]["advanced_bw"]);
			}
			if ($params["configoptions"]["system_disk_size"] > 0) {
				$post_data["system_disk_size"] = $params["configoptions"]["system_disk_size"];
			}
			if ($params["configoptions"]["data_disk_size"] > 0) {
				$post_data["other_data_disk"] = [["size" => $params["configoptions"]["data_disk_size"]]];
			}
			$post_data["network_type"] = $params["configoptions"]["network_type"];
			if (!empty($params["configoptions"]["system_disk_io_limit"])) {
				$arr = explode(",", $params["configoptions"]["system_disk_io_limit"]);
				$post_data["system_read_bytes_sec"] = $arr[0] > 0 ? \intval($arr[0]) : 0;
				$post_data["system_write_bytes_sec"] = $arr[1] > 0 ? \intval($arr[1]) : 0;
				$post_data["system_read_iops_sec"] = $arr[2] > 0 ? \intval($arr[2]) : 0;
				$post_data["system_write_iops_sec"] = $arr[3] > 0 ? \intval($arr[3]) : 0;
			}
			if (!empty($params["configoptions"]["data_disk_io_limit"])) {
				$arr = explode(",", $params["configoptions"]["data_disk_io_limit"]);
				$post_data["data_read_bytes_sec"] = $arr[0] > 0 ? \intval($arr[0]) : 0;
				$post_data["data_write_bytes_sec"] = $arr[1] > 0 ? \intval($arr[1]) : 0;
				$post_data["data_read_iops_sec"] = $arr[2] > 0 ? \intval($arr[2]) : 0;
				$post_data["data_write_iops_sec"] = $arr[3] > 0 ? \intval($arr[3]) : 0;
			}
			if ($post_data["network_type"] == "vpc") {
				$vpc_data = ["user" => $res["data"]["id"], "sort" => "desc", "per_page" => 40, "page" => 1];
				if (!empty($post_data["node"])) {
					$vpc_data["node"] = $post_data["node"];
				} elseif (!empty($post_data["node_group"])) {
					$vpc_data["node_group"] = $post_data["node_group"];
				} else {
					$vpc_data["area"] = $post_data["area"];
				}
				$vpc_network = $this->curl("/vpc_networks", $vpc_data, 30, "GET");
				if (is_array($vpc_network["data"]["data"] ?? null) && !empty($vpc_network["data"]["data"][0]["id"])) {
					$vpc_network["data"]["data"] = array_filter($vpc_network["data"]["data"], function ($item) {
                        return count((array) ($item["host"] ?? [])) <= 250;
                    });
                    usort($vpc_network["data"]["data"], function ($a, $b) {
                        return count((array) ($a["host"] ?? [])) - count((array) ($b["host"] ?? []));
                    });
                    if (!empty($vpc_network["data"]["data"][0]["id"])) {
                        $post_data["vpc"] = $vpc_network["data"]["data"][0]["id"];
                    } else {
                        $post_data["vpc_name"] = "VPC-" . randStr(8);
                    }
				} else {
					$post_data["vpc_name"] = "VPC-" . randStr(8);
				}
			}
			$flow_way = isset($params["configoptions"]["flow_way"]) ? $params["configoptions"]["flow_way"] : "all";
			$traffic_type_arr = ["in" => 1, "out" => 2, "all" => 3];
			$post_data["traffic_type"] = $traffic_type_arr[$flow_way] ?? 3;
			$post_data["in_bw"] = \intval($params["configoptions"]["bw"]);
			$post_data["out_bw"] = \intval($params["configoptions"]["bw"]);
			if (isset($params["configoptions"]["in_bw"])) {
				$post_data["in_bw"] = \intval($params["configoptions"]["in_bw"]);
			}
			$post_data["ip_num"] = $params["configoptions"]["ip_num"];
			$post_data["traffic_quota"] = $params["configoptions"]["flow_limit"];
			$post_data["backup_num"] = isset($params["configoptions"]["backup_num"]) ? $params["configoptions"]["backup_num"] : -1;
			$post_data["snap_num"] = isset($params["configoptions"]["snap_num"]) ? $params["configoptions"]["snap_num"] : -1;
			$post_data["client"] = $res["data"]["id"];
			$post_data["hostname"] = $params["domain"];
			$post_data["rootpass"] = $params["password"];
			if (isset($params["configoptions"]["link_clone"])) {
				$post_data["link_clone"] = \intval($params["configoptions"]["link_clone"]);
			}
			if ($params["configoptions"]["traffic_bill_type"] == "last_30days") {
				$post_data["reset_flow_day"] = date("j");
			}
			$system_disk_size_config_options = \App\Support\ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,b.option_name,b.option_type,c.option_name sub_option,b.upgrade")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $hostid)->whereLike("b.option_name", "system_disk_size|%")->find();
			if (($system_disk_size_config_options["option_type"] ?? null) == 1 || ($system_disk_size_config_options["option_type"] ?? null) == 13) {
				$sub_option = explode("|", $system_disk_size_config_options["sub_option"])[0];
				if (strpos($sub_option, ",") !== false) {
					if (strpos($sub_option, "lin:") !== false && strpos($sub_option, "win:") !== false) {
						$sub_option = explode(",", $sub_option);
						foreach ($sub_option as $v) {
							if (strpos($v, "lin:") !== false) {
								$lin_size = \intval(str_replace("lin:", "", $v));
							} elseif (strpos($v, "win:") !== false) {
								$win_size = \intval(str_replace("win:", "", $v));
							} else {
								$post_data["store"] = \intval($v);
							}
						}
						if (stripos($params["os"], "win") !== false) {
							$post_data["system_disk_size"] = $win_size;
						} else {
							$post_data["system_disk_size"] = $lin_size;
						}
					} else {
						$sub_option = explode(",", $sub_option);
						$post_data["system_disk_size"] = \intval($sub_option[0]);
						$post_data["store"] = \intval($sub_option[1]);
					}
				}
			} else {
				if (($system_disk_size_config_options["option_type"] ?? null) == 14) {
					$sub_option = explode("|", $system_disk_size_config_options["sub_option"])[0];
					$post_data["store"] = \intval($sub_option);
				}
			}
			$data_disk_size_config_options = \App\Support\ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,b.option_name,b.option_type,c.option_name sub_option,b.upgrade")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $hostid)->whereLike("b.option_name", "data_disk_size|%")->find();
			if (($data_disk_size_config_options["option_type"] ?? null) == 1 || ($data_disk_size_config_options["option_type"] ?? null) == 13) {
				$sub_option = explode("|", $data_disk_size_config_options["sub_option"])[0];
				if (strpos($sub_option, ",") !== false) {
					$sub_option = explode(",", $sub_option);
					$post_data["other_data_disk"] = [["size" => \intval($sub_option[0]), "store" => \intval($sub_option[1])]];
				} else {
					$post_data["other_data_disk"] = [["size" => \intval($sub_option)]];
				}
			} else {
				if (($data_disk_size_config_options["option_type"] ?? null) == 14) {
					if (strpos($data_disk_size_config_options["sub_option"], "|") !== false) {
						$sub_option = explode("|", $data_disk_size_config_options["sub_option"])[0];
						if (!empty($sub_option) && !empty($params["configoptions"]["data_disk_size"])) {
							$post_data["other_data_disk"] = [["size" => \intval($params["configoptions"]["data_disk_size"]), "store" => \intval($sub_option)]];
						}
					} else {
						if (!empty($sub_option) && !empty($params["configoptions"]["data_disk_size"])) {
							$post_data["other_data_disk"] = [["size" => \intval($params["configoptions"]["data_disk_size"])]];
						}
					}
				}
			}
			if (empty($post_data["other_data_disk"][0]["store"])) {
				unset($post_data["other_data_disk"][0]["store"]);
			}
			$memory_config_options = \App\Support\ThinkDbBridge::name("host_config_options")->field("a.id,a.qty,b.option_name,b.option_type,c.option_name sub_option,b.upgrade")->alias("a")->leftJoin("product_config_options b", "a.configid=b.id")->leftJoin("product_config_options_sub c", "a.configid=c.config_id and a.optionid=c.id")->where("a.relid", $hostid)->whereLike("b.option_name", "memory|%")->find();
			if (($memory_config_options["option_type"] ?? null) == 1 || ($memory_config_options["option_type"] ?? null) == 8) {
				$sub_option = explode("|", $memory_config_options["sub_option"])[0];
				if (strpos($sub_option, ",") !== false) {
					$sub_option = explode(",", $sub_option);
					$unit = strtolower($sub_option[1]);
					$post_data["memory"] = \intval($sub_option[0]);
					if ($unit == "g" || $unit == "gb") {
						$post_data["memory"] *= 1024;
					}
				}
			} else {
				if (($memory_config_options["option_type"] ?? null) == 9 || ($memory_config_options["option_type"] ?? null) == 17) {
					$sub_option = explode("|", $memory_config_options["sub_option"])[0];
					$post_data["memory"] = $memory_config_options["qty"];
					if (strpos($sub_option, ",") !== false) {
						$sub_option = explode(",", $sub_option);
						$unit = strtolower($sub_option[1]);
						if ($unit == "g" || $unit == "gb") {
							$post_data["memory"] *= 1024;
						}
					}
				}
			}
			if (isset($params["configoptions"]["IP_MACBond"])) {
				$post_data["bind_mac"] = \intval($params["configoptions"]["IP_MACBond"]);
			}
			if (is_numeric(($params["configoptions"]["cpu_limit"] ?? null)) && ($params["configoptions"]["cpu_limit"] ?? null) >= 0 && ($params["configoptions"]["cpu_limit"] ?? null) <= 100) {
				$post_data["cpu_limit"] = \intval(($params["configoptions"]["cpu_limit"] ?? null));
			}
			$requestedPort = $this->requestedCloudPort($params);
			if ($requestedPort !== null) {
				$post_data["port"] = $requestedPort;
			}
			if (isset($params["configoptions"]["cpu_model"])) {
				$post_data["cpu_model"] = \intval($params["configoptions"]["cpu_model"]);
			}
			if ($this->account_type == "agent") {
				if (!empty($params["configoptions"]["resource_package"])) {
					$post_data["rid"] = \intval($params["configoptions"]["resource_package"]);
				}
			}
			$post_data["ipv6_num"] = isset($params["configoptions"]["ipv6_num"]) ? \intval($params["configoptions"]["ipv6_num"]) : 0;
			$post_data["type"] = $params["configoptions"]["type"];
			if (isset($params["configoptions"]["niccard"]) && in_array($params["configoptions"]["niccard"], [1, 2, 3])) {
				$post_data["niccard"] = $params["configoptions"]["niccard"];
			}
			if (!$allocation->reserve()) {
				return DcimCreationAllocation::conflict();
			}
			try {
				$this->curl_error = "";
				$res = $this->curl("/clouds", $post_data);
			} catch (\Throwable $e) {
				report($e);
				return DcimCreationAllocation::conflict();
			}
			if (!is_array($res)) {
				return DcimCreationAllocation::conflict();
			}
			if (($res["status"] ?? null) === "success") {
				$cloudId = DcimCreationAllocation::remoteId($res["data"]["id"] ?? null);
				if ($cloudId === 0 || !$allocation->accept($cloudId)) {
					return DcimCreationAllocation::conflict();
				}
				return $this->finishCloudCreation($hostid, $params, $allocation, $cloudId);
			}
			if (($res["status"] ?? null) !== "error" || $this->curl_error
				|| !DcimCreationAllocation::explicitRejection($res + ["http_code" => $this->lastHttpCode])) {
				return DcimCreationAllocation::conflict();
			}
			$allocation->reject();

			$msg = is_string($res["msg"] ?? null) && $res["msg"] !== "" ? $res["msg"] : "开通失败";
			if ($this->is_admin) {
				$msg = $this->log_prefix_error . $msg;
			}
			active_log_final(sprintf("开通失败,原因:%s - Host ID:%d", $msg, $hostid), $params["uid"], 2, $hostid);
			return ["status" => 400, "msg" => $msg];
		}
		return ["status" => 400, "msg" => "不支持的类型"];
	}

	private function finishCloudCreation($hostid, array $params, DcimCreationAllocation $allocation, int $cloudId): array
	{
		try {
			$response = $this->curl("/clouds/" . $cloudId, [], 20, "GET");
			$detail = $response["data"] ?? null;
			if (($response["status"] ?? null) !== "success" || !$this->validCloudDetail($detail)) {
				return ["status" => 406, "msg" => "云主机已分配，等待上游详情", "retryable" => true];
			}
			$update = [
				"domainstatus" => "Active",
				"dedicatedip" => $detail["mainip"] ?? "",
				"assignedips" => $this->cloudAddresses($detail),
				"domain" => $detail["hostname"],
				"username" => $detail["osuser"],
				"password" => cmf_encrypt($detail["rootpassword"]),
				"bwlimit" => is_numeric($detail["traffic_quota"] ?? null) ? (float) $detail["traffic_quota"] : 0,
			];
			$requestedPort = $this->requestedCloudPort($params);
			if (!empty($requestedPort) && is_numeric($detail["port"] ?? null) && $detail["port"] > 0) {
				$update["port"] = (int) $detail["port"];
			}
			$panelPassword = $detail["panel_pass"] ?? null;
			$updated = $allocation->activate($cloudId, $update, is_string($panelPassword) && $panelPassword !== ""
				? fn () => $this->savePanelPass($hostid, $params["productid"], $panelPassword) : null);
		} catch (\Throwable $e) {
			report($e);
			return ["status" => 406, "msg" => "云主机已分配，等待同步详情", "retryable" => true];
		}
		if (!$updated) {
			return DcimCreationAllocation::conflict();
		}
		active_log_final(sprintf("开通成功 - Host ID:%d", $hostid), $params["uid"], 2, $hostid);
		return ["status" => 200, "msg" => "开通成功"];
	}

	private function validCloudDetail(mixed $detail): bool
	{
		return is_array($detail)
			&& is_string($detail["hostname"] ?? null)
			&& is_string($detail["osuser"] ?? null) && is_string($detail["rootpassword"] ?? null)
			&& is_string($detail["mainip"] ?? "")
			&& is_array($detail["ip"] ?? []) && is_array($detail["ipv6"] ?? []);
	}

	private function requestedCloudPort(array $params): mixed
	{
		foreach ([$params["configoptions"]["port"] ?? null, $params["customfields"]["port"] ?? null, $params["customfields"]["端口"] ?? null] as $port) {
			if (is_numeric($port) || $port === "auto") {
				return $port;
			}
		}
		return null;
	}

	private function cloudAddresses(array $detail): string
	{
		$addresses = [];
		foreach ($detail["ip"] ?? [] as $record) {
			if (!is_array($record)) {
				continue;
			}
			$address = $record["ipaddress"] ?? null;
			if (!is_string($address) || $address === ($detail["mainip"] ?? "")) {
				continue;
			}
			$remark = $record["remark"] ?? "";
			if (($detail["client_show_ip_remark"] ?? 0) == 1 && is_string($remark) && $remark !== "") {
				$address .= "(" . str_replace(",", "，", $remark) . ")";
			}
			$addresses[] = $address;
		}
		foreach ($detail["ipv6"] ?? [] as $record) {
			if (!is_array($record)) {
				continue;
			}
			$address = $record["ipv6"] ?? null;
			if (is_string($address) && $address !== ($detail["mainip"] ?? "")) {
				$addresses[] = $address;
			}
		}
		return implode(",", $addresses);
	}
	public function getTrafficUsage($id, $start, $end)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "云主机ID错误";
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$get = ["type" => 2, "start_time" => strtotime($start . " 00:00:00") . "000", "end_time" => strtotime($end . " 23:59:59") . "000", "unit" => "GB"];
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/flow_data", $get, 30, "GET");
		if ($res["status"] == "success") {
			$data = [];
			foreach ($res["data"]["data"] as $v) {
				$data[] = ["time" => $v["time"], "in" => $v["in"], "out" => $v["out"]];
			}
			$result["status"] = 200;
			$result["data"] = $data;
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"];
		}
		return $result;
	}
	public function savePanelPass($hostid, $pid, $password)
	{
		$is_dcim = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->where("type", "dcimcloud")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$customid = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")->where("relid", $pid)->where("fieldname='面板管理密码' OR fieldname='panel_passwd'")->value("id");
		if (empty($customid) && !empty($password)) {
			$customfields = ["type" => "product", "relid" => $pid, "fieldname" => "面板管理密码", "fieldtype" => "password", "adminonly" => 1, "create_time" => time()];
			$customid = \App\Support\ThinkDbBridge::name("customfields")->insertGetId($customfields);
		}
		if (!empty($customid)) {
			$exist = \App\Support\ThinkDbBridge::name("customfieldsvalues")->where("fieldid", $customid)->where("relid", $hostid)->find();
			if (empty($exist)) {
				$data = ["fieldid" => $customid, "relid" => $hostid, "value" => $password, "create_time" => time()];
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->insert($data);
			} else {
				\App\Support\ThinkDbBridge::name("customfieldsvalues")->where("id", $exist["id"])->update(["value" => $password]);
			}
		}
		return true;
	}
	public function resetFlow($hostid, $dcimid, $nextduedate = 0, $domainstatus = "")
	{
		$res = $this->curl("/clouds/" . $dcimid . "/reset_traffic");
		if ($res["status"] == "success") {
			$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
			$update = [];
			if (isset($res["data"]["traffic_quota"])) {
				$update["bwlimit"] = \intval($res["data"]["traffic_quota"]);
			}
			$update["bwusage"] = 0;
			$update["lastupdate"] = time();
			\App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->update($update);
			$suspendreason = \App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->value("suspendreason");
			$suspendreason_type = explode("-", $suspendreason)[0];
			if ($domainstatus == "Suspended" && ($nextduedate == 0 || date("Ymd") < date("Ymd", $nextduedate)) && $suspendreason_type == "flow") {
				$host = new Host();
				$host->is_admin = $this->is_admin;
				$result = $host->unsuspend($hostid);
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hostid;
				$data_i["active_type_param"] = [$hostid, 0, "", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 同步流量后 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 3);
					}
				} else {
					$data_i["description"] = " 同步流量后 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 3);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 3);
					}
				}
			}
			$res_data["status"] = 200;
			$res_data["msg"] = "流量重置成功";
		} else {
			if ($this->lastHttpCode == 404) {
				$this->curl("/clouds/" . $dcimid, ["tmp_traffic" => 0], 2, "PUT");
				$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
				$res_data["status"] = 200;
				$res_data["msg"] = "流量重置成功";
			} else {
				$description = sprintf("流量清零失败,原因:%s - Host ID:%d", $res["msg"], $hostid);
				$res_data["status"] = 400;
				$res_data["msg"] = $res["msg"];
			}
		}
		$reshost = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hostid)->find();
		active_log_final($description, $reshost["uid"], 2, $hostid);
		return $res_data;
	}
	public function updateResetFlowDay($hostid)
	{
		$traffic_bill_type = (new \app\common\model\HostModel())->getConfigOption($hostid, "traffic_bill_type");
		if (empty($traffic_bill_type)) {
			return false;
		}
		$dcimid = $this->setUrlByHost($hostid);
		if (empty($dcimid)) {
			return false;
		}
		$traffic_bill_type = $traffic_bill_type["sub_option_arr"][0];
		$res = $this->curl("/clouds/" . $dcimid, [], 20, "GET");
		$detail = $res["data"];
		if ($res["status"] == "success" && isset($detail["reset_flow_day"])) {
			if ($traffic_bill_type == "last_30days") {
				$reset_flow_day = date("j", strtotime($detail["create_time"]));
			} else {
				$reset_flow_day = 1;
			}
			if ($reset_flow_day != $detail["reset_flow_day"]) {
				$this->curl("/clouds/" . $dcimid, ["reset_flow_day" => $reset_flow_day], 5, "PUT");
			}
		}
		return true;
	}
	public function rescue($id, $system, $temp_pass)
	{
		if (!in_array($system, [1, 2])) {
			$result["status"] = 400;
			$result["msg"] = "救援系统类型错误";
			return $result;
		}
		if (empty($temp_pass)) {
			$result["status"] = 400;
			$result["msg"] = "请输入临时密码";
			return $result;
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcimcloud");
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 200;
			$result["msg"] = "救援成功";
			return $result;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->curl("/clouds/" . $product["dcimid"] . "/rescue", ["type" => $system, "temp_pass" => $temp_pass], 30, "POST");
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["msg"] = "发起救援系统成功";
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $res["msg"];
			} else {
				$result["msg"] = "发起救援系统失败";
			}
		}
		return $result;
	}
	public function curl($action = "", $data = [], $timeout = 30, $request = "POST", $relogin = true)
	{
		$this->lastHttpCode = 0;
		$access_token = $this->login();
		if (!$access_token) {
			return $this->supplierFailureForClient(["status" => "error", "msg" => $this->link_error_msg], $action);
		}
		$header = ["access-token: " . $access_token];
		$res = $this->basecurl($action, $data, $timeout, $request, $header);
		$this->lastHttpCode = isset($res["http_code"]) ? intval($res["http_code"]) : 0;
		if ($relogin && isset($res["status"]) && $res["status"] == "error" && $this->lastHttpCode == 401) {
			$access_token = $this->login(true);
			if (!$access_token) {
				return $this->supplierFailureForClient(["status" => "error", "msg" => $this->link_error_msg], $action);
			}
			$header = ["access-token: " . $access_token];
			$res = $this->basecurl($action, $data, $timeout, $request, $header);
			$this->lastHttpCode = isset($res["http_code"]) ? intval($res["http_code"]) : 0;
		}
		if (!isset($res["status"]) || $res["status"] !== "success") {
			return $this->supplierFailureForClient($res, $action);
		}
		return $res;
	}
	public function login($force = false)
	{
		$key = "dcim_cloud_token_" . $this->serverid;
		$access_token = \think\facade\Cache::get($key);
		if (empty($access_token) || $force) {
			$post_data["username"] = $this->username;
			$post_data["password"] = $this->password;
			if ($this->account_type == "agent") {
				$res = $this->basecurl("/token", $post_data);
			} else {
				$res = $this->basecurl("/login?a=a", $post_data);
			}
			if ($res["status"] == "success") {
				if ($this->account_type == "agent") {
					$access_token = $res["data"]["token"];
				} else {
					$access_token = $res["origin"];
				}
				\think\facade\Cache::set($key, $access_token, 21600);
			} else {
				\think\facade\Cache::delete($key);
				if ($res["http_code"] == 404) {
					$this->link_error_msg = "无法连接魔方云管理系统，请检查魔方云访问地址是否填写正确";
				} else {
					$this->link_error_msg = $res["msg"];
				}
				return false;
			}
		}
		return trim($access_token, "\"");
	}
	public function basecurl($action = "", $data = [], $timeout = 30, $request = "POST", $header = [])
	{
		if ($this->account_type == "agent") {
			$url = $this->url . "/index.php?path=" . ltrim($action, "/");
		} else {
			$url = $this->url . "/v1" . $action;
		}
		$curl = curl_init();
		if ($request == "GET") {
			$s = "";
			if (!empty($data)) {
				foreach ($data as $k => $v) {
					$s .= $k . "=" . urlencode($v) . "&";
				}
			}
			if ($s) {
				$s = "?" . trim($s, "&");
			}
			curl_setopt($curl, CURLOPT_URL, $url . $s);
		} else {
			curl_setopt($curl, CURLOPT_URL, $url);
		}
		curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		curl_setopt($curl, CURLOPT_USERAGENT, "WHMCS");
		curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		curl_setopt($curl, CURLOPT_HEADER, 0);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		if (strtoupper($request) == "GET") {
			curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($curl, CURLOPT_HTTPGET, 1);
		}
		if (strtoupper($request) == "POST") {
			curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($curl, CURLOPT_POST, 1);
			if (is_array($data)) {
				curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
			} else {
				curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
			}
		}
		if (strtoupper($request) == "PUT" || strtoupper($request) == "DELETE") {
			curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			curl_setopt($curl, CURLOPT_CUSTOMREQUEST, strtoupper($request));
			if (is_array($data)) {
				curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
			} else {
				curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
			}
		}
		if (!empty($header)) {
			curl_setopt($curl, CURLOPT_HTTPHEADER, $header);
		}
		$content = curl_exec($curl);
		$error = curl_error($curl);
		if (!empty($error)) {
			$this->curl_error = $error;
			return ["status" => "error", "msg" => "CURL ERROR:" . $error];
		}
		$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		$res = json_decode($content, true);
		if (isset($res["error"])) {
			if ($http_code == 401) {
				$key = "dcim_cloud_token_" . $this->serverid;
				\think\facade\Cache::delete($key);
			}
			return ["status" => "error", "msg" => $res["error"], "http_code" => $http_code];
		} else {
			if ($http_code >= 200 && $http_code < 300) {
				return ["status" => "success", "data" => $res, "origin" => $content];
			} else {
				return ["status" => "error", "msg" => "请求失败,HTTP状态码:" . $http_code, "http_code" => $http_code];
			}
		}
	}
}
