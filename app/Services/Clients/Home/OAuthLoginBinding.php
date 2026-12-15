<?php

namespace App\Services\Clients\Home;

use App\Services\Security\LoginPlugins;
use App\Services\Security\RegistrationEmailAllowlist;
use Illuminate\Http\JsonResponse;

final class OAuthLoginBinding
{
	public function callbackInfo(): array
	{
		return ["callbackBind" => $_SESSION["oauth"]["callbackBind"] ?? 0];
	}

	public function bindLoginEmail(\think\Request $request)
	{
		if ($request->isPost()) {
			$validate = new \think\Validate(["email" => "require", "code" => "require"]);
			$validate->message(["email.require" => "邮箱不能为空", "code.require" => "验证码必填"]);
			$data = $request->param();
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = is_string($data["email"]) ? trim($data["email"]) : "";
			if (!\think\facade\Validate::isEmail($email)) {
				return json(["status" => 400, "msg" => "请输入正确的邮箱"]);
			}
			$code = tp_cache("registeremail" . $email);
			if (empty($code)) {
				return json(["status" => 400, "msg" => "验证码已过期"]);
			}
			if (trim($data["code"]) != $code) {
				return json(["status" => 400, "msg" => "验证码错误"]);
			}
			if (empty($_SESSION["oauth"]["dirName"]) || empty($_SESSION["oauth"]["openid"])) {
				return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
			$client = \App\Support\ThinkDbBridge::name("clients")->where("email", $email)->find();
			return $this->completeLoginBinding($client, ["email" => $email], 2);
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	public function bindLoginPhone(\think\Request $request)
	{
		if ($request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位", "code.require" => "验证码必填"]);
			$data = $request->param();
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$phone_code = trim($data["phone_code"] ?? 86);
			$mobile = trim($data["phone"]);
			if ($phone_code == "+86" || $phone_code == "86" || $phone_code == "") {
				$phone = $mobile;
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . "-" . $mobile;
				} else {
					$phone = $phone_code . "-" . $mobile;
				}
			}
			if (!cmf_check_mobile($phone)) {
				return json(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
			$code = tp_cache("registertel" . $mobile);
			if (empty($code)) {
				return json(["status" => 400, "msg" => "验证码已过期"]);
			}
			if (trim($data["code"]) != $code) {
				return json(["status" => 400, "msg" => "验证码错误"]);
			}
			if (empty($_SESSION["oauth"]["dirName"]) || empty($_SESSION["oauth"]["openid"])) {
				return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
			$client = \App\Support\ThinkDbBridge::name("clients")->where("phone_code", $phone_code)->where("phonenumber", $phone)->find();
			return $this->completeLoginBinding($client, ["phone_code" => $phone_code, "phonenumber" => $mobile], 1);
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	private function completeLoginBinding(?array $client, array $registrationData, int $type)
	{
		if (LoginPlugins::driverClass($_SESSION["oauth"]["dirName"]) === null) {
			unset($_SESSION["oauth"]);
			return json(["status" => 400, "msg" => "第三方登录方式不可用", "oauthStatus" => "invalid"]);
		}
		$binding = [
			"type" => $_SESSION["oauth"]["dirName"],
			"openid" => $_SESSION["oauth"]["openid"],
			"oauth" => $_SESSION["oauth"]["new_data"] ?? [],
		];
		if (empty($client["id"])) {
			if ($type === 2 && !app(RegistrationEmailAllowlist::class)->allows($registrationData["email"])) {
				return json(["status" => 400, "msg" => "该邮箱域名不允许注册"]);
			}
			$result = $this->registerLinkedClient($registrationData, $type, $binding);
			unset($_SESSION["oauth"]);
			return $result;
		}

		$binding["uid"] = $client["id"];
		$oauthModel = new \app\home\model\OauthModel();
		$bindCheck = $oauthModel->bindCheck($binding);
		if ($bindCheck["status"] !== 200) {
			unset($_SESSION["oauth"]);
			return json($bindCheck + ["oauthStatus" => "invalid"]);
		}
		$login = (new \app\home\model\ClientsModel())->emailOauth(["id" => $client["id"]]);
		if (($this->responseData($login)["status"] ?? 400) !== 200) {
			return $login ?? json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		$bind = $oauthModel->bind($binding);
		unset($_SESSION["oauth"]);
		return $bind["status"] === 200 ? json($login) : json($bind + ["oauthStatus" => "invalid"]);
	}

	public function registerLinkedClient(array $user, int $type, array $binding)
	{
		$user["password"] = "";
		$user["sale_id"] = app(RegistrationSalesperson::class)->select(-1);
		$registration = (new \app\home\model\ClientsModel())->register($user, $type, withoutPassword: true);
		if (($this->responseData($registration)["status"] ?? 400) !== 200) {
			return $registration;
		}
		$uid = cmf_get_current_user_id();
		if ($uid <= 0) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE"), "oauthStatus" => "invalid"]);
		}
		$bind = (new \app\home\model\OauthModel())->bind($binding + ["uid" => $uid, "new_data" => $binding["oauth"]]);
		return $bind["status"] === 200 ? $registration : json($bind + ["oauthStatus" => "invalid"]);
	}

	public function responseData($response): array
	{
		if ($response instanceof JsonResponse) {
			$response = $response->getData(true);
		}
		return is_array($response) ? $response : [];
	}
}
