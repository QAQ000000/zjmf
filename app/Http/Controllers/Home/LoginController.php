<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Security\ClientLoginAttempts;
use App\Support\PasswordTransport;

/**
 * @title 前台登录
 * @description 接口说明
 */
class LoginController extends \cmf\controller\HomeBaseController
{
	use ResourceApiLoginActions;
	use ClientLoginVerificationActions;
	private function checkRegister($phone, $phone_code)
	{
		$clients = \App\Support\ThinkDbBridge::name("clients");
		if (sendGlobal() == 1) {
			if (empty($phone_code)) {
				$phone_code = "86";
			}
			$clients->where("phone_code", $phone_code);
		}
		$clients->where("phonenumber", $phone);
		$count = $clients->count();
		return $count > 0 ? true : false;
	}
	/**
	 * @title 登录、注册页面
	 * @description 接口说明:登录、注册页面,根据返回看是否使用手机、邮箱、微信，登录、注册、改密码
	 * return
	 * @author wyh
	 * @url /login_register_index
	 * @method get
	 * @return allow_second_verify:是否开启二次验证设置菜单
	 * @return second_verify_action_home:需要二次验证的动作,数组(['name'=>'on','name_zh'=>'开机'],
	 */
	public function LoginRegisterIndex()
	{
		$data = [];
		$data["allow_phone"] = !configuration("allow_phone") ? 0 : 1;
		$data["allow_email"] = !configuration("allow_email") ? 0 : 1;
		$data["allow_wechat"] = !configuration("allow_wechat") ? 0 : 1;
		$data["allow_email_register_code"] = !configuration("allow_email_register_code") ? 0 : 1;
		$data["clients_profoptional"] = explode(",", configuration("clients_profoptional") ?? "") ?? [];
		$allow_phone = !configuration("allow_phone") ? 0 : 1;
		$allow_id = !configuration("allow_id") ? 0 : 1;
		$allow_email = !configuration("allow_email") ? 0 : 1;
		$allow_wechat = !configuration("allow_wechat") ? 0 : 1;
		$data["allow_register_phone"] = configuration("allow_register_phone") == null ? $allow_phone : intval(configuration("allow_register_phone"));
		$data["allow_register_email"] = configuration("allow_register_email") == null ? $allow_email : intval(configuration("allow_register_email"));
		$data["allow_register_wechat"] = configuration("allow_register_wechat") == null ? $allow_wechat : intval(configuration("allow_register_wechat"));
		$data["allow_login_phone"] = configuration("allow_login_phone") == null ? $allow_phone : intval(configuration("allow_login_phone"));
		$data["allow_login_email"] = configuration("allow_login_email") == null ? $allow_email : intval(configuration("allow_login_email"));
		$data["allow_login_wechat"] = configuration("allow_login_wechat") == null ? $allow_wechat : intval(configuration("allow_login_wechat"));
		$data["allow_id"] = configuration("allow_id") == null ? $allow_wechat : intval(configuration("allow_id"));
		$data["server_clause_url"] = configuration("server_clause_url") ?? "";
		$data["privacy_clause_url"] = configuration("privacy_clause_url") ?? "";
		$data["saler"] = db("user")->field("id,user_nickname,user_email")->where("is_sale", 1)->where("sale_is_use", 1)->select()->toArray();
		$data["setsaler"] = configuration("sale_reg_setting") ? configuration("sale_reg_setting") : 0;
		$data["allow_second_verify"] = configuration("second_verify_home") ?? 0;
		$data["second_verify_action_home"] = explode(",", configuration("second_verify_action_home") ?? "");
		$data["cart_product_description"] = configuration("cart_product_description") ?: "";
		$customfields = new \app\common\logic\Customfields();
		$fields = $customfields->getClientCustomField();
		$data["fields"] = $fields;
		$data["login_register_custom_require"] = configuration("login_register_custom_require") ? json_decode(configuration("login_register_custom_require"), true) : [];
		$data["allow_login_register_sms_global"] = sendGlobal();
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	/**
	 * @title 登录短信验证码发送
	 * @description 接口说明:阿里大鱼发送短信验证码(phone)
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:mk type:string require:1  other: desc:页面渲染时写入的msfntk cookie,并在发送短信时作为token传入
	 * @author wyh
	 * @url /login_send
	 * @method POST
	 */
	public function mobileSend()
	{
		return app(CaptchaManager::class)->track("allow_login_code_captcha", $this->sendLoginCode(...), clearOnSuccess: false);
	}

	private function sendLoginCode()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		$agent = $this->request->header("user-agent");
		if (strpos($agent, "Mozilla") === false) {
			return json(["status" => 400, "msg" => "短信发送失败"]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:4,11"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位"]);
			$data = $this->request->param();
			if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_code_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => $validate->getError()]);
			}
			$phone_code = trim($data["phone_code"]);
			$mobile = trim($data["phone"]);
			$rangeTypeCheck = rangeTypeCheck($phone_code . $mobile);
			if (($rangeTypeCheck["status"] ?? null) == 400) {
				return jsonrule($rangeTypeCheck);
			}
			if (!$this->checkRegister($mobile, $phone_code)) {
				return jsons(["status" => 400, "msg" => lang("手机号未注册")]);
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
			$clientsModel = new \app\home\model\ClientsModel();
			$cli = $clientsModel->getUser($mobile);
			if ($cli["phone_code"] != "86" && sendGlobal() == 0) {
				$phone = $cli["phone_code"] . "-" . $mobile;
			}
			if (cmf_check_mobile($phone)) {
				if (\think\facade\Cache::has("logintel_" . $mobile . "_time")) {
					return jsons(["status" => 400, "msg" => lang("CODE_SENDED")]);
				}
				$code = mt_rand(100000, 999999);
				$params = ["code" => $code];
				$sms = new \app\common\logic\Sms();
				$ret = sendmsglimit($phone);
				if ($ret["status"] == 400) {
					return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
				}
				$result = $sms->sendSms(8, $phone, $params, false, $cli["id"]);
				session_start();
				session("logintime" . $mobile, time());
				session_write_close();
				if ($result["status"] == 200) {
					$data = ["ip" => get_client_ip6(), "phone" => $phone, "time" => time()];
					\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
					tp_cache("logintel" . $mobile, $code, 300);
					\think\facade\Cache::set("logintel_" . $mobile . "_time", $code, 60);
					return jsons(["status" => 200, "msg" => lang("CODE_SEND_SUCCESS")]);
				} else {
					return jsons(["status" => 400, "msg" => lang("CODE_SEND_FAIL")]);
				}
			} else {
				return jsons(["status" => 400, "msg" => "请输入正确的手机号"]);
			}
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 手机+验证码登录页面(手机+密码登录页面)获取国际手机区号
	 * @description 接口说明:手机+验证码登录页面
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 * @author wyh
	 * @url /mobile_login_page
	 * @method GET
	 */
	public function mobileLoginVerifyPage()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码"), "data" => []]);
		}
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => getCountryCode()]);
	}
	/**
	 * @title 手机+验证码登录
	 * @description 接口说明:手机验证码登录--验证(phone,code)
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:code type:string require:1 default:1 other: desc:验证码
	 * @author wyh
	 * @url /mobile_login
	 * @method POST
	 */
	public function mobileLoginVerify()
	{
		return app(CaptchaManager::class)->track("allow_login_code_captcha", $this->attemptMobileLoginVerify(...));
	}

	private function attemptMobileLoginVerify()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$validate = new \think\Validate(["phone" => "require|length:4,11", "code" => "require"]);
			$validate->message(["phone.require" => "手机号不能为空", "code.require" => "验证码不能为空"]);
			$data = $this->request->param();
			if ((!is_string($data["phone"] ?? null) && !is_int($data["phone"] ?? null)) || (!is_string($data["code"] ?? null) && !is_int($data["code"] ?? null)) || (isset($data["phone_code"]) && !is_scalar($data["phone_code"]))) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => "登录失败"]);
			}
			$captcha = app(CaptchaManager::class);
			// In always mode the existing SMS send action is the captcha gate.
			if ($captcha->triggerMode() === "threshold" && !$captcha->verifyIfRequired("allow_login_code_captcha")) {
				return jsons(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$mobile = trim($data["phone"]);
			if ($error = app(ClientLoginAttempts::class)->check("phone", $mobile)) {
				return jsons($error);
			}
			if (!$this->checkRegister($mobile, $phone_code)) {
				return json(app(ClientLoginAttempts::class)->failed("phone", $mobile));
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
			$clientsModel = new \app\home\model\ClientsModel();
			$cli = $clientsModel->getUser($mobile);
			if (sendGlobal() == 0) {
				$phone_code = $cli["phone_code"];
				$phone = ltrim((string) $phone_code, "+") === "86" ? $mobile : $phone_code . "-" . $mobile;
			}
			$code = trim($data["code"]);
			$user["phone_code"] = $phone_code;
			$user["phonenumber"] = $mobile;
			$user["code"] = $code;
			if (cmf_check_mobile($phone)) {
				$result = $clientsModel->mobileCodeVerify($user);
				return $result;
			} else {
				return jsons(["status" => 400, "msg" => lang("请输入正确的手机号")]);
			}
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 手机+密码登录
	 * @description 接口说明:手机+密码登录(username,password)
	 * @param .name:phone_code type:string require:1 default:1 other: desc:国际手机区号
	 * @param .name:phone type:string require:1 default:1 other: desc:手机号
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:0 default:0 other: desc:验证码
	 * @author wyh
	 * @url /login_pass_phone
	 * @method POST
	 */
	public function phonePassLogin()
	{
		return app(CaptchaManager::class)->track("allow_login_phone_captcha", $this->attemptPhonePassLogin(...));
	}

	private function attemptPhonePassLogin()
	{
		if (!checkPhoneLogin()) {
			return jsons(["status" => 400, "msg" => lang("未开启手机登录注册功能，不能发送验证码")]);
		}
		if ($this->request->isPost()) {
			$data = $this->request->param();
			if ((!is_string($data["phone"] ?? null) && !is_int($data["phone"] ?? null)) || !is_string($data["password"] ?? null) || (isset($data["phone_code"]) && !is_scalar($data["phone_code"]))) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			// The default theme submits AES/Base64 here; match TP5's transport limit.
			$validate = new \think\Validate(["phone" => "require|length:4,11", "password" => "require|min:6|max:255"]);
			$validate->message(["phone.require" => "手机号不能为空", "phone.length" => "手机长度为4-11位", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_phone_captcha")) {
				return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
			}
			$phone = trim($data["phone"]);
			$phone_code = ltrim(trim((string) ($data["phone_code"] ?? "86")), "+") ?: "86";
			$check_code = $this->checkCode($data);
			if ($check_code["status"] == 400) {
				return jsons($check_code);
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["phonenumber"] = $phone;
			$user["phone_code"] = $phone_code;
			$user["code"] = $data["code"] ?? "";
			$result = $clientsModel->mobileVerify($user);
			return $result;
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	public function checkCode($param)
	{
		$code = $param["code"] ?? "";
		$code_type = $param["code_type"] ?? "";
		if (!$code && !$code_type) {
			return ["status" => 200, "msg" => "不验证验证码"];
		}
		$account = $param["email"] ?? $param["phone"] ?? "";
		$kind = isset($param["email"]) ? (str_contains((string) $account, "@") ? "email" : "id") : "phone";
		$attempts = app(ClientLoginAttempts::class);
		if ($error = $attempts->check($kind, $account)) {
			return $error;
		}
		$field = ["email" => "email", "phone" => "phonenumber", "id" => "id"][$kind];
		$user = \App\Support\ThinkDbBridge::name("clients")->where($field, $account)->find();
		$password = $param["password"] ?? null;
		if (!$user || (int) $user["status"] !== 1 || !is_string($password)
			|| PasswordTransport::forLogin($password, $user["password"], request()->input("password_transport")) === null) {
			return $attempts->failed($kind, $account);
		}
		$key = $code_type === "email" ? $user["email"] : $user["phonenumber"];
		$stored = tp_cache("login_" . $key);
		if (!$stored) {
			return ["status" => 400, "msg" => "验证码已过期"];
		}
		if (!is_scalar($code) || !hash_equals((string) $stored, (string) $code)) {
			return ["status" => 400, "msg" => "验证码错误"];
		}
		return ["status" => 200, "msg" => "验证通过"];
	}
	/**
	 * @title 邮箱+密码登录
	 * @description 接口说明:邮箱+密码登录(username,password)
	 * @param .name:email type:string require:1 default:1 other: desc:邮箱
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 * @param .name:code type:string require:0 default:1 other: desc:验证码
	 * @author wyh
	 * @url /login_pass_email
	 * @method POST
	 */
	public function emailLogin()
	{
		$email = request()->input("email");
		$purpose = is_string($email) && !str_contains($email, "@") ? "allow_login_id_captcha" : "allow_login_email_captcha";
		return app(CaptchaManager::class)->track($purpose, $this->attemptEmailLogin(...));
	}

	private function attemptEmailLogin()
	{
		if ($this->request->isPost()) {
			$data = $this->request->param();
			if ((!is_string($data["email"] ?? null) && !is_int($data["email"] ?? null)) || !is_string($data["password"] ?? null)) {
				return jsons(["status" => 400, "msg" => "账号或密码错误"]);
			}
			// The default theme submits AES/Base64 here; match TP5's transport limit.
			$validate = new \think\Validate(["email" => "require", "password" => "require|min:6|max:255"]);
			$validate->message(["email.require" => "邮箱不能为空", "password.require" => "密码不能为空", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
			if (!$validate->check($data)) {
				return jsons(["status" => 400, "msg" => $validate->getError()]);
			}
			$email = trim($data["email"]);
			if (strpos($email, "@") > 0) {
				if (!checkEmailLogin()) {
					return jsons(["status" => 400, "msg" => lang("未开启邮箱登录功能")]);
				}
				$validate->message(["email.require" => "邮箱不能为空", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
				if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_email_captcha")) {
					return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
				}
			} else {
				if (!configuration("allow_id")) {
					return jsons(["status" => 400, "msg" => lang("未开启ID登录功能")]);
				}
				$validate->message(["email.require" => "ID不能为空", "password.require" => "密码必填", "password.min" => "密码至少6位", "password.max" => "密码最多255位"]);
				if (!app(CaptchaManager::class)->verifyIfRequired("allow_login_id_captcha")) {
					return json(["status" => 400, "msg" => "图形验证码有误", "require_captcha" => true]);
				}
			}
			$check_code = $this->checkCode($data);
			if ($check_code["status"] == 400) {
				return jsons($check_code);
			}
			$clientsModel = new \app\home\model\ClientsModel();
			$user["password"] = trim($data["password"]);
			$user["code"] = $data["code"] ?? "";
			if (strpos($email, "@") > 0) {
				if (\think\facade\Validate::isEmail($email)) {
					$user["email"] = $email;
					$result = $clientsModel->emailVerify($user);
					return $result;
				} else {
					return jsons(["status" => 400, "msg" => "邮箱格式错误"]);
				}
			} else {
				$user["id"] = $email;
				$result = $clientsModel->idVerify($user);
				return $result;
			}
		}
		return jsons(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	/**
	 * @title 推介计划入口
	 * @description 接口说明:推介计划入口
	 * return
	 * @author lgd
	 * @url /aff
	 * @method get
	 */
	public function aff()
	{
		$identy = $this->request->param("identy");
		$affi = think_cookie("AffiliateID");
		$is_open = configuration("affiliate_enabled");
		if (empty($affi) && $is_open) {
			$res = \App\Support\ThinkDbBridge::name("affiliates")->where("url_identy", $identy)->setInc("visitors", 1);
			$days = configuration("affiliate_cookie");
			setcookie("AffiliateID", $identy, time() + 86400 * $days, "/");
		}
		$url = configuration("system_url");
		$this->redirect($url);
	}
	/**
	 * @title 资源池登录供应商
	 * @description 接口说明:资源池登录供应商
	 * return
	 * @author wyh
	 * @time 2021-08-26
	 * @url /resource_login_supplier
	 * @method post
	 * @param .name:username type:string require:1 default:1 other: desc:用户名(手机号+区号 或者 邮箱)
	 * @param .name:password type:string require:1 default:1 other: desc:密码
	 */
	public function resourceLogin()
	{
		return jsons(["status" => 404, "msg" => "无法访问"]);
	}
	/**
	 * @title 产品服务列表页面
	 * @description 接口说明:产品服务列表页面
	 * @author lgd
	 * @url /product_list_page
	 * @method GET
	 * @param .name:type type:string require:0 desc:产品类型(dcim智简魔方裸金属,dcimcloud智简魔方云)不传则为通用产品
	 * @return  id:产品组ID
	 * @return  name:产品组名称
	 * @return  headline:产品组标题
	 * @return  tagline:产品组标语
	 * @return  order_frm_tpl:该产品组的购买模板
	 * @return  disabled_gateways:隐藏的网关，以逗号分隔
	 * @return  hidden:是否隐藏
	 * @return  order:排序
	 * @return  create_time:创建时间
	 * @return  update_time:修改时间
	 * @return  products:产品信息@
	 * @products  id:产品ID
	 * @products  gid:产品组ID
	 * @products  type:产品类型
	 * @products  pay_type:产品周期
	 * @products  qty:库存
	 * @products  auto_setup:自动开通：order，下单后；payment：支付后；on：手动审核
	 */
	public function getProuductlistPage()
	{
		$param = $this->request->param();
		$type = $param["type"] ?? "";
		$where = [["type", "not in", ["dcim", "dcimcloud"]]];
		$group_type = 1;
		if ($type === "dcim") {
			$where = [["type", "=", "dcim"]];
			$group_type = 2;
		}
		if ($type === "dcimcloud") {
			$where = [["type", "=", "dcimcloud"]];
			$group_type = 3;
		}
		$group_data = \App\Support\ThinkDbBridge::name("product_groups")->where("type", $group_type)->order("order", "asc")->select()->toArray();
		$total = \App\Support\ThinkDbBridge::name("product_groups")->where("type", $group_type)->count();
		$re["data"] = [];
		foreach ($group_data as $k => $v) {
			$product_data = \App\Support\ThinkDbBridge::name("products")->field("id,name,gid,type,pay_method as type_zh,pay_type,qty,auto_setup,hidden")->where("gid", $v["id"])->where($where)->withAttr("type_zh", function ($value, $data) {
				return config("product_type")[$data["type"] ?? ""] ?? "";
			})->withAttr("pay_type", function ($value, $data) {
				$payType = json_decode((string) $value, true);
				$key = is_array($payType) && is_string($payType["pay_type"] ?? null) ? $payType["pay_type"] : "";
				return config("product_paytype")[$key] ?? "";
			})->limit(3)->order("order", "acs")->select()->toArray();
			$re["data"][$k] = $v;
			$re["data"][$k]["products"] = $product_data;
		}
		$re["total"] = $total;
		$re["status"] = 200;
		$re["msg"] = lang("SUCCESS MESSAGE");
		return jsonrule($re);
	}
	/**
	 * @title 验证码图形
	 * @param .name:name type:string require:1 default:1 other: desc:
	 * @description 接口说明:验证码图形
	 * @author lgd
	 * @url verify
	 * @method GET
	 */
	public function verify()
	{
		return app(CaptchaManager::class)->challengeResponse(request());
	}
}
