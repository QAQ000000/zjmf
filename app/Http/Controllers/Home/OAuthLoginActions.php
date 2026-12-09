<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Logic\OAuthAccessTokens;
use App\Services\Security\OAuthRedirectPolicy;

trait OAuthLoginActions
{
	public function loginAccessToken(\think\Request $request)
	{
		$data = ["Oauth" => []];
		$param = $request->param();
		$redirect_url = $param["redirect_url"] ?? "";
		$redirectPolicy = app(OAuthRedirectPolicy::class);
		if (($redirect = $redirectPolicy->allowed($redirect_url)) === null) {
			return response("回调地址不被允许", 400);
		}
		$redirect_url = (string) $redirect;
		$action = isset($param["action"]) ? $param["action"] : "";
		$Login = controller("Login");
		if ($request->isPost()) {
			if ($action == "phone_code") {
				$result = $Login->mobileLoginVerify();
			} elseif ($action == "phone") {
				$result = $Login->phonePassLogin();
			} else {
				$result = $Login->emailLogin();
			}
			$jwt = $result["jwt"] ?? "";
			$token = $result["status"] == 200 ? app(OAuthAccessTokens::class)->issueForSession($jwt) : null;
			if ($token !== null) {
				userSetCookie($result["jwt"]);

				return redirect()->away($redirectPolicy->withAccessToken($redirect, $token));
			} else {
				$data["ErrorMsg"] = $result["status"] == 200 ? "登录失效,请重新登录" : $result["msg"];
			}
		}
		$mobileLoginVerifyPage = $Login->mobileLoginVerifyPage();
		$LoginRegisterIndex = $Login->LoginRegisterIndex();
		$dataLogin["allow_login_register_sms_global"] = $LoginRegisterIndex["data"]["allow_login_register_sms_global"];
		$dataLogin["allow_login_email"] = $LoginRegisterIndex["data"]["allow_login_email"];
		$dataLogin["allow_login_phone"] = $LoginRegisterIndex["data"]["allow_login_phone"];
		$dataLogin["allow_id"] = $LoginRegisterIndex["data"]["allow_id"];
		$dataLogin += app(CaptchaManager::class)->flags(CaptchaManager::LOGIN_PURPOSES);
		$dataLogin["second_verify_action_home_login"] = 0;
		if ($LoginRegisterIndex["data"]["allow_second_verify"] == 1) {
			if (in_array("login", $LoginRegisterIndex["data"]["second_verify_action_home"])) {
				$dataLogin["second_verify_action_home_login"] = 1;
			}
		}
		$data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
		$data["Login"] = $dataLogin;
		$data["Title"] = get_title_lang("title_login");
		$data["redirect_url"] = $redirect_url;
		return $this->view("loginaccesstoken", $data);
	}
}
