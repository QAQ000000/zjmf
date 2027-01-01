<?php

namespace App\Http\Controllers\Home;

use App\Services\Captcha\CaptchaManager;
use App\Services\Clients\Home\AccountActivity;
use App\Services\Clients\Home\ApiResourceHistory;
use App\Services\Clients\Home\ClientAuthentication;
use App\Services\Clients\Home\ClientDashboard;
use App\Services\Clients\Home\ClientPasswordReset;
use App\Services\Clients\Home\ClientRecordHistory;
use App\Services\Clients\Home\ClientRegistration;
use App\Services\Clients\Home\LoginPageData;
use App\Services\Clients\Home\OAuthLoginBinding;
use App\Services\Clients\Home\OAuthProviders;
use App\Services\Clients\Home\ProfileUpdates;
use App\Services\Clients\Home\SystemMessageList;
use App\Services\Clients\PhoneBindingVerification;
use App\Services\Products\Home\HostList;
use App\Services\Theme\Clientarea\BillingPages;
use App\Services\Theme\Clientarea\CertificationPage;
use App\Services\Theme\Clientarea\DocumentPages;
use App\Services\Theme\Clientarea\HostPages;
use App\Services\Theme\Clientarea\SupportPages;
use App\Services\Theme\ThemeOutput;
use App\Support\ClientRequestRecord;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

defined("VIEW_TEMPLATE_DIRECTORY") || define("VIEW_TEMPLATE_DIRECTORY", "clientarea");
defined("VIEW_TEMPLATE_WEBSITE") || define("VIEW_TEMPLATE_WEBSITE", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
class ViewClientsController extends ViewBaseController
{
	use OAuthLoginActions;
	public function page(\think\Request $request)
	{
		return is_string($tpl = $request->tpl) && !in_array(ltrim($tpl, '/'), ['', '404'], true) ? ($this->view($tpl) ?: abort(404)) : abort(404);
	}
	public function login(\think\Request $request)
	{
		$param = $request->param();
		$action = isset($param["action"]) ? $param["action"] : "";
		if ($request->isPost()) {
			$result = (new ClientAuthentication($request))->loginPageAttempt($action);
			if ($result["status"] == 200) {
				userSetCookie($result["jwt"]);

				header("location:/clientarea");
				exit;
			} else {
				$data["ErrorMsg"] = $result["msg"];
			}
		}
		$loginPage = app(LoginPageData::class);
		$mobileLoginVerifyPage = $loginPage->countriesResult();
		$LoginRegisterIndex = $loginPage->settingsResult();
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
		if ($this->zjmf_authorize()) {
			$data["Oauth"] = app(OAuthProviders::class)->listing(configuration("domain"));
		}
		$data["Login"] = $dataLogin;
		$data["Title"] = get_title_lang("title_login");
		$data = array_merge($data, $this->data);
		return $this->view("login", $data);
	}
	public function register(\think\Request $request)
	{
		$param = $request->param();
		$action = isset($param["action"]) ? $param["action"] : "";
		$data = [];
		if ($request->isPost()) {
			$registration = new ClientRegistration($request);
			$result = $action == "phone" ? $registration->registerPhone() : $registration->registerEmail();
			if ($result["status"] == 200) {
				userSetCookie($result["jwt"]);
				header("location:/clientarea");
				exit;
			} else {
				$data["ErrorMsg"] = $result["msg"];
			}
		}
		$data = $this->setCurousParam($param, $data);
		$loginPage = app(LoginPageData::class);
		$mobileLoginVerifyPage = $loginPage->countriesResult();
		$LoginRegisterIndex = $loginPage->settingsResult();
		$data["saler"] = $LoginRegisterIndex["data"]["saler"];
		$data["setsaler"] = $LoginRegisterIndex["data"]["setsaler"];
		$dataRegister["allow_login_register_sms_global"] = $LoginRegisterIndex["data"]["allow_login_register_sms_global"];
		$dataRegister["allow_register_email"] = $LoginRegisterIndex["data"]["allow_register_email"];
		$dataRegister["allow_register_phone"] = $LoginRegisterIndex["data"]["allow_register_phone"];
		$dataRegister["allow_email_register_code"] = $LoginRegisterIndex["data"]["allow_email_register_code"];
		$dataRegister += app(CaptchaManager::class)->flags(["allow_register_phone_captcha", "allow_register_email_captcha"]);
		$dataRegister["fields"] = $LoginRegisterIndex["data"]["fields"];
		$dataRegister["login_register_custom_require"] = $LoginRegisterIndex["data"]["login_register_custom_require"];
		$dataRegister["login_register_custom_require_list"] = config("login_register_custom_require");
		$data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
		$data["Register"] = $dataRegister;
		$data["Title"] = get_title_lang("title_register");
		return $this->view("register", $data);
	}
	protected function setCurousParam($param, $data)
	{
		if ($param["sale"] ?? "") {
			think_cookie("sale_param", $param["sale"]);
			$data["_sale"] = $param["sale"];
		}
		if ($param["fields"] ?? "") {
			$data["_fields"] = $param["fields"];
		}
		return $data;
	}
	public function pwreset(\think\Request $request)
	{
		$param = $request->param();
		$action = isset($param["action"]) ? $param["action"] : "";
		if ($request->isPost()) {
			$reset = new ClientPasswordReset($request);
			$result = $action == "phone" ? $reset->passPhoneReset() : $reset->passEmailReset();
			if ($result["status"] == 200) {
				$data["SuccessMsg"] = $result["msg"];
			} else {
				$data["ErrorMsg"] = $result["msg"];
			}
		}
		$loginPage = app(LoginPageData::class);
		$mobileLoginVerifyPage = $loginPage->countriesResult();
		$LoginRegisterIndex = $loginPage->settingsResult();
		$dataLogin["allow_login_register_sms_global"] = $LoginRegisterIndex["data"]["allow_login_register_sms_global"];
		$dataLogin["allow_login_email"] = $LoginRegisterIndex["data"]["allow_login_email"];
		$dataLogin["allow_login_phone"] = $LoginRegisterIndex["data"]["allow_login_phone"];
		$dataLogin["allow_id"] = $LoginRegisterIndex["data"]["allow_id"];
		$dataLogin += app(CaptchaManager::class)->flags(CaptchaManager::LOGIN_PURPOSES);
		$data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
		$data["Pwreset"] = $dataLogin;
		$data["Title"] = get_title_lang("title_pwreset");
		return $this->view("pwreset", $data);
	}
	public function bind(\think\Request $request)
	{
		if (!$this->zjmf_authorize()) {
			header("location:/clientarea");
			exit;
		}
		if (session_status() !== PHP_SESSION_ACTIVE) {
			session_start();
		}
		$binding = app(OAuthLoginBinding::class);
		if ($request->isPost()) {
			$param = $request->param();
			$action = isset($param["action"]) ? $param["action"] : "";
			if ($action == "phone") {
				$result = $binding->bindLoginPhone($request);
			} elseif ($action == "email") {
				$result = $binding->bindLoginEmail($request);
			}
			if ($result["status"] == 200) {
				userSetCookie($result["jwt"]);
				header("location:/clientarea");
				exit;
			} else {
				$data["ErrorMsg"] = $result["msg"];
			}
		}
		$loginPage = app(LoginPageData::class);
		$mobileLoginVerifyPage = $loginPage->countriesResult();
		$LoginRegisterIndex = $loginPage->settingsResult();
		$data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
		$data["Bind"]["allow_login_register_sms_global"] = $LoginRegisterIndex["data"]["allow_login_register_sms_global"];
		$data["CallbackInfo"] = $binding->callbackInfo()["callbackBind"];
		$data["Title"] = get_title_lang("title_bind");
		return $this->view("bind", $data);
	}
	public function logout(\think\Request $request)
	{
		$response = redirect("/login")->header("Cache-Control", "no-store, private");
		$uid = userUnsetCookie($response);
		$authorization = $request->header("authorization") ?? "";
		if (preg_match('/\AJWT ([^\s]+)\z/i', $authorization, $matches)) {
			$headerUid = Cache::pull("client_user_login_token_" . $matches[1]);
			$uid ??= $headerUid;
		}
		session()->forget("user");
		return $response;
	}
	public function clientarea(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 5;
		$orderby = strval($param["orderby"] ?? "") ?: "domainstatus";
		$sort = $param["sort"] ?? "DESC";
		if (!in_array($orderby, ["productname", "domainstatus", "nextduedate"])) {
			$orderby = "domainstatus";
		}
		$request->page = $page;
		$request->limit = $limit;
		$request->orderby = $orderby;
		$request->sort = $sort;
		$index = app(ClientDashboard::class)->read($request);
		$param_msg = $this->pushParam($request);
		$request->type = "index";
		$getList = ContactPermissions::allows($request->laravelRequest(), 'products')
			? (new HostList($this->lang))->getList($request) : [];
		$dataClientarea["index"] = $index["data"] ?? [];
		$dataClientarea["hostlist"] = $getList["data"]["list"] ?? [];
		$dataClientarea["Total"] = $getList["data"]["sum"] ?? 0;
		$dataClientarea["Pages"] = $this->ajaxPages($getList["data"]["list"] ?? [], $limit, $page, $getList["data"]["sum"] ?? 0);
		$dataClientarea["Limit"] = $limit;
		$dataClientarea["aff_msg"] = $param_msg["aff"];
		$dataClientarea["product_num_day_7"] = $param_msg["createduedate7"];
		$dataClientarea["product_num_day_30"] = $param_msg["createduedate30"];
		$dataClientarea["product_money_day_7"] = $param_msg["accounts7"];
		$dataClientarea["product_money_day_30"] = $param_msg["accounts30"];
		$dataClientarea["nextduedate3"] = $param_msg["nextduedate3"];
		$dataClientarea["nextduedate7"] = $param_msg["nextduedate7"];
		$dataClientarea["accounts"] = $param_msg["accounts"];
		$dataClientarea["user_certtfi"] = $param_msg["user_certtfi"];
		$data["ClientArea"] = $dataClientarea;
		$data["Title"] = get_title_lang("title_clientarea");
		if (($param["action"] ?? "") == "list") {
			echo $this->view("includes/clientarea-list", $data, ["autoinclude" => false]);
			exit;
		}
		return $this->view("clientarea", $data);
	}
	public function details(\think\Request $request)
	{
		if ($request->isPost()) {
			$result = (new ProfileUpdates($request, home_system_lang()))->update($request);
			if ($result["status"] == 200) {
				$data["SuccessMsg"] = $result["msg"];
			} else {
				$data["ErrorMsg"] = $result["msg"];
			}
		}
		$dataDetails["areas"]["country"] = config("country.country");
		$data["Details"] = $dataDetails;
		$data["Title"] = get_title_lang("title_details");
		return $this->view("details", $data);
	}
	public function verified(\think\Request $request)
	{
		return (new CertificationPage($this->view(...), $this->ViewModel, $this->verifiedUploadImage(...)))->verified($request);
	}
	public function authorDown()
	{
		try {
			$auth_path = configuration("certifi_business_author_path");
			if (!$auth_path) {
				throw new \Exception("文件资源不存在");
			}
			return download(config("author_attachments") . $auth_path, "shouQuan");
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage()]);
		}
	}
	public function security(\think\Request $request)
	{
		if ($this->zjmf_authorize()) {
			$dataSecurity["oauthBind"] = app(OAuthProviders::class)->bindings(configuration("domain"), (int) $request->uid);
			$data["Security"] = $dataSecurity;
		}
		$mobileLoginVerifyPage = app(LoginPageData::class)->countriesResult();
		$model = ClientRequestRecord::read((int) $request->uid);
		$p_model = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $request->uid)->find();
		$arr = [$model["password"] ? 1 : 0, $model["phonenumber"] ? 1 : 0, $model["email"] ? 1 : 0, $p_model && $p_model["status"] == 1 ? 1 : 0, empty($model["seond_verify"]) ? 0 : 1, $model["is_login_sms_reminder"] ? 1 : 0, $model["email_remind"] ? 1 : 0];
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
		$data["SmsCountry"] = $mobileLoginVerifyPage["data"] ?? [];
		$data["BindPhoneChange"] = 0;
		if (!empty($model['phonenumber'])) {
			$key = app(PhoneBindingVerification::class)->approvalKey((int) $request->uid, $model, session()->getId());
			$data["BindPhoneChange"] = (int) Cache::has($key);
		}
		$data["BindEmailChange"] = session("bind_email_change") ?? 0;
		$data["Title"] = get_title_lang("title_security");
		$data["percentage"] = [$t, intval($number / $count * 100)];
		$data["Bot"] = configuration("bot");
		return $this->view("security", $data);
	}
	public function getPercentage()
	{
	}
	public function message(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$request->page = $page;
		$request->limit = $limit;
		$messages = app(SystemMessageList::class);
		$getMessageList = $messages->read($request);
		$getUnreadList = $messages->unread($request);
		$dataMessage = $getMessageList["data"]["list"] ?? [];
		$data["Sys_messgage_unread"] = $getUnreadList["data"] ?? [];
		$data["Message"] = $dataMessage;
		$data["Title"] = get_title_lang("title_message");
		$data["Total"] = ($getMessageList["data"]["count"] ?? 0);
		$data["Pages"] = $this->ajaxPages($dataMessage, $limit, $page, ($getMessageList["data"]["count"] ?? 0));
		$data["Limit"] = $limit;
		return $this->view("message", $data);
	}
	public function addfunds(\think\Request $request)
	{
		return $this->billingPages()->addfunds($request);
	}
	public function billing(\think\Request $request)
	{
		return $this->billingPages()->billing($request);
	}
	public function combinebilling(\think\Request $request)
	{
		return $this->billingPages()->combinebilling($request);
	}
	public function viewbilling(\think\Request $request)
	{
		return $this->billingPages()->viewbilling($request);
	}
	public function transaction(\think\Request $request)
	{
		return $this->billingPages()->transaction($request);
	}
	public function news(\think\Request $request)
	{
		return $this->supportPages()->news($request);
	}
	public function newsview(\think\Request $request)
	{
		return $this->supportPages()->newsview($request);
	}
	public function knowledgebase(\think\Request $request)
	{
		return $this->supportPages()->knowledgebase($request);
	}
	public function knowledgebaseview(\think\Request $request)
	{
		return $this->supportPages()->knowledgebaseview($request);
	}
	public function supporttickets(\think\Request $request)
	{
		return $this->supportPages()->supporttickets($request);
	}
	public function viewticket(\think\Request $request)
	{
		return $this->supportPages()->viewticket($request);
	}
	public function submitticket(\think\Request $request)
	{
		return $this->supportPages()->submitticket($request);
	}
	public function affiliates(\think\Request $request)
	{
		return $this->supportPages()->affiliates($request);
	}
	public function downloads(\think\Request $request)
	{
		return $this->supportPages()->downloads($request);
	}
	public function systemlog(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sort = $param["sort"] ?? "DESC";
		if (!in_array($orderby, ["description", "create_time", "ipaddr", "user", "id"])) {
			$orderby = "id";
		}
		$request->page = $page;
		$request->limit = $limit;
		$request->orderby = $orderby;
		$request->sorting = $sort;
		$getUserLogs = app(ClientRecordHistory::class)->getUserLogs($request);
		$dataSystemlog = $getUserLogs["data"]["log_list"];
		$data["SystemLog"] = $this->recordLogViewRows($dataSystemlog);
		$data["Title"] = get_title_lang("title_systemlog");
		$data["Total"] = $getUserLogs["data"]["count"];
		$data["Pages"] = $this->ajaxPages($dataSystemlog, $limit, $page, $getUserLogs["data"]["count"]);
		$data["Limit"] = $limit;
		return $this->view("systemlog", $data);
	}
	public function loginlog(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sort = $param["sort"] ?? "DESC";
		if (!in_array($orderby, ["description", "create_time", "ipaddr", "user", "id"])) {
			$orderby = "id";
		}
		$request->page = $page;
		$request->limit = $limit;
		$request->orderby = $orderby;
		$request->sort = $sort;
		$user_action_log = app(AccountActivity::class)->user_action_log($request);
		$dataLoginlog = $user_action_log["data"]["list"];
		foreach ($dataLoginlog as &$value) {
			$value = ["create_time" => $value["create_time"], "description" => $value["description"], "user" => $value["user"], "ipaddr" => $value["ipaddr"]];
		}
		$data["LoginLog"] = $dataLoginlog;
		$data["Title"] = get_title_lang("title_loginlog");
		$data["Total"] = $user_action_log["data"]["sum"];
		$data["Pages"] = $this->ajaxPages($dataLoginlog, $limit, $page, $user_action_log["data"]["sum"]);
		$data["Limit"] = $limit;
		return $this->view("loginlog", $data);
	}
	public function apilog(\think\Request $request)
	{
		$param = $request->param();
		$page = ($param["page"] ?? 0) >= 1 ? intval($param["page"]) : 1;
		$limit = ($param["limit"] ?? 0) >= 1 ? intval($param["limit"]) : 20;
		$orderby = strval($param["orderby"] ?? "") ?: "id";
		$sort = $param["sort"] ?? "DESC";
		if (!in_array($orderby, ["description", "create_time", "ip", "user", "id"])) {
			$orderby = "id";
		}
		$request->page = $page;
		$request->limit = $limit;
		$request->order = $orderby === "user" ? "b.username" : "a." . $orderby;
		$request->sort = $sort;
		$user_action_log = (new ApiResourceHistory($request))->apiLog();
		$dataLoginlog = $user_action_log["data"]["logs"];
		foreach ($dataLoginlog as &$value) {
			$value = ["create_time" => $value["create_time"], "description" => $value["description"], "description_parts" => $value["description_parts"] ?? [], "user" => $value["username"], "ipaddr" => $value["ip"]];
		}
		$data["APILog"] = $dataLoginlog;
		$data["Title"] = get_title_lang("title_apilog");
		$data["Total"] = $user_action_log["data"]["count"];
		$data["Pages"] = $this->ajaxPages($data["APILog"], $limit, $page, $user_action_log["data"]["count"]);
		$data["Limit"] = $limit;
		return $this->view("apilog", $data);
	}
	public function invoicelist(\think\Request $request)
	{
		return $this->documentPages()->invoicelist($request);
	}
	public function invoicecompany(\think\Request $request)
	{
		return $this->documentPages()->invoicecompany($request);
	}
	public function invoiceaddress(\think\Request $request)
	{
		return $this->documentPages()->invoiceaddress($request);
	}
	public function credit(\think\Request $request)
	{
		return $this->documentPages()->credit($request);
	}
	public function creditdetail(\think\Request $request)
	{
		return $this->documentPages()->creditdetail($request);
	}
	public function service(\think\Request $request)
	{
		return $this->hostPages()->service($request);
	}
	public function servicedetail(\think\Request $request)
	{
		return $this->hostPages()->servicedetail($request);
	}
	public function mulitrenew(\think\Request $request)
	{
		return $this->hostPages()->mulitrenew($request);
	}
	public function pay(\think\Request $request)
	{
		return $this->billingPages()->pay($request);
	}
	private function recordLogViewRows(array $rows): array
	{
		return array_map(static function (array $row): array {
			$row["description"] = new HtmlString(ThemeOutput::html($row["description"] ?? ""));
			return $row;
		}, $rows);
	}
	public function verify(\think\Request $request)
	{
		$res = app(CaptchaManager::class)->challengeResponse($request->laravelRequest());
		if (is_array($res) && $res["status"] == 400) {
			$data["ErrorMsg"] = $res["msg"];
			echo $this->view("includes/verify", $data);
			exit;
		}
		return $res;
	}
	public function apiManage(\think\Request $request)
	{
		$result = app(ApiResourceHistory::class, ["request" => $request])->summary();
		if ($result["status"] == 200) {
			$data["API"] = $result["data"] ?? [];
			$data["api_open"] = $result["data"]["client"]["api_open"] ?? 0;
		} else {
			$data["api_open"] = 0;
			$data["server_clause_url"] = configuration("server_clause_url") ?: "";
		}
		$uid = $request->uid;
		$client = \App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->find();
		if (configuration("allow_resource_api_phone") && empty($client["phonenumber"])) {
			$data["need_bind_phone"] = 1;
		} else {
			$data["need_bind_phone"] = 0;
		}
		if (configuration("allow_resource_api_realname") && !checkCertify($uid)) {
			$data["need_certify"] = 1;
		} else {
			$data["need_certify"] = 0;
		}
		$data["api_open_total"] = intval(configuration("allow_resource_api"));
		$data["Title"] = get_title_lang("title_APIManage");
		return $this->view("/apimanage", $data);
	}
	public function contractHost(\think\Request $request)
	{
		return $this->documentPages()->contractHost($request);
	}
	public function contract(\think\Request $request)
	{
		return $this->documentPages()->contract($request);
	}


	private function billingPages(): BillingPages
	{
		return new BillingPages(
			$this->view(...),
			$this->ajaxPages(...),
			$this->ViewModel,
		);
	}
	private function documentPages(): DocumentPages
	{
		return new DocumentPages(
			$this->view(...),
			$this->ajaxPages(...),
			$this->ViewModel,
		);
	}
	private function hostPages(): HostPages
	{
		return new HostPages(
			$this->view(...),
			$this->ajaxPages(...),
			$this->ViewModel,
			$this->lang,
			$this->recordLogViewRows(...),
		);
	}
	private function supportPages(): SupportPages
	{
		return new SupportPages(
			$this->view(...),
			$this->ajaxPages(...),
			$this->ViewModel,
			$this->ticketUploadImage(...),
			$this->redirect(...),
		);
	}
}
