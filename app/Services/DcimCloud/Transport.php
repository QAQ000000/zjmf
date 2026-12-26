<?php

namespace App\Services\DcimCloud;


final class Transport
{
    public function __construct(private readonly CloudContext $context) {}

    /** A missing or malformed page must not be treated as a successful empty list. */
    public static function pageRows(mixed $response): ?array
    {
        $rows = $response['data']['data'] ?? null;
        if (($response['status'] ?? null) !== 'success' || !is_array($rows) || !array_is_list($rows)) {
            return null;
        }

        return array_all($rows, static fn ($row) => is_array($row) && $row !== []) ? $rows : null;
    }

	public function curl($action = "", $data = [], $timeout = 30, $request = "POST", $relogin = true)
	{
		$this->context->setHttpCode(0);
		$access_token = $this->context->cloud->login();
		if (!$access_token) {
			return $this->context->cloud->supplierFailureForClient(["status" => "error", "msg" => $this->context->cloud->link_error_msg], $action);
		}
		$header = ["access-token: " . $access_token];
		$res = $this->context->cloud->basecurl($action, $data, $timeout, $request, $header);
		$this->context->setHttpCode(isset($res["http_code"]) ? intval($res["http_code"]) : 0);
		if ($relogin && isset($res["status"]) && $res["status"] == "error" && $this->context->httpCode() == 401) {
			$access_token = $this->context->cloud->login(true);
			if (!$access_token) {
				return $this->context->cloud->supplierFailureForClient(["status" => "error", "msg" => $this->context->cloud->link_error_msg], $action);
			}
			$header = ["access-token: " . $access_token];
			$res = $this->context->cloud->basecurl($action, $data, $timeout, $request, $header);
			$this->context->setHttpCode(isset($res["http_code"]) ? intval($res["http_code"]) : 0);
		}
		if (!isset($res["status"]) || $res["status"] !== "success") {
			return $this->context->cloud->supplierFailureForClient($res, $action);
		}
		return $res;
	}
	public function login($force = false)
	{
		$key = "dcim_cloud_token_" . $this->context->cloud->serverid;
		$access_token = \think\facade\Cache::get($key);
		if (empty($access_token) || $force) {
			$res = $this->context->cloud->basecurl($this->loginAction(), $this->loginCredentials());
			if (($res["status"] ?? null) === "success") {
				$access_token = $this->context->cloud->account_type === "agent" ? ($res["data"]["token"] ?? null) : ($res["origin"] ?? null);
				if (!is_string($access_token) || trim($access_token, "\" \t\r\n") === "") {
					\think\facade\Cache::delete($key);
					$this->context->cloud->link_error_msg = "未取得登录凭据";
					return false;
				}
				\think\facade\Cache::set($key, $access_token, 21600);
			} else {
				\think\facade\Cache::delete($key);
				if (($res["http_code"] ?? null) == 404) {
					$this->context->cloud->link_error_msg = "无法连接魔方云管理系统，请检查魔方云访问地址是否填写正确";
				} else {
					$this->context->cloud->link_error_msg = $res["msg"] ?? "连接失败";
				}
				return false;
			}
		}
		return trim($access_token, "\"");
	}
	public function loginRequest(): array
	{
		return ["url" => $this->endpoint($this->loginAction()), "data" => $this->loginCredentials()];
	}
	public function loginAction(): string
	{
		return $this->context->cloud->account_type === "agent" ? "/token" : "/login?a=a";
	}
	public function loginCredentials(): array
	{
		return ["username" => $this->context->cloud->username, "password" => $this->context->cloud->password ?? ""];
	}
	public function endpoint(string $action): string
	{
		return $this->context->cloud->account_type === "agent"
			? $this->context->cloud->url . "/index.php?path=" . ltrim($action, "/")
			: $this->context->cloud->url . "/v1" . $action;
	}
	public function basecurl($action = "", $data = [], $timeout = 30, $request = "POST", $header = [])
	{
		$url = $this->endpoint($action);
		$curl = $this->context->curl_init();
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
			$this->context->curl_setopt($curl, CURLOPT_URL, $url . $s);
		} else {
			$this->context->curl_setopt($curl, CURLOPT_URL, $url);
		}
		$this->context->curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
		$this->context->curl_setopt($curl, CURLOPT_USERAGENT, "WHMCS");
		$this->context->curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
		$this->context->curl_setopt($curl, CURLOPT_HEADER, 0);
		$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		$this->context->curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
		if (strtoupper($request) == "GET") {
			$this->context->curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			$this->context->curl_setopt($curl, CURLOPT_HTTPGET, 1);
		}
		if (strtoupper($request) == "POST") {
			$this->context->curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			$this->context->curl_setopt($curl, CURLOPT_POST, 1);
			if (is_array($data)) {
				$this->context->curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
			} else {
				$this->context->curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
			}
		}
		if (strtoupper($request) == "PUT" || strtoupper($request) == "DELETE") {
			$this->context->curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
			$this->context->curl_setopt($curl, CURLOPT_CUSTOMREQUEST, strtoupper($request));
			if (is_array($data)) {
				$this->context->curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
			} else {
				$this->context->curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
			}
		}
		if (!empty($header)) {
			$this->context->curl_setopt($curl, CURLOPT_HTTPHEADER, $header);
		}
		$content = $this->context->curl_exec($curl);
		$error = $this->context->curl_error($curl);
		if (!empty($error)) {
			$this->context->cloud->curl_error = $error;
			return ["status" => "error", "msg" => "CURL ERROR:" . $error];
		}
		$http_code = $this->context->curl_getinfo($curl, CURLINFO_HTTP_CODE);
		$this->context->curl_close($curl);
		$res = json_decode($content, true);
		if (isset($res["error"])) {
			if ($http_code == 401) {
				$key = "dcim_cloud_token_" . $this->context->cloud->serverid;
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
