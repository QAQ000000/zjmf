<?php

namespace App\Http\Controllers\Home;

use App\Services\Theme\BladeRenderer;
use App\Services\Theme\ThemeSelection;
use App\Support\ClientRequestRecord;
use App\Support\SiteDataCache;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class ViewBaseController extends CommonController
{
	public $data = [];
	public $ViewModel;
	public function __construct()
	{
		sessionInit();
		$sessionAdminId = session("ADMIN_ID");
		$param = request()->param();
		if (!empty($param["forceLogout"])) {
			$this->data["ErrorMsg"] = "该帐号已停用/关闭，请联系管理员处理";
		}
		$this->ViewModel = new \app\home\model\ViewModel();
		if (configuration("main_tenance_mode") == 1 && !$sessionAdminId) {
			$main_tenance_mode_url = configuration("main_tenance_mode_url");
			if (!empty($main_tenance_mode_url)) {
				if (!get_headers($main_tenance_mode_url)) {
					throw new \Exception("维护模式重定向的url不是一个有效的url地址.");
				}
				header("location:" . configuration("main_tenance_mode_url"));
			} else {
				throw new \App\Server\MaintainException(configuration("main_tenance_mode_message") ?: "维护中……", 503);
			}
			exit;
		}
		if (VIEW_TEMPLATE_DIRECTORY === "clientarea" || VIEW_TEMPLATE_DIRECTORY === "cart") {
			$action = request()->action();
			// Checkout records its completed destination and allows failed attempts to be retried.
			$checkout = $this instanceof ViewCartController && $action === "cart"
				&& ($param["action"] ?? "") === "viewcart" && ($param["statuscart"] ?? "") === "checkout";
			if (request()->isPost() && !request()->isAjax() && $action !== "logout" && !$checkout) {
				$param = md5(json_encode($param));
				if ($param == session("post")) {
					if (!empty($_SERVER["HTTP_REFERER"])) {
						$refererUrl = $_SERVER["HTTP_REFERER"];
					} else {
						$refererUrl = $this->ViewModel->domain . "/clientarea";
					}
					header("location:" . $refererUrl);
					exit;
				}
				session(["post" => $param]);
			}
			$uid = request()->uid;
			$controller = request()->controller();
			$clients = ClientRequestRecord::read((int) $uid);
			if (empty($clients["id"]) && $uid > 0) {
				$uid = 0;
				userUnsetCookie();
			}
			$nologin = ["page", "login", "logout", "register", "pwreset", "bind", "downloads", "news", "newslist", "newsview", "knowledgebase", "knowledgebaselist", "knowledgebaseview", "loginaccesstoken", "loginAccessToken"];
			if (empty($uid) && !in_array($action, $nologin) && !in_array($controller, ["View", "ViewCart"])) {
				$this->redirect($this->ViewModel->domain . "/login");
			}
			if (empty($uid) && in_array($action, ["login", "logout", "register", "pwreset", "bind"])) {
				session()->forget("bind_email_change");
				session()->forget("bind_phone_change");
			}
			$clientarea = ["login", "register", "pwreset", "bind"];
			if (!empty($uid) && in_array($action, $clientarea)) {
				header("location:{$this->ViewModel->domain}/clientarea");
				exit;
			}
		}
		if (VIEW_TEMPLATE_DIRECTORY === "clientarea") {
			$theme = request()->param("theme");
			$path_arr = ThemeSelection::installed("clientarea");
			if ($theme && in_array($theme, $path_arr) || think_cookie("clientarea_theme") && in_array(think_cookie("clientarea_theme"), $path_arr)) {
				if ($theme) {
					think_cookie("clientarea_theme", $theme);
				}
				defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", think_cookie("clientarea_theme") ?: $theme);
			} else {
				defined("VIEW_TEMPLATE_SETTING_NAME") || define("VIEW_TEMPLATE_SETTING_NAME", "clientarea_default_themes");
				defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", "default");
			}
		}
		if ($affiliateId = request()->param("aff")) {
			$days = configuration("affiliate_cookie");
			setcookie("AffiliateID", $affiliateId, time() + 86400 * $days, "/");
		}
		if ($language = request()->param("language")) {
			think_cookie("lang", $language);
		}
		$uid = request()->uid;
		$client_status = ClientRequestRecord::read((int) $uid)["status"] ?? null;
		if ($uid && $client_status != 1 && !$sessionAdminId) {
			userUnsetCookie();
			if (request()->isAjax()) {
				return json(["status" => 400, "msg" => "该帐号已停用/关闭，请联系管理员处理"]);
			}
			$this->redirect("/login?forceLogout=1");
		}
	}
	protected function userlogout()
	{
		return response()->view("home.logout")
			->header("Cache-Control", "no-store, private");
	}
	protected function viewOutData($viewFile, $paramsData = [])
	{
		$area = defined("VIEW_TEMPLATE_DIRECTORY") ? VIEW_TEMPLATE_DIRECTORY : "web";
		return app(\App\Services\Theme\BladeTagData::class)->declarations(
			$viewFile, $area, ThemeSelection::current($area), $paramsData,
		);
	}
	protected function ajaxPages($showdata = [], $listRow = 10, $curpage = 1, $total = 0)
	{
		$request = request();
		$listRow = max(1, (int) $listRow);
		$lastPage = max(1, (int) ceil($total / $listRow));
		$paginator = new LengthAwarePaginator(
			$showdata,
			$total,
			$listRow,
			max(1, min((int) $curpage, $lastPage)),
			["path" => "/" . ltrim($request->getPathInfo(), "/")],
		);
		// Controllers add internal filters to the request bag while preparing their queries.
		parse_str((string) $request->server("QUERY_STRING", ""), $query);
		$paginator->appends($query);

		return new HtmlString($paginator->render("pagination.bootstrap-items"));
	}
	public function view($tplName, $data = [], $config = [])
	{
		$data += ["ErrorMsg" => "", "SuccessMsg" => ""];
		$setting["Setting"] = $this->ViewModel->setting();
			$theme_name = VIEW_TEMPLATE_DIRECTORY === "clientarea"
				? ThemeSelection::current("clientarea")
				: ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
			$native = $theme_name === 'QRuser';
			$data["Userinfo"] = request()->uid ? app(\App\Services\Clients\ClientProfile::class)->read(
				new \think\Request(request()), !$native || $tplName === 'details',
				!$native || in_array($tplName, ['details', 'clientarea'], true),
				!$native || in_array($tplName, ['apimanage', 'security'], true),
			) : [];
		if (\request()->uid) {
			$saleId = (int) ($data["Userinfo"]["user"]["sale_id"] ?? 0);
			$sale_info = $saleId ? \App\Support\ThinkDbBridge::name("user")->field("user_nickname")->find($saleId) : null;
			$data["Userinfo"]["sale_name"] = $sale_info["user_nickname"] ?? "无";
		}
		if (!empty($data["Userinfo"]["second_verify_action_home"]) && count($data["Userinfo"]["second_verify_action_home"]) > 0) {
			$getSecondVerifyPage = controller("User")->getSecondVerifyPage();
			$data["AllowType"] = $getSecondVerifyPage["data"]["allow_type"];
		} else {
			$data["AllowType"] = [];
		}
		$verify["Verify"] = $this->ViewModel->verify();
		$data["ShowBreadcrumb"] = !empty($data["Breadcrumb"]);
		$shop = new \app\common\logic\Shop(request()->uid, false);
		$data["CartShopData"] = $shop->getShoppingCart();
		$data["CustomDepot"] = $this->ViewModel->getDepot();
		$_LANG = [];
		$lang = get_lang("all");
		$language = load_lang($lang);
		$custom_language = $language;
		include CMF_ROOT . "public/language/" . $language . ".php";
		$theme_name = VIEW_TEMPLATE_DIRECTORY === "clientarea"
			? ThemeSelection::current("clientarea")
			: ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes"));
		$languageAreas = ["clientarea" => ThemeSelection::clientareaThemes($theme_name)];
		if (VIEW_TEMPLATE_DIRECTORY === "cart") {
			$languageAreas["cart"] = ThemeSelection::themes("cart", ThemeSelection::current("cart"));
		}
		foreach ($languageAreas as $languageArea => $languageThemes) {
			foreach (array_reverse($languageThemes) as $languageTheme) {
				$custom_lang = get_custom_lang($languageArea, $languageTheme, "all");
				$lang = array_merge($lang, $custom_lang);
				if (!empty($custom_lang)) {
					$custom_language = customload_lang($custom_lang);
					$customLangFile = public_path("themes/" . $languageArea . "/" . $languageTheme . "/language/" . $custom_language . ".php");
					if (is_file($customLangFile)) {
						include $customLangFile;
					}
				}
			}
		}
		$data["Lang"] = $_LANG;
		$data["LanguageCheck"] = $lang[$language];
		$data["Language"] = $lang;
		$data["Ver"] = md5(configuration("beta_version"));
		$data["TplName"] = $tplName;
		$data["RouteName"] = $tplName;
		$data["Date"] = date("Y-m-d H:i:s");
		$data["Token"] = md5(time());
		$data["Get"] = request()->query();
		if (request()->fid && request()->gid && request()->pid) {
			$data["Get"]["fid"] = request()->fid;
			$data["Get"]["gid"] = request()->gid;
			$data["Get"]["pid"] = request()->pid;
		}
		$post = request()->post();
		unset($post["token"]);
		$data["Post"] = $post;
		$data["Nav"] = (new \app\common\logic\Menu())->getNavs("client", $setting["Setting"]["web_url"], $language);
		$themes_templates = ThemeSelection::resolve("cart", defined("VIEW_TEMPLATE_DIRECTORY") && VIEW_TEMPLATE_DIRECTORY === "cart" ? ThemeSelection::current("cart") : configuration("order_page_style"));
		$yaml = ThemeSelection::configuration("cart", $themes_templates);
		$site = request()->query("site");
		if ($site) {
			$view_header_and_footer = $site;
		} else {
			if (request()->uid) {
				$view_header_and_footer = $yaml["loggedheader"] ?? "clientarea";
			} else {
				$view_header_and_footer = $yaml["nologinheader"] ?? "clientarea";
			}
		}
		if ($view_header_and_footer == "web") {
			$webtplname = ThemeSelection::resolve("web", configuration("themes_templates"));
			$data["userInfo"] = $this->ViewModel->userinfo();
			$data["setting"] = $setting["Setting"];
			$data["setting"]["web_view"] = $this->ViewModel->domain . "/themes/web/" . $webtplname;
			$webLanguage = [];
			foreach (array_reverse(ThemeSelection::themes("web", $webtplname)) as $candidate) {
				$custom_lang = get_custom_lang("web", $candidate, "all");
				if (!empty($custom_lang)) {
					$custom_language = customload_lang($custom_lang);
					$file = public_path("themes/web/{$candidate}/language/{$custom_language}.php");
					if (is_file($file)) {
						$_LANG = [];
						include $file;
						$webLanguage = array_replace($webLanguage, $_LANG);
					}
				}
			}
			$data["Lang"] = array_merge($webLanguage, $data["Lang"]);
			$setting["Setting"]["current_header"] = "web";
		} else {
			if (!empty($view_header_and_footer)) {
				$setting["Setting"]["current_header"] = "clientarea";
			}
		}
		$menu_model = new \app\common\logic\Menu();
		$data["www_top"] = $menu_model->getWebNav("www_top", "", $custom_language, false);
		$data["www_bottom"] = $menu_model->getWebNav("www_bottom", "", $custom_language, false);
		$data["f_links"] = app(SiteDataCache::class)->remember("friendly_links:open",
			static fn () => \App\Support\ThinkDbBridge::name("friendly_links")->where("is_open", 1)->select()->toArray());
		$data = array_merge($verify, $data);
		$data = array_merge($setting, $data);
		$tplName = !empty($tplName) ? $tplName : request()->action();
		$template = match (true) {
			$this instanceof ViewCartController => app(BladeRenderer::class)->tryRenderCart($tplName, $data, $config),
			$this instanceof ViewClientsController || $this instanceof ViewProductDivertController
				=> app(BladeRenderer::class)->tryRenderClientarea($tplName, $data, $config),
			default => null,
		};
		if ($template === null) {
			return "";
		}
		if (!$this->zjmf_authorize() && strtolower((string) ($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "")) != "xmlhttprequest") {
			if ($language != "chinese") {
				$powered = "IDCSMART";
			} else {
				$powered = "智简魔方";
			}
			$template = $template . "<a style=\"position: absolute;right: 10px;bottom: 20px;color:#555;z-index:9999;display: block!important;\" href=\"https://www.idcsmart.com\" target=\"_blank\"> Powered by &copy;" . $powered . "</a></body>";
		}
		return $template;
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
	public function ticketUploadImage()
	{
		$attachments = request()->file("attachments") ?? [];
		$attachments = is_array($attachments) ? $attachments : [$attachments];
		$attachments = array_filter($attachments, static function ($image) {
			return $image !== null && $image->getError() !== UPLOAD_ERR_NO_FILE;
		});
		$result = ["status" => 200, "attachment" => []];
		if (!$attachments) {
			return $result;
		}
		foreach ($attachments as $image) {
			$str = pathinfo($image->getInfo("name"), PATHINFO_FILENAME);
			if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", $str)) {
				return ["status" => 400, "msg" => "文件名只允许数字，字母，还有汉字"];
			}
		}
		$upload = app(\App\Services\Logic\Upload::class);
		foreach ($attachments as $image) {
			$resultUpload = $upload->uploadHandle($image);
			if (!$resultUpload || $resultUpload["status"] !== 200) {
				return ["status" => 400, "msg" => $resultUpload["msg"] ?? lang("ERROR MESSAGE")];
			}
			$result["attachment"][] = $resultUpload["savename"];
		}
		return $result;
	}
	public function verifiedUploadImage()
	{
		if (empty($_FILES["attachments"]["name"][0])) {
			return ["status" => 200];
		}
		$attachments = request()->file("attachments");
		foreach ($attachments as $image) {
			$str = explode(pathinfo($image->getInfo()["name"])["extension"], $image->getInfo()["name"])[0];
			if (preg_match("/[ ',:;*?~`!@#\$%^&+=)(<>{}]|\\]|\\[|\\/|\\\\|\"|\\|/", substr($str, 0, strlen($str) - 1))) {
				$resultCheck["status"] = 400;
				$resultCheck["msg"] = "文件名只允许数字，字母，还有汉字";
			}
		}
		if ($resultCheck["status"] == 400) {
			return $resultCheck;
		}
		$upload = new \app\common\logic\Upload();
		foreach ($attachments as $image) {
			$resultUpload = $upload->uploadHandle($image);
			if (!$resultUpload) {
				$result = ["status" => 400, "msg" => $resultUpload["msg"] ?: lang("ERROR MESSAGE")];
			}
			if ($resultUpload["status"] == 200) {
				$result["status"] = 200;
				$result["idimage"][] = $resultUpload["savename"];
			} else {
				$result = ["status" => 400, "msg" => $result["msg"]];
			}
		}
		return $result;
	}
	public function pushParam(\think\Request $request)
	{
		$id = $request->uid;
		$data = \App\Support\ThinkDbBridge::name("affiliates")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("a.*,cu.suffix,cu.prefix")->where("uid", $id)->find();
		$aff = ["affStatus" => $data ? 1 : 0, "affNum" => $data ? $data["visitors"] : 0];
		$now = time();
		$hosts = DB::table("host")->where("uid", $id)->where("domainstatus", "Active")->selectRaw(
			"COUNT(CASE WHEN nextduedate BETWEEN ? AND ? THEN 1 END) AS nextduedate3,
			COUNT(CASE WHEN nextduedate BETWEEN ? AND ? THEN 1 END) AS nextduedate7,
			COUNT(CASE WHEN create_time BETWEEN ? AND ? THEN 1 END) AS createduedate7,
			COUNT(CASE WHEN create_time BETWEEN ? AND ? THEN 1 END) AS createduedate30",
			[$now, $now + 259200, $now, $now + 604800, $now - 604800, $now, $now - 2592000, $now]
		)->first();
		$certifi_person = \App\Support\ThinkDbBridge::name("certifi_person")->where("auth_user_id", $id)->column("status");
		$totals = DB::table("accounts")->where("uid", $id)->selectRaw(
			"SUM(CASE WHEN create_time BETWEEN ? AND ? THEN amount_in ELSE 0 END) AS recent, SUM(amount_in) AS total",
			[$now - 604800, $now]
		)->first();
		$recent = number_format(round((float) $totals->recent, 2), 2);
		return [
			"aff" => $aff, "nextduedate3" => (int) $hosts->nextduedate3, "nextduedate7" => (int) $hosts->nextduedate7,
			"_user" => ClientRequestRecord::read((int) $id), "user_certtfi" => $certifi_person ? $certifi_person[0] : 0,
			// Both legacy dashboard amounts use the same seven-day window.
			"accounts7" => $recent, "accounts30" => $recent, "accounts" => number_format(round((float) $totals->total, 2), 2),
			"createduedate7" => (int) $hosts->createduedate7, "createduedate30" => (int) $hosts->createduedate30,
		];
	}
}
