<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Captcha\CaptchaManager;

use App\Services\Logic\CertificationMethod;
use App\Services\Logic\CertificationSubmission;
use App\Services\Logic\ClientPasswordChange;
use Illuminate\Support\Facades\Cache;

/**
 * @title 会员基础资料
 * @description 接口说明
 */
class UserController extends \cmf\controller\HomeBaseController
{
	private $imagesave = "../public/upload/home/certification/image/";
	private $getimage;
	private $type;
	public function initialize()
	{
		parent::initialize();
		$this->getimage = $this->request->host() . "/upload/home/certification/image/";
		$this->type = 1;
		$_action = ["loginNotice", "phoneBind", "emailBind"];
		$action = request()->action();
		if (in_array($action, $_action) && request()->id) {
			if ($action == "repassword") {
				$action = "crack_pass";
			}
			$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber,email,second_verify")->where("id", request()->uid)->find();
			$second_verify_action_home = explode(",", configuration("second_verify_action_home"));
			if (in_array($action, $second_verify_action_home)) {
				$second_verify_action = 1;
			} else {
				$second_verify_action = 0;
			}
			$second_verify_home = configuration("second_verify_home");
			$verification_success_1 = \think\facade\Cache::get("verification_success" . $client["phone_code"] . $client["phonenumber"]);
			$verification_success_2 = \think\facade\Cache::get("verification_success" . $client["email"]);
			if ($client["second_verify"] == 1 && !empty($second_verify_home) && !empty($second_verify_action)) {
				if (empty($verification_success_1) && empty($verification_success_2)) {
					$type = explode(",", configuration("second_verify_action_home_type"));
					$all_type = config("second_verify_action_home_type");
					$second_verify = [];
					foreach ($all_type as $v) {
						foreach ($type as $vv) {
							if ($vv == $v["name"]) {
								if ($v["name"] == "email") {
									$v["account"] = !empty($client["email"]) ? str_replace(substr($client["email"], 3, 4), "****", $client["email"]) : "未绑定邮箱";
								} elseif ($v["name"] == "phone") {
									$v["account"] = !empty($client["phonenumber"]) ? str_replace(substr($client["phonenumber"], 3, 4), "****", $client["phonenumber"]) : "未绑定手机";
								}
								$second_verify[] = $v;
							}
						}
					}
					$result["second_verify"] = $second_verify;
					echo json_encode(["status" => 400, "data" => $result, "msg" => "This operation requires secondary verification"]);
					exit;
				}
			}
			$is_certifi = \App\Support\ThinkDbBridge::name("host")->alias("a")->leftJoin("products b", "a.productid=b.id")->leftJoin("dcim_servers c", "a.serverid=c.serverid")->where("a.uid", request()->uid)->where("a.id", intval(request()->id))->value("c.is_certifi");
			$is_certifi = json_decode($is_certifi, true) ?: [];
			if (!empty($is_certifi)) {
				if ($is_certifi[$action] == 1 && !checkCertify(request()->uid)) {
					echo json_encode(["status" => 400, "msg" => lang("DCIM_CHECK_CERTIFY_ERROR")]);
					exit;
				}
			}
		}
	}
	/**
	 * @title 获取会员基础资料
	 * @description 接口说明:获取会员基础资料
	 * @author xiong
	 * @url v1/user
	 * @method GET
	 */
	public function userPage()
	{
		$data["client"] = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber as phone,email,qq,username,companyname,country,province,city,region,address1 as address,defaultgateway,marketing_emails_opt_in,credit")->where("id", $this->request->uid)->find();
		$country = config("country.country");
		foreach ($country as $v) {
			$data["country"][] = $v["name"];
		}
		return json(["status" => 200, "data" => $data]);
	}
	/**
	 * @title 修改会员资料
	 * @description 修改会员资料
	 * return
	 * @author xiong
	 * @url /user
	 * @method POST
	 */
	public function user()
	{
		if (!$this->request->isPost()) {
			return json(["status" => 400, "msg" => "illegal parameter"]);
		}
		$client = \App\Support\ThinkDbBridge::name("clients")->field("phone_code,phonenumber as phone,email,qq,username,companyname,country,province,city,region,address1 as address,defaultgateway,credit")->where("id", $this->request->uid)->find();
		$data = $this->request->param();
		if (!empty($data["qq"]) && !is_numeric($data["qq"])) {
			return json(["status" => 400, "msg" => "QQ numbers can only be numbers"]);
		}
		$hasMarketingPreference = array_key_exists("marketing_emails_opt_in", $data);
		if ($hasMarketingPreference && !in_array($data["marketing_emails_opt_in"], [0, 1, "0", "1"], true)) {
			return json(["status" => 400, "msg" => "Accept marketing messages can only be 1 or 0"]);
		}
		$gateway = array_column(gateway_list(), "name", "name");
		if (!empty($data["defaultgateway"]) && !in_array($data["defaultgateway"], $gateway)) {
			return json(["status" => 400, "msg" => "wrong payment method"]);
		}
		$country = array_column(config("country.country"), "name", "name");
		if (!empty($data["country"]) && !in_array($data["country"], $country)) {
			return json(["status" => 400, "msg" => "country error"]);
		}
		$data_clients = [];
		foreach (["qq", "username", "companyname", "country", "province", "city", "region", "defaultgateway"] as $field) {
			$data_clients[$field] = ($data[$field] ?? null) ?: $client[$field];
		}
		$data_clients["address1"] = ($data["address"] ?? null) ?: $client["address"];
		if ($hasMarketingPreference) {
			$data_clients["marketing_emails_opt_in"] = (int) $data["marketing_emails_opt_in"];
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $this->request->uid)->update($data_clients);
		return json(["status" => 200, "msg" => "Modify member information successfully"]);
	}
	public function securityinfo()
	{
		if ($this->zjmf_authorize()) {
			$plugins = [];
			$list = \App\Support\ThinkDbBridge::name("plugin")->where(["module" => "oauth", "status" => 1])->order("order", "asc")->select();
			$clients_oauth = \App\Support\ThinkDbBridge::name("clients_oauth")->where(["uid" => $this->request->uid])->select()->toArray();
			$clients_oauth = array_column($clients_oauth, "oauth", "type");
			$oauth = array_map("basename", glob(plugin_root() . "oauth/*", GLOB_ONLYDIR));
			$oauth2 = array_map("basename", glob(WEB_ROOT . "plugins/oauth/*", GLOB_ONLYDIR));
			foreach ($list as $k => $plugin) {
				if (!$plugin["config"]) {
					continue;
				}
				$file = plugin_root() . "oauth/{$plugin["name"]}/{$plugin["url"]}";
				$plugins[$k]["name"] = $plugin["title"];
				$class = "oauth\\{$plugin["name"]}\\{$plugin["name"]}";
				$obj = new $class();
				$meta = $obj->meta();
				if (in_array($plugin["name"], $oauth)) {
					$oauth_img = plugin_root() . "oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				}
				if (in_array($plugin["name"], $oauth2)) {
					$oauth_img = WEB_ROOT . "plugins/oauth/{$plugin["name"]}/{$meta["logo_url"]}";
				}
				if (stripos($oauth_img, ".svg") === false) {
					$plugins[$k]["img"] = "<img width=30 height=30 src=\"" . base64EncodeImage($oauth_img) . "\" />";
				} else {
					$plugins[$k]["img"] = file_get_contents($oauth_img);
				}
				$plugins[$k]["url"] = request()->domain() . "/oauth/url/" . $plugin["name"];
			}
			$plugins = array_merge($plugins);
			$data["oauth"] = $plugins;
		} else {
			$data["oauth"] = [];
		}
		$model = \App\Support\ThinkDbBridge::name("clients")->find(request()->uid);
		$p_model = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", request()->uid)->find();
		$arr = [!empty($model["password"]) ? 1 : 0, !empty($model["phonenumber"]) ? 1 : 0, !empty($model["email"]) ? 1 : 0, ($p_model["status"] ?? 0) == 1 ? 1 : 0, !empty($model["second_verify"]) ? 1 : 0, !empty($model["is_login_sms_reminder"]) ? 1 : 0, !empty($model["email_remind"]) ? 1 : 0];
		$count = count($arr);
		$number = 0;
		$t = get_title_lang("security_weak");
		foreach ($arr as $val) {
			$val == 1 && $number++;
		}
		if (intval($number / $count * 100) > 33) {
			$t = get_title_lang("security_moderate");
		}
		if (intval($number / $count * 100) > 66) {
			$t = get_title_lang("security_strong");
		}
		if (intval($number / $count * 100) == 100) {
			$t = get_title_lang("security_super_strong");
		}
		$data["login_sms_alert"] = !empty($model["is_login_sms_reminder"]) ? 1 : 0;
		$data["login_email_alert"] = !empty($model["email_remind"]) ? 1 : 0;
		$data["sms_country"] = getCountryCode();
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
	}
	public function password()
	{
		$account = ClientPasswordChange::account(request());
		if (!$account) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}

		return app(CaptchaManager::class)->track("allow_resetpwd_captcha", fn () => $this->changePassword($account));
	}

	private function changePassword(array $account)
	{
		$data = $this->request->param();
		$hasPassword = (string) $account["password"] !== "";
		if ($error = app(CaptchaManager::class)->openApiError("allow_resetpwd_captcha", $data, "client:" . $account["id"])) {
			return json($error);
		}
		$rules = ["new_password" => "require|min:6|max:32"];
		if ($hasPassword) {
			$rules["old_password"] = "require|min:6|max:32";
		}
		foreach (array_keys($rules) as $field) {
			if (!is_string($data[$field] ?? null)) {
				return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
		}
		$validate = new \think\Validate($rules);
		if (!$validate->check($data)) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$password = $data["new_password"];
		if ($hasPassword && !cmf_compare_password($data["old_password"], $account["password"])) {
			return json(["status" => 400, "msg" => lang("LOGIN_NO")]);
		}
		if ($hasPassword && cmf_compare_password($password, $account["password"])) {
			return json(["status" => 400, "msg" => lang("LOGIN_NEW_SAME")]);
		}
		if (!is_string($data["code"] ?? "") && !is_int($data["code"])) {
			return json(["status" => 400, "msg" => "验证码错误"]);
		}
		$verification = secondVerifyResultHome("modify_password");
		if ($verification["status"] !== 200) {
			return json($verification);
		}
		if (!ClientPasswordChange::save($account, $password)) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"]);
		active_logs(sprintf($this->lang["User_home_modifyPassword_success"]), $account["id"], "", 2);
		return json(["status" => 200, "msg" => lang("LOGIN_UPDATE")]);
	}

	public function phoneBind(\think\Request $request)
	{
		$validate = new \think\Validate(["phone_code" => "require", "phone" => "require", "code" => "require"]);
		$data = $this->request->param();
		if (!$validate->check($data)) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$mobile = $data["phone"];
		$id = $this->request->uid;
		$clientsModel = new \app\home\model\ClientsModel();
		$res = $clientsModel->where("phonenumber", $mobile)->find();
		if (!empty($res)) {
			if ($res["id"] != $id) {
				return json(["status" => 400, "msg" => "The mobile phone number has been bound by others"]);
			}
			if ($res["phonenumber"] == $data["phone"]) {
				return json(["status" => 400, "msg" => "You have bound this phone number, no need to repeat the operation"]);
			}
		}
		$code = $data["code"];
		$rel_code = Cache::get("verification_code_bind_phone" . $data["phone_code"] . $mobile);
		if (!isset($rel_code)) {
			return json(["status" => 400, "msg" => "Verification code has expired"]);
		}
		if ($code != $rel_code) {
			return json(["status" => 400, "msg" => "Verification code error"]);
		}
		$User = \app\home\model\ClientsModel::get($id);
		$where = ["id" => $id];
		$res = $User->save(["phonenumber" => $mobile, "phone_code" => $data["phone_code"]], $where);
		if ($res) {
			\think\facade\Cache::rm("bind_phone" . $mobile);
			$email_logic = new \app\common\logic\Email();
			$email_logic->sendEmailBind($res["email"] ?? "", "bind phone");
			$message_template_type = array_column(config("message_template_type"), "id", "name");
			$sms = new \app\common\logic\Sms();
			$client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
			if ($client) {
				$params = ["username" => $User["username"], "epw_type" => "手机", "epw_account" => $mobile];
				$ret = sendmsglimit($client["phonenumber"]);
				if ($ret["status"] == 400) {
					return json(["status" => 400, "msg" => lang("SEND FAIL") . ":" . $ret["msg"]]);
				}
				$ret = $sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
				if ($ret["status"] == 200) {
					$data = ["ip" => get_client_ip6(), "phone" => $client["phonenumber"], "time" => time()];
					\App\Support\ThinkDbBridge::name("sendmsglimit")->insertGetId($data);
				}
			}
			active_logs(sprintf($this->lang["User_home_bind_phone_handle_success"], substr_replace($mobile, "****", 3, 4)), $id);
			active_logs(sprintf($this->lang["User_home_bind_phone_handle_success"], substr_replace($mobile, "****", 3, 4)), $id, "", 2);
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	public function emailBind(\think\Request $request)
	{
		$validate = new \think\Validate(["code" => "require", "email" => "require|email"]);
		$data = $request->only(["email", "code"]);
		if (!$validate->check($data)) {
			return json(["status" => 400, "msg" => $validate->getError()]);
		}
		$email = $data["email"];
		$id = $request->uid;
		$rel_code = Cache::get("verification_code_bind_email" . $email);
		if ($rel_code === null || $rel_code != $data["code"]) {
			return json(["status" => 400, "msg" => "Verification code error or expired"]);
		}
		unset($data["code"]);
		$clientsModel = new \app\home\model\ClientsModel();
		$res = $clientsModel->where("id", $id)->find();
		if (!$res || $res["email"] === $email) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$msg = empty($res["email"]) ? lang("SUCCESS MESSAGE") : "Mailbox modified successfully";
		$data["id"] = $id;
		$log = $clientsModel->where("id", $id)->update(["email" => $email]);
		if (!$log) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$email_logic = new \app\common\logic\Email();
		$email_logic->sendEmailBind($email, "bind email");
		$User = \app\home\model\ClientsModel::get($id);
		$message_template_type = array_column(config("message_template_type"), "id", "name");
		$sms = new \app\common\logic\Sms();
		$client = check_type_is_use($message_template_type[strtolower("email_bond_notice")], $id, $sms);
		if ($client) {
			$params = ["username" => $User["username"], "epw_type" => "邮箱", "epw_account" => $data["email"]];
			$sms->sendSms($message_template_type[strtolower("email_bond_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $id);
		}
		active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id);
		active_logs(sprintf($this->lang["User_home_bind_email_handle_success"], substr_replace($email, "****", 3, 4)), $id, "", 2);
		return json(["data" => $data, "status" => 200, "msg" => $msg]);
	}
	public function loginNotice()
	{
		$type = $this->request->post("type");
		$status = \intval($this->request->post("status", 0));
		$code = \intval($this->request->post("code", 0));
		if ($status !== 0 && $status !== 1) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		if ($type == "email") {
			$user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
			if (!isset($user["email"][0])) {
				return json(["status" => 400, "msg" => "Please bind mailbox"]);
			}
			$data = $this->request->param();
			if ($status === 0) {
				if ($code <= 0) {
					return json(["status" => 400, "msg" => "Incorrect verification code"]);
				}
				$tmp = \intval(Cache::get("verification_code_login_notice_email" . $user["email"]));
				if ($code !== $tmp) {
					return json(["status" => 400, "msg" => "Incorrect verification code"]);
				}
			}
			$res = \App\Support\ThinkDbBridge::name("clients")->where("id", $this->request->uid)->update(["email_remind" => $status]);
			if ($res) {
				if ($status == 1) {
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid);
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid, "", 2);
				} else {
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid);
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid, "", 2);
				}
				return json(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
			} else {
				return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
		} else {
			$user = \App\Support\ThinkDbBridge::name("clients")->find($this->request->uid);
			if (!isset($user["phonenumber"][0])) {
				return json(["status" => 400, "msg" => "Please bind mobile number"]);
			}
			$data = $this->request->param();
			if ($status === 0) {
				if ($code <= 0) {
					return json(["status" => 400, "msg" => "Incorrect verification code"]);
				}
				$tmp = \intval(Cache::get("verification_code_login_notice_phone" . $user["phone_code"] . $user["phonenumber"]));
				if ($code !== $tmp) {
					return json(["status" => 400, "msg" => "Incorrect verification code"]);
				}
			}
			$res = \App\Support\ThinkDbBridge::name("clients")->where("id", $this->request->uid)->update(["is_login_sms_reminder" => $status]);
			if ($res) {
				if ($status == 1) {
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid);
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success1"]), $this->request->uid, "", 2);
				} else {
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid);
					active_logs(sprintf($this->lang["User_home_loginSmsReminder_success2"]), $this->request->uid, "", 2);
				}
				return json(["status" => 200, "msg" => lang("UPDATE SUCCESS")]);
			} else {
				return json(["status" => 400, "msg" => lang("UPDATE FAIL")]);
			}
		}
	}
	public function realNameAuth()
	{
		$uid = $this->request->uid;
		$data = ["type" => "certifi_company", "status" => 0];
		$arr = [];
		$param = $this->request->param();
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "DESC")->find();
		if (isset($param["action"])) {
			$action = $param["action"];
			if ($action == "personal") {
				$data["type"] = "certifi_person";
			}
		} else {
			// A client who never submitted certification has no log row; indexing null here
			// turned the first visit to the real-name endpoint into a 500.
			if (($log["type"] ?? null) == "1") {
				$data["type"] = "certifi_person";
				$action = "personal";
			} else {
				$action = "enterprises";
			}
		}
		if ($action) {
			$all_plugins = getPluginsList("certification", $action);
			if (empty($all_plugins[0])) {
				$arr[] = ["name" => "人工审核", "value" => "artificial", "custom_fields" => []];
			} else {
				foreach ($all_plugins as $all_plugin) {
					$arr[] = ["name" => $all_plugin["title"], "value" => $all_plugin["name"], "custom_fields" => $all_plugin["custom_fields"] ?: []];
				}
			}
		}
		// No certifi_log row is the normal first visit; indexing null made it a 500.
		$default = ($log["certifi_type"] ?? null) ?: ($arr[0]["name"] ?? null ?: "artificial");
		if (!isset($log["id"])) {
			$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"])) {
				$return = ["message" => $data, "method" => $arr, "default" => $default, "upload" => configuration("certifi_is_upload") ?? 1];
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
			}
		} else {
			$certifi = \App\Support\ThinkDbBridge::name($data["type"])->where("auth_user_id", $uid)->find();
			if (!isset($certifi["id"]) || $certifi["status"] == 2 && $param["status"] == "closed") {
				$certifi = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $uid)->find();
				$certifi["type"] = "certifi_person";
			}
		}
		if (!isset($certifi["id"])) {
			$return = ["message" => $data, "method" => $arr, "default" => $default, "upload" => configuration("certifi_is_upload") ?? 1];
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
		}
		unset($certifi["id"]);
		unset($certifi["auth_user_id"]);
		$certifi["auth_real_name"] = mb_substr($certifi["auth_real_name"], 0, 1) . "**";
		$certifi["auth_card_number"] = mb_substr($certifi["auth_card_number"], 0, 1) . str_repeat("*", strlen($certifi["auth_card_number"]) - 2) . mb_substr($certifi["auth_card_number"], strlen($certifi["auth_card_number"]) - 1, 1);
		if ($certifi["status"] == 1) {
			$certifi["auth_fail"] = "";
		}
		$data = array_merge($data, $certifi);
		if (!isset($data["img_four"])) {
			$data["img_four"] = "";
		}
		if (!empty($data["img_one"])) {
			$data["img_one"] = $this->getimage . $data["img_one"];
		}
		if (!empty($data["img_two"])) {
			$data["img_two"] = $this->getimage . $data["img_two"];
		}
		if (!empty($data["img_three"])) {
			$data["img_three"] = $this->getimage . $data["img_three"];
		}
		if (!empty($data["img_four"])) {
			$data["img_four"] = $this->getimage . $data["img_four"];
		}
		unsuspendAfterCertify($uid);
		$return = ["message" => $data, "method" => $arr, "default" => $default, "upload" => configuration("certifi_is_upload") ?? 1];
		return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $return]);
	}
	public function personRealNameAuth()
	{
		$certifi_open = configuration("certifi_open");
		if ($certifi_open != 1) {
			return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
		}
		$re = [];
		$clientid = $this->request->uid;
		$tmp = \App\Support\ThinkDbBridge::name("certifi_company")->where("auth_user_id", $clientid)->find();
		if (isset($tmp["id"]) && $tmp["status"] !== 2) {
			if ($tmp["status"] === 1) {
				$msg = lang("CERTIFI_COMPANY_COMPLETE");
			} elseif ($tmp["status"] === 3) {
				$msg = "Enterprise certification is pending review and cannot be submitted";
			} elseif ($tmp["status"] === 4) {
				$msg = "Enterprise certification has submitted materials, which cannot be submitted";
			} else {
				$msg = "Status error";
			}
			return json(["status" => 400, "msg" => $msg]);
		}
		$data = $this->request->param();
		if (!$this->normalizeCertificationParameters($data)) {
			return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
		}
		$idcard = $data["idcard"];
		$certifimodel = new \app\home\model\CertificationModel();
		if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
			return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
		}
		$certifi_type = $data["certifi_type"] ?? "";
		if (empty($certifi_type)) {
			return json(["status" => 400, "msg" => lang("CFCATION_TYPE_IS_NOT_NULL")]);
		}
		if ($failure = CertificationMethod::failure($certifi_type, "personal", "Authentication method error")) {
			return json($failure);
		}
		$custom_fields_log = [];
		if ($certifi_type != "artificial") {
			$cname = cmf_parse_name($certifi_type);
			$customfields = getCertificationCustomFields($cname, "certification");
			if (!empty($customfields[0])) {
				$i = 0;
				foreach ($customfields as $customfield) {
					if ($customfield["type"] == "text") {
						if ($customfield["required"] && empty($data[$customfield["field"]])) {
							return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
						}
					} elseif ($customfield["type"] == "file") {
						if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
							return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
						}
						$image = request()->file($customfield["field"]);
						$str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
						if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
							return json(["status" => 400, "msg" => "Only numbers, letters and Chinese characters are allowed for file names"]);
						}
						$upload = new \app\common\logic\Upload();
						$resultUpload = $upload->uploadHandle($image);
						if ($resultUpload["status"] != 200) {
							return json(["status" => 400, "msg" => $resultUpload["msg"]]);
						}
						$avatar = $upload->moveTo($resultUpload["savename"], config("certificate"));
						if (isset($avatar["error"])) {
							return json(["status" => 400, "msg" => $avatar["error"]]);
						}
						$data[$customfield["field"]] = $avatar;
					} else {
						if ($customfield["type"] == "select" && !in_array($data[$customfield["field"]], array_keys($customfield["options"]))) {
							return json(["status" => 400, "msg" => $customfield["title"] . " in " . implode(",", array_values($customfield["options"]))]);
						}
					}
					$i++;
					if ($i <= 10) {
						$certifi["custom_fields" . $i] = $data[$customfield["field"]];
						$custom_fields_log["custom_fields" . $i] = $data[$customfield["field"]];
					}
				}
			}
		}
		if (configuration("certifi_isbindphone") == 1 && !empty($data["phone"])) {
			$id = \App\Support\ThinkDbBridge::name("clients")->field("phonenumber")->where("id", $clientid)->find();
			if (!empty($id["phonenumber"]) && $id["phonenumber"] != $data["phone"]) {
				return json(["status" => 400, "msg" => lang("CFCATION_ISBINDPHONE_ERROR")]);
			}
		}
		$validate = new \app\home\validate\CertificationValidate();
		$cardtype = isset($data["card_type"]) ? $data["card_type"] : 1;

		if ($cardtype == 0) {
			$othercard["auth_user_id"] = $clientid;
			$othercard["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
			$othercard["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
			$othercard["auth_real_name"] = $data["real_name"];
			$othercard["auth_card_type"] = 0;
			$othercard["auth_card_number"] = $idcard;
			if (!$validate->scene("gatRegion")->check($othercard)) {
				$re["status"] = 400;
				$re["msg"] = $validate->getError();
				return json($re);
			}
			$pic = "";
			$othercard["img_one"] = "";
			$othercard["img_two"] = "";
			$othercard["idimage"] = $this->request->param("idimage");
			if (!isset($othercard["idimage"][0][0])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_IMAGE1");
				return json($re);
			}
			if (!isset($othercard["idimage"][1][0])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_IMAGE2");
				return json($re);
			}
			if (isset($othercard["idimage"][0][0])) {
				$upload = new \app\common\logic\Upload();
				$avatar = $upload->moveTo($othercard["idimage"], config("certificate"));
				if (isset($avatar["error"])) {
					return json(["status" => 400, "msg" => $avatar["error"]]);
				}
				$pic = implode(",", $othercard["idimage"]);
				$othercard["img_one"] = $avatar[0] ?? "";
				$othercard["img_two"] = $avatar[1] ?? "";
				unset($othercard["idimage"]);
			}
			return $this->saveCertification($certifi_type, $othercard + ($certifi ?? []), $pic, $custom_fields_log);
		}
		if ($cardtype == 1) {
			$certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
			$certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
			$certifi["auth_user_id"] = $clientid;
			$certifi["auth_real_name"] = $data["real_name"];
			$certifi["auth_card_type"] = $data["card_type"];
			$certifi["auth_card_number"] = $data["idcard"];
			if (!$validate->scene("personedit")->check($certifi)) {
				$re["status"] = 400;
				$re["msg"] = $validate->getError();
				return json($re);
			}
			$pic = "";
			$othercard["img_one"] = "";
			$othercard["img_two"] = "";
			$certifi_is_upload = configuration("certifi_is_upload");
			if ($certifi_is_upload == 1) {
				$othercard["idimage"] = $this->request->param("idimage");
				if (!isset($othercard["idimage"][0][0])) {
					$re["status"] = 400;
					$re["msg"] = lang("CERTIFI_CARD_IMAGE1");
					return json($re);
				}
				if (!isset($othercard["idimage"][1][0])) {
					$re["status"] = 400;
					$re["msg"] = lang("CERTIFI_CARD_IMAGE2");
					return json($re);
				}
				if (isset($othercard["idimage"][0][0])) {
					$upload = new \app\common\logic\Upload();
					$avatar = $upload->moveTo($othercard["idimage"], config("certificate"));
					if (isset($avatar["error"])) {
						return json(["status" => 400, "msg" => $avatar["error"]]);
					}
					$pic = implode(",", $othercard["idimage"]);
					$certifi["img_one"] = $othercard["idimage"][0];
					$certifi["img_two"] = $othercard["idimage"][1];
				}
			}
			return $this->saveCertification($certifi_type, $certifi, $pic, $custom_fields_log);
		}

		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}
	public function companyRealNameAuth()
	{
		if ($this->request->isPost()) {
			$certifi_open = configuration("certifi_open");
			if ($certifi_open != 1) {
				return json(["status" => 400, "msg" => lang("CERTIFI_CLOSE")]);
			}
			if ($this->type === 1) {
				$this->type = 2;
			}
			$clientid = $this->request->uid;
			$data = $this->request->param();
			if (!$this->normalizeCertificationParameters($data)) {
				return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
			}
			$certifi_type = $data["certifi_type"] ?? "";
			if ($failure = CertificationMethod::failure($certifi_type, "company", "Authentication method error")) {
				return json($failure);
			}
			try {
				$img_three = $this->companyBusinessUpload();
				$img_four = $this->companyAuthorUpload();
			} catch (\Throwable $e) {
				return json(["status" => 400, "msg" => $e->getMessage()]);
			}
			$custom_fields_log = [];
			if ($certifi_type != "artificial") {
				$cname = cmf_parse_name($certifi_type);
				$customfields = getCertificationCustomFields($cname, "certification");
				if (!empty($customfields[0])) {
					$i = 0;
					foreach ($customfields as $customfield) {
						if ($customfield["type"] == "text") {
							if ($customfield["required"] && empty($data[$customfield["field"]])) {
								return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
							}
						} elseif ($customfield["type"] == "file") {
							if ($customfield["required"] && empty($_FILES[$customfield["field"]]["name"])) {
								return json(["status" => 400, "msg" => $customfield["title"] . " required"]);
							}
							$image = request()->file($customfield["field"]);
							$str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
							if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
								return json(["status" => 400, "msg" => "Only numbers, letters and Chinese characters are allowed for file names"]);
							}
							$upload = new \app\common\logic\Upload();
							$resultUpload = $upload->uploadHandle($image);
							if ($resultUpload["status"] != 200) {
								return json(["status" => 400, "msg" => $resultUpload["msg"]]);
							}
							$avatar = $upload->moveTo($resultUpload["savename"], config("certificate"));
							if (isset($avatar["error"])) {
								return json(["status" => 400, "msg" => $avatar["error"]]);
							}
							$data[$customfield["field"]] = $avatar;
						} else {
							if ($customfield["type"] == "select" && !in_array($data[$customfield["field"]], array_keys($customfield["options"]))) {
								return json(["status" => 400, "msg" => $customfield["title"] . " in " . implode(",", array_values($customfield["options"]))]);
							}
						}
						$i++;
						if ($i <= 10) {
							$certifi["custom_fields" . $i] = $data[$customfield["field"]];
							$custom_fields_log["custom_fields" . $i] = $data[$customfield["field"]];
						}
					}
				}
			}
			$certifi["bank"] = !empty($data["bank"]) ? $data["bank"] : "";
			$certifi["phone"] = !empty($data["phone"]) ? $data["phone"] : "";
			$certifi["auth_user_id"] = $clientid;
			$certifi["company_name"] = $data["company_name"] ?? "";
			$certifi["company_organ_code"] = $data["company_organ_code"] ?? "";
			$certifi["auth_real_name"] = $data["real_name"] ?? "";
			$certifi["auth_card_number"] = $data["idcard"] ?? "";
			$certifi["idimage"] = $data["idimage"] ?? "";
			$certifimodel = new \app\home\model\CertificationModel();
			$idcard = $certifi["auth_card_number"];
			if ($certifimodel->checkOtherUsed($idcard, $clientid)) {
				return json(["status" => 400, "msg" => lang("CERTIFI_CARD_HAS_USED_BY_OTHER")]);
			}
			$cardtype = isset($data["card_type"]) ? $data["card_type"] : 1;
			$certifi["auth_card_type"] = $cardtype;
			$validate = new \app\home\validate\CertificationValidate();
			$scene = $cardtype == 0 ? "companygatregion" : "companyedit";
			if (!$validate->scene($scene)->check($certifi)) {
				return json(["status" => 400, "msg" => $validate->getError()]);
			}
			$upload = $this->checkCompanyUpload($certifi);
			if (($upload["status"] ?? null) === 400) {
				return json($upload);
			}
			unset($certifi["idimage"]);
			$certifi["img_one"] = $upload[0] ?? "";
			$certifi["img_two"] = $upload[1] ?? "";
			$certifi["img_three"] = $img_three;
			$certifi["img_four"] = $img_four;
			$pic = implode(",", [$certifi["img_one"], $certifi["img_two"], $img_three, $img_four]);

			return $this->saveCertification($certifi_type, $certifi, $pic, $custom_fields_log);
		}

		return json(["status" => 400, "msg" => lang("ERROR MESSAGE")]);
	}

	private function normalizeCertificationParameters(array &$data): bool
	{
		if (!in_array($data["card_type"] ?? null, ["0", "1", 0, 1], true)) {
			return false;
		}
		$data["card_type"] = (string) $data["card_type"];
		foreach (["idcard", "real_name", "bank", "phone", "company_name", "company_organ_code"] as $field) {
			$value = $data[$field] ?? "";
			if (!is_string($value) && !is_int($value)) {
				return false;
			}
			$data[$field] = (string) $value;
		}

		return true;
	}

	private function saveCertification(string $method, array $materials, string $pictures, array $customFields)
	{
		try {
			$result = app(CertificationSubmission::class)->submit(
				(int) $this->request->uid, $this->type, $method, $materials, $pictures, $customFields
			);
		} catch (\Throwable $exception) {
			report($exception);

			return json(["status" => 400, "msg" => "Failed to save certification submission"]);
		}

		return json($result);
	}

	protected function companyBusinessUpload()
	{
		$img_three = "";
		$conf = $this->getConfInfo();
		if (!$conf["certifi_business_is_upload"]) {
			return $img_three;
		}
		if (empty($_FILES["business_license"]["name"][0])) {
			throw new Exception(lang("CERTIFI_CARD_IMAGE3"));
		}
		$attachments = request()->file("business_license");
		foreach ($attachments as $image) {
			$str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
			if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
				throw new Exception("文件名只允许数字，字母，还有汉字");
			}
		}
		$upload = new \app\common\logic\Upload(config("certificate"));
		foreach ($attachments as $image) {
			$resultUpload = $upload->uploadHandle($image);
			if (!$resultUpload) {
				throw new Exception(lang("ERROR MESSAGE"));
			}
			if ($resultUpload["status"] == 200) {
				$img_three = $resultUpload["savename"];
			} else {
				throw new Exception(lang("ERROR MESSAGE"));
			}
		}
		return $img_three;
	}
	protected function companyAuthorUpload()
	{
		$img_four = "";
		$conf = $this->getConfInfo();
		if (!$conf["certifi_business_is_author"]) {
			return $img_four;
		}
		if (empty($_FILES["certifi_author"]["name"][0])) {
			throw new Exception(lang("CERTIFI_CARD_IMAGE4"));
		}
		$attachments = request()->file("certifi_author");
		foreach ($attachments as $image) {
			$str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
			if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
				throw new Exception("文件名只允许数字，字母，还有汉字");
			}
		}
		$upload = new \app\common\logic\Upload(config("certificate"));
		foreach ($attachments as $image) {
			$resultUpload = $upload->uploadHandle($image);
			if (!$resultUpload) {
				throw new Exception(lang("ERROR MESSAGE"));
			}
			if ($resultUpload["status"] == 200) {
				$img_four = $resultUpload["savename"];
			} else {
				throw new Exception(lang("ERROR MESSAGE"));
			}
		}
		return $img_four;
	}
	private function checkCompanyUpload($arr = [])
	{
		$re = [];
		$certifi_is_upload = configuration("certifi_is_upload");
		if ($certifi_is_upload == 1) {
			if (empty($arr["idimage"][0])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_IMAGE1");
				return $re;
			}
			if (empty($arr["idimage"][1])) {
				$re["status"] = 400;
				$re["msg"] = lang("CERTIFI_CARD_IMAGE2");
				return $re;
			}
			if (!empty($arr["idimage"][0])) {
				$upload = new \app\common\logic\Upload();
				$avatar = $upload->moveTo($arr["idimage"], config("certificate"));
				if (isset($avatar["error"])) {
					return ["status" => 400, "msg" => $avatar["error"]];
				}
				return $avatar;
			}
		}
		return [];
	}
	public function realNameAuthStatus()
	{
		$uid = $this->request->uid;
		$param = $this->request->param();
		$requestedMethod = $param["type"] ?? "";
		$data = [];
		$log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $uid)->order("id", "DESC")->find();
		if (!isset($log["id"])) {
			return json(["status" => 400, "msg" => lang("FAIL MESSAGE"), "data" => ["status" => 0]]);
		}
		$table = "certifi_company";
		if ($log["type"] == "1") {
			$table = "certifi_person";
		}
		$certifi = \App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $uid)->find();
		$method = $log["certifi_type"];
		if ($requestedMethod !== "" && $requestedMethod !== $method) {
			return json(["status" => 400, "msg" => "Authentication method error"]);
		}
		if ((int) ($certifi["status"] ?? 0) === 4) {
			$submission = app(CertificationSubmission::class);
			$invoice = $submission->invoiceForAttempt((object) $log);
			if ($submission->isAwaitingPayment((object) $log, $invoice)) {
				return json(["status" => 400, "msg" => "Certification payment required", "data" => ["invoice_id" => (int) ($invoice->id ?? $log["invoice_id"])]]);
			}
		}
		if (empty($certifi["certify_id"])) {
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		$data = array_merge($data, $certifi);
		if (($data["status"] == 1 || $data["status"] == 2) && $log["certifi_type"] != "Ali" && $log["certifi_type"] != "Idcsmartali") {
			if ($data["status"] == 1) {
				$status = $table === "certifi_company" ? 3 : 1;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "auth_fail" => "", "update_time" => time()]);
				if ($status == 1 && configuration("certifi_realname") == 1) {
					$cl = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->find();
					\App\Support\ThinkDbBridge::name("clients")->where("id", $cl["uid"])->update(["username" => $cl["certifi_name"]]);
				}
				unsuspendAfterCertify($uid);
			}
			return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
		}
		if (($data["status"] == 4 || $data["status"] == 2) && $data["auth_card_type"] == 1) {
			try {
				$res = zjmfhook($method, "certification", ["certify_id" => $certifi["certify_id"]], "getStatus");
			} catch (\Throwable $e) {
				return json(["status" => 400, "msg" => $e->getMessage()]);
			}
			if (($res["status"] ?? null) == 1) {
				$status = $table === "certifi_company" ? 3 : 1;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "auth_fail" => "", "update_time" => time()]);
				if ($status == 1 && configuration("certifi_realname") == 1) {
					$cl = \App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->find();
					\App\Support\ThinkDbBridge::name("clients")->where("id", $cl["uid"])->update(["username" => $cl["certifi_name"]]);
				}
				unsuspendAfterCertify($uid);
				return json(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
			} elseif (($res["status"] ?? null) == 2) {
				$status = 2;
				\App\Support\ThinkDbBridge::name("certifi_log")->where("id", $log["id"])->update(["status" => $status, "error" => $res["msg"]]);
				\App\Support\ThinkDbBridge::name($table)->where("auth_user_id", $log["uid"])->update(["status" => $status, "update_time" => time(), "auth_fail" => $res["msg"]]);
			}
		}
		return json(["status" => 400, "msg" => lang("CFCATION_PERSONAL_AUTH_NOT_PASS")]);
	}
	protected function getConfInfo()
	{
		$conf = configuration(["certifi_open", "certifi_is_upload", "certifi_business_open", "certifi_business_is_upload", "certifi_business_is_author", "certifi_business_author_path"]);
		$conf["certifi_is_upload"] = $conf["certifi_is_upload"] == 2 ? 0 : 1;
		$conf["certifi_open"] = $conf["certifi_open"] == 2 ? 0 : 1;
		if (!$conf["certifi_open"]) {
			$conf["certifi_business_open"] = 0;
		}
		$data = ["certifi_is_upload" => $conf["certifi_open"] ? $conf["certifi_is_upload"] : 0, "certifi_business_is_author" => $conf["certifi_business_open"] ? $conf["certifi_business_is_author"] : 0, "certifi_business_author_path" => $conf["certifi_business_author_path"] ? config("author_attachments_url") . $conf["certifi_business_author_path"] : ""];
		$data["certifi_business_is_upload"] = $conf["certifi_business_open"] ? $conf["certifi_business_is_upload"] : $data["certifi_is_upload"];
		return $data;
	}
	public function zjmf_authorize()
	{
		$zjmf_authorize = configuration("zjmf_authorize");
		if (empty($zjmf_authorize)) {
			return false;
		} else {
			$_strcode = _strcode($zjmf_authorize, "DECODE", "zjmf_key_strcode");
			$_strcode = explode("|zjmf|", $_strcode);
			$authkey = "-----BEGIN PUBLIC KEY-----\r\nMIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQDg6DKmQVwkQCzKcFYb0BBW7N2f\r\nI7DqL4MaiT6vibgEzH3EUFuBCRg3cXqCplJlk13PPbKMWMYsrc5cz7+k08kgTpD4\r\ntevlKOMNhYeXNk5ftZ0b6MAR0u5tiyEiATAjRwTpVmhOHOOh32MMBkf+NNWrZA/n\r\nzcLRV8GU7+LcJ8AH/QIDAQAB\r\n-----END PUBLIC KEY-----";
			$pu_key = openssl_pkey_get_public($authkey);
			$de_str = "";
			foreach ($_strcode as $v) {
				if (openssl_public_decrypt(base64_decode($v), $de, $pu_key)) {
					$de_str .= $de;
				}
			}
			$auth = json_decode($de_str, true);
			return intval($auth["edition"] ?? 0);
		}
	}
}
