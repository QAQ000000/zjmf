<?php

namespace App\Http\Controllers\Home;

use App\Services\Theme\ThemeSelection;

defined("VIEW_TEMPLATE_DIRECTORY") || define("VIEW_TEMPLATE_DIRECTORY", "clientarea");
defined("VIEW_TEMPLATE_HOME_PLUGINS") || define("VIEW_TEMPLATE_HOME_PLUGINS", true);
defined("VIEW_TEMPLATE_WEBSITE") || define("VIEW_TEMPLATE_WEBSITE", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
defined("VIEW_TEMPLATE_SUFFIX") || define("VIEW_TEMPLATE_SUFFIX", "tpl");
defined("VIEW_TEMPLATE_SETTING_NAME") || define("VIEW_TEMPLATE_SETTING_NAME", "clientarea_default_themes");
class PluginHomeBaseController extends \App\Http\Controllers\Admin\PluginBaseController
{
	protected $ViewModel;
	protected function fetch($template = "", $vars = [], $replace = [], $config = [])
	{
		sessionInit();
		$requestedTheme = request()->query("theme");
		$installed = ThemeSelection::installed("clientarea");
		if (in_array($requestedTheme, $installed, true)) {
			think_cookie("clientarea_theme", $requestedTheme);
		}
		$selectedTheme = think_cookie("clientarea_theme");
		$theme = ThemeSelection::resolve("clientarea", in_array($selectedTheme, $installed, true)
			? $selectedTheme : configuration("clientarea_default_themes"));
		if ($affiliate = request()->param("aff")) {
			$days = configuration("affiliate_cookie");
			setcookie("AffiliateID", $affiliate, time() + 86400 * $days, "/");
		}
		if ($requestedLanguage = request()->param("language")) {
			think_cookie("lang", $requestedLanguage);
		}
		$uid = request()->attributes->get("uid");
		$this->ViewModel = new \app\home\model\ViewModel();
		if (empty($uid)) {
			$this->redirect($this->ViewModel->domain . "/login");
		}
		$template = $tplName = "/clientarea" . $template;
		$setting["Setting"] = $this->ViewModel->setting();
		$User = controller("User");
		$data["Userinfo"] = $User->index(new \think\Request(request()));
		if (!empty($data["Userinfo"]["second_verify_action_home"])) {
			$getSecondVerifyPage = $User->getSecondVerifyPage();
			$data["AllowType"] = $getSecondVerifyPage["data"]["allow_type"];
		} else {
			$data["AllowType"] = [];
		}
		$verify["Verify"] = $this->ViewModel->verify();
		$data["ShowBreadcrumb"] = !empty($vars["Breadcrumb"]);
		$data["CustomDepot"] = $this->ViewModel->getDepot();
		$_LANG = [];
		$lang = get_lang("all");
		$language = load_lang($lang);
		include CMF_ROOT . "public/language/" . $language . ".php";
		foreach (array_reverse(ThemeSelection::clientareaThemes($theme)) as $candidate) {
			$catalogue = get_custom_lang("clientarea", $candidate, "all");
			$lang = array_replace($lang, $catalogue);
			if ($catalogue) {
				$themeLanguage = customload_lang($catalogue);
				$file = public_path("themes/clientarea/{$candidate}/language/{$themeLanguage}.php");
				if (is_file($file)) {
					include $file;
				}
			}
		}
		$pluginLanguage = match ($language) {
			"english" => "en-us",
			"chinese_tw" => "zh-tw",
			default => "zh-cn",
		};
		$file = $this->getPlugin()->getPluginPath()."lang/{$pluginLanguage}.php";
		if (is_file($file)) {
			$translations = include $file;
			if (is_array($translations)) {
				$_LANG = array_replace($_LANG, $translations);
			}
		}
		$data["Lang"] = $_LANG;
		$data["LanguageCheck"] = $lang[$language];
		$data["Language"] = $lang;
		$data["Ver"] = md5((string) configuration("beta_version"));
		$data["TplName"] = $tplName;
		$data["RouteName"] = $tplName;
		$data["Date"] = date("Y-m-d H:i:s");
		$data["Token"] = md5(time());
		$data["Get"] = request()->query();
		$data["Nav"] = (new \app\common\logic\Menu())->getNavs("client", $setting["Setting"]["web_url"], $language);
		$data = array_merge($verify, $data);
		$data = array_merge($setting, $data);
		$data = array_merge($vars, $data);
		$_SESSION["view_tpl_data"] = $data;
		$_SESSION["paramsData"] = [];
		$config["clientarea_theme"] = $theme;
		$template = parent::fetch($template, $data, $replace, $config);
		if (strtolower($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") != "xmlhttprequest" && !(new ViewBaseController())->zjmf_authorize()) {
			$template = $template . "<a style=\"position: absolute;right: 10px;bottom: 20px;color:#555;z-index:9999;display: block!important;\" href=\"https://www.idcsmart.com\" target=\"_blank\"> Powered by &copy;智简魔方</a></body>";
		}
		return $template;
	}
	protected function initialize()
	{
	}
}
