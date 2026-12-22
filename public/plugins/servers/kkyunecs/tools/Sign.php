<?php

class Sign
{
    /**
     * 签名类型 1-MD5
     */
    const SIGN_TYPE_MD5 = 1;

    /**
     * GetMD5Sign 获取MD5签名
     * @param array $params 请求参数
     * @param string $key 安全密钥
     * @param string 加密串
     * @return string 签名串
     */
    public static function GetMD5Sign(array $params, $key)
    {
        $param = [];
        foreach ($params as $k => $val) {
            if ($k != "sign" && $k != "sign_type" && $val != "") {
                $param[$k] = $val;
            }
        }
        // 排序
        ksort($param);

        $arg = "";
        foreach ($param as $k => $v) {
            $arg .= $k . "=" . htmlspecialchars_decode($v) . "&";
        }
        // 去掉最后一个&字符
        $arg = rtrim($arg, '&');

        // 如果存在转义字符，那么去掉转义
        if (function_exists('get_magic_quotes_gpc') && get_magic_quotes_gpc()) {
            $arg = stripslashes($arg);
        }

        // MD5加密
        return md5($arg . "&key=" . $key);
    }

    /**
     * 构建请求参数
     * @param array $params 请求参数
     * @param string $key 签名密钥
     * @return string 请求参数 json字符串
     */
    public static function BuildRequestArgs(array $params, $key)
    {
        $params['source']         = 'mf_finance';
        $params['source_version'] = (kkyunecs_MetaData()['APIVersion']) ?? '1.0.0';
        $params['request_time'] = date('Y-m-d H:i:s');
        $params['sign_type']    = self::SIGN_TYPE_MD5;
        $params['sign']         = self::GetMD5Sign($params, $key);
        return json_encode($params, 320);
    }

}
