<?php

namespace App\Http\Controllers\Api;

use App\Services\Captcha\CaptchaManager;
use App\Services\Logic\OAuthAccessTokens;
use App\Services\Security\OAuthRedirectPolicy;
use app\home\model\ClientsModel;
use think\facade\Cache;

class OauthController
{
	private const DISABLED_ACCOUNT = "该帐号已停用/关闭，请联系管理员处理";

	public function __construct(private readonly OAuthAccessTokens $tokens)
	{
	}

	/**
	 * @title 获取登陆页数据
	 * @return \think\response\Jsonp
	 */
	public function logined()
	{
		$Login = new \App\Http\Controllers\Home\LoginController();
		$mobileLoginVerifyPage = $Login->mobileLoginVerifyPage();
		if (is_object($mobileLoginVerifyPage)) {
			$mobileLoginVerifyPage = $mobileLoginVerifyPage->getData(true);
		}
		$LoginRegisterIndex = $Login->LoginRegisterIndex();
		if (is_object($LoginRegisterIndex)) {
			$LoginRegisterIndex = $LoginRegisterIndex->getData(true);
		}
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
		$data["authorize_json_web_token"] = $data["user"] = "";
		$jwt = userGetCookie();
		if ($client = $this->tokens->activeSessionClient($jwt)) {
			$data["user"] = array_intersect_key($client, array_flip(["username", "phonenumber", "email"]));
			$data["authorize_json_web_token"] = bin2hex(random_bytes(16));
			Cache::set($this->authorizeTokenCacheKey($jwt), [
				"token" => $data["authorize_json_web_token"],
				"password_fingerprint" => $this->tokens->passwordFingerprint($client),
			], 3600);
		}
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 账号授权获取AccessToken
	 * @param Request $request
	 * @return array|\think\Response|\think\response\Json
	 */
	public function accountGetAccessToken(\think\Request $request)
	{
		$param = $request->param();
		$redirect_url = $param["redirect_url"] ?? "";
		if (empty($redirect_url)) {
			return json(["status" => 400, "msg" => "回调地址redirect_url 不能为空！", "data" => []]);
		}
		$redirectPolicy = app(OAuthRedirectPolicy::class);
		if (($redirect = $redirectPolicy->allowed($redirect_url)) === null) {
			return json(["status" => 400, "msg" => "回调地址不被允许", "data" => []]);
		}
		$action = isset($param["action"]) ? $param["action"] : "";
		$Login = new \App\Http\Controllers\Home\LoginController();
		if ($action == "phone_code") {
			$result = $Login->mobileLoginVerify();
		} elseif ($action == "phone") {
			$result = $Login->phonePassLogin();
		} else {
			$result = $Login->emailLogin();
		}
		if (is_object($result)) {
			$result = $result->getData(true);
		}
		if ($result["status"] == 200) {
			$jwt = $result["jwt"] ?? "";
			$token = $this->tokens->issueForSession($jwt);
			if ($token === null) {
				return json(["status" => 400, "msg" => "登录失效,请重新登录", "data" => []]);
			}
			userSetCookie($jwt);

			$redirect_url = $redirectPolicy->withAccessToken($redirect, $token);
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["redirect_url" => $redirect_url]]);
		}
		return json(["status" => $result["status"], "msg" => $result["msg"], "data" => []] + array_intersect_key($result, ["require_captcha" => true]));
	}
	/**
	 * @title 自动授权获取AccessToken
	 * @param Request $request
	 * @return array|\think\Response|\think\response\Json
	 */
	public function automaticGetAccessToken(\think\Request $request)
	{
		$param = $request->param();
		$redirect_url = $param["redirect_url"] ?? "";
		if (empty($redirect_url)) {
			return json(["status" => 400, "msg" => "回调地址redirect_url 不能为空！", "data" => []]);
		}
		$redirectPolicy = app(OAuthRedirectPolicy::class);
		if (($redirect = $redirectPolicy->allowed($redirect_url)) === null) {
			return json(["status" => 400, "msg" => "回调地址不被允许", "data" => []]);
		}
		$jwt = userGetCookie();
		$client = $this->tokens->activeSessionClient($jwt);
		$challenge = $client === null ? null : Cache::get($this->authorizeTokenCacheKey($jwt));
		if (!is_array($challenge) || !$this->tokens->matchesPassword($challenge, $client)) {
			return json(["status" => 400, "msg" => "自动授权Authorize Json Web Token 已失效！", "data" => []]);
		}
		$authorize_json_web_token = $param["authorize_json_web_token"] ?? "";
		if (!is_string($authorize_json_web_token) || !hash_equals($challenge["token"] ?? "", $authorize_json_web_token)) {
			return json(["status" => 400, "msg" => "自动授权Authorize Json Web Token 错误！", "data" => []]);
		}
		$token = md5($jwt);
		$redirect_url = $redirectPolicy->withAccessToken($redirect, $token);
		$this->tokens->storeAccessToken($token, $client, true);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["redirect_url" => $redirect_url]]);
	}
	/**
	 * @title 使用AccessToken 获取用户授权数据
	 * @param Request $request
	 * @return array|\think\Response|\think\response\Json
	 */
	public function getUserInfo(\think\Request $request)
	{
		$param = $request->param();
		$access_token = $param["access_token"] ?? "";
		if (!is_string($access_token) || !preg_match("/^[a-f0-9]{32}$/iD", $access_token)) {
			return json(["status" => 400, "msg" => "Access Token 错误！", "data" => []]);
		}
		$client = $this->tokens->accessTokenClient($access_token);
		if ($client === null) {
			return json(["status" => 400, "msg" => "Access Token 已失效！", "data" => []]);
		}
		$user_info = array_intersect_key($client, array_flip(["id", "username", "phonenumber", "email", "credit"]));
		$user_certifi = (new ClientsModel())->getUserCertifi($client["id"]);
		// The direct grant includes the client ID; the browser grant keeps its original projection.
		if ($client["session_based"]) {
			unset($user_info["id"]);
		}
		$user_info["user_certifi"] = 0;
		$user_info["real_name"] = "";
		if ($user_certifi) {
			$user_info["user_certifi"] = 1000;
			$user_info["real_name"] = $user_certifi["auth_real_name"] ?? "";
		}
		return json(["status" => 200, "msg" => "", "data" => $user_info]);
	}
	/**
	 * @title 账号授权获取AccessToken -直接使用账号密码获取
	 * @param Request $request
	 * @return array|\think\Response|\think\response\Json
	 */
	public function accountGetAccessTokenDirect(\think\Request $request)
	{
		$param = $request->param();
		$account = $param["account"] ?? "";
		$password = $param["password"] ?? null;
		if ((!is_string($account) && !is_int($account)) || empty($account)
			|| (!is_string($password) && !is_int($password))) {
			return json(["status" => 400, "msg" => "账号或密码错误"]);
		}
		$clients = new ClientsModel();
		$ip = get_client_ip(0, true);
		$attempt = $clients->login_get($ip);
		if ($attempt["status"] === 400) {
			return json($attempt);
		}
		$field = str_contains((string) $account, "@") ? "email" : "phonenumber";
		$client = $clients->getClientByField($field, $account, OAuthAccessTokens::CLIENT_FIELDS);
		if (!$client || !cmf_compare_password((string) $password, $client["password"])) {
			$clients->login_inc($ip);
			return json(["status" => 400, "msg" => "账号或密码错误"]);
		}
		if ((int) $client["status"] !== 1) {
			return json(["status" => 400, "msg" => self::DISABLED_ACCOUNT]);
		}
		$client["password"] = \App\Support\PasswordHashes::upgrade("clients", (int) $client["id"], (string) $password, $client["password"]);
		$token = bin2hex(random_bytes(16));
		$this->tokens->storeAccessToken($token, $client, false);
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => ["access_token" => $token]]);
	}

	private function authorizeTokenCacheKey(string $jwt): string
	{
		return "oauth_authorize_token_" . hash("sha256", $jwt);
	}
}
