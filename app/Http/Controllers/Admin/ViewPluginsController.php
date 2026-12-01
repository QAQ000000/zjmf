<?php

namespace App\Http\Controllers\Admin;

class ViewPluginsController extends ViewAdminBaseController
{
	const ACTIVE_MENU = "插件";
	public function index(\think\Request $request)
	{
		$data["Title"] = "插件";
		$request->moduleName = "addons";
		$plugin = controller("Plugin");
		$payload = $this->unwrap($plugin->plIndex($request));
		$keywords = request()->query("keywords", "");
		$keywords = is_string($keywords) ? $keywords : "";
		$page = max(1, (int) $request->param("page", 1));
		$limit = max(1, (int) ($request->param("limit") ?: 50));
		$plugins = array_filter($payload["data"] ?? [], static function ($row) use ($keywords) {
			$values = (array) $row;
			return $keywords === "" || str_contains(
				implode(" ", array_intersect_key($values, array_flip(["name", "title", "author", "description"]))),
				$keywords,
			);
		});
		$count = count($plugins);
		$data["Plugins"] = array_slice(array_map(static fn ($row) => (array) $row, $plugins), ($page - 1) * $limit, $limit);
		$data["topMenu"] = $this->getTopMenu();
		$status = ["CN" => [1 => "开启", 0 => "禁用", 3 => "未安装"], "US" => [1 => "Open", 0 => "Disabled", 3 => "Uninstall"], "HK" => [1 => "開啟", 0 => "禁用", 3 => "未安裝"]];
		$data["status"] = $status[request()->languagesys ?? "CN"] ?? $status["CN"];
		$paginator = new \Illuminate\Pagination\LengthAwarePaginator(
			$data["Plugins"], $count, $limit, $page, ["path" => request()->url()],
		);
		$paginator->appends(request()->only(["limit", "languagesys", "keywords"]));
		$data["pageInfo"] = ["count" => $count, "limit" => $limit, "pages" => $paginator->links("admin.pagination")];
		return $this->view("plugins", $data);
	}

	private function getTopMenu()
	{
		$fix_url = request()->domain() . "/" . adminAddress();
		$lang = request()->languagesys;
		if (empty($lang)) {
			$lang = configuration("language") ? configuration("language") : config("default_lang");
		}
		$menu = \App\Support\ThinkDbBridge::name("auth_rule")->where("pid", 0)->where("status", 1)->where("is_display", 1)->limit(11)->order("order")->select()->toArray();
		$fun = function ($v) use($fix_url, $lang) {
			$v["is_active"] = 0;
			$title = (json_decode($v["language_map"] ?? "", true)[$lang] ?? "") ?: $v["title"];
			if ($v["title"] == self::ACTIVE_MENU) {
				$v["title"] = $title;
				$v["is_active"] = 1;
				return $v;
			}
			$v["url"] = $fix_url . "/#" . $v["url"];
			$v["title"] = $title;
			return $v;
		};
		foreach ($menu as &$v1) {
			if (!in_array($v1["id"], [1, 2, 3, 4])) {
				$tmps = \App\Support\ThinkDbBridge::name("auth_rule")->where("pid", $v1["id"])->where("is_display", 1)->where("status", 1)->order("order")->select()->toArray();
				$v1["child"] = array_map($fun, $tmps);
			}
		}
		return array_map($fun, $menu);
	}
}
