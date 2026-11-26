<?php

namespace App\Http\Controllers\Admin;

defined("VIEW_TEMPLATE_ADMIN") || define("VIEW_TEMPLATE_ADMIN", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
defined("VIEW_TEMPLATE_SETTING_NAME") || define("VIEW_TEMPLATE_SETTING_NAME", "admin_default_theme");
defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", "default");
defined("VIEW_TEMPLATE_SUFFIX") || define("VIEW_TEMPLATE_SUFFIX", "tpl");
class ViewAdminBaseController extends BaseController
{
	public function __construct()
	{
		sessionInit();
	}
	protected function adminlogout()
	{
		$Public = controller("Public");
		$Public->ad_logout();
		header("location:/admin/login");
		exit;
	}
	protected function viewOutData($view_tpl_file, $paramsData = [])
	{
		if (empty($view_tpl_file) || !is_file($view_tpl_file)) {
			return [];
		}
		$_SESSION["view_tpl_tagdata"] = "";
		$_SESSION["view_tpl_debug"] = "";
		$_SESSION["view_tpl_debug_include"] = "";
		$view_html = file_get_contents($view_tpl_file);
		preg_match_all("/{\\s*include.*?file\\s*?=\\s*?[\"\\'](.*?)[\"\\'].*?\\/}/is", $view_html, $view_common);
		foreach ($view_common[1] as $v) {
			if (!empty($v)) {
				$common_view_html = file_get_contents(view_tpl_file($v));
				$tagdata = view_tpl_common($common_view_html, $v);
				if (!empty($tagdata)) {
					$view_html_arr[] = $tagdata;
				}
			}
		}
		$view_html_arr[] = view_tpl_common($view_html);
		$tagArray = [];
		$tagDataArray = [];
		foreach ($view_html_arr as $tag) {
			$tagArr = explode(",", str_replace(" ", "", $tag));
			$tagArray = array_merge($tagArray, $tagArr);
		}
		$tagArray = array_filter($tagArray);
		$tagArray = array_unique($tagArray);
		foreach ($tagArray as $v) {
			if ($paramsData[trim($v)]) {
				$tagDataArray[trim($v)] = $paramsData[trim($v)];
			}
		}
		return $tagDataArray;
	}
	protected function ajaxPages($showdata = [], $listRow = 10, $curpage = 1, $total = 0)
	{
		$url = "/" . adminAddress() . "/" . request()->action();
		$p = \think\paginator\driver\Bootstrap::make($showdata, $listRow, $curpage, $total, false, ["var_page" => "page", "path" => $url, "fragment" => "", "query" => $_GET]);
		$pages = $p->render();
		$default_pages = "<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">&laquo;</a></li>
	<li class=\"page-item active\"><a class=\"page-link\" href=\"#\">1</a></li>
	<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">&raquo;</a></li>";
		$pages = !empty($pages) ? $pages : $default_pages;
		return $pages;
	}
	protected function view($tplName, $data = [], $config = [])
	{
		// 旧代码用 $_SERVER["REDIRECT_URL"] 推导模板名，但那是 Apache mod_rewrite
		// 专有变量；nginx / PHP 内置服务器下不存在，会导致模板名为空、渲染出空白页
		// （前端表现为跳回首页）。这里统一按当前请求路由兜底。
		if (empty($tplName)) {
			$tplName = $this->resolveTplName();
		}

		$view_tpl_file = view_tpl_file($tplName);
		$tagDataArray = $this->viewOutData($view_tpl_file);
		$lang = request()->languagesys;
		if (empty($lang)) {
			$lang = configuration("language") ? configuration("language") : config("default_lang");
		}
		if ($lang == "CN") {
			$lang = "chinese";
		} elseif ($lang == "US") {
			$lang = "english";
		} elseif ($lang == "HK") {
			$lang = "chinese_tw";
		}
		include CMF_ROOT . "public/language/" . $lang . ".php";
		$data["ShowBreadcrumb"] = $data["Breadcrumb"] ? true : false;
		$data["Lang"] = $_LANG;
		$data["TplName"] = $tplName;
		$data["RouteName"] = $tplName;
		$data["Date"] = date("Y-m-d H:i:s");
		$data["Token"] = md5(time());
		$data["Get"] = $_GET;
		$data["Themes"] = cmf_get_root() . "/" . adminAddress() . "/themes/" . adminTheme();
		$data["Admin"] = adminAddress();
		$data["Weburl"] = request()->domain();
		$data["PluginsMenu"] = (new \app\admin\model\PluginModel())->getPluginsMeun("addons", $lang);
		$data["Addons"] = "PluginsList";
		$data["PluginUrl"] = request()->url();
		$_SESSION["view_tpl_data"] = $data;
		$_SESSION["paramsData"] = [];
		$tplName = !empty($tplName) ? $tplName : request()->action();
		$view = new \think\View();
		$view->init("Think");
		return $view->fetch($tplName, $data, $config);
	}

	/**
	 * 按当前请求推导后台模板名。
	 *
	 * 优先级：REDIRECT_URL（Apache 环境保留原行为） > 当前路由 action。
	 */
	protected function resolveTplName(): string
	{
		$redirectUrl = $_SERVER["REDIRECT_URL"] ?? "";
		if (!empty($redirectUrl)) {
			$arr = preg_split("/\\//", (string) $redirectUrl);
			if (!empty($arr[2])) {
				return (string) $arr[2];
			}
		}

		// nginx / built-in server：用路由信息还原
		$action = request()->action();
		if (!empty($action)) {
			return (string) $action;
		}

		$path = trim((string) request()->path(), "/");
		$prefix = trim((string) adminAddress(), "/");
		if ($prefix !== "" && str_starts_with($path, $prefix)) {
			$path = trim(substr($path, strlen($prefix)), "/");
		}

		return $path;
	}


	/**
	 * 把内部调用返回的响应对象解包成数组。
	 *
	 * 后台 View* 控制器普遍以 controller("Xxx")->method() 的方式复用接口方法，
	 * 而这些方法通过 jsonrule() 返回 Response 对象（不是数组）。旧代码在 Apache +
	 * 特定配置下恰好拿到数组，迁移后必须显式解包，否则会 foreach(null) / 空页面。
	 */
	protected function unwrap($data): array
	{
		if ($data instanceof \Symfony\Component\HttpFoundation\JsonResponse) {
			return (array) $data->getData(true);
		}
		if ($data instanceof \Symfony\Component\HttpFoundation\Response) {
			return (array) (json_decode((string) $data->getContent(), true) ?: []);
		}
		return is_array($data) ? $data : [];
	}

	/**
	 * 旧代码用 $key + 1 给列表补位，但下游数据常常是字符串键（如 renew/product），
	 * 在 PHP 8 下 string + int 会抛 TypeError。这里统一追加而非按算术下标写入。
	 */
	protected function appendRow(array &$list, mixed $label, mixed $value, array $extra = []): void
	{
		$list[] = array_merge(["label" => $label, "value" => $value], $extra);
	}

}