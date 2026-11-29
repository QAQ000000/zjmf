<?php

namespace App\Services\Logic;

class Dcim
{
	public $url = "";
	public $username = "";
	public $password = "";
	public $error = false;
	public $link_error_msg = "";
	public $curl_error = "";
	public $is_admin = false;
	private $dir = CMF_ROOT . "public/vendor/dcim";
	public $user_prefix = "";
	public $log_prefix_error = "DCIM模块错误:";
	public function __construct($serverid = 0)
	{
		if (!empty($serverid)) {
			$this->setUrl($serverid);
		}
	}
	public function init($server_info = [])
	{
		if (empty($server_info)) {
			$this->error = true;
		} else {
			$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
			$url = $protocol . $server_info["hostname"];
			if (!empty($server_info["port"])) {
				$url .= ":" . $server_info["port"];
			}
			$this->url = $url;
			$this->username = $server_info["username"];
			$this->password = aesPasswordDecode($server_info["password"]);
			$this->error = false;
			$this->formatAccesshash($server_info["accesshash"]);
		}
		return $this;
	}
	public function setUrl($serverid)
	{
		if (!empty($serverid)) {
			$server_info = \App\Support\ThinkDbBridge::name("servers")->field("id,hostname,username,password,secure,port,accesshash")->where("id", $serverid)->where("server_type", "dcim")->find();
			if (empty($server_info)) {
				$this->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->url = $url;
				$this->username = $server_info["username"];
				$this->password = aesPasswordDecode($server_info["password"]);
				$this->error = false;
				$this->formatAccesshash($server_info["accesshash"]);
			}
		} else {
			$this->error = true;
		}
	}
	public function setUrlByHost($hostid)
	{
		if (!empty($hostid)) {
			$server_info = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("b.id,b.hostname,b.username,b.password,b.secure,b.port,b.accesshash")->leftJoin("servers b", "a.serverid=b.id")->where("a.id", $hostid)->where("b.server_type", "dcim")->find();
			if (empty($server_info)) {
				$this->error = true;
			} else {
				$protocol = $server_info["secure"] == 1 ? "https://" : "http://";
				$url = $protocol . $server_info["hostname"];
				if (!empty($server_info["port"])) {
					$url .= ":" . $server_info["port"];
				}
				$this->url = $url;
				$this->username = $server_info["username"];
				$this->password = aesPasswordDecode($server_info["password"]);
				$this->error = false;
				$this->formatAccesshash($server_info["accesshash"]);
			}
		} else {
			$this->error = true;
		}
	}
	public function formatAccesshash($accesshash)
	{
		$accesshash = trim($accesshash ?? '');
		if (!empty($accesshash)) {
			$accesshash = explode(":", trim($accesshash));
			unset($accesshash[0]);
			$this->user_prefix = trim(implode("", $accesshash));
		}
		return $this->user_prefix;
	}
	public function testLink()
	{
		$result = $this->post("getHouse", [], 5);
		if ($result["status"] == "error") {
			$this->link_error_msg = $result["msg"];
			return false;
		} else {
			return true;
		}
	}
	public function getIpsGroup()
	{
		$data = $this->post("getIpsGroup", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getSaleGroup()
	{
		$data = $this->post("getSaleGroup", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getArea()
	{
		$data = $this->post("getArea", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getFormatOs()
	{
		$res = $this->post("getAllMirrorOs", [], 20);
		$data = [];
		if ($res["status"] == "success") {
			$svg = [1 => "Windows", 2 => "CentOS", 3 => "Ubuntu", 4 => "Debian", 5 => "ESXi", 6 => "XenServer", 7 => "FreeBSD", 8 => "Fedora", 9 => "其他"];
			$data = [];
			$os_group = array_column($res["data"]["group"], "svg", "id");
			$os_name = array_column($res["data"]["group"], "name", "id");
			foreach ($res["data"]["os"] as $v) {
				$data[] = $v["id"] . "|" . ($svg[$os_group[$v["group_id"]]] ?? $os_name[$v["group_id"]]) . "^" . $v["name"];
			}
		}
		return $data;
	}
	public function on($id, $log = true)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id as productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/on", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = whmcsCurlPost($id, "on");
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "开机失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiOn", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/boot");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "开机成功";
			$description = sprintf("开机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "开机失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("开机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "开机失败";
				$description = sprintf("开机失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function off($id, $log = true)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id as productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/off", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = whmcsCurlPost($id, "off");
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "关机失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiOff", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/shutdown");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "关机成功";
			$description = sprintf("关机成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "关机失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("关机失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "关机失败";
				$description = sprintf("关机失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function reboot($id, $log = true)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id as productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/reboot", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = whmcsCurlPost($id, "reboot");
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "重启失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiReboot", $post_data);
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/reboot");
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200 || $res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "重启成功";
			$description = sprintf("重启成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "重启失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("重启失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "重启失败";
				$description = sprintf("重启失败 - Host ID:%d", $id);
			}
		}
		if ($log) {
			active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		}
		return $result;
	}
	public function traffic($id, $params = [], ?int $expectedUid = null)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($product["api_type"] == "zjmf_api") {
			$params["id"] = $product["dcimid"];
			$params["is_api"] = 1;
			$result = zjmfCurl($product["zjmf_api_id"], "/dcim/traffic", $params);
		} elseif ($product["api_type"] == "whmcs") {
			$whmcs_post = ["switch_id" => $params["switch_id"], "port_name" => $params["port_name"], "start_time" => $params["start_time"], "end_time" => $params["end_time"]];
			$res = whmcsCurlPost($id, "traffic", $whmcs_post);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["data"]["unit"] = $res["y_unit"];
				$result["data"]["traffic"] = [];
				foreach ($res["in"] as $k => $v) {
					$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "in"];
				}
				foreach ($res["out"] as $k => $v) {
					$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "out"];
				}
			} else {
				if ($res["nosupport"] == "nosupport") {
					$result["status"] = 400;
					$result["msg"] = "不支持流量图";
					$result["data"]["support"] = false;
				} else {
					$result["status"] = 400;
					$result["msg"] = "获取失败";
					$result["data"]["support"] = true;
				}
			}
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "流量图获取失败";
				}
				return $result;
			}
			if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$post_data["reverse"] = 1;
				$post_data["start_time"] = $params["start_time"];
				$post_data["end_time"] = $params["end_time"];
				$post_data["port_name"] = $params["port_name"];
				$post_data["switch_id"] = $params["switch_id"];
				$post_data["type"] = $params["type"] ?? "";
				if ($post_data["type"] == "server") {
					$post_data["switch_id"] = $product["dcimid"];
				}
				$res = $this->post("traffic", $post_data);
				if ($res["status"] == "success") {
					$result["status"] = 200;
					$result["data"]["unit"] = $res["y_unit"];
					$result["data"]["traffic"] = [];
					foreach ($res["in"] as $k => $v) {
						$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "in"];
					}
					foreach ($res["out"] as $k => $v) {
						$result["data"]["traffic"][] = ["time" => $k, "value" => round($v, 2), "type" => "out"];
					}
				} else {
					if ($res["nosupport"] == "nosupport") {
						$result["status"] = 400;
						$result["msg"] = "不支持流量图";
						$result["data"]["support"] = false;
					} else {
						$result["status"] = 400;
						$result["msg"] = "获取失败";
						$result["data"]["support"] = true;
					}
				}
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
			}
		}
		return $result;
	}
	public function kvm($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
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
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/kvm", $post_data);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "获取kvm失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiKvm", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success") {
			$data = $this->curl_get($res["url"]);
			$url_parts = explode("/", $res["url"]);
			$name = array_pop($url_parts);
			$save_path = UPLOAD_PATH . "common/default/" . $name;
			file_put_contents($save_path, $data);
			$result["status"] = 200;
			$result["name"] = str_replace(".jnlp", "", $name);
			$result["token"] = aesPasswordEncode(time() . "|zjmf");
			$result["data"]["content"] = $data;
			$description = sprintf("获取kvm成功 - Host ID:%d", $id);
		} elseif ($res["status"] == 200) {
			$name = trim($res["name"], "./");
			$save_path = UPLOAD_PATH . "common/default/" . $name . ".jnlp";
			file_put_contents($save_path, $res["data"]["content"]);
			$result["status"] = 200;
			$result["name"] = $name;
			$result["token"] = aesPasswordEncode(time() . "|zjmf");
			$result["data"]["content"] = $res["data"]["content"];
			$description = sprintf("获取kvm成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "下载java失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("获取kvm失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("获取kvm失败 - Host ID:%d", $id);
			}
		}
		active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function ikvm($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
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
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/ikvm", $post_data);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "获取ikvm失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiIkvm", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success") {
			$data = $this->curl_get($res["url"]);
			$url_parts = explode("/", $res["url"]);
			$name = array_pop($url_parts);
			$save_path = UPLOAD_PATH . "common/default/" . $name;
			file_put_contents($save_path, $data);
			$result["status"] = 200;
			$result["name"] = str_replace(".jnlp", "", $name);
			$result["data"]["content"] = $data;
			$result["token"] = aesPasswordEncode(time() . "|zjmf");
			$description = sprintf("获取ikvm成功 - Host ID:%d", $id);
		} elseif ($res["status"] == 200) {
			$name = trim($res["name"], "./");
			$save_path = UPLOAD_PATH . "common/default/" . $name . ".jnlp";
			file_put_contents($save_path, $res["data"]["content"]);
			$result["status"] = 200;
			$result["name"] = $name;
			$result["data"]["content"] = $res["data"]["content"];
			$result["token"] = aesPasswordEncode(time() . "|zjmf");
			$description = sprintf("获取ikvm成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "下载java失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("获取ikvm失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$description = sprintf("获取ikvm失败 - Host ID:%d", $id);
			}
		}
		active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function bmc($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id as productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			$post_data["id"] = $product["dcimid"];
			$post_data["is_api"] = 1;
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/bmc", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = whmcsCurlPost($id, "bmc");
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "重置BMC失败";
				}
				return $result;
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiMcresetcold", $post_data);
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
				return $result;
			}
		}
		if ($res["status"] == "success" || $res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "重置成功";
			$description = sprintf("重置BMC成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "重置BMC失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("重置BMC失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "重置BMC失败";
				$description = sprintf("重置BMC失败 - Host ID:%d", $id);
			}
		}
		active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function novnc($id, $restart = false, $is_common = false, ?int $expectedUid = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api", "whmcs"], true)) {
			return $this->consoleError(lang("ID_ERROR"));
		}
		$remoteId = $host["dcimid"];
		if ($host["api_type"] === "whmcs") {
			$remoteId = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")
				->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")
				->where("b.relid", $host["productid"])->where("b.fieldname", "hostid")->value("value");
		}
		if (empty($remoteId)) {
			return $this->consoleError("服务器ID错误");
		}
		if ($host["api_type"] === "normal") {
			$this->setUrl($host["serverid"]);
			if ($this->error) {
				return $this->consoleError($this->is_admin ? "该产品未选择接口" : "vnc启动失败");
			}
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return $this->consoleError(lang("ID_ERROR"));
		}

		if ($host["api_type"] === "zjmf_api") {
			$result = HostDriverDispatcher::remote($host, "/dcim/novnc", ["id" => $remoteId, "is_api" => 1]);
			if (!$is_common && HostDriverDispatcher::succeeded($result) && !empty($result["data"]["url"])) {
				$result["data"]["host_token"] = DcimConsole::hostToken($host["password"]);
			}
			return $result;
		}
		if ($host["api_type"] === "whmcs") {
			return $this->whmcsConsole($id, $host, $is_common);
		}
		return match ($host["config_option1"]) {
			"rent" => $this->rentalConsole($id, $host, $restart, $is_common),
			"bms" => $this->bmsConsole($host, $is_common),
			default => $this->consoleError("产品为机柜租用，不支持该操作"),
		};
	}

	private function rentalConsole($id, array $host, bool $restart, bool $common): array
	{
		$response = $this->post($restart ? "ipmiVncRestart" : "ipmiVnc", ["id" => $host["dcimid"], "hostid" => $id]);
		if (($response["status"] ?? null) !== "success" || !is_string($response["pass"] ?? null)
			|| !is_scalar($response["house_id"] ?? null) || !is_scalar($response["token"] ?? null)) {
			return $this->consoleError($this->is_admin ? ($response["msg"] ?? "") ?: "novnc启动失败" : "novnc启动失败");
		}
		$socket = DcimConsole::socketBase($this->url)."/websockify_".$response["house_id"]."?token=".$response["token"];
		$result = ["status" => 200, "msg" => $response["msg"] ?? ""];
		if ($common) {
			return $result + ["pass" => $response["pass"], "url" => DcimConsole::pageUrl(
				$socket, $response["pass"], $host["password"], $this->is_admin, ["id" => $id, "type" => "dcim"]
			)];
		}

		return $result + ["data" => [
			"password" => $response["pass"], "url" => urlencode(base64_encode($socket)),
			"host_token" => DcimConsole::hostToken($host["password"]),
		]];
	}

	private function bmsConsole(array $host, bool $common): array
	{
		$response = $this->bmsCurl("/bms/source/".$host["dcimid"]."/vnc");
		$socket = $response["url"] ?? null;
		if (!in_array($response["code"] ?? null, [200, "200"], true) || !is_string($socket) || $socket === "") {
			return $this->consoleError(($response["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = is_string($response["vnc_pass"] ?? null) ? $response["vnc_pass"] : "";
		if (!DcimConsole::isSocket($socket)) {
			$parts = explode("?", $socket, 2);
			$socket = DcimConsole::socketBase($this->url);
			$token = (string) ($response["token"] ?? "");
			foreach (explode("&", $parts[1] ?? "") as $part) {
				if (str_starts_with($part, "path=")) {
					$socket .= "/".substr($part, 5);
				} elseif (str_starts_with($part, "token=")) {
					$token = $part;
				} elseif (str_starts_with($part, "password=")) {
					$password = substr($part, 9);
				}
			}
			$socket = rtrim($socket, "/")."?".$token;
		}
		$result = ["status" => 200, "url" => DcimConsole::pageUrl($socket, $password, $host["password"], $this->is_admin)];

		return $common ? $result + ["pass" => $password] : $result;
	}

	private function whmcsConsole($id, array $host, bool $common): array
	{
		$result = whmcsCurlPost($id, "vnc", [], 120);
		if (!in_array($result["status"] ?? null, [200, "200"], true) || !is_string($result["host"] ?? null)
			|| !is_string($result["vnc_pass"] ?? null) || !is_scalar($result["house"] ?? null) || !is_scalar($result["token"] ?? null)) {
			return $this->consoleError(($result["msg"] ?? "") ?: "vnc启动失败");
		}
		$password = $result["vnc_pass"];
		$socket = (($result["ssl"] ?? null) === "on" ? "wss://" : "ws://").$result["host"]."/websockify_".$result["house"]."?token=".$result["token"];
		$url = DcimConsole::pageUrl($socket, $password, $host["password"], $this->is_admin);
		$result["password"] = $password;
		$result["url"] = $url;
		$result["data"] = ["password" => $password, "url" => $url];
		if ($common) {
			$result["pass"] = $password;
		} else {
			$result["data"]["host_token"] = DcimConsole::hostToken($host["password"]);
		}

		return $result;
	}

	private function consoleError(mixed $message): array
	{
		$message = is_string($message) ? $message : "vnc启动失败";
		return ["status" => 400, "msg" => ($this->is_admin ? $this->log_prefix_error : "").$message];
	}
	public function rescue($id, $system = 1)
	{
		if (!in_array($system, [1, 2])) {
			$result["status"] = 400;
			$result["msg"] = "操作系统错误";
			return $result;
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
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
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/rescue", $post_data);
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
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
				$res = $this->post("ipmiRescueSystem", $post_data);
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
			if (!$this->is_admin) {
				\think\facade\Cache::set("show_last_act_message_" . $id, $product["show_last_act_message"]);
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["show_last_act_message" => 1]);
			}
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "救援系统发起失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("发起救援系统失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "救援系统发起失败";
				$description = sprintf("发起救援系统失败 - Host ID:%d", $id);
			}
		}
		active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function crackPass($id, $params = [])
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.show_last_act_message,a.uid,b.password,a.productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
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
			$res = zjmfCurl($product["zjmf_api_id"], "/dcim/crack_pass", $post_data);
		} elseif ($product["api_type"] == "whmcs") {
			$res = whmcsCurlPost($id, "repassword", ["password" => $params["crack_password"]]);
			if ($res["status"] == 200) {
				$host_logic = new Host();
				$host_logic->sync($id);
			}
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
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
				$res = $this->post("ipmiCrackPwd", $post_data);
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
			if (!$this->is_admin) {
				\think\facade\Cache::set("show_last_act_message_" . $id, $product["show_last_act_message"]);
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update(["show_last_act_message" => 1]);
			}
		} elseif ($res["status"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起成功";
			$description = sprintf("发起重置密码成功 - Host ID:%d", $id);
		} else {
			$result["status"] = 400;
			if ($this->is_admin) {
				$result["msg"] = $res["msg"] ?: "发起重置密码失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("发起重置密码失败,原因:%s - Host ID:%d", $res["msg"], $id);
			} else {
				$result["msg"] = "发起重置密码失败";
				$description = sprintf("发起重置密码失败 - Host ID:%d", $id);
			}
		}
		active_log_final(sprintf("模块命令:" . $description, $product["uid"]), $product["uid"], 2, $id);
		return $result;
	}
	public function reinstall($id, $params = [], ?int $expectedUid = null)
	{
		$params += ["check_disk_size" => 0, "disk" => 0, "part_type" => 0, "port" => 0];
		if (empty($params["rootpass"])) {
			return ["status" => 400, "msg" => "密码不能为空"];
		}

		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api", "whmcs"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($expectedUid !== null && (int) $host["uid"] !== $expectedUid) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->is_admin, ["status" => 400, "msg" => "没有权限"],
			fn (array $current): array => $this->reinstallDedicated($current, $params));
	}

	private function reinstallDedicated(array $host, array $params): array
	{
		$id = $host["id"];
		$type = $host["api_type"];
		$productId = $host["productid"];
		if ($type === "whmcs") {
			$host["dcimid"] = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")
				->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $productId)->where("b.fieldname", "hostid")->value("value");
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}

		$check = (new Shop(0, false))->checkHostPassword($params["rootpass"], $productId);
		if ($check["status"] != 200) {
			return $check;
		}
		if ($type === "whmcs") {
			$result = whmcsCurlPost($id, "reinstall", ["os_id" => $params["mos"], "dcim" => [
				"password" => $params["rootpass"], "port" => $params["port"], "part_type" => $params["part_type"],
			]], 120);
			if (($result["status"] ?? null) == 200) {
				(new Host())->sync($id);
			}
			return $result;
		}

		$selection = \App\Support\ThinkDbBridge::name("product_config_options_sub")->alias("a")->field("a.*")
			->leftJoin("product_config_options b", "a.config_id=b.id")->leftJoin("product_config_links c", "b.gid=c.gid")
			->where("c.pid", $productId)->where("b.option_type", 5)->where("a.id", $params["mos"] ?? 0)->find();
		if ($selection === null) {
			return ["status" => 406, "msg" => "操作系统错误"];
		}
		[$remoteOs, $label] = array_pad(explode("|", $selection["option_name"], 2), 2, $host["os"]);
		$os = explode("^", $label, 2);
		$name = $os[1] ?? $label;
		$group = isset($os[1]) ? $os[0] : "";

		if ($type === "zjmf_api") {
			if ((int) ($selection["upstream_id"] ?? 0) <= 0) {
				return ["status" => 400, "msg" => "上游操作系统未映射"];
			}
			$result = $this->reinstallSupplier($host, $selection, $params);
			if (HostDriverDispatcher::succeeded($result)) {
				$this->saveDedicatedReinstall($host, $selection, $name, $group, []);
				return $result;
			}
			if (($result["status"] ?? null) == 400 && empty($result["confirm"]) && !isset($result["price"])) {
				return $this->dedicatedReinstallFailure($host, $result);
			}
			return $result;
		}

		$settings = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->find() ?? [];
		if (!$this->is_admin) {
			$auth = json_decode((string) ($settings["auth"] ?? ""), true);
			if (($auth["reinstall"] ?? null) !== "on") {
				return ["status" => 403, "msg" => "没有权限"];
			}
			$allowance = HostReinstallState::allowance($host, $settings);
			if ($allowance["status"] !== 200) {
				return $allowance;
			}
		}

		$this->setUrl($host["serverid"]);
		if ($this->error) {
			return ["status" => 400, "msg" => $this->is_admin ? "该产品未选择接口" : "重装系统失败"];
		}
		if ($host["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		$params["mos"] = $remoteOs;
		$response = $this->post("reinstallSystem", ["id" => $host["dcimid"], "hostid" => $id] + $params);
		if (($response["status"] ?? null) === "confirm") {
			return ["status" => 400, "msg" => $response["msg"] ?? "", "confirm" => true];
		}
		if (($response["status"] ?? null) !== "success") {
			return $this->dedicatedReinstallFailure($host, ["status" => 400, "confirm" => false,
				"msg" => $response["msg"] ?? "重装系统发起失败"]);
		}

		$update = HostReinstallState::countedFields($host, $settings, $this->is_admin);
		if ($update !== []) {
			$update["show_last_act_message"] = 1;
			HostReinstallState::notify(fn () => \think\facade\Cache::set("show_last_act_message_" . $id, $host["show_last_act_message"]));
		}
		$update["password"] = cmf_encrypt($params["rootpass"]);
		if ($params["port"] > 0 && $params["port"] <= 65535) {
			$update["port"] = $params["port"];
		}
		if (is_string($response["username"] ?? null) && $response["username"] !== "") {
			$update["username"] = $response["username"];
		}
		$this->saveDedicatedReinstall($host, $selection, $name, $group, $update);

		return ["status" => 200, "msg" => "重装发起成功"];
	}

	private function reinstallSupplier(array $host, array $selection, array $params): array
	{
		$result = HostDriverDispatcher::remote($host, "/dcim/reinstall", [
			"id" => $host["dcimid"], "os" => $selection["upstream_id"], "password" => $params["rootpass"],
			"action" => $params["action"] ?? 0, "mcon" => $params["mcon"] ?? "", "port" => $params["port"],
			"disk" => $params["disk"], "check_disk_size" => $params["check_disk_size"], "part_type" => $params["part_type"],
			"confirm" => $params["confirm"] ?? 0, "format_data_disk" => $params["format_data_disk"] ?? 0, "is_api" => 1,
		]);
		if (($result["status"] ?? null) == 400 && is_numeric($result["price"] ?? null)) {
			$pricing = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])
				->field("upstream_price_type,upstream_price_value")->find();
			if (($pricing["upstream_price_type"] ?? null) === "percent" && is_numeric($pricing["upstream_price_value"])) {
				$result["price"] = round($result["price"] * $pricing["upstream_price_value"] / 100, 2);
			}
		}

		return $result;
	}

	private function saveDedicatedReinstall(array $host, array $selection, string $os, string $group, array $update): void
	{
		$id = $host["id"];
		HostReinstallState::save($host, $update + ["os" => $os, "os_url" => $group], $selection);
		HostReinstallState::notify(fn () => active_log_final(sprintf("模块命令:重装系统为%s发起成功 - Host ID:%d", $os, $id), $host["uid"], 2, $id));
		if ($host["os"] !== $os || isset($update["password"])) {
			HostReinstallState::notify(fn () => pushHostInfo($id));
		}
	}

	private function dedicatedReinstallFailure(array $host, array $result): array
	{
		$result["msg"] = $this->is_admin ? $this->log_prefix_error . $result["msg"] : "重装系统发起失败";
		$description = sprintf("模块命令:重装系统发起失败 - Host ID:%d", $host["id"]);
		if ($this->is_admin) {
			$description .= " - 原因:" . $result["msg"];
		}
		HostReinstallState::notify(fn () => active_log_final($description, $host["uid"], 2, $host["id"]));

		return $result;
	}
	public function getMirrorOsConfig($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.reinstall_info,a.uid,c.reinstall_times")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$res = $this->post("getMirrorOsConfig", $post_data);
			$result["status"] = "success";
			$result["data"] = $res["config"];
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function unsuspendReload($id, $disk_part)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.reinstall_info,a.uid,c.reinstall_times")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$post_data["disk_part"] = $disk_part;
			$post_data = array_merge($post_data, $params);
			$res = $this->post("unsuspendReloadByServer", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "操作成功";
				$description = sprintf("重装解除暂停成功 - Host ID:%d", $id);
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
					$description = $this->log_prefix_error . sprintf("重装解除暂停失败,原因:%s - Host ID:%d", $res["msg"], $id);
				} else {
					$description = sprintf("重装解除暂停失败 - Host ID:%d", $id);
				}
			}
			active_log_final($description, $product["uid"], 2, $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function cancelReinstall($id)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->is_admin, ["status" => 400, "msg" => lang("ID_ERROR")],
			fn (array $current): array => $this->cancelReinstallTask($current));
	}

	private function cancelReinstallTask(array $host): array
	{
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		$local = $host["api_type"] === "normal";
		$payload = ["id" => $host["dcimid"]];
		if (!$local) {
			$response = HostDriverDispatcher::remote($host, "/dcim/cancel_task", $payload + ["is_api" => 1]);
		} else {
			$this->setUrl($host["serverid"]);
			if ($this->error) {
				return ["status" => 400, "msg" => $this->is_admin ? "该产品未选择接口" : "取消失败"];
			}
			if ($host["config_option1"] !== "rent") {
				return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
			}
			$response = $this->post("cancellReinstallByServer", $payload);
		}

		$id = $host["id"];
		$task = $response["task_type"] ?? null;
		$status = $response["status"] ?? null;
		$labels = ["重装系统", "救援系统", "重置密码", "获取硬件信息"];
		$label = is_int($task) || is_string($task) ? ($labels[$task] ?? "操作") : "操作";
		if (in_array($status, [200, "200", "success"], true)) {
			if (!$this->is_admin && $local && $status === "success" && in_array($task, [0, "0"], true)) {
				$limit = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->value("reinstall_times");
				if ((int) $limit > 0) {
					$update = HostReinstallState::refundedFields($host);
					$lastMessage = \think\facade\Cache::get("show_last_act_message_" . $id);
					if ($update !== [] && is_numeric($lastMessage)) {
						$update["show_last_act_message"] = $lastMessage;
					}
					HostReinstallState::save($host, $update);
				}
			}
			$message = sprintf("取消%s成功 - Host ID:%d", $label, $id);
			$result = ["status" => 200, "msg" => "取消成功", "task_type" => $task];
		} else {
			$error = $response["msg"] ?? "取消失败";
			$message = sprintf("取消%s失败 - Host ID:%d", $label, $id);
			if ($this->is_admin) {
				$error = $this->log_prefix_error . $error;
				$message .= " - 原因:" . $error;
			}
			$result = ["status" => 400, "msg" => $error];
		}
		HostReinstallState::notify(fn () => active_log_final($message, $host["uid"], 2, $id));

		return $result;
	}
	public function reinstallStatus($id, ?\Closure $canSend = null)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.show_last_act_message")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api"]);
		$product = $query->find();
		if (!$product || ($canSend !== null && !$canSend())) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($product["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		if ($product["api_type"] === "zjmf_api") {
			return zjmfCurl($product["zjmf_api_id"], "/dcim/resintall_status", ["id" => $product["dcimid"], "is_api" => 1], 30, "GET");
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return ["status" => 400, "msg" => $this->is_admin ? "该产品未选择接口" : "获取状态失败"];
		}
		if ($product["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		if ($canSend !== null && !$canSend()) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$response = $this->post("getReinstallStatus", ["id" => $product["dcimid"], "hostid" => $id]);
		if (!is_array($response) || ($response["status"] ?? null) !== "success") {
			return ["status" => 400, "msg" => $response["msg"] ?? "获取状态失败"];
		}

		return $this->rentalReinstallStatus($id, $response, (bool) $product["show_last_act_message"]);
	}

	private function rentalReinstallStatus($id, array $response, bool $showLast): array
	{
		$task = $response["data"] ?? [];
		if (!is_array($task)) {
			return ["status" => 400, "msg" => "获取状态失败"];
		}
		if ($task === []) {
			$data = [];
			$last = $response["last_result"] ?? null;
			if ($showLast && is_array($last) && in_array($last["type"] ?? null, [1, "1", 2, "2"], true)) {
				$actions = [1 => "救援系统", 2 => "重置密码", 3 => "获取硬件信息"];
				$data["last_result"] = ["act" => $actions[(int) ($last["task_type"] ?? 0)] ?? "重装系统",
					"status" => $last["type"], "msg" => $last["type"] == 1 ? "成功" : "失败"];
			}
			return ["status" => 200, "data" => $data];
		}
		if (!empty($task["windows_finish"])) {
			return ["status" => 200, "data" => ["last_result" => ["act" => "重装系统", "status" => 1, "msg" => "请稍候尝试远程桌面连接"]]];
		}

		$taskType = $task["task_type"] ?? 0;
		$part = ["全盘格式化", "第一分区格式化"][(int) ($task["part_type"] ?? 0)] ?? "";
		$name = is_string($task["name"] ?? null) ? $task["name"] : "";
		$disk = is_scalar($task["disk"] ?? null) ? $task["disk"] : 0;
		$description = in_array((int) $taskType, [1, 2, 3], true) ? ""
			: $name . ",安装磁盘：disk" . $disk . ",分区类型:" . $part;
		return ["status" => 200, "msg" => "获取成功", "data" => [
			"disk_check" => self::reinstallStatusArray($task["disk_check"] ?? null), "crackPwd" => $response["crackPwd"] ?? [],
			"error_type" => $task["error_type"] ?? 0, "error_msg" => $task["error_msg"] ?? "",
			"disk_info" => self::reinstallStatusArray($task["disk_info"] ?? null), "progress" => $task["progress"] ?? 0,
			"windows_finish" => false, "hostid" => $id, "task_type" => $taskType,
			"reinstall_msg" => $description, "step" => $task["step"] ?? "",
		]];
	}

	private static function reinstallStatusArray(mixed $value): array
	{
		$decoded = is_string($value) ? json_decode($value, true) : $value;
		return is_array($decoded) ? $decoded : [];
	}

	public function detail($id, ?int $expectedUid = null)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,b.id productid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (!$product || ($expectedUid !== null && (int) $product["uid"] !== $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$canSend = static fn (): bool => $expectedUid === null || ClientHostDetails::stillOwned($id, $expectedUid);
		if ($product["api_type"] === "whmcs") {
			$remoteId = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")
				->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$api = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $product["zjmf_api_id"])->find();
			if (empty($remoteId) || !$api || !$canSend()) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			$url = rtrim($api["hostname"], "/") . "/modules/addons/idcsmart_api/api.php?action=/v1/hosts/" . rawurlencode($remoteId);
			$response = commonCurl($url, ["apiname" => $api["username"], "apikey" => aesPasswordDecode($api["password"])]);
			if ((int) ($response["status"] ?? 0) !== 200 || !is_array($response["data"] ?? null)) {
				return $this->is_admin
					? ["status" => 400, "msg" => "获取失败"]
					: ["status" => 200, "msg" => "请求成功", "data" => []];
			}
			return ["status" => 200, "msg" => "请求成功", "data" => $this->projectDetail($response["data"])];
		}

		if (empty($product["dcimid"])) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if ($product["api_type"] === "zjmf_api") {
			if (!$canSend()) {
				return ["status" => 400, "msg" => lang("ID_ERROR")];
			}
			$response = zjmfCurl($product["zjmf_api_id"], "/dcim/detail", ["id" => $product["dcimid"], "is_api" => 1], 30, "GET");
			if ($this->is_admin && (int) ($response["status"] ?? 0) === 200 && is_array($response["data"] ?? null)) {
				$response["data"] = $this->projectDetail($response["data"]);
			}
			return $response;
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return ["status" => 400, "msg" => $this->is_admin ? "该产品未选择接口" : "获取失败"];
		}
		if ($product["config_option1"] !== "rent") {
			return ["status" => 400, "msg" => "产品为机柜租用，不支持该操作"];
		}
		if (!$canSend()) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$response = $this->post("serverDetailed", ["id" => $product["dcimid"], "hostid" => $id], 10);
		if (($response["status"] ?? null) !== "success") {
			return ["status" => 400, "msg" => "获取失败"];
		}
		return ["status" => 200, "data" => $this->projectDetail($response)];
	}

	private function projectDetail(array $payload): array
	{
		$details = ["switch" => []];
		$switches = $payload["switch"] ?? [];
		foreach (is_array($switches) ? $switches : [] as $switch) {
			$switchId = $switch["switch_id"] ?? $switch["id"] ?? null;
			$name = $switch["name"] ?? $switch["switch_num_name"] ?? null;
			if (is_scalar($switchId) && is_string($name)) {
				$details["switch"][] = ["switch_id" => $switchId, "name" => $name];
			}
		}
		if (!$this->is_admin) {
			return $details;
		}

		$server = is_array($payload["server"] ?? null) ? $payload["server"] : $payload;
		foreach (["password" => "ospassword", "username" => "osusername", "os_ostype" => "os_ostype", "os_osname" => "os_osname"] as $field => $key) {
			$value = $server[$key] ?? $server[$field] ?? "";
			$details[$field] = is_string($value) ? $value : "";
		}
		$details["disk_num"] = is_numeric($server["disk_num"] ?? null) ? $server["disk_num"] : 0;
		return $details;
	}
	public function sales($page, $limit, $group = "", $status = 1, $search = "")
	{
		if ($this->error) {
			return ["status" => "error", "msg" => "该产品未选择接口"];
		}
		$system_token = configuration("system_token") ?: "";
		$postfields["search"] = "highgrade";
		$postfields["listpages"] = $limit;
		$postfields["offset"] = $page - 1;
		$postfields["sales"] = "all";
		if (!in_array($status, [1, 2, 3, 4, 5, 6])) {
			$postfields["status"] = [1, 2, 3, 4, 5, 6];
		} else {
			$postfields["status"] = [$status];
		}
		$postfields["group_id"] = [];
		if (!empty($group)) {
			$postfields["group_id"][] = $group;
		}
		if (!empty($search)) {
			$postfields["ip"] = $search;
		}
		$res = $this->post("overview", $postfields);
		if ($res["status"] == "success") {
			$result["status"] = 200;
			$result["data"] = [];
			foreach ($res["listing"] as $v) {
				$one = ["id" => $v["id"], "wltag" => $v["wltag"], "typename" => $v["typename"] ?? "", "group_name" => $v["group_name"] ?? "", "mainip" => $v["zhuip"], "ip_num" => count($v["ip"]), "ip" => $v["ip"] ?: [], "in_bw" => $v["out_bw"] ?? "", "out_bw" => $v["in_bw"] ?? "", "remarks" => $v["remarks"], "status" => $v["status"], "email" => $v["email"] ?? "", "hostid" => $v["productid"], "uid" => $v["email"] ?? "", "token" => $v["token"] ?? ""];
				if (!empty($v["token"]) || $v["token"] == $system_token) {
					$one["self"] = true;
				} else {
					$one["self"] = false;
				}
				if ($v["type"] == 1 || $v["type"] == 9) {
					$one["type"] = "rent";
				} else {
					$one["type"] = "trust";
				}
				$cpu = [];
				if ($v["cpu"]["num"] > 0) {
					$cpu[] = $v["cpu"]["name"] . "x" . $v["cpu"]["num"];
				}
				$ram = [];
				foreach ($v["ram"] as $vv) {
					if ($vv["num"] > 0) {
						$ram[] = $vv["name"] . "x" . $vv["num"];
					}
				}
				$disk = [];
				foreach ($v["disk"] as $vv) {
					if ($vv["num"] > 0) {
						$disk[] = $vv["name"] . "x" . $vv["num"];
					}
				}
				if (!empty($v["cpu_info"])) {
					$one["cpu"] = $v["cpu_info"];
				} else {
					$one["cpu"] = $cpu[0] ?? "";
				}
				if (!empty($v["mem_info"])) {
					$one["ram"] = $v["mem_info"][0];
				} else {
					$one["ram"] = $ram[0] ?? "";
				}
				if (!empty($v["disk_info"])) {
					$one["disk"] = $v["disk_info"][0];
					foreach ($v["disk_info"] as $kk => $vv) {
						$v["disk_info"][$kk] = $vv . str_replace("&nbsp;", "", $v["disk_sn_info"][$kk]);
					}
				} else {
					$one["disk"] = $disk[0] ?? "";
				}
				$one["cpu_detail"]["assign"] = $cpu;
				$one["cpu_detail"]["real"] = [$v["cpu_info"]] ?: [];
				$one["ram_detail"]["assign"] = $ram;
				$one["ram_detail"]["real"] = $v["mem_info"] ?: [];
				$one["disk_detail"]["assign"] = $disk;
				$one["disk_detail"]["real"] = $v["disk_info"] ?: [];
				$one["dcim_url"] = $this->url . "/index.php?m=server&a=detailed&id=" . $v["id"];
				$result["data"]["list"][] = $one;
			}
			$result["data"]["count"] = \intval($res["sum"]);
			$result["data"]["limit"] = $res["listpages"];
			$result["data"]["page"] = $page;
			$result["data"]["max_page"] = ceil($res["sum"] / $res["listpages"]);
			$result["data"]["server_group"] = $res["server_group"] ?? [];
		} else {
			$result["status"] = 400;
			$result["msg"] = $res["msg"] ?: "获取失败";
		}
		return $result;
	}
	public function free($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			$result["msg"] = "该产品未选择接口";
			return $result;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["status"] = 1;
			$post_data["client_id"] = 0;
			$post_data["starttime"] = "";
			$post_data["token"] = "";
			$res = $this->post("editServerSales", $post_data);
			if ($res["status"] == "success") {
				$update = ["dcimid" => 0, "reinstall_info" => "", "show_last_act_message" => 1, "dedicatedip" => "", "assignedips" => "", "username" => "", "password" => "", "port" => 0, "dcim_area" => 0];
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
				$result["status"] = 200;
				$result["msg"] = "删除成功";
				$description = sprintf("删除设备成功 - Host ID:%d, DCIM ID: %d", $id, $product["dcimid"]);
				pushHostInfo($id);
			} else {
				$result["status"] = 400;
				$result["msg"] = "删除失败";
				$result["msg"] = $this->log_prefix_error . $result["msg"];
				$description = $this->log_prefix_error . sprintf("删除设备失败,原因:%s - Host ID:%d", $res["msg"], $id);
			}
			active_log_final($description, $product["uid"], 2, $id);
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		return $result;
	}
	public function refreshPowerStatus($id, ?\Closure $canSend = null)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.reinstall_info,a.uid,c.reinstall_times,b.id productid")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal", "zjmf_api", "whmcs"]);
		$product = $query->find();
		if (empty($product)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		if ($product["api_type"] == "whmcs") {
			$dcimid = \App\Support\ThinkDbBridge::name("customfieldsvalues")->alias("a")->leftJoin("customfields b", "a.fieldid=b.id")->where("a.relid", $id)->where("b.type", "product")->where("b.relid", $product["productid"])->where("b.fieldname", "hostid")->value("value");
			$product["dcimid"] = $dcimid;
		}
		if (empty($product["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "服务器ID错误";
			return $result;
		}
		if ($product["api_type"] == "zjmf_api") {
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			$result = zjmfCurl($product["zjmf_api_id"], "/dcim/refresh_power_status", ["id" => $product["dcimid"], "is_api" => 1]);
		} elseif ($product["api_type"] == "whmcs") {
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			$res = whmcsCurlPost($id, "status", ["type" => "host"]);
			if ($res["status"] == 200) {
				$result["status"] = 200;
				if ($res["power"] == "on") {
					$result["data"]["status"] = "on";
					$result["data"]["des"] = "开机";
				} elseif ($res["power"] == "off") {
					$result["data"]["status"] = "off";
					$result["data"]["des"] = "关机";
				} elseif ($res["power"] == "suspend") {
					$result["data"]["status"] = "suspend";
					$result["data"]["des"] = "暂停";
				} elseif ($res["power"] == "wait_reboot") {
					$result["data"]["status"] = "waiting";
					$result["data"]["des"] = "等待重启";
				} elseif ($res["power"] == "task") {
					$result["data"]["status"] = "process";
					$result["data"]["des"] = $res["task_name"] . "中";
				} elseif ($res["power"] == "paused") {
					$result["data"]["status"] = "paused";
					$result["data"]["des"] = "挂起";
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
		} else {
			$this->setUrl($product["serverid"]);
			if ($this->error) {
				$result["status"] = 400;
				if ($this->is_admin) {
					$result["msg"] = "该产品未选择接口";
				} else {
					$result["msg"] = "刷新失败";
				}
				return $result;
			}
			if ($canSend !== null && !$canSend()) {
				return ClientDcimOperations::invalidHost();
			}
			if ($product["config_option1"] == "rent") {
				$post_data["id"] = $product["dcimid"];
				$post_data["hostid"] = $id;
				$res = $this->post("ipmiPowerSync", $post_data, 20);
				$reply = is_string($res["msg"] ?? null) ? $res["msg"] : "";
				if (($res["status"] ?? null) === "success") {
					$result["status"] = 200;
					$result["data"]["msg"] = $res["power_msg"] ?? "";
					if ($reply === "on") {
						$result["data"]["power"] = "on";
					} elseif ($reply === "off") {
						$result["data"]["power"] = "off";
					} else {
						$result["data"]["power"] = "error";
					}
				} else {
					if ($reply === "nonsupport") {
						$result["status"] = 200;
						$result["data"]["power"] = "not_support";
						$result["data"]["msg"] = $res["power_msg"] ?? "";
					} else {
						$result["status"] = 400;
						$result["msg"] = ($res["power_msg"] ?? "") ?: ($reply ?: "刷新失败");
					}
				}
			} elseif ($product["config_option1"] == "bms") {
				$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/status", [], "GET", 20);
				if ($res["code"] == 200) {
					$result["status"] = 200;
					if ($res["status"] == "on") {
						$result["data"]["status"] = "on";
						$result["data"]["des"] = "开机";
					} elseif ($res["status"] == "off") {
						$result["data"]["status"] = "off";
						$result["data"]["des"] = "关机";
					} elseif ($res["status"] == "suspend") {
						$result["data"]["status"] = "suspend";
						$result["data"]["des"] = "暂停";
					} elseif ($res["status"] == "wait_reboot") {
						$result["data"]["status"] = "waiting";
						$result["data"]["des"] = "等待重启";
					} elseif ($res["status"] == "task") {
						$result["data"]["status"] = "process";
						$result["data"]["des"] = $res["task_name"] . "中";
					} elseif ($res["status"] == "paused") {
						$result["data"]["status"] = "paused";
						$result["data"]["des"] = "挂起";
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
			} else {
				$result["status"] = 400;
				$result["msg"] = "产品为机柜租用，不支持该操作";
			}
		}
		return $result;
	}
	public function getTrafficUsage($id, $start, $end, ?int $expectedUid = null)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if (!$host || $host["type"] !== "dcim" || !in_array($host["api_type"], ["normal", "zjmf_api"], true)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "服务器ID错误"];
		}
		if ($host["api_type"] === "normal") {
			$this->setUrl($host["serverid"]);
			if ($this->error) {
				return ["status" => 400, "msg" => $this->is_admin ? "该产品未选择接口" : "获取用量信息失败"];
			}
		}
		if ($expectedUid !== null && !ClientHostDetails::stillOwned($id, $expectedUid)) {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}
		$params = ["id" => $host["dcimid"], "start" => $start, "end" => $end];
		if ($host["api_type"] === "zjmf_api") {
			return HostDriverDispatcher::remote($host, "/dcim/traffic_usage", $params + ["is_api" => 1], 30, "GET");
		}
		if ($host["config_option1"] !== "rent") {
			$type = $host["config_option1"] === "bms" ? "裸金属" : "机柜租用";
			return ["status" => 400, "msg" => "产品为".$type."，不支持该操作"];
		}

		$response = $this->post("trafficUsage", $params + ["hostid" => $id]);
		$direction = $response["direction"] ?? null;
		if (($response["status"] ?? null) !== "success" || !is_array($response["data"] ?? null) || !is_scalar($direction)) {
			return ["status" => 400, "msg" => $response["msg"] ?? "获取用量信息失败"];
		}
		$decimal = $response["decimal"] ?? null;
		$divisor = is_numeric($decimal) && $decimal > 0 ? $decimal : 1000;
		$data = [];
		foreach ($response["data"] as $date => $row) {
			$value = is_array($row) ? ($row[$direction] ?? null) : null;
			if (is_numeric($value) && is_finite((float) $value)) {
				$data[] = ["time" => substr((string) $date, 5), "value" => round($value / $divisor, 2)];
			}
		}

		return ["status" => 200, "data" => $data];
	}
	public function suspend($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			if ($this->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "暂停失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->post("ipmiSuspend", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/suspend");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function unsuspend($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			if ($this->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "解除暂停失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->post("ipmiUnsuspend", $post_data);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "解除暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/unsuspend");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "解除暂停成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function terminate($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
			if ($this->is_admin) {
				$result["msg"] = "该产品未选择接口";
			} else {
				$result["msg"] = "删除失败";
			}
			return $result;
		}
		if ($product["config_option1"] == "rent") {
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$res = $this->post("ipmiTerminate", $post_data, 60);
			if ($res["status"] == "success") {
				$result["status"] = 200;
				$result["msg"] = "删除成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} elseif ($product["config_option1"] == "bms") {
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"], [], "DELETE");
			if ($res["code"] == 200) {
				$result["status"] = 200;
				$result["msg"] = "删除成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "产品为机柜租用，不支持该操作";
		}
		if ($this->is_admin && $result["status"] != 200) {
			$result["msg"] = $this->log_prefix_error . $result["msg"];
		}
		return $result;
	}
	public function getOs()
	{
		$result = $this->post("getAllMirrorOs", [], 30);
		if ($result["status"] == "success") {
			$data = $result["data"] ?? [];
		} else {
			$data = [];
		}
		return $data;
	}
	public function createApi($hostname = "", $check = true)
	{
		if (filter_var($hostname, FILTER_VALIDATE_IP)) {
			$ip = $hostname;
		} else {
			$ip = gethostbyname($hostname);
			if (!filter_var($ip, FILTER_VALIDATE_IP)) {
				$result["status"] = 400;
				$result["msg"] = "创建本地API失败";
				return $result;
			}
		}
		$exist = \App\Support\ThinkDbBridge::name("api")->where("is_auto", 1)->where("ip", $ip)->find();
		if (!empty($exist) && $check) {
			$result["status"] = 400;
			$result["msg"] = "已创建API";
			return $result;
		}
		$username = randStr(16);
		$password = substr(md5(randStr(16)), 0, 16);
		$token = \App\Support\ThinkDbBridge::name("configuration")->where("setting", "system_token")->value("value") ?? "";
		$postfields["api_username"] = $username;
		$postfields["api_password"] = $password;
		$postfields["token"] = $token;
		$postfields["url"] = request()->domain();
		$res = $this->post("createCwApi", $postfields, 30);
		if ($res["status"] == "success") {
			$insert = ["username" => $username, "password" => md5($password), "ip" => $ip, "create_time" => time(), "is_auto" => 1];
			if (!empty($exist)) {
				$r = \App\Support\ThinkDbBridge::name("api")->where("id", $exist["id"])->update($insert);
			} else {
				$r = \App\Support\ThinkDbBridge::name("api")->insert($insert);
			}
			if ($r) {
				$result["status"] = 200;
			} else {
				$result["status"] = 400;
			}
		} else {
			$result["status"] = 400;
			$result["msg"] = "远程创建失败";
		}
		return $result;
	}
	public function checkApi($hostname = "")
	{
		if (filter_var($hostname, FILTER_VALIDATE_IP)) {
			$ip = $hostname;
		} else {
			$ip = gethostbyname($hostname);
			if (!filter_var($ip, FILTER_VALIDATE_IP)) {
				$result["status"] = 400;
				$result["msg"] = "不能解析" . $hostname;
				return $result;
			}
		}
		$info = \App\Support\ThinkDbBridge::name("api")->where("is_auto", 1)->where("ip", $ip)->find();
		if (empty($info)) {
			$result["status"] = 400;
			$result["msg"] = "API未成功创建";
			return $result;
		}
		$token = \App\Support\ThinkDbBridge::name("configuration")->where("setting", "system_token")->value("value") ?? "";
		$postfields["api_username"] = $info["username"];
		$postfields["api_password"] = $info["password"];
		$postfields["token"] = $token;
		$postfields["url"] = request()->domain();
		$res = $this->post("checkCwApi", $postfields, 30);
		if ($res["status"] == "success") {
			$result["status"] = 200;
		} else {
			$result["status"] = 400;
			$result["msg"] = "远程创建失败";
		}
		return $result;
	}
	public function createAccount($hostid)
	{
		$host = HostUpstreamBinding::forHost((int) $hostid);
		if (!$host || $host["type"] !== "dcim" || $host["api_type"] !== "normal") {
			return ["status" => 400, "msg" => "不支持的类型"];
		}
		$allocation = new DcimCreationAllocation((int) $hostid, $host);
		$pending = $allocation->pending();
		if ($pending !== null && !$allocation->resume($pending)) {
			return DcimCreationAllocation::conflict();
		}
		if (!in_array($host["domainstatus"], ["Pending", "Active"], true) || ($pending === null && $host["domainstatus"] === "Active" && $host["dcimid"] > 0)) {
			return ["status" => 400, "msg" => "产品状态不允许开通"];
		}
		$params = app(\App\Models\Host::class)->getProvisionParams($hostid);
		$mode = $host["config_option1"];
		if ($mode === "cabinet") {
			return ["status" => 400, "msg" => "产品为机柜租用，请直接将机柜ID输入到ipmi_id中"];
		}
		if (!in_array($mode, ["rent", "bms"], true)) {
			return ["status" => 400, "msg" => "不支持的类型"];
		}
		$this->setUrl($host["serverid"]);
		if ($this->error) {
			return ["status" => 400, "msg" => "该产品未选择接口"];
		}
		$dcimServer = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->find();
		$auth = json_decode($dcimServer["auth"] ?? "", true);
		$customIps = ($auth["enable_ip_custom"] ?? null) === "on";
		$remoteId = (int) ($pending->remote_id ?? $host["dcimid"]);
		if ($remoteId > 0) {
			if ($pending === null && !$allocation->reserve()) {
				return DcimCreationAllocation::conflict();
			}
			return $mode === "rent"
				? $this->finishRentalCreation($hostid, $host, $params, $customIps, $allocation, $remoteId)
				: $this->finishBmsCreation($allocation, $remoteId);
		}

		return $mode === "rent"
			? $this->requestRentalCreation($hostid, $host, $params, $customIps ? (int) ($dcimServer["ip_customid"] ?? 0) : null, $allocation)
			: $this->requestBmsCreation($params, $allocation);
	}

	private function requestRentalCreation(int|string $hostId, array $host, array $params, ?int $customIpId, DcimCreationAllocation $allocation): array
	{
		try {
			$payload = PhysicalDcimPayload::rentalCreation($hostId, $params, $this->user_prefix, configuration("system_token") ?? "", $customIpId);
		} catch (\InvalidArgumentException $error) {
			return ["status" => 400, "msg" => $error->getMessage()];
		}
		if (!$allocation->reserve()) {
			return DcimCreationAllocation::conflict();
		}
		try {
			$this->curl_error = "";
			$response = $this->post("ipmiCreate", $payload, 180);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::conflict();
		}
		if (!is_array($response)) {
			return DcimCreationAllocation::conflict();
		}
		if (($response["status"] ?? null) !== "success") {
			if (($response["status"] ?? null) === "error" && !$this->curl_error && DcimCreationAllocation::explicitRejection($response)) {
				$allocation->reject();
				return $this->creationRejected($response);
			}
			return DcimCreationAllocation::conflict();
		}
		$data = $response["data"] ?? null;
		$remoteId = DcimCreationAllocation::remoteId($data["id"] ?? null);
		if ($remoteId === 0 || !$allocation->accept($remoteId)) {
			return DcimCreationAllocation::conflict();
		}
		$message = "开通成功";
		foreach (["ip_error" => "IP分配失败", "in_bw_error" => "进带宽设置失败", "out_bw_error" => "出带宽设置失败"] as $key => $label) {
			if (is_string($response[$key] ?? null) && $response[$key] !== "") {
				$message .= ", " . $label . ",原因: " . $response[$key];
			}
		}
		return $this->finishRentalCreation($hostId, $host, $params, $customIpId !== null, $allocation, $remoteId, $data, $message);
	}

	private function requestBmsCreation(array $params, DcimCreationAllocation $allocation): array
	{
		$password = $params["password"];
		if (empty($password)) {
			$password = "abcdefghijklmnopqrstuvwxyz"[mt_rand(0, 23)];
			$password .= "ABCDEFGHIJKLMNOPQRSTUVWXYZ"[mt_rand(0, 23)];
			$password .= mt_rand(0, 9);
			$password .= randStr(5);
		}
		$payload = PhysicalDcimPayload::bmsCreation($params, $password);
		if (!$allocation->reserve()) {
			return DcimCreationAllocation::conflict();
		}
		try {
			$response = $this->bmsCurl("/bms/source", $payload);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::conflict();
		}
		if (!is_array($response)) {
			return DcimCreationAllocation::conflict();
		}
		$code = $response["code"] ?? null;
		if (!in_array($code, [200, "200"], true)) {
			if (is_numeric($code) && (int) $code >= 400 && (int) $code < 500 && !in_array((int) $code, [408, 409], true)
				&& DcimCreationAllocation::explicitRejection($response)) {
				$allocation->reject();
				return $this->creationRejected($response);
			}
			return DcimCreationAllocation::conflict();
		}
		$remoteId = DcimCreationAllocation::remoteId($response["data"] ?? null);
		if ($remoteId === 0 || !$allocation->accept($remoteId)) {
			return DcimCreationAllocation::conflict();
		}
		return $this->finishBmsCreation($allocation, $remoteId, $response["msg"] ?? null);
	}

	private function creationRejected(array $response): array
	{
		$message = is_string($response["msg"] ?? null) && $response["msg"] !== "" ? $response["msg"] : "开通失败";

		return ["status" => 400, "msg" => ($this->is_admin ? $this->log_prefix_error : "") . $message];
	}

	private function finishBmsCreation(DcimCreationAllocation $allocation, int $remoteId, mixed $message = null): array
	{
		try {
			$response = $this->bmsCurl("/bms/source/" . $remoteId, [], "GET", 20);
			$detail = $response["data"] ?? null;
			$update = is_array($detail) ? PhysicalDcimPayload::bmsCreationDetails($detail) : null;
			if (!in_array($response["code"] ?? null, [200, "200"], true) || $update === null) {
				return DcimCreationAllocation::waitingForDetails();
			}
			$update["password"] = cmf_encrypt($update["password"]);
			$updated = $allocation->activate($remoteId, $update);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::waitingForDetails();
		}

		return $updated ? ["status" => 200, "msg" => is_string($message) && $message !== "" ? $message : "开通成功"]
			: DcimCreationAllocation::conflict();
	}

	private function finishRentalCreation(int $hostId, array $host, array $params, bool $customIps, DcimCreationAllocation $allocation, int $remoteId, mixed $data = null, string $message = "开通成功"): array
	{
		try {
			if ($data === null) {
				$response = $this->post("serverDetailed", ["id" => $remoteId, "hostid" => $hostId], 10);
				if (($response["status"] ?? null) !== "success") {
					return DcimCreationAllocation::waitingForDetails();
				}
				$data = $response["server"] ?? $response["data"] ?? $response;
				if (is_array($data)) {
					$data += $response;
				}
			}
			$update = is_array($data)
				? PhysicalDcimPayload::rentalCreationDetails($data, $customIps, $params["configoptions"]["bwt"] ?? 0)
				: null;
			if ($update === null) {
				return DcimCreationAllocation::waitingForDetails();
			}
			$update["password"] = cmf_encrypt($update["password"]);
			$update["lastupdate"] = time();
			$rule = \App\Support\ThinkDbBridge::name("products")->where("id", $host["productid"])->value("host");
			if (is_string($data["wltag"] ?? null) && (json_decode((string) $rule, true)["show"] ?? 0) != 1) {
				$update["domain"] = $data["wltag"];
			}
			$panelPassword = $data["ippassword"] ?? null;
			$updated = $allocation->activate($remoteId, $update, is_string($panelPassword)
				? fn () => $this->savePanelPass($hostId, $host["productid"], $panelPassword) : null);
		} catch (\Throwable $e) {
			report($e);
			return DcimCreationAllocation::waitingForDetails();
		}

		return $updated ? ["status" => 200, "msg" => $message] : DcimCreationAllocation::conflict();
	}

	public function upgrade($id, ?DcimUpgradeProgress $progress = null)
	{
		try {
			$progress ??= DcimUpgradeProgress::forHost((int) $id);
			$progress->guard();
			$params = (new \app\common\model\HostModel())->getProvisionParams($id);
			if (empty($params["dcimid"]) || ($params["type"] ?? null) !== "dcim" || ($params["api_type"] ?? null) !== "normal") {
				throw DcimUpgradeException::rejected("数据获取失败");
			}
			$this->setUrl($params["serverid"]);
			if ($this->error) {
				throw DcimUpgradeException::rejected("接口错误");
			}

			if ($params["config_option1"] === "rent") {
				$this->upgradeRent($progress, (int) $id, $params);
			} elseif ($params["config_option1"] === "bms") {
				$this->upgradeBms($progress, (int) $id, $params);
			} else {
				throw DcimUpgradeException::rejected("该产品不支持升降级");
			}

			return ["status" => "success"];
		} catch (DcimUpgradeException $error) {
			return $error->result();
		}
	}

	private function upgradeRent(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		$remoteId = (int) $params["dcimid"];
		$enabled = $params["configoptions_upgrade"];
		if (!$progress->mutationsComplete()) {
			$this->submitRentalUpgrade($progress, $remoteId, $params["configoptions"], $enabled);
		}

		$changeTraffic = isset($enabled["bwt"]);
		$changeIp = isset($enabled["ip_num"]);
		if (!$changeTraffic && !$changeIp) {
			return;
		}

		$settings = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $params["serverid"])->find() ?? [];
		$update = $changeTraffic
			? $this->readRentUpgradeTraffic($progress, $id, $remoteId, ($settings["bill_type"] ?? "") ?: "month") : [];
		if ($changeIp) {
			$update += $this->readRentUpgradeIps($progress, $remoteId, $settings);
		}
		$progress->sync(fn () => \App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update));
	}

	private function submitRentalUpgrade(DcimUpgradeProgress $progress, int $remoteId, array $config, array $enabled): void
	{
		if (isset($enabled["bwt"])) {
			$this->rentUpgradeWrite($progress, "modifyServerTraffic", ["id" => $remoteId, "traffic" => $config["bwt"]]);
		}
		if (isset($enabled["bw"])) {
			foreach (PhysicalDcimPayload::rentalUpgradeBandwidth($config["bw"], $remoteId) as $action => $payload) {
				$this->rentUpgradeWrite($progress, $action, $payload, 5);
			}
		}
		if (isset($enabled["ip_num"])) {
			$this->rentUpgradeWrite($progress, "setServerIp", PhysicalDcimPayload::rentalUpgradeIp($config, $remoteId));
		}
		$progress->markMutationsComplete();
	}

	private function readRentUpgradeTraffic(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType): array
	{
		$response = $this->readUpgradeResponse($progress, 15, "等待同步上游流量用量",
			fn (int $timeout) => $this->post("serverDetailflowData", ["id" => $remoteId, "hostid" => $id, "unit" => "GB"], $timeout));
		$traffic = PhysicalDcimPayload::rentalUpgradeTrafficDetails($response, $billType);
		$update = $traffic["fields"] + ["lastupdate" => time()];
		$this->upgradeRentTrafficStatus($progress, $id, $remoteId, $billType, $traffic["used_percent"]);

		return $update;
	}

	private function rentUpgradeWrite(DcimUpgradeProgress $progress, string $action, array $payload, int $limit = 20): void
	{
		$progress->run("rent." . $action, $payload, fn (int $timeout) => $this->post($action, $payload, min($timeout, $limit)));
	}

	private function upgradeRentTrafficStatus(DcimUpgradeProgress $progress, int $id, int $remoteId, string $billType, float $percent): void
	{
		$instance = \App\Support\ThinkDbBridge::name("host")->where("id", $id);
		$current = $instance->field("domainstatus,suspendreason")->find();
		$reason = explode("-", (string) ($current["suspendreason"] ?? ""), 2)[0];
		if (($current["domainstatus"] ?? null) === "Suspended" && in_array($reason, ["用量超额", "flow"], true) && $percent < 100) {
			$payload = ["id" => $remoteId];
			$progress->run("rent.serverResume", $payload, function (int $timeout) use ($instance, $current, $payload) {
				if ($instance->find() !== $current) {
					return ["status" => "success"];
				}
				return $this->post("serverResume", $payload, min($timeout, 5));
			});
		}
		if (($current["domainstatus"] ?? null) !== "Active" || $percent < 100) {
			return;
		}

		$payload = ["id" => $remoteId, "type" => $billType, "hostid" => $id];
		$suspend = $progress->run(
			"rent.overTraffic",
			$payload,
			fn (int $timeout) => $this->post("overTraffic", $payload, $timeout),
			receipt: static fn (array $response): bool => ($response["act"] ?? null) == 1,
		);
		if ($suspend) {
			if ($progress->remaining(30) < 30) {
				throw DcimUpgradeException::pendingSync("等待处理上游流量超额暂停");
			}
			$progress->run("rent.suspend", ["hostid" => $id], function () use ($id, $instance, $current) {
				if ($instance->find() !== $current) {
					return ["status" => "success"];
				}
				$host = app(Host::class);
				$host->is_admin = true;
				$result = $host->suspend($id, "flow", "流量使用超额");
				if (($result["status"] ?? null) !== 200) {
					$result["uncertain"] = true;
				}
				return $result;
			});
		}
	}

	private function readRentUpgradeIps(DcimUpgradeProgress $progress, int $remoteId, array $settings): array
	{
		$auth = json_decode((string) ($settings["auth"] ?? ""), true);
		$custom = ($auth["enable_ip_custom"] ?? null) === "on";
		$payload = $custom ? ["ip_customid" => $settings["ip_customid"] ?? 0, "custom_type" => "api"] : [];
		$response = $this->readUpgradeResponse($progress, 20, "等待同步上游 IP",
			fn (int $timeout) => $this->post("getServerIp&id=" . $remoteId, $payload, $timeout));
		return PhysicalDcimPayload::rentalUpgradeIpDetails($response, $custom);
	}

	private function upgradeBms(DcimUpgradeProgress $progress, int $id, array $params): void
	{
		$path = "/bms/source/" . $params["dcimid"];
		if (!$progress->mutationsComplete()) {
			$target = PhysicalDcimPayload::bmsUpgrade($params["configoptions"], $params["configoptions_upgrade"]);
			$this->submitBmsUpgrade($progress, $path, $target);
		}
		$this->syncBmsUpgrade($progress, $id, $path);
	}

	private function submitBmsUpgrade(DcimUpgradeProgress $progress, string $path, array $target): void
	{
		if ($target["limits"] !== []) {
			$this->bmsUpgradeWrite($progress, "limits", $path, $target["limits"], "PUT", 5);
		}
		if (isset($target["ip"])) {
			$this->bmsUpgradeWrite($progress, "ip", $path . "/ip", $target["ip"], "PUT", 10);
		}
		if (isset($target["data_disk_size"])) {
			$disk = $progress->remembered("bms_disk_request");
			if ($disk === null) {
				$detail = $this->readBmsUpgradeDetail($progress, $path);
				$disk = PhysicalDcimPayload::bmsUpgradeDisk($path, $detail["disk"] ?? null, $target["data_disk_size"]);
				$progress->remember("bms_disk_request", $disk);
			}
			$this->bmsUpgradeWrite($progress, "disk", $disk["path"], $disk["data"], $disk["method"]);
		}
		$progress->markMutationsComplete();
	}

	private function syncBmsUpgrade(DcimUpgradeProgress $progress, int $id, string $path): void
	{
		$detail = $this->readBmsUpgradeDetail($progress, $path);
		$update = PhysicalDcimPayload::bmsUpgradeDetails($detail);
		$update["password"] = cmf_encrypt($update["password"]);
		if (($detail["status"] ?? null) === "wait_reboot" || $progress->remembered("bms_restart", false)) {
			$progress->remember("bms_restart", true);
			$this->bmsUpgradeWrite($progress, "restart", $path . "/restart", [], "POST", 10);
		}
		$progress->sync(fn () => \App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update));
	}

	private function readBmsUpgradeDetail(DcimUpgradeProgress $progress, string $path): array
	{
		$response = $this->readUpgradeResponse($progress, 20, "等待同步上游实例详情",
			fn (int $timeout) => $this->bmsCurl($path, [], "GET", $timeout));
		if (!in_array($response["code"] ?? null, [200, "200"], true) || !is_array($response["data"] ?? null)) {
			throw DcimUpgradeException::pendingSync("等待同步上游实例详情");
		}

		return $response["data"];
	}

	private function readUpgradeResponse(DcimUpgradeProgress $progress, int $limit, string $message, \Closure $request): array
	{
		$progress->guard();
		$timeout = $progress->remaining($limit);
		try {
			$response = $request($timeout);
		} catch (\Throwable $error) {
			report($error);
			throw DcimUpgradeException::pendingSync($message);
		}
		if (!is_array($response)) {
			throw DcimUpgradeException::pendingSync($message);
		}
		return $response;
	}

	private function bmsUpgradeWrite(DcimUpgradeProgress $progress, string $key, string $path, array $data, string $method, int $limit = 20): void
	{
		$progress->run("bms." . $key, [$path, $method, $data],
			fn (int $timeout) => $this->bmsCurl($path, $data, $method, min($timeout, $limit)), "code");
	}
	public function assignServer($id, $dcimid)
	{
		if (empty($dcimid)) {
			$result["status"] = 400;
			$result["msg"] = lang("ID_ERROR");
			return $result;
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.regdate,a.dcimid,a.uid,a.nextduedate,b.host")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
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
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "该产品未选择接口";
			return $result;
		}
		$query = \App\Support\ThinkDbBridge::name("host")->alias("h")->field("h.domain")
			->leftJoin("products p", "h.productid=p.id")->where("h.serverid", $product["serverid"])->where("h.dcimid", $dcimid);
		HostUpstreamBinding::where($query, "h", "p", "api_type", "normal");
		HostUpstreamBinding::where($query, "h", "p", "type", "dcim");
		$is_assign = $query->find();
		if (!empty($is_assign)) {
			$result["status"] = 400;
			$result["msg"] = "DCIM ID:" . $dcimid . "已分配给产品" . $is_assign["domain"] . ",请去确认产品状态";
			return $result;
		}
		if (\Illuminate\Support\Facades\DB::table("dcim_creation_allocations")->where(function ($query) use ($id, $dcimid, $product): void {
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
				$dcim_server = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $product["serverid"])->find();
				$dcim_server["auth"] = json_decode($dcim_server["auth"], true);
				$post_data["id"] = $dcimid;
				$post_data["hostid"] = $id;
				$post_data["user_id"] = $this->user_prefix . $product["uid"];
				$post_data["remote_user_id"] = $product["uid"];
				$post_data["domainstatus"] = "Active";
				if ($product["nextduedate"] > 0) {
					$post_data["expiretime"] = date("Y-m-d H:i:s", $product["nextduedate"]);
				}
				$post_data["starttime"] = date("Y-m-d H:i:s", $product["regdate"]);
				$post_data["token"] = configuration("system_token") ?? "";
				if ($dcim_server["auth"]["enable_ip_custom"] == "on") {
					$post_data["ip_customid"] = \intval($dcim_server["ip_customid"]);
				}
				$res = $this->post("ipmiSync", $post_data);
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
					$update["lastupdate"] = time();
					$product_host_rule = json_decode($product["host"], true);
					if (empty($product_host_rule) || $product_host_rule["show"] != 1) {
						$update["domain"] = $res["wltag"] ?: "";
					}
					\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
					$this->savePanelPass($id, $params["productid"], $res["ippassword"]);
					$result = [];
					$result["status"] = 200;
					$result["msg"] = "分配成功";
					$description .= sprintf("分配成功#Host ID:%s, DCIM ID: %d", $id, $dcimid);
					pushHostInfo($id);
				} else {
					$result["status"] = 400;
					$result["msg"] = $res["msg"] ?: "分配失败";
					$description .= sprintf("分配失败#Host ID:%s 失败原因:%s", $id, $res["msg"]);
					if ($this->is_admin) {
						$result["msg"] = $this->log_prefix_error . $result["msg"];
						$description = $this->log_prefix_error . $description;
					}
				}
				active_log_final($description, $product["uid"], 2, $id);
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
	public function resetFlow($hostid, $dcimid, $nextduedate = 0)
	{
		$postfields["id"] = $dcimid;
		$postfields["hostid"] = $hostid;
		$res = $this->post("resetServerFlow", $postfields);
		if ($res["status"] == "success") {
			\App\Support\ThinkDbBridge::name("dcim_percent")->where("hostid", $hostid)->update(["send_email" => 0]);
			$description = sprintf("流量清零成功 - Host ID:%d", $hostid);
			$update = [];
			if (isset($res["limit_flow"])) {
				$update["bwlimit"] = \intval($res["limit_flow"]);
			}
			$update["bwusage"] = 0;
			$update["lastupdate"] = time();
			\App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->update($update);
			$suspendreason = \App\Support\ThinkDbBridge::name("host")->where("id", $hostid)->value("suspendreason");
			$suspendreason_type = explode("-", $suspendreason)[0];
			if ($res["act"] == 1 && ($nextduedate == 0 || date("Ymd") < date("Ymd", $nextduedate)) && $suspendreason_type == "flow") {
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
			$description = sprintf("流量清零失败,原因:%s - Host ID:%d", $res["msg"], $hostid);
			$res_data["status"] = 400;
			$res_data["msg"] = $res["msg"];
		}
		$reshost = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hostid)->find();
		active_log_final($description, $reshost["uid"], 2, $hostid);
		return $res_data;
	}
	public function savePanelPass($hostid, $pid, $password)
	{
		$is_dcim = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->where("type", "dcim")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$customid = \App\Support\ThinkDbBridge::name("customfields")->where("type", "product")->where("relid", $pid)->where("fieldname='面板管理密码' OR fieldname='panel_passwd'")->value("id");
		if (empty($customid)) {
			$customfields = ["type" => "product", "relid" => $pid, "fieldname" => "面板管理密码", "fieldtype" => "password", "adminonly" => 1, "create_time" => time()];
			$customid = \App\Support\ThinkDbBridge::name("customfields")->insertGetId($customfields);
		}
		$exist = \App\Support\ThinkDbBridge::name("customfieldsvalues")->where("fieldid", $customid)->where("relid", $hostid)->find();
		if (empty($exist)) {
			$data = ["fieldid" => $customid, "relid" => $hostid, "value" => $password, "create_time" => time()];
			\App\Support\ThinkDbBridge::name("customfieldsvalues")->insert($data);
		} else {
			\App\Support\ThinkDbBridge::name("customfieldsvalues")->where("id", $exist["id"])->update(["value" => $password]);
		}
		return true;
	}
	public function getPanelPass($hostid, $pid)
	{
		$is_dcim = \App\Support\ThinkDbBridge::name("products")->where("id", $pid)->where("type", "dcim")->value("id");
		if (empty($is_dcim)) {
			return false;
		}
		$value = \App\Support\ThinkDbBridge::name("customfields")->alias("a")->leftJoin("customfieldsvalues b", "a.id=b.fieldid")->where("a.type", "product")->where("a.relid", $pid)->where("a.fieldname", "面板管理密码")->where("b.relid", $hostid)->value("value");
		return is_null($value) ? false : ($value ?: "");
	}
	public function overTraffic($hostid, $dcimid, $bill_type = "month")
	{
		$postfields["id"] = $dcimid;
		$postfields["type"] = $bill_type;
		$postfields["hostid"] = $hostid;
		$res = $this->post("overTraffic", $postfields);
		if ($res["status"] == "success") {
			$description = sprintf("流量使用超额, 执行超额动作成功 - Host ID:%d", $hostid);
			$reshost = \App\Support\ThinkDbBridge::name("host")->field("uid")->where("id", $hostid)->find();
			active_log_final($description, $reshost["uid"], 2, $hostid);
			if ($res["act"] == 1) {
				$host = new Host();
				$host->is_admin = $this->is_admin;
				$result = $host->suspend($hostid, "flow", "流量使用超额");
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hostid;
				$data_i["active_type_param"] = [$hostid, "flow", "流量使用超额", 0];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 2);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 2);
					}
				} else {
					$data_i["description"] = " 流量使用超额 - 暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 2);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 2);
					}
				}
			}
		}
	}
	public function buyFlowPacket($params, ?\Closure $deliveryAccepted = null)
	{
		$postfields = ["id" => $params["dcimid"], "type" => $params["bill_type"], "traffic" => $params["capacity"], "hostid" => $params["hostid"]];
		$res = $this->post("addTempTraffic", $postfields);
		if (!is_array($res)) {
			return ["status" => "error", "msg" => "上游返回无效", "uncertain" => true];
		}
		if (($res["status"] ?? null) !== "success") {
			return $res;
		}
		$deliveryAccepted?->__invoke();

		try {
			if (($res["act"] ?? null) == 1) {
				app(DcimFlowPacketRecovery::class)->resume($params, $this->is_admin);
			}
			$usage = $this->serverDetailflowData($params["hostid"], $params["dcimid"]);
			if (($usage["status"] ?? null) === "success") {
				$limit = $usage["limit"] ?? null;
				$temporary = $usage["temp_traffic"] ?? 0;
				$billType = $params["bill_type"] ?: "month";
				$metric = $usage["type"] ?? "";
				$used = str_replace("GB", "", (string) ($usage["data"][$billType][$metric] ?? ""));
				if (is_numeric($limit) && is_numeric($temporary) && is_numeric($used)) {
					app(DcimFlowPacketRecovery::class)->updateUsage(
						$params, $limit == 0 ? 0 : (int) ($limit + $temporary), round($used, 2)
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
	public function serverDetailflowData($hostid, $dcimid, $unit = "GB")
	{
		$postfields["id"] = $dcimid;
		$postfields["hostid"] = $hostid;
		$postfields["unit"] = $unit;
		$result = $this->post("serverDetailflowData", $postfields);
		return $result;
	}
	public function post($action, $data = [], $timeout = 30)
	{
		$url = $this->url . "/index.php?m=api&a=" . $action;
		$data["username"] = $this->username;
		$data["password"] = $this->password;
		if ($this->error || empty($this->url)) {
			return ["status" => "error", "msg" => "接口错误"];
		}
		if ($data) {
			$data = http_build_query($data);
		}
		$ssl = substr($url, 0, 8) == "https://" ? true : false;
		$curl = curl_init();
		curl_setopt($curl, CURLOPT_URL, $url);
		if ($ssl) {
			curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
			curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		}
		curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
		curl_setopt($curl, CURLOPT_HEADER, 0);
		curl_setopt($curl, CURLOPT_POST, true);
		curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
		curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		$result = curl_exec($curl);
		$curl_errno = curl_errno($curl);
		$curl_error = curl_error($curl);
		$http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
		curl_close($curl);
		if ($curl_errno > 0) {
			$this->curl_error = $curl_error;
			$result = [];
			$result["status"] = "error";
			$result["msg"] = "无法连接到服务器管理系统 - CURL ERROR:" . $curl_error;
		} else {
			if ($http_code != 200) {
				$result = [];
				$result["status"] = "error";
				$result["msg"] = "无法连接到服务器管理系统,HTTP状态码:" . $http_code;
			} else {
				$result = json_decode($result, true);
			}
		}
		if (in_array($action, ["addTempTraffic", "ipmiCreate", "modifyServerTraffic", "inBwSetting", "outBwSetting", "setServerIp", "overTraffic", "serverResume"], true)
			&& ($curl_errno > 0 || in_array($http_code, [408, 409], true) || $http_code >= 500)) {
			$result["uncertain"] = true;
		}
		if ($action === "ipmiCreate" && $http_code !== 200 && is_array($result)) {
			$result["http_code"] = $http_code;
		}
		return $result;
	}
	public function curl_get($url, $timeout = 30)
	{
		$curl = curl_init();
		curl_setopt($curl, CURLOPT_URL, $url);
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
		curl_setopt($curl, CURLOPT_HEADER, 0);
		curl_setopt($curl, CURLOPT_HTTPGET, 1);
		curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		$content = curl_exec($curl);
		curl_close($curl);
		return $content;
	}
	public function bmsLcGroup()
	{
		$res = $this->bmsCurl("/bms/lcGroup?listpages=9999&sort=asc", [], "GET");
		$data = [];
		if ($res["code"] == 200) {
			foreach ($res["data"]["list"] as $v) {
				$data[] = ["name" => $v["id"] . "|" . $v["name"]];
			}
		}
		return $data;
	}
	public function bmsOs()
	{
		$res = $this->bmsCurl("/bms/os?listpages=9999&sort=asc", [], "GET");
		$data = [];
		if ($res["code"] == 200) {
			foreach ($res["data"]["list"] as $v) {
				if ($v["status"] == 1) {
					if ($v["os_name"] == "Windows_Rescue.raw" || $v["os_name"] == "Linux_Rescue.raw") {
						continue;
					}
					$data[] = ["name" => $v["id"] . "|" . $v["group_name"] . "^" . $v["name"]];
				}
			}
		}
		return $data;
	}
	public function moduleAdminButton($id)
	{
		$button = [["type" => "default", "func" => "create", "name" => "开通"], ["type" => "default", "func" => "suspend", "name" => "暂停"], ["type" => "default", "func" => "unsuspend", "name" => "解除暂停"], ["type" => "default", "func" => "terminate", "name" => "删除"], ["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"], ["type" => "default", "func" => "vnc", "name" => "VNC"], ["type" => "default", "func" => "sync", "name" => "拉取信息"]];
		if (!empty($id)) {
			array_shift($button);
		} else {
			$button = [array_shift($button)];
		}
		return $button;
	}
	public function moduleClientButton($id)
	{
		if (empty($id)) {
			return ["control" => [], "console" => []];
		}
		$button = ["control" => [["type" => "default", "func" => "on", "name" => "开机"], ["type" => "default", "func" => "off", "name" => "关机"], ["type" => "default", "func" => "reboot", "name" => "重启"], ["type" => "default", "func" => "hard_off", "name" => "硬关机"], ["type" => "default", "func" => "hard_reboot", "name" => "硬重启"], ["type" => "default", "func" => "reinstall", "name" => "重装系统"], ["type" => "default", "func" => "crack_pass", "name" => "重置密码"]], "console" => [["type" => "default", "func" => "vnc", "name" => "VNC"]]];
		return $button;
	}
	public function moduleClientArea($id)
	{
		$mod = new \app\common\model\HostModel();
		$params = $mod->getProvisionParams($id);
		if (empty($params["dcimid"])) {
			return [];
		}
		if ($params["config_option1"] != "bms") {
			return [];
		}
		$name = "";
		if (\intval($params["configoptions"]["snap_num"]) >= 0) {
			$name = "快照";
		}
		if (\intval($params["configoptions"]["backup_num"]) >= 0) {
			$name = $name ? $name . "/备份" : "备份";
		}
		$data = [];
		if (!empty($name)) {
			$data = [["name" => $name, "key" => "snapshot"]];
		}
		return $data;
	}
	public function moduleAllowFunction()
	{
		return ["createSnap", "deleteSnap", "restoreSnap", "createBackup", "deleteBackup", "restoreBackup", "getMirrorOsConfig"];
	}
	public function createSnap($id)
	{
		$post = input("post.");
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap", ["disk_id" => $post["id"], "remarks" => $post["name"]]);
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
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
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			$list = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "快照不存在";
					return $result;
				}
				$res = $this->bmsCurl("/bms/snap/" . $post["id"], [], "DELETE");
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
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			$list = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "快照不存在";
					return $result;
				}
				$res = $this->bmsCurl("/bms/snap/" . $post["id"] . "/restore");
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
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/backup", ["disk_id" => $post["id"], "remarks" => $post["name"]]);
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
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
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			$list = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/backup?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "备份不存在";
					return $result;
				}
				$res = $this->bmsCurl("/bms/backup/" . $post["id"], [], "DELETE");
			} else {
				$res["msg"] = $list["msg"] ?: "备份删除失败";
			}
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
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
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1", "api_type", "zjmf_api_id"]);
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
			if (empty($product["dcimid"]) || $product["config_option1"] != "bms") {
				$result["status"] = 400;
				$result["msg"] = "云主机ID错误";
				return $result;
			}
			if (empty($post["id"])) {
				$result["status"] = 400;
				$result["msg"] = "参数错误";
				return $result;
			}
			$list = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/backup?listpages=999&sorting=asc", [], "GET", 30);
			if ($list["code"] == 200) {
				$ids = array_column($list["data"]["list"], "id");
				if (!in_array($post["id"], $ids)) {
					$result["status"] = 400;
					$result["msg"] = "备份不存在";
					return $result;
				}
				$res = $this->bmsCurl("/bms/backup/" . $post["id"] . "/restore");
			} else {
				$res["msg"] = $list["msg"] ?: "备份还原失败";
			}
		}
		if ($res["code"] == 200 || $res["status"] == 200) {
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
	public function moduleClientAreaDetail($id, $key, $api_url = "")
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product) || $product["config_option1"] != "bms") {
			return "";
		}
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			return "";
		}
		if (empty($product["dcimid"])) {
			return "";
		}
		if ($key == "snapshot") {
			$mod = new \app\common\model\HostModel();
			$params = $mod->getProvisionConfigOption($id);
			$support_snap = \intval($params["configoptions"]["snap_num"]) >= 0;
			$support_backup = \intval($params["configoptions"]["backup_num"]) >= 0;
			$detail = $this->bmsCurl("/bms/source/" . $product["dcimid"], [], "GET", 15);
			if ($support_snap) {
				$snap = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/snap", ["listpages" => 999], "GET", 15);
			}
			if ($support_backup) {
				$backup = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/backup", ["listpages" => 999], "GET", 15);
			}
			$res = ["template" => "snapshot.html", "vars" => ["snap" => $snap["data"]["list"] ?? [], "backup" => $backup["data"]["list"] ?? [], "disk" => $detail["data"]["disk"], "support_snap" => $support_snap, "support_backup" => $support_backup]];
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
	public function execCustomButton($host_data, $func = "")
	{
		if (empty($host_data["dcimid"])) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$this->setUrl($host_data["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$id = $host_data["id"];
		if ($func == "rescue") {
			$res = $this->bmsCurl("/bms/source/" . $host_data["dcimid"] . "/rescue");
			if ($res["code"] == 200) {
				active_log_final(sprintf("模块命令:救援系统发起成功#Host ID:%d", $id), $host_data["uid"], 2, $id);
				$result["status"] = 200;
				$result["msg"] = "救援系统发起成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
					$res["msg"] = $this->log_prefix_error . $res["msg"];
					active_log_final(sprintf("救援系统发起失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
				} else {
					active_log_final(sprintf("救援系统发起失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
					$result["msg"] = "救援系统发起失败";
				}
			}
		} elseif ($func == "exit_rescue") {
			$res = $this->bmsCurl("/bms/source/" . $host_data["dcimid"] . "/rescue", [], "DELETE");
			if ($res["code"] == 200) {
				active_log_final(sprintf("模块命令:退出救援系统发起成功#Host ID:%d", $id), $host_data["uid"], 2, $id);
				$result["status"] = 200;
				$result["msg"] = "退出救援系统发起成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = $res["msg"];
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
					$res["msg"] = $this->log_prefix_error . $res["msg"];
					active_log_final(sprintf("退出救援系统失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
				} else {
					active_log_final(sprintf("退出救援系统失败#Host ID:%d - 原因:%s", $id, $res["msg"]), $host_data["uid"], 2, $id);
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
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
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
		$this->setUrl($product["serverid"]);
		if ($this->error) {
			$result["status"] = 400;
			$result["msg"] = "操作失败";
			return $result;
		}
		$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/crackPwd", ["password" => $new_pass]);
		if ($res["code"] == 200) {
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
	public function bmsHardOff($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product) || $product["config_option1"] != "bms") {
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
			$result["msg"] = "裸金属ID错误";
			return $result;
		}
		$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/destroy");
		if ($res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起硬关机成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬关机失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function bmsHardReboot($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
		HostUpstreamBinding::where($query, "a", "b", "api_type", ["normal"]);
		$product = $query->find();
		if (empty($product) || $product["config_option1"] != "bms") {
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
		$res = $this->bmsCurl("/bms/source/" . $product["dcimid"] . "/restart");
		if ($res["code"] == 200) {
			$result["status"] = 200;
			$result["msg"] = "发起硬重启成功";
		} else {
			$result["status"] = 400;
			$result["msg"] = "硬重启失败";
			if ($this->is_admin) {
				$result["msg"] = $this->log_prefix_error . $result["msg"];
			}
		}
		return $result;
	}
	public function bmsReinstall($id, $os, $os_name)
	{
		$host = HostUpstreamBinding::forHost((int) $id);
		if ($host === null || $host["type"] !== "dcim" || $host["api_type"] !== "normal" || $host["config_option1"] !== "bms") {
			return ["status" => 400, "msg" => lang("ID_ERROR")];
		}

		return HostReinstallState::run($host, $this->is_admin, ["status" => 400, "msg" => "没有权限"],
			fn (array $current): array => $this->reinstallBms($current, $os, $os_name));
	}

	private function reinstallBms(array $host, mixed $os, string $name): array
	{
		$this->setUrl($host["serverid"]);
		if ($this->error) {
			return ["status" => 400, "msg" => "操作失败"];
		}
		if (empty($host["dcimid"])) {
			return ["status" => 400, "msg" => "云主机ID错误"];
		}
		$settings = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $host["serverid"])->find() ?? [];
		if (!$this->is_admin) {
			$allowance = HostReinstallState::allowance($host, $settings);
			if ($allowance["status"] !== 200) {
				return $allowance;
			}
		}
		$response = $this->bmsCurl("/bms/source/" . $host["dcimid"] . "/reinstall", [
			"os_id" => $os, "password" => cmf_decrypt($host["password"]),
		]);
		if (!in_array($response["code"] ?? null, [200, "200"], true)) {
			return ["status" => 400, "msg" => ($this->is_admin ? $this->log_prefix_error : "") . "重装失败"];
		}

		$update = HostReinstallState::countedFields($host, $settings, $this->is_admin);
		$update["username"] = stripos($name, "win") !== false ? "administrator" : "root";
		HostReinstallState::save($host, $update);

		return ["status" => 200, "msg" => "重装发起成功"];
	}
	public function sync($id)
	{
		$query = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.serverid,a.dcimid,a.uid,a.productid,a.nextduedate,a.regdate,a.domainstatus,b.host")->leftJoin("products b", "a.productid=b.id")->where("a.id", $id);
		HostUpstreamBinding::where($query, "a", "b", "type", "dcim");
		HostUpstreamBinding::project($query, "a", "b", ["config_option1"]);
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
		if ($product["config_option1"] == "bms") {
			$res = $this->bmsCurl("/bms/source/" . $product["dcimid"], [], "GET");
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
				$configoptions = \App\Support\ThinkDbBridge::name("product_config_links")->alias("a")->leftJoin("product_config_options b", "a.gid=b.gid")->where("a.pid", $product["productid"])->where("b.option_type", 5)->value("b.id");
				if (!empty($configoptions) && is_scalar($detail["os_id"] ?? null)) {
					$sub = \App\Support\ThinkDbBridge::name("product_config_options_sub")->field("id,config_id,option_name")->whereLike("option_name", $res["data"]["os_id"] . "|%")->where("config_id", $configoptions)->find();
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
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
				$result["status"] = 200;
				$result["msg"] = "同步成功";
			} else {
				$result["status"] = 400;
				$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
				}
			}
		} else {
			$dcim_server = \App\Support\ThinkDbBridge::name("dcim_servers")->where("serverid", $product["serverid"])->find();
			$serverAuth = json_decode($dcim_server["auth"] ?? "", true);
			$customIps = ($serverAuth["enable_ip_custom"] ?? "") === "on";
			$post_data["id"] = $product["dcimid"];
			$post_data["hostid"] = $id;
			$post_data["user_id"] = $this->user_prefix . $product["uid"];
			$post_data["domainstatus"] = $product["domainstatus"];
			if ($product["nextduedate"] > 0) {
				$post_data["expiretime"] = date("Y-m-d H:i:s", $product["nextduedate"]);
			}
			$post_data["starttime"] = date("Y-m-d H:i:s", $product["regdate"]);
			$post_data["token"] = configuration("system_token") ?? "";
			if ($customIps) {
				$post_data["ip_customid"] = (int) ($dcim_server["ip_customid"] ?? 0);
			}
			$res = $this->post("ipmiSync", $post_data);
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
				$update["lastupdate"] = time();
				$product_host_rule = json_decode($product["host"] ?? "", true);
				if (empty($product_host_rule) || ($product_host_rule["show"] ?? 0) != 1) {
					$update["domain"] = is_string($res["wltag"] ?? null) ? $res["wltag"] : "";
				}
				\App\Support\ThinkDbBridge::name("host")->where("id", $id)->update($update);
				if (is_string($res["ippassword"] ?? null)) {
					$this->savePanelPass($id, $product["productid"], $res["ippassword"]);
				}
				$result = [];
				$result["status"] = 200;
				$result["msg"] = "同步成功";
				$description = sprintf("同步成功#Host ID:%s", $id);
				pushHostInfo($id);
			} else {
				$result["status"] = 400;
				$result["msg"] = is_string($res["msg"] ?? null) ? $res["msg"] : "同步失败";
				$description = sprintf("同步失败#Host ID:%s 失败原因:%s", $id, $result["msg"]);
				if ($this->is_admin) {
					$result["msg"] = $this->log_prefix_error . $result["msg"];
					$description = $this->log_prefix_error . $description;
				}
			}
			active_log_final($description, $product["uid"], 2, $id);
		}
		return $result;
	}
	public function bmsCurl($action, $data = [], $request = "POST", $timeout = 30)
	{
		$url = $this->url . $action;
		$header = ["access-user: " . $this->username, "access-token: " . $this->password];
		$res = commonCurl($url, $data, $timeout, $request, $header);
		if (!is_array($res)) {
			return ["code" => 0];
		}
		if (!isset($res["code"])) {
			$res["code"] = $res["status"] ?? 0;
		}
		return $res;
	}
}
