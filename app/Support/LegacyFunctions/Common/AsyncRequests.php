<?php

function legacyAsyncPayloadSign(array $data): string
{
	ksort($data);
	foreach ($data as $value) {
		if (is_array($value)) {
			return sha1(json_encode($data, JSON_THROW_ON_ERROR));
		}
	}
	return sha1(implode($data));
}

function asyncCurlMulti($data, $timeout = 5)
{
	if (!$data) {
		return false;
	}
	$_data_async_create = [];
	$_data_async = [];
	$_data_async_sms = [];
	foreach ($data as $k => $v) {
		if ($v["url"] == "async_create") {
			$_data_async_create[$k] = $v;
			unset($data[$k]);
		}
		if ($v["url"] == "async") {
			$_data_async[$k] = $v;
			unset($data[$k]);
		}
		if ($v["url"] == "async_sms") {
			$uid = $v["data"]["uid"] ?? $v["uid"] ?? "";
			$name = $v["data"]["name"] ?? $v["name"] ?? "";
			$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
			if (!empty($client["send_close"]) && in_array($name, [1, 2, 3, 4, 5, 6, 7, 13, 14, 15, 16, 17, 18, 19, 24, 25, 26, 27, 28, 30, 31, 32, 34, 35, 36, 37, 39])) {
			} else {
				$_data_async_sms[$k] = $v;
			}
			unset($data[$k]);
		}
	}
	if (count($_data_async_create) > 0) {
		$async_create["url"] = "async_create";
		$async_create["data"] = $_data_async_create;
		$data[] = $async_create;
		$createGroup = array_key_last($data);
	}
	if (count($_data_async) > 0) {
		$async_create["url"] = "async";
		$async_create["data"] = $_data_async;
		$data[] = $async_create;
	}
	if (count($_data_async_sms) > 0) {
		$async_create["url"] = "async_sms";
		$async_create["data"] = $_data_async_sms;
		$data[] = $async_create;
	}
	ksort($data);
	$send_data = $data;
	$data["sign"] = legacyAsyncPayloadSign($send_data);
	$token = bin2hex(random_bytes(16));
	\think\facade\Cache::set(md5(json_encode($send_data)), $token, 3600);
	$data["token"] = $token;
	$url = rtrim((string) configuration("domain"), "/") . "/" . adminAddress() . "/async_curl_multi";
	$configuredTimeout = (int) configuration("curlTime");
	$timeout = $configuredTimeout > 0 ? $configuredTimeout : max(1, (int) $timeout);
	$ssl = substr($url, 0, 8) == "https://" ? true : false;
	$curl = curl_init();
	curl_setopt($curl, CURLOPT_URL, $url);
	if ($ssl) {
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
	}
	curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"] ?? "ZJMF Async Worker");
	curl_setopt($curl, CURLOPT_HEADER, 0);
	curl_setopt($curl, CURLOPT_HTTPHEADER, ["Content-Type: application/json"]);
	curl_setopt($curl, CURLOPT_POST, true);
	curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
	curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
	$content = curl_exec($curl);
	$curl_errno = curl_errno($curl);
	$httpCode = (int) curl_getinfo($curl)["http_code"];
	$error = curl_error($curl);
	curl_close($curl);
	$reply = is_string($content) ? json_decode($content, true) : null;
	$accepted = $curl_errno === 0 && $httpCode >= 200 && $httpCode < 300
		&& $content !== "fail" && (!is_array($reply) || (int) ($reply["status"] ?? 200) === 200);
	if (!$accepted) {
		\think\facade\Log::warning("Legacy async dispatch failed", ["http_code" => $httpCode, "curl_errno" => $curl_errno]);
		foreach ($_data_async_create as $task) {
			$payload = $task["data"];
			if (\App\Services\Logic\CheckoutHostCreation::orderId($payload) > 0
				&& (int) ($reply["data"][$createGroup]["status"] ?? 0) !== 200) {
				app(\App\Services\Logic\CheckoutHostCreation::class)->dispatchFailed($payload,
					"异步开通未收到派发确认（HTTP {$httpCode}，cURL {$curl_errno}），可从后台任务队列重发");
			}
		}
	}
	return ["status" => $accepted ? 200 : 400, "http_code" => $httpCode, "curl_errno" => $curl_errno, "error" => $error, "data" => $reply];
}

function curlTime($url, $timeout = 5)
{
	$data = [];
	$ssl = substr($url, 0, 8) == "https://" ? true : false;
	$curl = curl_init();
	curl_setopt($curl, CURLOPT_URL, $url);
	if ($ssl) {
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 1);
	}
	curl_setopt($curl, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"] ?? "ZJMF Async Worker");
	curl_setopt($curl, CURLOPT_HEADER, 0);
	curl_setopt($curl, CURLOPT_POST, true);
	curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
	curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($curl, CURLOPT_TIMEOUT, max(1, (int) $timeout));
	$content = curl_exec($curl);
	$info = curl_getinfo($curl);
	curl_close($curl);
	return ceil($info["total_time"]);
}
