<?php

/**
 * get请求
 * @param $url
 * @return bool|mixed|string
 */
function get_data($url)
{
	$ch = curl_init();
	curl_setopt($ch, CURLOPT_URL, $url);
	curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
	$dom = curl_exec($ch);
	curl_close($ch);
	$dom = json_decode($dom, true);
	return $dom;
}

function getCurlRequest($url, $refer = "", $timeout = 15)
{
	if ($url === null || $url === "") {
		return false;
	}
	$ssl = stripos($url, "https://") === 0 ? true : false;
	$curlObj = curl_init();
	$options = [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_AUTOREFERER => 1, CURLOPT_USERAGENT => "Mozilla/5.0 (compatible; MSIE 5.01; Windows NT 5.0)", CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0, CURLOPT_HTTPHEADER => ["Expect:"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4];
	if ($refer) {
		$options[CURLOPT_REFERER] = $refer;
	}
	if ($ssl) {
		$options[CURLOPT_SSL_VERIFYHOST] = false;
		$options[CURLOPT_SSL_VERIFYPEER] = false;
	}
	curl_setopt_array($curlObj, $options);
	$returnData = curl_exec($curlObj);
	curl_close($curlObj);
	return $returnData;
}

function postRequest($url, $data, $refer = "", $timeout = 10, $header = [])
{
	$curlObj = curl_init();
	$ssl = stripos($url, "https://") === 0 ? true : false;
	$options = [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => 1, CURLOPT_POST => 1, CURLOPT_POSTFIELDS => $data, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_AUTOREFERER => 1, CURLOPT_USERAGENT => "Mozilla/5.0 (compatible; MSIE 5.01; Windows NT 5.0)", CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0, CURLOPT_HTTPHEADER => ["Expect:"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_REFERER => $refer, CURLOPT_COOKIE => ""];
	if (!empty($header)) {
		$options[CURLOPT_HTTPHEADER] = $header;
		$options[CURLOPT_USERAGENT] = $header["CURLOPT_USERAGENT"] ?? $options[CURLOPT_USERAGENT];
		$options[CURLOPT_COOKIE] = $header["CURLOPT_COOKIE"] ?? $options[CURLOPT_COOKIE];
	}
	if ($refer) {
		$options[CURLOPT_REFERER] = $refer;
	}
	if ($ssl) {
		$options[CURLOPT_SSL_VERIFYHOST] = false;
		$options[CURLOPT_SSL_VERIFYPEER] = false;
	}
	curl_setopt_array($curlObj, $options);
	$returnData = curl_exec($curlObj);
	if (curl_errno($curlObj)) {
		$returnData = curl_error($curlObj);
	}
	curl_close($curlObj);
	return $returnData;
}

function getRequest($url, $data, $refer = "", $timeout = 10, $header = [])
{
	$curlObj = curl_init();
	$ssl = stripos($url, "https://") === 0 ? true : false;
	$options = [CURLOPT_URL => $url . "?" . http_build_query($data), CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_AUTOREFERER => 1, CURLOPT_USERAGENT => "Mozilla/5.0 (compatible; MSIE 5.01; Windows NT 5.0)", CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0, CURLOPT_HTTPHEADER => ["Expect:"], CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4, CURLOPT_REFERER => $refer, CURLOPT_COOKIE => "", CURLOPT_CUSTOMREQUEST => "GET"];
	if (!empty($header)) {
		$options[CURLOPT_HTTPHEADER] = $header;
		$options[CURLOPT_USERAGENT] = $header["CURLOPT_USERAGENT"] ?? $options[CURLOPT_USERAGENT];
		$options[CURLOPT_COOKIE] = $header["CURLOPT_COOKIE"] ?? $options[CURLOPT_COOKIE];
	}
	if ($refer) {
		$options[CURLOPT_REFERER] = $refer;
	}
	if ($ssl) {
		$options[CURLOPT_SSL_VERIFYHOST] = false;
		$options[CURLOPT_SSL_VERIFYPEER] = false;
	}
	curl_setopt_array($curlObj, $options);
	$returnData = curl_exec($curlObj);
	if (curl_errno($curlObj)) {
		$returnData = curl_error($curlObj);
	}
	curl_close($curlObj);
	return $returnData;
}

function batch_curl_post($data, $timeout = 30)
{
	return app(\App\Services\Http\LegacyHttpClient::class)->batchPost($data, $timeout);
}

/**
 * GOOGLE翻译 汉英
 */
function googleTran($text)
{
	return $text;
	exit;
	if (empty($text)) {
		return "";
	}
	$wf = file_get_contents("http://translate.google.cn/translate_t?sl=zh-CN&tl=en&text=" . urlencode($text) . "#");
	if (false === $wf || empty($wf)) {
		return false;
	}
	$return = "";
	$wf = mb_substr($wf, 14000, 28100, "utf-8");
	$wf = strip_tags($wf);
	$star = strpos($wf, "英语中文(简体)日语");
	if (false === $star) {
		return false;
	}
	$end = strpos($wf, "Alpha字典");
	if (false === $end) {
		return false;
	}
	$return = strip_tags(substr($wf, $star + 18, $end - $star - 18));
	return $return;
}

function batch_curl($data, $request = "POST", $timeout = 30)
{
	return app(\App\Services\Http\LegacyHttpClient::class)->batch($data, $request, $timeout);
}

function httpstothree($appcode, $querys, $num)
{
	$host = "https://api11.aliyun.venuscn.com";
	$path = "/cert/bank-card/" . $num;
	$method = "GET";
	$appcode = $appcode;
	$headers = [];
	array_push($headers, "Authorization:APPCODE " . $appcode);
	$bodys = "";
	$url = $host . $path . "?" . $querys;
	$curl = curl_init();
	curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
	curl_setopt($curl, CURLOPT_URL, $url);
	curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
	curl_setopt($curl, CURLOPT_FAILONERROR, false);
	curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
	curl_setopt($curl, CURLOPT_HEADER, false);
	if (1 == strpos("\$" . $host, "https://")) {
		curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
	}
	$result = curl_exec($curl);
	curl_close($curl);
	return json_decode($result, true);
}

function curlUpload($url = "", $filepath = "", $filename = "")
{
	return app(\App\Services\Http\LegacyHttpClient::class)->upload($url, $filepath, $filename);
}
