<?php

namespace App\Http\Controllers\Home;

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
		if (VIEW_TEMPLATE_DIRECTORY === "clientarea") {
			$theme = \request()->param()["theme"];
			$path_arr = get_files(CMF_ROOT . "public/themes/clientarea");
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
		if (\request()->param()["aff"]) {
			$days = configuration("affiliate_cookie");
			setcookie("AffiliateID", \request()->param()["aff"], time() + 86400 * $days, "/");
		}
		if (\request()->param()["language"]) {
			think_cookie("lang", \request()->param()["language"]);
		}
		$uid = request()->uid;
		$this->ViewModel = new \app\home\model\ViewModel();
		if (empty($uid)) {
			header("location:{$this->ViewModel->domain}/login");
			exit;
		}
		$template = $tplName = "/clientarea" . $template;
		$setting["Setting"] = $this->ViewModel->setting();
		$User = controller("User");
		$data["Userinfo"] = $User->index(new \think\Request(request()));
		if (count($data["Userinfo"]["second_verify_action_home"]) > 0) {
			$getSecondVerifyPage = $User->getSecondVerifyPage();
			$data["AllowType"] = $getSecondVerifyPage["data"]["allow_type"];
		} else {
			$data["AllowType"] = [];
		}
		$verify["Verify"] = $this->ViewModel->verify();
		$data["ShowBreadcrumb"] = $data["Breadcrumb"] ? true : false;
		$_LANG = [];
		$lang = get_lang("all");
		$language = load_lang($lang);
		include CMF_ROOT . "public/language/" . $language . ".php";
		$theme_name = configuration(VIEW_TEMPLATE_SETTING_NAME);
		if (!$theme_name) {
			$theme_name = "default";
		}
		$custom_lang = get_custom_lang("clientarea", $theme_name, "all");
		$lang = array_merge($lang, $custom_lang);
		if (!empty($custom_lang)) {
			$custom_language = customload_lang($custom_lang);
			if (file_exists(CMF_ROOT . "public/themes/clientarea/" . $theme_name . "/language/" . $custom_language . ".php")) {
				include CMF_ROOT . "public/themes/clientarea/" . $theme_name . "/language/" . $custom_language . ".php";
			}
		}
		$pluginName = $this->request->param("_plugin");
		if ($custom_language == "chinese") {
			$plugin_lang = "zh-cn";
		} elseif ($custom_language == "english") {
			$plugin_lang = "en-us";
		} elseif ($custom_language == "chinese_tw") {
			$plugin_lang = "zh-tw";
		}
		$langFromPlugin = [];
		if (file_exists(CMF_ROOT . "public/plugins/" . $this->module . "/{$pluginName}/lang/{$plugin_lang}.php")) {
			$langFromPlugin = (include CMF_ROOT . "public/plugins/" . $this->module . "/{$pluginName}/lang/{$plugin_lang}.php");
		}
		$_LANG = array_merge($_LANG, $langFromPlugin);
		$data["Lang"] = $_LANG;
		$data["LanguageCheck"] = $lang[$language];
		$data["Language"] = $lang;
		$data["Ver"] = md5(configuration("beta_version"));
		$data["TplName"] = $tplName;
		$data["RouteName"] = $tplName;
		$data["Date"] = date("Y-m-d H:i:s");
		$data["Token"] = md5(time());
		$data["Get"] = request()->query();
		$post = request()->post();
		unset($post["token"]);
		$data["Nav"] = (new \app\common\logic\Menu())->getNavs("client", $setting["Setting"]["web_url"], $language);
		$data = array_merge($verify, $data);
		$data = array_merge($setting, $data);
		$data = array_merge($vars, $data);
		$_SESSION["view_tpl_data"] = $data;
		$_SESSION["paramsData"] = [];
		$this->assign($data);
		$template = parent::fetch($template, $vars, $replace, $config);
		if (!(new ViewBaseController())->zjmf_authorize() && strtolower($_SERVER["HTTP_X_REQUESTED_WITH"]) != "xmlhttprequest") {
			$template = $template . "<a style=\"position: absolute;right: 10px;bottom: 20px;color:#555;z-index:9999;display: block!important;\" href=\"https://www.idcsmart.com\" target=\"_blank\"> Powered by &copy;智简魔方</a></body>";
		}
		return $template;
	}
	protected function initialize()
	{
	}
}
