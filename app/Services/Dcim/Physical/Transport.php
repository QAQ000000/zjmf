<?php

namespace App\Services\Dcim\Physical;

final class Transport
{
    public function __construct(private readonly DcimContext $context) {}

	public function post($action, $data = [], $timeout = 30)
	{
		$url = $this->context->driver->url . "/index.php?m=api&a=" . $action;
		$data["username"] = $this->context->driver->username;
		$data["password"] = $this->context->driver->password;
		if ($this->context->driver->error || empty($this->context->driver->url)) {
			return ["status" => "error", "msg" => "接口错误"];
		}
		if ($data) {
			$data = http_build_query($data);
		}
		$ssl = substr($url, 0, 8) == "https://" ? true : false;
		$curl = $this->context->curl_init();
		$this->context->curl_setopt($curl, CURLOPT_URL, $url);
		if ($ssl) {
			$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
			$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		}
		$this->context->curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
		$this->context->curl_setopt($curl, CURLOPT_HEADER, 0);
		$this->context->curl_setopt($curl, CURLOPT_POST, true);
		$this->context->curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
		$this->context->curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		$this->context->curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		$this->context->curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		$result = $this->context->curl_exec($curl);
		$curl_errno = $this->context->curl_errno($curl);
		$curl_error = $this->context->curl_error($curl);
		$http_code = $this->context->curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$this->context->curl_close($curl);
		if ($curl_errno > 0) {
			$this->context->driver->curl_error = $curl_error;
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
		$curl = $this->context->curl_init();
		$this->context->curl_setopt($curl, CURLOPT_URL, $url);
		$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		$this->context->curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"]);
		$this->context->curl_setopt($curl, CURLOPT_HEADER, 0);
		$this->context->curl_setopt($curl, CURLOPT_HTTPGET, 1);
		$this->context->curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		$this->context->curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
		$this->context->curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		$content = $this->context->curl_exec($curl);
		$this->context->curl_close($curl);
		return $content;
	}
	public function bmsCurl($action, $data = [], $request = "POST", $timeout = 30)
	{
		$url = $this->context->driver->url . $action;
		$header = ["access-user: " . $this->context->driver->username, "access-token: " . $this->context->driver->password];
		$res = $this->context->commonCurl($url, $data, $timeout, $request, $header);
		if (!is_array($res)) {
			return ["code" => 0];
		}
		if (!isset($res["code"])) {
			$res["code"] = $res["status"] ?? 0;
		}
		return $res;
	}
}
