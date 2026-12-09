<?php

/**
 * jwt
 * @param $userId
 * @return mixed
 */
function createJwt($userinfo, $expire = 7200, ?string $clientPassword = null)
{
	$userinfo["credential_type"] ??= empty($userinfo["is_api"]) ? "session" : "api";
	$time = time();
	$token = ["userinfo" => $userinfo, "iss" => "www.idcSmart.com", "aud" => "www.idcSmart.com", "ip" => get_client_ip(), "iat" => $time, "nbf" => $time, "exp" => $time + $expire];
	if ($clientPassword !== null) {
		$token["oauth_password_fingerprint"] = \App\Support\ClientJwt::oauthPasswordFingerprint($clientPassword);
	}
	$jwt = \App\Support\ClientJwt::encode($token);
	$key = "client_user_login_token_" . $jwt;
	\think\facade\Cache::set($key, $userinfo["id"], $expire);
	return $jwt;
}

function userCreateCookie()
{
	$cookie_clientarea_nmae = configuration("cookie_clientarea_nmae");
	if ($cookie_clientarea_nmae) {
		return $cookie_clientarea_nmae;
	}
	$http_host = explode(".", $_SERVER["HTTP_HOST"] ?? "");
	$count = count($http_host);
	if ($count > 2) {
		$domain = $http_host[$count - 2] . "." . $http_host[$count - 1];
	} else {
		$domain = "domain";
	}
	// The cookie name used to be salted with system_license, which never changed per
	// site and only tied the session name to a retired authorization field.
	$cookieNmae = "ZJMF_" . strtoupper(substr(md5($domain), 16));
	updateConfiguration("cookie_clientarea_nmae", $cookieNmae);
	return $cookieNmae;
}

function userSetCookie($jwt)
{
	$cookie = config("database.domain_cookie");
	setcookie(usercreatecookie(), $jwt, [
		"expires" => time() + 7200,
		"path" => "/",
		"domain" => $cookie ?: "",
		"secure" => request()->isSecure(),
		"httponly" => true,
		"samesite" => "Lax",
	]);
}

function userGetCookie()
{
	$userCreateCookie = usercreatecookie();
	return $_COOKIE[$userCreateCookie] ?? "";
}

function userUnsetCookie(?\Illuminate\Http\RedirectResponse $response = null)
{
	$jwt = userGetCookie();
	$uid = is_string($jwt) && $jwt !== ""
		? \Illuminate\Support\Facades\Cache::pull("client_user_login_token_" . $jwt)
		: null;
	$domain = config("database.domain_cookie");
	$expires = time() - 3600;
	foreach ([usercreatecookie(), "OrfLcI2IqQItv0vS"] as $name) {
		foreach ($domain ? [null, $domain] : [null] as $cookieDomain) {
			if ($response) {
				// A host-only cookie must bypass Laravel's default session cookie domain.
				$response->withoutCookie(new \Symfony\Component\HttpFoundation\Cookie(
					$name, null, $expires, "/", $cookieDomain
				));
			} else {
				setcookie($name, "", $expires, "/", $cookieDomain ?? "");
			}
		}
	}

	return $uid;
}

function checkPhoneLogin()
{
	return configuration("allow_login_phone");
}

function checkEmailLogin()
{
	return configuration("allow_login_email");
}

function checWechatLogin()
{
	return configuration("allow_login_wechat");
}

function checkPhoneRegister()
{
	return configuration("allow_register_phone");
}

function checkEmailRegister()
{
	return configuration("allow_register_email");
}

function checkWechatRegister()
{
	return configuration("allow_register_wechat");
}

function checkLoginToken()
{
	$admin_id = session("ADMIN_ID");
	$token = \App\Support\AdminRequestRecord::webToken((int) $admin_id);
	if ($token !== null) {
		if ($token != session("token")) {
			session("AUTH_IDS_" . session("ADMIN_ID"), null);
			session("AUTH_ROLE_IDS_" . session("ADMIN_ID"), null);
			session()->forget("ADMIN_ID");
			session()->forget("name");
			session()->forget("token");
			return 1;
		}
	}
	return 0;
}

function sessionInit()
{
	$cancellation_time = configuration("cancellation_time") ?: 1;
	$lifetime = $cancellation_time * 24 * 60 * 60;
	if (!file_exists("/tmp/session")) {
		mkdir("/tmp/session", 493, true);
	}
	$config = array_merge(config("session"), ["expire" => $lifetime, "path" => "/tmp/session"]);
	\think\facade\Session::init($config);
	session_write_close();
	return true;
}

function judgeApi($uid)
{
	$client = \App\Support\ClientRequestRecord::read((int) $uid);
	$api_open = $client["api_open"];
	if (configuration("allow_resource_api") && $api_open) {
		if (configuration("allow_resource_api_phone") && empty($client["phonenumber"])) {
			return false;
		}
		if (configuration("allow_resource_api_realname") && !checkcertify($uid)) {
			return false;
		}
		return true;
	}
	return false;
}
