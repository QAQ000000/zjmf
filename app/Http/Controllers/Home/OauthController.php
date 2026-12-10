<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\RegistrationEmailAllowlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * @title 前台三方登录接口
 * @description 三方登录接口说明
 */
class OauthController extends CommonController
{
	private $modules = "oauth";
	private ?string $domain = null;
	public function __construct()
	{
		if (session_status() !== PHP_SESSION_ACTIVE) {
			session_start();
		}
		$this->domain = configuration("domain");
	}
	/**
	 * @title 三方登录
	 * @description 接口说明:所有激活启用的三方登录
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /oauth
	 * @method GET
	 * @return .url:'跳转地址',
	 * @return .img:'三方logo图片',
	 * @return .name:'模块名称',
	 */
	public function listing()
	{
		$plugins = [];
		$list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules, "status" => 1])->order("order", "asc")->select();
		$oauth = array_map("basename", glob(plugin_root() . "{$this->modules}/*", GLOB_ONLYDIR));
		$oauth2 = array_map("basename", glob(WEB_ROOT . "plugins/{$this->modules}/*", GLOB_ONLYDIR));
		foreach ($list as $k => $plugin) {
			if (!$plugin["config"]) {
				continue;
			}
			$plugins[$k]["name"] = $plugin["title"];
			$plugins[$k]["dirName"] = $plugin["name"];
			$plugins[$k]["url"] = $this->domain . "/oauth/url/" . $plugin["name"];
			$class = cmf_get_oauthPlugin_class_shd($plugin["name"], $this->modules);
			$obj = new $class();
			$meta = $obj->meta();
			$oauth_img = null;
			if (in_array($plugin["name"], $oauth)) {
				$oauth_img = plugin_root() . "oauth/{$plugin["name"]}/{$meta["logo_url"]}";
			}
			if (in_array($plugin["name"], $oauth2)) {
				$oauth_img = WEB_ROOT . "plugins/oauth/{$plugin["name"]}/{$meta["logo_url"]}";
			}
			$plugins[$k]["img"] = \App\Services\Theme\ThemeOutput::oauthImage(base64EncodeImage($oauth_img), 40);
		}
		return jsonrule(["data" => $plugins, "status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * title 跳转到登录授权网址
	 * description 接口说明:跳转到登录授权网址
	 * 时间 2020/11/30
	 * author xionglingyuan
	 * url /oauth/url/[:dirName]
	 * method GET
	 */
	public function url(\think\Request $request)
	{
		if (empty($request->dirName)) {
		}
		$pluginDb = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules, "name" => $request->dirName])->field("config")->find();
		if (!$pluginDb["config"]) {
		}
		$config = json_decode($pluginDb["config"], true);
		$class = cmf_get_oauthPlugin_class_shd($request->dirName, $this->modules);
		if (!class_exists($class)) {
		}
		$obj = new $class();
		$params["name"] = $request->dirName;
		$params["callback"] = $this->domain . "/oauth/callback/" . $request->dirName;
		$paramsArray = array_merge($params, $config);
		$data["url"] = $obj->url($paramsArray);
		$_SESSION["oauth"]["headerLoginUrl"] = $this->domain . "/bind";
		$_SESSION["oauth"]["headerClientsUrl"] = $this->domain . "/clientarea";
		header("Location:{$data["url"]}");
		exit;
	}
	/**
	 * title 回调地址
	 * description 接口说明:回调地址
	 * 时间 2020/11/30
	 * author xionglingyuan
	 * url /oauth/callback/[:dirName]
	 * method GET
	 * return .openid:'第三方授权用户唯一ID',
	 * return .data['username']:'获取的用户名',
	 * return .data['sex']:'获取的性别',
	 * return .data['province']:'省',
	 * return .data['city']:'市',
	 * return .data['avatar']:'头像',
	 */
	public function callback(\think\Request $request)
	{
		$headerLoginUrl = $_SESSION["oauth"]["headerLoginUrl"] ?? "";
		$headerClientsUrl = $_SESSION["oauth"]["headerClientsUrl"] ?? $this->domain . "/clientarea";
		unset($_SESSION["oauth"]["headerLoginUrl"]);
		unset($_SESSION["oauth"]["headerClientsUrl"]);
		if (!$headerLoginUrl) {
			return redirect($this->domain ?: "/");
		}
		if (empty($request->dirName)) {
			return jsonrule(["status" => 400, "msg" => lang("ILLEGAL_PARAM")]);
		}
		$pluginDb = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => $this->modules, "name" => $request->dirName])->field("config")->find();
		if (empty($pluginDb["config"])) {
			return jsonrule(["status" => 400, "msg" => "三方登录" . $request->dirName . "未激活或模块不存在"]);
		}
		$config = json_decode($pluginDb["config"], true);
		if (!is_array($config)) {
			return jsonrule(["status" => 400, "msg" => "三方登录配置无效"]);
		}
		$class = cmf_get_oauthPlugin_class_shd($request->dirName, $this->modules);
		if (!class_exists($class)) {
			return jsonrule(["msg" => "三方登录{$request->dirName}模块不存在", "status" => 400]);
		}
		$obj = new $class();
		$params = $request->get();
		$params["name"] = $request->dirName;
		$params["callback"] = $this->domain . "/oauth/callback/" . $request->dirName;
		$paramsArray = array_merge($params, $config);
		$userinfo = $obj->callback($paramsArray);
		if (empty($userinfo["openid"])) {
			return redirect($headerClientsUrl);
		}
		if (empty($userinfo["callbackBind"]) || $userinfo["callbackBind"] == "all") {
			$userinfo["callbackBind"] = 0;
		} elseif ($userinfo["callbackBind"] == "bind_mobile") {
			$userinfo["callbackBind"] = 1;
		} elseif ($userinfo["callbackBind"] == "bind_email") {
			$userinfo["callbackBind"] = 2;
		} elseif ($userinfo["callbackBind"] == "login") {
			$userinfo["callbackBind"] = 3;
		}
		$binding = [
			"type" => $request->dirName,
			"openid" => $userinfo["openid"],
			"oauth" => is_array($userinfo["data"] ?? null) ? $userinfo["data"] : [],
		];
		$boundUid = (int) \App\Support\ThinkDbBridge::name("clients_oauth")
			->where(["type" => $binding["type"], "openid" => $binding["openid"]])->value("uid");
		$userStatusinfo = $this->userStatusinfo();
		$OauthModel = new \app\home\model\OauthModel();
		$client = $boundUid > 0
			? \App\Support\ThinkDbBridge::name("clients")->where("id", $boundUid)->field("id,username")->find()
			: null;
		if ($boundUid > 0 && !$client) {
			$OauthModel->untie(["type" => $binding["type"], "uid" => $boundUid]);
		}
		if (!empty($userStatusinfo["id"])) {
			$OauthModel->bind($binding + ["uid" => $userStatusinfo["id"]]);
			return redirect($headerClientsUrl);
		}
		if ($client) {
			$jwt = (new \app\home\model\ClientsModel())->emailOauth(["id" => $boundUid]);
			if (is_array($jwt) && ($jwt["status"] ?? 400) === 200) {
				userSetCookie($jwt["jwt"]);
				$idata = ["create_time" => time(), "description" => sprintf("使用%s : %s - User ID:%d 登录成功", $obj->meta()["name"], $client["username"], $boundUid), "user" => $client["username"], "usertype" => "Client", "uid" => $boundUid, "ipaddr" => get_client_ip6(), "type" => 1, "activeid" => $boundUid, "port" => get_remote_port(), "type_data_id" => 0];
				\App\Support\ThinkDbBridge::name("activity_log")->insert($idata);
				return redirect($headerClientsUrl);
			}
		} elseif ($userinfo["callbackBind"] == 3) {
			$user = ["email" => "", "username" => $binding["oauth"]["username"] ?? $binding["type"]];
			$registration = $this->registerLinkedClient($user, 0, $binding);
			$login = $this->responseData($registration);
			if (($login["status"] ?? 400) !== 200) {
				return $registration;
			}
			userSetCookie($login["jwt"]);
			return redirect($headerClientsUrl);
		}
		$_SESSION["oauth"]["new_data"] = $binding["oauth"];
		$_SESSION["oauth"]["dirName"] = $binding["type"];
		$_SESSION["oauth"]["openid"] = $binding["openid"];
		$_SESSION["oauth"]["callbackBind"] = $userinfo["callbackBind"] ?: 0;
		return redirect($headerLoginUrl);
	}
	/**
	 * @title 回调地址
	 * @description 接口说明:回调给前端地址
	 * 时间 2020/11/30
	 * @author xionglingyuan
	 * @url /oauth/callbackInfo
	 * @method GET
	 * @return .callbackBind:'0邮箱和手机号任选绑定，1输入手机号绑定，2输入邮箱绑定',
	 */
	public function callbackInfo()
	{
		$userinfo["callbackBind"] = $_SESSION["oauth"]["callbackBind"] ?? 0;
		return jsonrule(["data" => $userinfo, "status" => 200]);
	}
	/**
	 * @title 邮箱登录绑定
	 * @description 接口说明:邮箱登录绑定
	 * 时间 2020/12/15
	 * @author xionglingyuan
	 * @url /oauth/bind_login_email
	 * @method POST
	 * @param .name:email type:string require:1 default: other: desc:邮箱
	 * @param .name:code type:string require:1 default: other: desc:验证码
	 * @return .oauthStatus:'invalid,绑定信息失效的时候跳转到登录页',
	 */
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
	/**
	* @title 手机登录绑定
	* @description 接口说明: 手机登录绑定
		   时间 2020/12/15
	* @author xionglingyuan
	* @url /oauth/bind_login_phone
	* @method POST
	* @param .name:phone_code type:string require:0 default: other: desc:手机号区号
	* @param .name:phone type:string require:1 default: other: desc:手机号
	* @param .name:code type:string require:1 default: other: desc:验证码
	* @return .oauthStatus:'invalid,绑定信息失效的时候跳转到登录页',
	*/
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

	private function registerLinkedClient(array $user, int $type, array $binding)
	{
		$user["password"] = "";
		$user["sale_id"] = $this->getSalerId(-1);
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

	private function responseData($response): array
	{
		if ($response instanceof JsonResponse) {
			$response = $response->getData(true);
		}
		return is_array($response) ? $response : [];
	}

	/**
	 * @title 邮箱绑定--验证码发送
	 * @description 接口说明:阿里大鱼发送短信验证码--注册
	 * @author wyh
	 * @url /oauth/bind_email_send
	 * @method POST
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 */
	public function bindEmailSend(\think\Request $request)
	{
		return app(CaptchaManager::class)->track("allow_register_email_captcha", fn () => $this->attemptBindEmailSend($request), clearOnSuccess: false);
	}

	private function attemptBindEmailSend(\think\Request $request)
	{
		if (configuration("shd_allow_email_send") == 0) {
			return jsonrule(["status" => 400, "msg" => "邮箱发送功能已关闭"]);
		}
		$ip = $request->ip();
		$key = "home_client_register_email_" . $ip;
		if (\think\facade\Cache::has($key)) {
			\think\facade\Cache::inc($key);
			$tmp = \think\facade\Cache::get($key);
			if ($tmp >= 10) {
				return json(["status" => 400, "msg" => "五分钟只能发送五次"]);
			}
		} else {
			\think\facade\Cache::set($key, 1, 300);
		}
		$data = $request->param();
		if (!app(CaptchaManager::class)->verifyIfRequired("allow_register_email_captcha")) {
			return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
		}
		if ($request->isPost()) {
			$validate = new \think\Validate(["email" => "require"]);
			$validate->message(["email.require" => "邮箱不能为空"]);
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = is_string($data["email"]) ? trim($data["email"]) : "";
			if (\think\facade\Validate::isEmail($email)) {
				if (!app(RegistrationEmailAllowlist::class)->allows($email) && !DB::table("clients")->where("email", $email)->exists()) {
					return json(["status" => 400, "msg" => "该邮箱域名不允许注册"]);
				}
				$code = mt_rand(100000, 999999);
				if (time() - session("registertime" . $email) >= 60) {
					$email_logic = new \app\common\logic\Email();
					$result = $email_logic->sendEmailCode($email, $code);
					session("registertime" . $email, time());
					if ($result) {
						tp_cache("registeremail" . $email, $code, 600);
						return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
					} else {
						return json(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
					}
				} else {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
			} else {
				return json(["status" => 400, "msg" => lang("EMAIL_ERROR")]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 短信绑定--验证码发送
	 * @description 接口说明:阿里大鱼发送短信验证码--注册(需要手机号，验证码模板<id=8>)
	 * @author wyh
	 * @url /oauth/bind_phone_send
	 * @method POST
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 */
	public function bindPhoneSend(\think\Request $request)
	{
		return app(CaptchaManager::class)->track("allow_register_phone_captcha", fn () => $this->attemptBindPhoneSend($request), clearOnSuccess: false);
	}

	private function attemptBindPhoneSend(\think\Request $request)
	{
		$ip = $request->ip();
		$key = "home_client_register_phone_" . $ip;
		if (\think\facade\Cache::has($key)) {
			\think\facade\Cache::inc($key);
			$tmp = \think\facade\Cache::get($key);
			if ($tmp >= 10) {
				return json(["status" => 400, "msg" => "五分钟只能发送五次"]);
			}
		} else {
			\think\facade\Cache::set($key, 1, 300);
		}
		unset($ip);
		unset($key);
		unset($tmp);
		if (!checkPhoneRegister()) {
			return json(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		$data = $request->param();
		if (!app(CaptchaManager::class)->verifyIfRequired("allow_register_phone_captcha")) {
			return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
		}
		$agent = $request->header("user-agent");
		if (strpos($agent, "Mozilla") === false) {
			return json(["status" => 400, "msg" => "短信发送失败"]);
		}
		if ($request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:5,13"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位"]);
			if (think_cookie("msfntk") != $data["mk"] || !think_cookie("msfntk")) {
			}
			if (!$validate->check($data)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$phone_code = trim($data["phone_code"]);
			$mobile = trim($data["phone"]);
			$rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
			if ($rangeTypeCheck["status"] == 400) {
				return jsonrule($rangeTypeCheck);
			}
			if ($phone_code == "+86" || $phone_code == "86" || empty($phone_code)) {
				$phone = $mobile;
			} else {
				if (substr($phone_code, 0, 1) == "+") {
					$phone = substr($phone_code, 1) . "-" . $mobile;
				} else {
					$phone = $phone_code . "-" . $mobile;
				}
			}
			$count = \App\Support\ThinkDbBridge::name("clients")->where("phonenumber", $mobile)->count();
			if ($count > 0) {
				$clientsModel = new \app\home\model\ClientsModel();
				$cli = $clientsModel->getUser($mobile);
				if ($cli["phone_code"] != "86") {
					$phone = $cli["phone_code"] . "-" . $mobile;
				}
			}
			if (cmf_check_mobile($phone)) {
				if (\think\facade\Cache::has("registertime_" . $mobile . "_time")) {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
				$code = mt_rand(100000, 999999);
				if (time() - session("registertime" . $mobile) >= 60) {
					$params = ["code" => $code];
					$sms = new \app\common\logic\Sms();
					$ret = sendmsglimit($phone);
					if ($ret["status"] == 400) {
						return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
					}
					$result = $sms->sendSms(8, $phone, $params);
					session("registertime" . $mobile, time());
					if ($result["status"] == 200) {
						$data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
						\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
						tp_cache("registertel" . $mobile, $code, 300);
						\think\facade\Cache::set("registertime_" . $mobile . "_time", $code, 60);
						return json(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
					} else {
						$msg = lang("CODE_SEND_FAIL");
						$tmp = config()["public"]["ali_sms_error_code"];
						if (isset($tmp[$result["data"]["Code"]])) {
							$msg = $tmp[$result["data"]["Code"]];
						}
						return json(["status" => 400, "msg" => $msg]);
					}
				} else {
					return json(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
			} else {
				return json(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * 时间 2020/6/24 11:25
	 * title 设定销售员
	 * desc 设定销售员
	 */
	public function getSalerId($sale_id)
	{
		return app(RegisterController::class)->getSalerId($sale_id);
	}
	public function userStatusinfo()
	{
		$jwt = userGetCookie();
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
			$userinfo = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		} else {
			$userinfo = [];
		}
		return $userinfo;
	}
}
