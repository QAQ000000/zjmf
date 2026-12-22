<?php

namespace App\Http\Controllers\OpenApi;

use App\Services\Clients\OpenApi\SecuritySettings;
use App\Services\Clients\OpenApi\CertificationApplications;

use App\Services\Logic\CertificationSubmission;
use Exception;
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
		return (new SecuritySettings($this->request, $this->lang))->password();
	}

	public function phoneBind(\think\Request $request)
	{
		return (new SecuritySettings($this->request, $this->lang))->phoneBind($request);
	}

	public function emailBind(\think\Request $request)
	{
		return (new SecuritySettings($this->request, $this->lang))->emailBind($request);
	}

	public function loginNotice()
	{
		return (new SecuritySettings($this->request, $this->lang))->loginNotice();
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
			if (($log["type"] ?? null) == "1") { // no log row is the ordinary first visit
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
		$default = ($log["certifi_type"] ?? null) ?: ($arr[0]["name"] ?? null ?: "artificial"); // null log = first visit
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
		return (new CertificationApplications($this->request, $this->type, $this->companyBusinessUpload(...), $this->companyAuthorUpload(...)))->personRealNameAuth();
	}

	public function companyRealNameAuth()
	{
		return (new CertificationApplications($this->request, $this->type, $this->companyBusinessUpload(...), $this->companyAuthorUpload(...)))->companyRealNameAuth();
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
