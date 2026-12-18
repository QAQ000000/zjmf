<?php

namespace App\Services\Http;

use App\Support\ResourcePoolEndpoint;
use InvalidArgumentException;

/**
 * Legacy cURL transport. Each entry point keeps its original response contract.
 */
class LegacyHttpClient
{
    public function upload($url, $filepath, $filename)
    {
        return $this->uploadFile($url, $filepath, $filename, null);
    }

    public function downstreamUpload(string $url, string $filepath, string $filename): string|false
    {
        try {
            $endpoint = app(PublicHttpEndpoint::class)->inspect($url);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $this->uploadFile($url, $filepath, $filename, $endpoint);
    }

    private function uploadFile($url, $filepath, $filename, ?array $endpoint)
    {
        if (!file_exists($filepath)) {
            return false;
        }
        $file = new \CURLFile(realpath($filepath));
        $file->setPostFilename($filename ?: 'file'.substr($filepath, strrpos($filepath, '.')));
        $handle = curl_init($url);
        OutboundTls::configure($handle, $endpoint !== null || ResourcePoolEndpoint::protects($url));
        if ($endpoint !== null) {
            curl_setopt_array($handle, PublicHttpEndpoint::curlOptions($endpoint) + [CURLOPT_TIMEOUT => 30]);
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['file' => $file],
        ]);
        $output = curl_exec($handle);
        if ($endpoint !== null && curl_getinfo($handle, CURLINFO_HTTP_CODE) !== 200) {
            $output = false;
        }
        curl_close($handle);

        return $output;
    }

    public function request($url, $data = [], $timeout = 30, $request = "POST", $header = [])
    {
        return $this->sendRequest($url, $data, $timeout, $request, $header, null);
    }

    public function downstreamRequest(string $url, array $data, int $timeout = 30): mixed
    {
        try {
            $endpoint = app(PublicHttpEndpoint::class)->inspect($url);
        } catch (InvalidArgumentException $error) {
            return ['status' => 400, 'msg' => $error->getMessage()];
        }

        return $this->sendRequest($url, $data, $timeout, 'POST', [], $endpoint);
    }

    private function sendRequest($url, $data, $timeout, $request, $header, ?array $endpoint)
    {
        $curl = curl_init();
        $resourcePool = ResourcePoolEndpoint::protects($url);
        $request = strtoupper($request);
        if ($request == "GET") {
            $s = "";
            if (!empty($data)) {
                foreach ($data as $k => $v) {
                    if (empty($v)) {
                        $data[$k] = $v ?? "";
                    }
                }
                $s = http_build_query($data);
            }
            if ($s) {
                $s = "?" . $s;
            }
            curl_setopt($curl, CURLOPT_URL, $url . $s);
        } else {
            curl_setopt($curl, CURLOPT_URL, $url);
        }
        curl_setopt($curl, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($curl, CURLOPT_USERAGENT, "Mozilla/5.0 (compatible; MSIE 5.01; Windows NT 5.0)");
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, !$resourcePool);
        curl_setopt($curl, CURLOPT_HEADER, 0);
        curl_setopt($curl, CURLOPT_REFERER, request()->host());
        OutboundTls::configure($curl, $endpoint !== null || $resourcePool);
        if ($endpoint !== null) {
            curl_setopt_array($curl, PublicHttpEndpoint::curlOptions($endpoint));
        }
        if ($request == "GET") {
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($curl, CURLOPT_HTTPGET, 1);
        }
        if ($request == "POST") {
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($curl, CURLOPT_POST, 1);
            if (is_array($data)) {
                curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($data));
            } else {
                curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
            }
        }
        if ($request == "PUT" || $request == "DELETE") {
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $request);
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
        // Some upstream gateways abort the initial TLS handshake. Retry TLS 1.2 only
        // before any HTTP exchange, so an order or other POST cannot be submitted twice.
        $elapsed = curl_getinfo($curl, CURLINFO_TOTAL_TIME);
        if (curl_errno($curl) === CURLE_SSL_CONNECT_ERROR
            && curl_getinfo($curl, CURLINFO_HTTP_CODE) === 0
            && curl_getinfo($curl, CURLINFO_REDIRECT_COUNT) === 0
            && ($timeout <= 0 || $elapsed < $timeout)) {
            if ($timeout > 0) {
                curl_setopt($curl, CURLOPT_TIMEOUT_MS, max(1, (int) ceil(($timeout - $elapsed) * 1000)));
            }
            curl_setopt($curl, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2 | CURL_SSLVERSION_MAX_TLSv1_2);
            $content = curl_exec($curl);
        }
        $error = curl_error($curl);
        if (!empty($error)) {
            curl_close($curl);
            return ["status" => 400, "msg" => "CURL ERROR:" . $error];
        }
        $http_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
        if ($http_code == 200) {
            $result = json_decode($content, true);
        } else {
            $result["status"] = 400;
            $result["msg"] = "请求失败,HTTP状态码:" . $http_code;
            $result["http_code"] = $http_code;
            $result["content"] = $content;
        }
        return $result;
    }

    public function batchPost($data, $timeout = 30)
    {
        $queue = curl_multi_init();
        $map = [];
        foreach ($data as $k => $v) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $v["url"]);
            OutboundTls::configure($ch, ResourcePoolEndpoint::protects($v['url']));
            curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"] ?? "ZJMF Admin");
            curl_setopt($ch, CURLOPT_HEADER, 0);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($v["data"]));
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            curl_multi_add_handle($queue, $ch);
            $map[$k] = $ch;
        }
        $active = null;
        do {
            $mrc = curl_multi_exec($queue, $active);
        } while ($mrc == CURLM_CALL_MULTI_PERFORM);
        while ($active > 0 && $mrc == CURLM_OK) {
            if (curl_multi_select($queue, 1) != -1) {
                do {
                    $mrc = curl_multi_exec($queue, $active);
                } while ($mrc == CURLM_CALL_MULTI_PERFORM);
            }
        }
        $responses = [];
        foreach ($map as $k => $ch) {
            $res = curl_multi_getcontent($ch);
            $info = curl_getinfo($ch);
            $error = curl_error($ch);
            $curl_errno = curl_errno($ch);
            if (!empty($error)) {
                $output["status"] = 500;
                $output["msg"] = $error;
                $responses[$k] = $output;
            } else {
                $responses[$k] = ["status" => 200, "http_code" => $info["http_code"], "data" => json_decode($res, true)];
            }
            curl_multi_remove_handle($queue, $ch);
            curl_close($ch);
        }
        curl_multi_close($queue);
        return $responses;
    }

    public function batch($data, $request = "POST", $timeout = 30)
    {
        $request = strtoupper($request);
        $queue = curl_multi_init();
        $map = [];
        foreach ($data as $k => $v) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $v["url"]);
            OutboundTls::configure($ch, ResourcePoolEndpoint::protects($v['url']));
            curl_setopt($ch, CURLOPT_USERAGENT, $_SERVER["HTTP_USER_AGENT"] ?? "ZJMF Admin");
            curl_setopt($ch, CURLOPT_HEADER, 0);
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 1);
            curl_setopt($ch, CURLOPT_NOSIGNAL, true);
            if ($request == "GET") {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_HTTPGET, 1);
            }
            if ($request == "POST") {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_POST, 1);
                if (is_array($v["data"])) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($v["data"]));
                } else {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $v["data"]);
                }
            }
            if ($request == "PUT" || $request == "DELETE") {
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $request);
                if (is_array($v["data"])) {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($v["data"]));
                } else {
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $v["data"]);
                }
            }
            if (!empty($v["header"])) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $v["header"]);
            }
            curl_multi_add_handle($queue, $ch);
            $map[$k] = $ch;
        }
        $active = null;
        do {
            $mrc = curl_multi_exec($queue, $active);
        } while ($mrc == CURLM_CALL_MULTI_PERFORM);
        while ($active > 0 && $mrc == CURLM_OK) {
            if (curl_multi_select($queue, 1) != -1) {
                do {
                    $mrc = curl_multi_exec($queue, $active);
                } while ($mrc == CURLM_CALL_MULTI_PERFORM);
            }
        }
        $responses = [];
        foreach ($map as $k => $ch) {
            $res = curl_multi_getcontent($ch);
            $info = curl_getinfo($ch);
            $error = curl_error($ch);
            $curl_errno = curl_errno($ch);
            if (!empty($error)) {
                $output["status"] = 500;
                $output["http_code"] = $info["http_code"];
                $output["msg"] = $error;
                $responses[$k] = $output;
            } else {
                $responses[$k] = ["status" => 200, "http_code" => $info["http_code"], "data" => json_decode($res, true) ?: []];
            }
            curl_multi_remove_handle($queue, $ch);
            curl_close($ch);
        }
        curl_multi_close($queue);
        return $responses;
    }
}
