<?php

namespace App\Services\Dcim\Physical;

use Illuminate\Support\Facades\DB;

final class Catalogue
{
    public function __construct(private readonly DcimContext $context) {}

	public function getIpsGroup()
	{
		$data = $this->context->driver->post("getIpsGroup", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getSaleGroup()
	{
		$data = $this->context->driver->post("getSaleGroup", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getArea()
	{
		$data = $this->context->driver->post("getArea", [], 10);
		if ($data["status"] == "error") {
			return [];
		} else {
			return $data;
		}
	}
	public function getFormatOs()
	{
		$res = $this->context->driver->post("getAllMirrorOs", [], 20);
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
	public function getOs()
	{
		$result = $this->context->driver->post("getAllMirrorOs", [], 30);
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
		$exist = (array) DB::table("api")->where("is_auto", 1)->where("ip", $ip)->first();
		if (!empty($exist) && $check) {
			$result["status"] = 400;
			$result["msg"] = "已创建API";
			return $result;
		}
		$username = randStr(16);
		$password = substr(md5(randStr(16)), 0, 16);
		$token = DB::table("configuration")->where("setting", "system_token")->value("value") ?? "";
		$postfields["api_username"] = $username;
		$postfields["api_password"] = $password;
		$postfields["token"] = $token;
		$postfields["url"] = request()->domain();
		$res = $this->context->driver->post("createCwApi", $postfields, 30);
		if ($res["status"] == "success") {
			$insert = ["username" => $username, "password" => cmf_password($password), "ip" => $ip, "create_time" => $this->context->time(), "is_auto" => 1];
			if (!empty($exist)) {
				$r = DB::table("api")->where("id", $exist["id"])->update($insert);
			} else {
				$r = DB::table("api")->insert($insert);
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
		$info = (array) DB::table("api")->where("is_auto", 1)->where("ip", $ip)->first();
		if (empty($info)) {
			$result["status"] = 400;
			$result["msg"] = "API未成功创建";
			return $result;
		}
		$token = DB::table("configuration")->where("setting", "system_token")->value("value") ?? "";
		$postfields["api_username"] = $info["username"];
		$postfields["api_password"] = $info["password"];
		$postfields["token"] = $token;
		$postfields["url"] = request()->domain();
		$res = $this->context->driver->post("checkCwApi", $postfields, 30);
		if ($res["status"] == "success") {
			$result["status"] = 200;
		} else {
			$result["status"] = 400;
			$result["msg"] = "远程创建失败";
		}
		return $result;
	}
	public function bmsLcGroup()
	{
		$res = $this->context->driver->bmsCurl("/bms/lcGroup?listpages=9999&sort=asc", [], "GET");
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
		$res = $this->context->driver->bmsCurl("/bms/os?listpages=9999&sort=asc", [], "GET");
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
}
