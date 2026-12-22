<?php

class Aes
{
    /**
     * Aes-Ecb加密
     * @param string $str 明文
     * @param string $key 加密密钥
     * @param false|string 密文
     */
    public static function EcbEncrypt($str, $key)
    {
        $encrypt = openssl_encrypt($str, 'AES-256-ECB', $key, OPENSSL_RAW_DATA);
        return urlencode(base64_encode($encrypt));
    }

    /**
     * Aes-Ecb加密
     * @param string $str 密文
     * @param string $key 解密密钥
     * @param false|string 明文
     */
    public static function EcbDecrypt($str, $key)
    {
        $encrypt = base64_decode(urldecode($str));
        return openssl_decrypt($encrypt, 'AES-256-ECB', $key, OPENSSL_RAW_DATA);
    }
}
