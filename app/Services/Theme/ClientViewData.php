<?php

namespace App\Services\Theme;

use App\Http\Middleware\Check;
use App\Services\Captcha\CaptchaManager;
use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;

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
        if (!is_string($jwt) || $jwt === '') {
            return [];
        }
        $session = request()->duplicate();
        $identity = app(Check::class)->authenticateClientToken($session, html_entity_decode($jwt));
        if (($identity['status'] ?? null) !== 1001) {
            return [];
        }
        $uid = (int) $identity['id'];
        $fields = ContactPermissions::allows($session, 'profile')
            ? 'username,sex,avatar,companyname,email,country,province,city,address1,phonenumber,lastloginip,language,status,id'
            : 'id';
        if (ContactPermissions::allows($session, 'invoices')) {
            $fields .= ',credit';
        }
        $userinfo = ClientRequestRecord::project($uid, $fields) ?? [];
        if (is_string($strjwt)) {
            $userinfo['uid'] = $uid;
        }

        return $userinfo;
    }
}
