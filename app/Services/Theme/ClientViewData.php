<?php

namespace App\Services\Theme;

use App\Services\Captcha\CaptchaManager;
use App\Support\ClientRequestRecord;

final class ClientViewData
{
    public function verify()
    {
        return app(CaptchaManager::class)->flags(CaptchaManager::PURPOSES)
            + ["allow_cancel_captcha" => configuration("allow_cancel_captcha")];
    }

    public function userinfo($strjwt = "")
    {
        $jwt = is_string($strjwt) ? $strjwt : userGetCookie();
        $jwt = html_entity_decode($jwt);
        $uid = \think\facade\Cache::get("client_user_login_token_" . $jwt);
        if ($uid) {
            try {
                $jwtAuth = json_encode(\App\Support\ClientJwt::decode($jwt));
            } catch (\UnexpectedValueException) {
                return [];
            }
            $authInfo = json_decode($jwtAuth, true);
            $checkJwtToken = ["status" => 1001, "msg" => "Token验证通过", "id" => $authInfo["userinfo"]["id"], "nbf" => $authInfo["nbf"], "ip" => $authInfo["ip"], "contactid" => $authInfo["userinfo"]["contactid"] ?? 0, "username" => $authInfo["userinfo"]["username"]];
            $pass = \think\facade\Cache::get("client_user_update_pass_" . $uid);
            if ($pass && $checkJwtToken["nbf"] < $pass) {
                $authInfo = false;
            }
            $ip_check = configuration("home_ip_check");
            if (get_client_ip() !== $checkJwtToken["ip"] && $ip_check == 1) {
                $authInfo = false;
            }
        } else {
            $authInfo = false;
        }
        if ($authInfo) {
            $userinfo = ClientRequestRecord::project((int) $uid, "username,sex,avatar,companyname,email,country,province,city,address1,phonenumber,lastloginip,credit,language,status,id");
        } else {
            $userinfo = [];
        }
        if (is_string($strjwt)) {
            $userinfo["uid"] = $uid;
        }
        return $userinfo;
    }
}
