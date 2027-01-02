<?php

namespace App\Http\Controllers\Admin;

use App\Support\AdminSession;

defined("VIEW_TEMPLATE_ADMIN") || define("VIEW_TEMPLATE_ADMIN", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
defined("VIEW_TEMPLATE_SETTING_NAME") || define("VIEW_TEMPLATE_SETTING_NAME", "admin_default_theme");
defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", "default");
class ViewAdminBaseController extends BaseController
{
	public function __construct()
	{
		sessionInit();
	}
	protected function adminlogout()
	{
		AdminSession::logout(request());
		header("location:/admin/login");
		exit;
	}
	protected function ajaxPages($showdata = [], $listRow = 10, $curpage = 1, $total = 0)
	{
		$url = "/" . adminAddress() . "/" . request()->action();
		$p = \think\paginator\driver\Bootstrap::make($showdata, $listRow, $curpage, $total, false, ["var_page" => "page", "path" => $url, "fragment" => "", "query" => $this->originalQuery()]);
		$pages = $p->render();
		$default_pages = "<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">&laquo;</a></li>
	<li class=\"page-item active\"><a class=\"page-link\" href=\"#\">1</a></li>
	<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">&raquo;</a></li>";
		$pages = !empty($pages) ? $pages : $default_pages;
		return $pages;
	}
	protected function originalQuery(): array
	{
		// 保留原始 URL 查询参数，包括未裁剪的值，避开控制器补入的内部筛选项。
		parse_str((string) request()->server("QUERY_STRING", ""), $query);
		return $query;
	}
	protected function displayPage($data, bool $includeRedirectUrl = false)
	{
		// 与 unwrap() 不同，旧页面只接受数组，JSON 标量也按空数据处理。
		if ($data instanceof \Illuminate\Http\JsonResponse) {
			$data = $data->getData(true);
		} elseif ($data instanceof \Symfony\Component\HttpFoundation\Response) {
			$data = json_decode((string) $data->getContent(), true);
		}
		$data = is_array($data) ? $data : [];
		$template = explode("/", $_SERVER["REDIRECT_URL"] ?? "")[2] ?? "";
		if ($includeRedirectUrl) {
			$data["REDIRECT_URL"] = $template;
		}
		return $this->view($template, $data);
	}

	protected function view($tplName, $data = [])
	{
		// 旧代码用 $_SERVER["REDIRECT_URL"] 推导模板名，但那是 Apache mod_rewrite
		// 专有变量；nginx / PHP 内置服务器下不存在，会导致模板名为空、渲染出空白页
		// （前端表现为跳回首页）。这里统一按当前请求路由兜底。
		if (empty($tplName)) {
			$tplName = $this->resolveTplName();
		}

		$language = request()->languagesys ?: (configuration("language") ?: config("default_lang"));
		$lang = match ($language) {
			"CN", "zh-cn" => "chinese",
			"US", "en-us" => "english",
			"HK", "zh-xg" => "chinese_tw",
			default => is_string($language) && preg_match('/\A[a-z_]+\z/', $language) ? $language : "chinese",
		};
		$_LANG = [];
		$languageFile = CMF_ROOT . "public/language/{$lang}.php";
		if (!is_file($languageFile)) {
			$lang = "chinese";
			$languageFile = CMF_ROOT . "public/language/chinese.php";
		}
		include $languageFile;
		$data["ShowBreadcrumb"] = !empty($data["Breadcrumb"]);
		$data["Lang"] = $_LANG;
		$data["TplName"] = $tplName;
		$data["RouteName"] = $tplName;
		$data["Date"] = date("Y-m-d H:i:s");
		$data["Token"] = md5(time());
		$data["Get"] = request()->query();
		$theme = adminTheme();
		if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $theme) || !is_dir(public_path("admin/themes/{$theme}/assets"))) {
			$theme = "default";
		}
		$data["Themes"] = cmf_get_root() . "/" . adminAddress() . "/themes/" . $theme;
		$data["svg_menu"] = svgBase64EncodeImage(public_path("admin/themes/{$theme}/assets/images/arrow.svg"));
		$data["Admin"] = adminAddress();
		$data["Weburl"] = request()->domain();
		$view = 'admin.'.str_replace('/', '.', $tplName);
		if (!preg_match('~\A[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*\z~', $tplName) || !view()->exists($view)) {
			return '';
		}
		return view($view, $data)->render();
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
