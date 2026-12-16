<?php

namespace App\Http\Controllers\Home;

use App\Services\Theme\ThemeSelection;
use App\Services\Theme\BladeRenderer;

defined("VIEW_TEMPLATE_DIRECTORY") || define("VIEW_TEMPLATE_DIRECTORY", "web");
defined("VIEW_TEMPLATE_WEBSITE") || define("VIEW_TEMPLATE_WEBSITE", true);
defined("VIEW_TEMPLATE_RETURN_ARRAY") || define("VIEW_TEMPLATE_RETURN_ARRAY", true);
defined("VIEW_TEMPLATE_SETTING_NAME") || define("VIEW_TEMPLATE_SETTING_NAME", "themes_templates");
defined("VIEW_TEMPLATE_DEFAULT") || define("VIEW_TEMPLATE_DEFAULT", "clientareaonly");
class ViewController extends ViewBaseController
{
	public function index(?\think\Request $request = null)
	{
		$request = $request ?? $this->request ?? new \think\Request();
		$param = $request->param();
		// Legacy links carry .html on the final path segment; native view names do not.
		foreach (["html", "html2", "html3"] as $segment) {
			$value = $request->{$segment};
			if (is_string($value) && str_ends_with($value, ".html")) {
				$request->{$segment} = substr($value, 0, -5);
				$param[$segment] = substr($value, 0, -5);
			}
		}
		$theme = ThemeSelection::resolve("web", configuration("themes_templates"));
		$locate = static function ($name) use ($theme) {
			$owner = ThemeSelection::templateTheme("web", $theme, $name);
			return $owner ? ThemeSelection::bladePath("web", $owner, $name) : null;
		};
		if ($request->html == "userlogout") {
			return $this->userlogout();
		}
		if (empty($request->html)) {
			$request->html = "index";
		} else {
			if (!empty($request->html3)) {
				$fileHtml3 = $request->html . "/" . $request->html2 . "/" . $request->html3;
				$viewFile = $locate($fileHtml3);
				if (!empty($viewFile)) {
					$request->html = $fileHtml3;
				}
			} else {
				if (!empty($request->html2)) {
					$fileHtml2 = $request->html . "/" . $request->html2;
					$viewFile = $locate($fileHtml2);
					if (!empty($viewFile)) {
						$request->html = $fileHtml2;
					}
				}
			}
		}
		if (empty($viewFile)) {
			abort_if(in_array($request->html, ["news", "help"], true) && $request->html3, 404);
			$viewFile = $locate($request->html);
			if (empty($viewFile)) {
				abort_unless(request()->routeIs('web.home'), 404);
				return redirect($this->ViewModel->domain . "/clientarea");
			}
			if ($request->html2 && !is_numeric($request->html2) || $request->html3 && !is_numeric($request->html3)) {
				abort(404);
			}
			if (($param["page"] ?? null) && !is_numeric($param["page"])) {
				abort(404);
			}
		}
		$paramsDefaultData = ["setting" => "网站设置数据（默认输出）", "userInfo" => "登录用户信息（默认输出，为空是未登录）"];
		$paramsData = ["newsCate" => "获取新闻分类（无参数）", "newsList" => "获取新闻列表（参数格式newsList[cid:1|cid:2|num:5|order:desc]cid是分类ID，num分页数据条数，order排序desc是降序asc升序）", "newsListCate" => "获取新闻分类列表（无参数）", "newsSearch" => "获取新闻搜索（无参数）", "newsContent" => "获取新闻内容（无参数）", "helpCate" => "获取帮助分类（无参数）", "helpList" => "获取帮助列表（参数格式helpList[cid:1|cid:2|num:5|order:desc]cid是分类ID，num分页数据条数，order排序desc是降序asc升序）", "helpListCate" => "获取帮助分类列表（无参数）", "helpSearch" => "获取帮助搜索（无参数）", "helpContent" => "获取帮助内容（无参数）", "firstGroups" => "产品一级分类（参数格式firstGroups[fid:1|fid:2]输出ID=1和ID=2的一级分类，firstGroups输出所有一级分类）", "secondGroups" => "产品二级分类（参数格式secondGroups[sid:1|sid:2]输出ID=1和ID=2的二级分类，secondGroups输出所有二级分类）", "product" => "获取产品（参数格式product[pid:1|pid:3]输出ID=1和ID=3的产品,参数不能为空", "productGroups" => "获取二级分类ID下产品（参数格式productGroups[sid:1]输出产品分类ID=1关联的产品,参数不能为空"];
		$paramsData = array_merge($paramsDefaultData, $paramsData);
		$tagDataArray = $this->viewOutData($viewFile, $paramsData);
		$tagDataArray = array_merge($paramsDefaultData, $tagDataArray);
		$paramsData404 = ["newsList", "newsListCate", "newsSearch", "helpList", "helpListCate", "helpSearch"];
		$paramsData404 = array_flip($paramsData404);
		$categoryList = match ($request->html) {
			"newscate", "newscategory" => "newsListCate",
			"helpcate", "helpcategory" => "helpListCate",
			default => null,
		};
		$r404 = 0;
		foreach ($tagDataArray as $tagDataKey => $tagDataVal) {
			$return[$tagDataKey] = $this->ViewModel->{$tagDataKey}($param, $tagDataVal);
			if ($tagDataKey == "newsContent" || $tagDataKey == "helpContent") {
				if (empty($return[$tagDataKey])) {
					$r404++;
				}
			} else {
				if (isset($paramsData404[$tagDataKey])) {
					$list = $return[$tagDataKey];
					$requestedPage = $param["page"] ?? 1;
					$lastPage = $list["total_page"] ?? 0;
					if ($tagDataKey === $categoryList) {
						$requestedPage = max($requestedPage, $list["page"] ?? 1);
						abort_if($requestedPage > $lastPage, 404);
					} elseif ($tagDataKey === $request->html."List") {
						$requestedPage = max($requestedPage, $list["page"] ?? 1);
						$lastPage = max(1, $lastPage);
					}
					if (empty($list["page"]) || ($lastPage && $requestedPage > $lastPage)) {
						$r404++;
					}
				}
			}
		}
		if ($r404 > 0) {
			abort(404);
		}
		if (!empty($return["userInfo"])) {
			$return["username"] = $return["userInfo"]["username"];
			$return["email"] = $return["userInfo"]["email"];
			$return["phonenumber"] = $return["userInfo"]["phonenumber"];
			$return["accounts"] = \App\Support\ThinkDbBridge::name("accounts")->field("amount_in,amount_out,fees")->where("uid", $return["userInfo"]["id"])->sum("amount_in");
			$aff_data = \App\Support\ThinkDbBridge::name("affiliates")->alias("a")->join("clients c", "c.id=a.uid")->leftJoin("currencies cu", "cu.id = c.currency")->field("a.*,cu.suffix,cu.prefix")->where("uid", $return["userInfo"]["id"])->find();
			$return["aff"] = ["affStatus" => $aff_data ? 1 : 0, "affNum" => $aff_data ? $aff_data["visitors"] : 0];
		}
		$return["viewName"] = $request->html;
		return $this->webview($request->html, $return);
	}
	public function webview($tplName, $data)
	{
		$theme_name = ThemeSelection::resolve("web", configuration("themes_templates"));
		$_LANG = [];
		$custom_language = "";
		foreach (array_reverse(ThemeSelection::themes("web", $theme_name)) as $candidate) {
			$custom_lang = get_custom_lang("web", $candidate, "all");
			if (!empty($custom_lang)) {
				$custom_language = customload_lang($custom_lang);
				$file = public_path("themes/web/{$candidate}/language/{$custom_language}.php");
				if (is_file($file)) {
					$parentLanguage = $_LANG;
					include $file;
					$_LANG = array_replace($parentLanguage, $_LANG);
				}
			}
		}
		$menu_model = new \app\common\logic\Menu();
		$data["www_top"] = $menu_model->getWebNav("www_top", "", $custom_language, false);
		$data["www_bottom"] = $menu_model->getWebNav("www_bottom", "", $custom_language, false);
		$data["f_links"] = \App\Support\ThinkDbBridge::name("friendly_links")->where("is_open", 1)->select()->toArray();
		$data["Lang"] = $_LANG;
		$data["CustomDepot"] = $this->ViewModel->getDepot();
		if (!configuration("is_themes")) {
			return redirect($this->ViewModel->domain . "/clientarea");
		}
		return app(BladeRenderer::class)->tryRenderWeb($tplName, $data, $theme_name)
			?? redirect($this->ViewModel->domain . "/clientarea");
	}
}
