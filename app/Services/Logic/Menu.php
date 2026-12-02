<?php

namespace App\Services\Logic;

use App\Services\Theme\ThemeSelection;
use App\Support\ClientRequestRecord;
use App\Support\SiteDataCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Menu
{
	const SERVICE_NAME = "service";
	const ORDER_FUC = "cart";
	/**
	 * 导航类型
	 * @var string[]
	 */
	protected $menuType = ["client" => "产品中心", "www_top" => "www头部导航", "www_bottom" => "www尾部导航"];
	protected $webNavType = ["系统页面", "一级-商品分组", "商品分组-商品", "URL", "自定义页面"];
	/**
	 * 根据后台功能总开关，设置菜单的显示
	 * 参数格式：配置表中的key => 对应功能菜单的url | id
	 * @var string[]
	 */
	protected $displayNav = ["allow_resource_api" => "apimanage", "affiliate_enabled" => ["url" => "affiliates"], "voucher_manager" => ["id" => [20, 21, 22, 23]], "credit_limit" => ["url" => "credit"], "addfunds_enabled" => ["url" => "addfunds"], "certifi_open" => ["url" => "verified"], "contract_open" => "contract"];
	/**
	 * 免费版菜单不显示
	 * @var array
	 */
	protected $verisonDisplayNav = [["id" => [20, 21, 22, 23]], ["url" => "credit"], ["url" => "contract"]];
	protected $hook_name = "plugin";
	protected static $order = 0;
	public $menu_table = "menus";
	/**
	 * 时间 2021-01-22
	 * @title 获取前台会员中心/官网菜单
	 * @param integer $type client=会员中心,www_top=官网顶部,www_bottom=官网底部
	 * @param string $domain 当前域名
	 * @return  array
	 * @author hh
	 */
	public function getClientMenu($type = "client", $domain = "", $language = "")
	{
		$menu = $this->activeMenuId($type);
		if (empty($menu)) {
			return [];
		} else {
			return $this->getNav($menu, 0, $domain, false, $language);
		}
	}
	public function getNavs($type = "client", $domain = "", $language = "", $is_admin = false)
	{
		try {
			$nav_list = $this->activeNavigation($type);
			if (!$nav_list) {
				return [];
			}
			$nav_list_ids = array_column($nav_list, "id");
			$nav_model = $this->navigationRows($nav_list_ids, true);
			$is_open_credit_limit = $this->clientHasCredit();
			$display_nav = array_merge($this->getDisplayNav(), $this->getVerisonDisplayNav());
			$new_nav_list = [];
			foreach ($nav_model as $val) {
				if ((!$is_open_credit_limit && $val["hide_without_credit"]) || in_array($val["id"], $display_nav)) {
					continue;
				}
				$entry = $nav_list[$val["id"]];
				$entry["url"] = $val["url"];
				$entry["lang"] = !empty($entry["muti"]) ? ($entry["lang"] ?? $val["lang"]) : $val["lang"];
				if (!empty($language)) {
					$lang = $this->decodeLanguage($entry["lang"]);
					$entry["name"] = ($lang[$language] ?? null) ?: ($entry["name"] ?? "");
				}
				if (!$is_admin) {
					unset($entry["nav_type"], $entry["relid"], $entry["is_display"], $entry["other_name"]);
				}
				$new_nav_list[] = $entry;
			}
			usort($new_nav_list, static fn ($a, $b) => ($a["order"] ?? 0) <=> ($b["order"] ?? 0));
			return $this->getTree($new_nav_list, "child");
		} catch (\Throwable $e) {
			return [];
		}
	}
	public function getWebNav($type = "www_top", $domain = "", $language = "", $is_admin = false)
	{
		try {
			$nav_list = $this->activeNavigation($type);
			if (!$nav_list) {
				return [];
			}
			$nav_list_ids = array_column($nav_list, "id");
			$nav_model = $this->navigationRows($nav_list_ids, false);
			$new_nav_list = $this->webPackData($nav_list, $nav_model);
			usort($new_nav_list, static fn ($a, $b) => ($a["order"] ?? 0) <=> ($b["order"] ?? 0));
			return $this->getTree($new_nav_list, "child");
		} catch (\Throwable $e) {
			return [];
		}
	}
	private function activeMenuId($type): int
	{
		$cache = app(SiteDataCache::class);
		if (!in_array($type, array_keys($this->menuType), true)) {
			return $cache->remember('menus:active:'.$type, static fn () => (int) DB::table('menu_active')->where('type', $type)->value('menuid'));
		}
		$active = $cache->remember('menus:active', function (): array {
			$ids = [];
			$rows = DB::table('menu_active')->whereIn('type', array_keys($this->menuType))->get(['type', 'menuid']);
			foreach ($rows as $row) {
				$row = (array) $row;
				$ids[strtolower($row['type'])] ??= (int) $row['menuid'];
			}
			return $ids;
		});
		return $active[$type] ?? 0;
	}
	private function activeNavigation($type): array
	{
		$menuId = $this->activeMenuId($type);
		if (!$menuId) {
			return [];
		}
		return array_column($this->changeTwoArr($this->navigationDefinition($menuId), 'son', false), null, 'id');
	}
	private function navigationDefinition(int $menuId): array
	{
		$navList = app(SiteDataCache::class)->remember('menus:definition:'.$this->menu_table.':'.$menuId, fn () => (string) DB::table($this->menu_table)->where('id', $menuId)->value('nav_list'));
		$tree = $navList ? json_decode($navList, true) : null;
		return is_array($tree) ? $tree : [];
	}
	private function navigationRows(array $ids, bool $client): array
	{
		$key = ($client ? 'client:' : 'web:url:').hash('sha256', serialize($ids));
		return app(SiteDataCache::class)->remember('menus:rows:'.$key, function () use ($ids, $client): array {
			$query = DB::table('nav')->select($client ? ['id', 'url', 'lang'] : ['id', 'url', 'nav_type'])->whereIn('id', $ids);
			if ($client) {
				$query->selectRaw('CASE WHEN url <> ? THEN 0 ELSE 1 END AS hide_without_credit', ['credit']);
				$disabled = $this->disabledAddons();
				if ($disabled !== []) {
					$query->whereNotIn('plugin', $disabled);
				}
			}
			return $query->get()->map(static fn ($row): array => (array) $row)->all();
		});
	}
	private function disabledAddons(): array
	{
		return app(SiteDataCache::class)->remember('menus:disabled-addons', static fn () => DB::table('plugin')->where('module', 'addons')->where('status', 0)->pluck('name')->all());
	}
	private function clientHasCredit(): bool
	{
		$client = ClientRequestRecord::read((int) (new \think\Request())->uid);
		return (int) ($client['status'] ?? 0) === 1 && !empty($client['is_open_credit_limit']);
	}
	private function decodeLanguage(mixed $value): array
	{
		if (is_string($value) && $value !== "") {
			$value = json_decode($value, true);
		}
		return is_array($value) ? $value : [];
	}
	/**
	 * @title 组装web数据
	 * @param $model
	 * @param $data
	 * @return array
	 */
	private function webPackData($model, $data)
	{
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($model as $val) {
			$stored = $_data[$val["id"]] ?? null;
			if ($stored === null) {
				continue;
			}
			$val["nav_type"] = $val["nav_type"] ?? $stored["nav_type"];
			if ($val["nav_type"] === "") {
				$val["nav_type"] = $stored["nav_type"];
			}
			$val["url"] = $val["url"] ?? $stored["url"] ?? "";
			switch ($val["nav_type"]) {
				case 1:
					$val["son"] = $this->getTopGroupData($val);
					break;
				case 2:
					$val["son"] = $this->getProductGroups($val);
					break;
			}
			$val["nav_type_name"] = $this->webNavType[$stored["nav_type"]] ?? "其他";
			if (in_array($val["nav_type"], ["0", "4"])) {
				$val["url"] .= $val["url"] ? ".html" : "";
				$val["url"] = "/" . $val["url"];
			}
			$result[] = $val;
		}
		return $this->getTree($result);
	}
	private function getProductGroups($data)
	{
		$data["custom"] = $data["custom"] ?? "all";
		if ($data["custom"] == "all") {
			$data["relid"] = DB::table("product_groups")->orderBy("order", "desc")->pluck("id")->all();
		}
		$relid = $data["relid"] ?? "";
		return $this->getGroupsData(DB::table("product_groups")->whereIn("id", is_array($relid) ? $relid : explode(",", $relid)));
	}
	/**
	 * 获取商品分组
	 */
	private function getGroupsData(Builder $query, bool $url = false): array
	{
		$groups = $query->orderBy("id")->get(["id", "gid", "name"])
			->map(static fn ($row): array => (array) $row)->all();
		if ($groups === []) {
			return [];
		}

		$productQuery = DB::table("products")->whereIn("gid", array_column($groups, "id"));
		if ($url) {
			$firstProducts = (clone $productQuery)->selectRaw("MIN(id)")->groupBy("gid");
			$productQuery->whereIn("id", $firstProducts);
		}
		$products = $productQuery->orderBy("id")->get(["id", "gid", "name", "type"])
			->map(static fn ($row): array => (array) $row)->groupBy("gid");
		$result = [];
		foreach ($groups as $v) {
			$result_val = ["id" => $v["id"], "gid" => $v["gid"], "name" => $v["name"], "nav_type_name" => "商品分组", "is_display" => 1];
			$groupProducts = $products->get($v["id"]);
			if ($url) {
				$result_val["url"] = $this->productWebUrl($groupProducts?->first()["type"] ?? "");
			} else {
				$result_val["son"] = $this->getProductData($groupProducts?->all() ?? []);
			}
			$result[] = $result_val;
		}
		return $result;
	}
	/**
	 * 获取商品
	 */
	private function getProductData(array $products): array
	{
		$arr = [];
		foreach ($products as $v) {
			$arr[] = ["id" => $v["id"], "gid" => $v["gid"], "name" => $v["name"], "nav_type_name" => "商品", "is_display" => 1, "son" => [], "url" => $this->productWebUrl($v["type"])];
		}
		return $arr;
	}
	private function productWebUrl($type): string
	{
		$template = config("product_type_web_tpl")[$type] ?? "";
		return "/" . $template . ($template ? ".html" : "");
	}
	private function getTopGroupData($data)
	{
		$data["custom"] = $data["custom"] ?? "all";
		if ($data["custom"] == "all") {
			$data["relid"] = DB::table("product_first_groups")->orderBy("order", "desc")->pluck("id")->all();
		}
		$relid = $data["relid"] ?? "";
		$first_group = DB::table("product_first_groups")->whereIn("id", is_array($relid) ? $relid : explode(",", $relid))
			->orderBy("id")->get(["id", "name"])->map(static fn ($row): array => (array) $row)->all();
		if ($first_group === []) {
			return [];
		}
		$groups = $this->getGroupsData(DB::table("product_groups")->whereIn("gid", array_column($first_group, "id")), true);
		$groupsByParent = [];
		foreach ($groups as $group) {
			$groupsByParent[$group["gid"]][] = $group;
		}
		$result = [];
		foreach ($first_group as $v) {
			$result_val = ["id" => $v["id"], "name" => $v["name"], "nav_type_name" => "一级分组", "is_display" => 1, "son" => $groupsByParent[$v["id"]] ?? []];
			$result[] = $result_val;
		}
		return $result;
	}
	public function getOneNavs($type, $id, $p_name = "relid")
	{
		try {
			$menuid = $this->activeMenuId($type);
			if (!$menuid) {
				return [];
			}
			$nav_list = array_column($this->changeTwoArr($this->navigationDefinition($menuid)), null, "id");
			$missingTypes = array_filter($nav_list, static fn ($entry) => !isset($entry["nav_type"]) || $entry["nav_type"] === "");
			$storedIds = array_filter(array_keys($missingTypes));
			$storedTypes = $storedIds === [] ? []
				: DB::table("nav")->whereIn("id", $storedIds)->pluck("nav_type", "id")->all();
			foreach (array_keys($missingTypes) as $navId) {
				$nav_list[$navId]["nav_type"] = $storedTypes[$navId] ?? 0;
			}
			foreach ($nav_list as &$entry) {
				$relid = $entry["relid"] ?? "";
				$entry["relid"] = is_array($relid) ? implode(",", $relid) : (string) $relid;
			}
			unset($entry);
			if ($id === null) {
				return $nav_list;
			}
			if (!empty($nav_list[$id]["muti"]) && !empty($nav_list[$id]["lang"]) && $p_name == "name") {
				$lang = get_lang("all");
				$language = load_lang($lang);
				$name_lang = $this->decodeLanguage($nav_list[$id]["lang"]);
				return $name_lang[$language] ?? $nav_list[$id][$p_name] ?? "";
			}
			return $nav_list[$id][$p_name] ?? "";
		} catch (\Throwable $e) {
			return [$e->getMessage(), $e->getLine()];
		}
	}
	public function editDefaultNav($data, $type = "client")
	{
		try {
			$menuid = DB::table("menu_active")->where("type", $type)->value("menuid");
			if (!$menuid) {
				return [];
			}
			$data = $this->defaultNavUnique($data);
			return DB::table($this->menu_table)->where("id", $menuid)->update(["nav_list" => json_encode($this->getTree($data))]);
		} catch (\Throwable $e) {
			return [$e->getMessage(), $e->getLine()];
		}
	}
	public function defaultNavUnique($data = [])
	{
		if (!$data) {
			return [];
		}
		$_data = [];
		foreach ($data as $val) {
			if (!isset($val["id"])) {
				continue;
			}
			$_data[$val["id"]] = ["name" => $val["name"] ?? "", "pid" => $val["pid"] ?? 0, "nav_type" => $val["nav_type"] ?? 0, "menu_type" => $val["menu_type"] ?? 1];
		}
		$data = array_column($data, null, "id");
		foreach ($_data as $k => $v) {
			foreach ($_data as $k1 => $v1) {
				if ($k != $k1 && $v == $v1) {
					unset($_data[$k]);
					unset($data[$k]);
				}
			}
		}
		return array_values($data);
	}
	public function addNavToMenus($menu_type = 1, $nav_type = 0)
	{
		try {
			$nav_list = $this->getOneNavs("client", null);
			if (empty($nav_list)) {
				return [];
			}
			$nav_list_system = array_filter($nav_list, function ($v) use($menu_type, $nav_type) {
				if (($v["menu_type"] ?? 1) == $menu_type && ($v["nav_type"] ?? 0) == $nav_type) {
					return true;
				}
				return false;
			});
			$nav_list_system_ids = array_column($nav_list_system, "id");
			$system_list = DB::table("nav")->where("menu_type", $menu_type)->where("nav_type", $nav_type)->where("menuid", 1)->orderBy("order")->get()->map(static fn ($row): array => (array) $row)->all();
			if (empty($system_list)) {
				return [];
			}
			$system_list = array_column($system_list, null, "id");
			$system_list_ids = array_keys($system_list);
			$diff_ids = array_diff($system_list_ids, $nav_list_system_ids);
			foreach ($diff_ids as $val) {
				$system_list[$val]["order"] = $val;
				$system_list[$val]["muti"] = empty($system_list[$val]["lang"]) ? 0 : 1;
				$nav_list[] = $system_list[$val];
			}
			return $this->editDefaultNav($nav_list);
		} catch (\Throwable $e) {
			\think\facade\Log::record(date("Y-m-d H:i:s") . $e->getMessage(), "MENUS_ERROR");
			return [];
		}
	}
	/**
	 * 创建菜单
	 * @return mixed
	 */
	public function addMenu($param)
	{
		try {
			if (empty($param["name"])) {
				throw new \think\Exception("菜单项名称不能为空");
			}
			$menuType = intval($param["menu_type"] ?? 0);
			if (!DB::table("menu_active")->where("id", $menuType)->exists()) {
				throw new \think\Exception("菜单类型不存在");
			}
			if (DB::table($this->menu_table)->where("name", $param["name"])->exists()) {
				throw new \think\Exception("菜单名称已存在");
			}
			$nav_arr = DB::table("nav")->where("menu_type", $menuType);
			if ($menuType === 1) {
				$nav_arr->where("nav_type", 0);
			}
			$nav_arr = $nav_arr->where("menuid", 1)->orderBy("order")->get()->map(static fn ($row): array => (array) $row)->all();
			switch ($menuType) {
				case 1:
					$this->clentareaDefaultNav($nav_arr);
					break;
				case 2:
					$this->webHeadNav($nav_arr);
					break;
				case 3:
					$this->webFootNav($nav_arr);
					break;
			}
			foreach ($nav_arr as $key => $val) {
				$nav_arr[$key]["order"] = $key;
				$nav_arr[$key]["muti"] = empty($val["lang"]) ? 0 : 1;
			}
			return DB::table($this->menu_table)->insertGetId(["name" => $param["name"], "type" => $menuType, "nav_list" => json_encode($this->getTree($nav_arr)), "active" => 1]);
		} catch (\Throwable $e) {
			return 0;
		}
	}
	protected function clentareaDefaultNav(&$nav_arr)
	{
		$data = ["name" => "所有产品", "url" => "", "pid" => 2, "order" => 0, "fa_icon" => "", "nav_type" => 2, "relid" => "", "menuid" => 1, "lang" => json_encode(["chinese" => "所有产品", "chinese_tw" => "所有產品", "english" => "All products"]), "plugin" => "", "menu_type" => 1];
		$all_p_id = DB::table("nav")->insertGetId($data);
		DB::table("nav")->where("id", $all_p_id)->update(["url" => "service?groupid=" . $all_p_id]);
		$p_ids = DB::table("products")->pluck("id")->all();
		$nav_arr = array_column($nav_arr, null, "id");
		$relid = $p_ids ? implode(",", $p_ids) : "";
		$other_data = ["relid" => $relid, "id" => $all_p_id, "order" => $all_p_id, "senior" => 0, "templatePage" => $this->getTemplatePage($relid), "orderFuc" => 1, "is_custom" => 0, "orderFucUrl" => $this->getOrderFucUrl($relid)];
		$data = array_merge($data, $other_data);
		$nav_arr[$all_p_id] = $data;
	}
	protected function webHeadNav(&$nav_arr)
	{
		foreach ($nav_arr as $key => $val) {
			if (in_array($val["nav_type"] ?? 0, [1, 2])) {
				$nav_arr[$key]["custom"] = "all";
				$nav_arr[$key]["relid"] = "";
			}
		}
	}
	protected function webFootNav(&$nav_arr)
	{
		foreach ($nav_arr as $key => $val) {
			if (in_array($val["nav_type"] ?? 0, [1, 2])) {
				$nav_arr[$key]["custom"] = "all";
				$nav_arr[$key]["relid"] = "";
			}
		}
	}
	private function changeTwoArr($tree, $children = "son", $order = true, $parent = null)
	{
		$imparr = [];
		foreach (is_array($tree) ? $tree : [] as $node) {
			if (!is_array($node) || !isset($node["id"])) {
				continue;
			}
			self::$order++;
			if ($parent !== null) {
				$node["pid"] = $parent;
			}
			if ($order) {
				$node["order"] = self::$order;
			}
			$descendants = $node[$children] ?? null;
			unset($node[$children]);
			$imparr[] = $node;
			if (is_array($descendants)) {
				$imparr = array_merge($imparr, $this->changeTwoArr($descendants, $children, $order, $node["id"]));
			}
		}
		return $imparr;
	}
	/**
	 * 前后台菜单 显隐的统一处理
	 * @return array
	 */
	public function getDisplayNav()
	{
		if (empty($this->displayNav)) {
			return [];
		}
		$conf = configuration(array_keys($this->displayNav));
		$hiddenRules = array_filter($this->displayNav, static fn ($key) => ($conf[$key] ?? null) != 1, ARRAY_FILTER_USE_KEY);
		return $this->hiddenNavIds($hiddenRules);
	}
	public function getSystemNav(int $menuType, int $navType): array
	{
		$nav = DB::table("nav")
			->where("menu_type", $menuType)
			->where("nav_type", $navType)
			->where("menuid", 1)
			->orderBy("order")
			->get(["id", "name", "pid"])
			->map(static fn ($row): array => (array) $row)
			->all();
		$displayNav = $this->getDisplayNav();
		foreach ($nav as &$val) {
			$val["is_display"] = 0;
			if (in_array($val["id"], $displayNav)) {
				$val["name"] .= "(该功能已停用)";
				$val["is_display"] = 1;
			}
		}
		unset($val);

		return $this->getTree($nav);
	}
	public function getVerisonDisplayNav()
	{
		if (empty($this->verisonDisplayNav) || getEdition()) {
			return [];
		}
		return $this->hiddenNavIds($this->verisonDisplayNav);
	}
	private function hiddenNavIds(array $rules): array
	{
		$ids = $urls = [];
		foreach ($rules as $rule) {
			$rule = is_string($rule) ? ['url' => $rule] : $rule;
			if (isset($rule['url'])) {
				$urls = array_merge($urls, (array) $rule['url']);
			} else {
				$ids = array_merge($ids, (array) ($rule['id'] ?? []));
			}
		}
		if ($urls === []) {
			return $ids;
		}

		$key = hash('sha256', serialize($urls));
		$matchingIds = app(SiteDataCache::class)->remember('menus:hidden:'.$key, static fn () => DB::table('nav')->whereIn('url', $urls)->pluck('id')->all());
		return array_merge($ids, $matchingIds);
	}
	public function proGetNavId($pid)
	{
		foreach ($this->getOneNavs("client", null) as $val) {
			if (($val["nav_type"] ?? 0) == 2 && in_array($pid, explode(",", $val["relid"] ?? ""))) {
				$val["url"] = DB::table("nav")->where("id", $val["id"])->value("url");
				return $val;
			}
		}
		return [];
	}
	private function getTree($data, $son = "son")
	{
		if (empty($data)) {
			return [];
		}
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($_data as $key => $val) {
			$parent = $val["pid"] ?? 0;
			if ($parent && $parent != $key && isset($_data[$parent])) {
				$_data[$parent][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}
	/**
	 * 时间 2021-01-22
	 * @title 获取指定菜单导航
	 * @param int $menuid 菜单ID
	 * @param integer $pid 上级ID
	 * @param string $domain 当前域名
	 * @param bool $is_admin 是否管理员
	 * @return  array
	 * @author hh
	 */
	public function getNav($menuid, $pid = 0, $domain = "", $is_admin = false, $language = "")
	{
		if (!is_array($pid)) {
			$pid = [$pid];
		}
		$is_open_credit_limit = configuration("credit_limit") == 1 && $this->clientHasCredit();
		$where = function (Builder $query) use($is_open_credit_limit) {
			if (!$is_open_credit_limit) {
				$query->where("url", "<>", "credit");
			}
			$addons = $this->disabledAddons();
			if (!empty($addons)) {
				$query->whereNotIn("plugin", $addons);
			}
		};
		$data = DB::table("nav")
			->whereIn("pid", $pid)->where("menuid", $menuid)->where($where)
			->orderBy("order")->orderBy("id")
			->get(["id", "name", "url", "fa_icon", "pid", "nav_type", "relid", "lang"])
			->map(static fn ($row): array => (array) $row)->all();
		if (!empty($data)) {
			$pids = array_column($data, "id");
			$res = $this->getNav($menuid, $pids, $domain, false, $language);
			$tmp = [];
			foreach ($res as $v) {
				$tmp[$v["pid"]][] = $v;
			}
		}
		foreach ($data as $k => $v) {
			if ($v["lang"]) {
				$lang = $this->decodeLanguage($v["lang"]);
				if (!empty($language)) {
					$data[$k]["name"] = $lang[$language] ?? $v["name"];
				}
				unset($data[$k]["lang"]);
			}
			if ($v["nav_type"] == 2) {
				$v["url"] = "service?menu=" . $v["id"];
			} elseif ($v["nav_type"] == 1) {
			}
			if (!empty($v["url"]) && strpos($v["url"], "http://") !== 0 && strpos($v["url"], "https://") !== 0) {
				$data[$k]["url"] = $domain . "/" . ltrim($v["url"]);
			}
			$data[$k]["child"] = $tmp[$v["id"]] ?? [];
			if (!$is_admin) {
				unset($data[$k]["nav_type"]);
				unset($data[$k]["relid"]);
			}
		}
		return $data;
	}
	/**
	 * 时间 2021-01-22
	 * @title 将导航移动至菜单最上层
	 * @param int $id 导航ID
	 * @return  bool
	 */
	public function moveNavTop($id)
	{
		$nav = (array) DB::table("nav")->where("id", $id)->first();
		if (empty($nav)) {
			return false;
		}
		$topId = DB::table("nav")->where("menuid", $nav["menuid"])->where("pid", 0)->orderBy("order")->orderBy("id")->value("id");
		if ($id == $topId) {
			return true;
		}
		try {
			DB::transaction(function () use ($nav, $id): void {
				DB::table("nav")->where("menuid", $nav["menuid"])->where("pid", 0)->increment("order");
				DB::table("nav")->where("id", $id)->update(["pid" => 0, "order" => 0]);
				DB::table("nav")->where("pid", $nav["pid"])->where("order", ">=", $nav["order"])->increment("order");
				DB::table("nav")->where("pid", $id)->update(["pid" => $nav["pid"], "order" => $nav["order"]]);
			});
		} catch (\Exception $e) {
		}
	}
	/**
	 * 时间 2021-01-22
	 * @title 使用菜单
	 * @param int $type client=会员中心,www_top=官网顶部,www_bottom=官网底部
	 * @param integer $id 菜单ID
	 */
	public function activeMenu($type, $menuid = 0)
	{
		if (!empty($menuid)) {
			$where = [];
			$where[] = ["id", "=", $menuid];
			if ($type == "client") {
				$where[] = ["type", "=", "client"];
			} else {
				$where[] = ["type", "=", "www"];
			}
			$menuid = DB::table("menu")->where($where)->value("id");
			$menuid = \intval($menuid);
			if (empty($menuid)) {
				return false;
			}
		}
		$exist = (array) DB::table("menu_active")->where("type", $type)->first();
		if (!empty($exist)) {
			DB::table("menu_active")->where("id", $exist["id"])->update(["type" => $type, "menuid" => $menuid]);
		} else {
			DB::table("menu_active")->insert(["type" => $type, "menuid" => $menuid]);
		}
		return true;
	}
	public function addNav($params, $menuid)
	{
		$params["nav_type"] = \intval($params["nav_type"] ?? 0);
		$params["pid"] = \intval($params["pid"] ?? 0);
		$params["order"] = \intval($params["order"] ?? 0);
		$params["url"] = $params["url"] ?? "";
		$params["lang"] = $params["lang"] ?? "";
		$params["menuid"] = $menuid;
		if (!empty($params["pid"])) {
			if (!DB::table("nav")->where("menuid", $menuid)->where("id", $params["pid"])->exists()) {
				throw new \Exception("上级ID错误");
			}
		}
		if ($params["nav_type"] == 0) {
			$params["url"] = "";
			$params["relid"] = "";
		} elseif ($params["nav_type"] == 1) {
			if ($params["url"] !== "" && !str_starts_with($params["url"], "http://") && !str_starts_with($params["url"], "https://")) {
				$params["url"] = "http://" . $params["url"];
			}
			$params["relid"] = "";
		} elseif ($params["nav_type"] == 2) {
			if (empty($params["relid"])) {
				throw new \Exception("产品ID不能为空");
			}
			if (!is_array($params["relid"])) {
				throw new \Exception("产品ID错误");
			}
			$product = DB::table("products")->whereIn("id", $params["relid"])->pluck("id")->all();
			if (count($product) != count($params["relid"])) {
				throw new \Exception("部分产品ID错误");
			}
			$params["url"] = "";
			$params["relid"] = implode(",", $product);
		} else {
			throw new \Exception("导航类型错误");
		}
		$id = DB::table("nav")->insertGetId($params);
		return $id;
	}
	public function addHookNav($data)
	{
		try {
			return DB::transaction(function () use($data) {
				if (empty($data)) {
					throw new \think\Exception("插件名称不能为空");
				}
				$plugins = is_array($data) ? $data : explode(",", $data);
				$model = DB::table("nav")->whereIn("plugin", $plugins)->get()->map(static fn ($row): array => (array) $row)->all();
				if (empty($model)) {
					return true;
				}
				$model = array_map(function ($v) {
					$v["order"] = $v["id"];
					$v["muti"] = empty($v["lang"]) ? 0 : 1;
					return $v;
				}, $model);
				$nav_list = $this->getOneNavs("client", null);
				$menuid = DB::table("menu_active")->where("type", "client")->value("menuid");
				return DB::table($this->menu_table)->where("id", $menuid)->update(["nav_list" => json_encode($this->getTree(array_merge($nav_list, array_column($model, null, "id"))))]);
			});
		} catch (\Throwable $e) {
			echo json(["code" => 400, "msg" => $e->getMessage()]);
		}
	}
	public function productMenu()
	{
		try {
			return DB::transaction(function () {
				$m_active_model = (array) DB::table("menu_active")->where("id", 1)->first();
				if (!$m_active_model) {
					return false;
				}
				$m_model = (array) DB::table($this->menu_table)->find($m_active_model["menuid"]);
				if (empty($m_model["nav_list"])) {
					return false;
				}
				$m_model_arr = array_column($this->changeTwoArr(json_decode($m_model["nav_list"], true), "son", false), null, "id");
				$nav_group = DB::table("nav_group")->get()->map(static fn ($row): array => (array) $row)->all();
				if (!$nav_group) {
					return false;
				}
				$arr = [];
				foreach ($this->setPlang($nav_group) as $key => $val) {
					$data = ["url" => "", "name" => $val["groupname"], "pid" => 2, "order" => 0, "fa_icon" => "", "nav_type" => 2, "relid" => "", "menuid" => 0, "lang" => isset($val["lang"]) ? json_encode($val["lang"]) : "", "menu_type" => 1];
					$is_set = (array) DB::table("nav")->where("name", $val["groupname"])->first();
					if ($is_set) {
						DB::table("nav")->where("id", $is_set["id"])->update(["url" => "service?groupid=" . $is_set["id"]]);
						$data["id"] = $is_set["id"];
						$data["muti"] = $val["muti"] ?? 0;
						$m_model_arr[$is_set["id"]] = $data;
						$arr[$val["id"]] = $is_set["id"];
						continue;
					}
					$id = DB::table("nav")->insertGetId($data);
					DB::table("nav")->where("id", $id)->update(["url" => "service?groupid=" . $id]);
					$data["id"] = $id;
					$data["muti"] = $val["muti"] ?? 0;
					$m_model_arr[$id] = $data;
					$arr[$val["id"]] = $id;
				}
				$productsByGroup = DB::table("products")->whereIn("groupid", array_keys($arr))
					->orderBy("id")->get(["id", "groupid"])->groupBy("groupid");
				foreach ($arr as $key => $val) {
					$ids = $productsByGroup->get($key)?->pluck("id")->all() ?? [];
					$m_model_arr[$val]["relid"] = implode(",", $ids);
					$m_model_arr[$val]["order"] = $val;
				}
				return DB::table($this->menu_table)->where("id", $m_active_model["menuid"])->update(["nav_list" => json_encode($this->getTree($m_model_arr))]);
			});
		} catch (\Throwable $e) {
			return false;
		}
	}
	public function setPlang($nav_group)
	{
		$arr = ["Cloud" => "云服务器", "Server" => "独立服务器", "Other" => "其他"];
		$arr_lang = ["Cloud" => ["chinese" => "云服务器", "chinese_tw" => "雲服務器", "english" => "Cloud"], "Server" => ["chinese" => "独立服务器", "chinese_tw" => "獨立服務器", "english" => "Server"], "Other" => ["chinese" => "其他", "chinese_tw" => "其他", "english" => "Other"]];
		foreach ($nav_group as $key => $val) {
			$nav_group[$key]["muti"] = 0;
			$is_exit = array_search($val["groupname"] ?? "", $arr);
			if ($is_exit) {
				$nav_group[$key]["lang"] = $arr_lang[$is_exit];
				$nav_group[$key]["muti"] = 1;
			}
		}
		return $nav_group;
	}
	public function createMenus()
	{
		return DB::transaction(function () {
			$nav_arr = DB::table("nav")->where("menu_type", 1)->where("nav_type", 0)->where("menuid", 1)->orderBy("order")->get()->map(static fn ($row): array => (array) $row)->all();
			foreach ($nav_arr as $key => $val) {
				$nav_arr[$key]["order"] = $key;
				$nav_arr[$key]["muti"] = empty($val["lang"]) ? 0 : 1;
			}
			$model_id = DB::table($this->menu_table)->insertGetId(["name" => "默认菜单(系统-多语言)", "type" => 1, "nav_list" => json_encode($this->getTree($nav_arr)), "active" => 1]);
			return DB::table("menu_active")->where("type", "client")->update(["menuid" => $model_id]);
		});
	}
	/**
	 * 获取导航产品默认模板页
	 */
	protected function getTemplatePage($pIds)
	{
		if (empty($pIds)) {
			return self::SERVICE_NAME;
		}
		$ids = is_array($pIds) ? array_values($pIds) : explode(",", $pIds);
		$type = DB::table("products")->where("id", $ids[0] ?? 0)->value("type");
		$tpl_name = config("product_type_tpl")[$type] ?? "";
		if (ThemeSelection::clientareaTemplateTheme(ThemeSelection::resolve("clientarea", configuration("clientarea_default_themes")), $tpl_name) !== null) {
			return $tpl_name;
		}
		return self::SERVICE_NAME;
	}
	protected function getOrderFucUrl($pIds)
	{
		$domain = configuration("domain");
		if (empty($pIds)) {
			return $domain . "/" . self::ORDER_FUC;
		}
		$ids = is_array($pIds) ? array_values($pIds) : explode(",", $pIds);
		foreach ($ids as $val) {
			if (count(explode("-", $val)) == 1) {
				$ids[0] = $val;
				break;
			}
		}
		$info = (array) DB::table("products")->where("id", $ids[0] ?? 0)->first(["gid"]);
		$url_suffix = $info ? "?gid=" . $info["gid"] : "";
		return $domain . "/" . self::ORDER_FUC . $url_suffix;
	}
	public function setNavSenior()
	{
		try {
			$nav_list = $this->getOneNavs("client", null);
			if (empty($nav_list)) {
				return [];
			}
			$nav_list = array_column($nav_list, null, "id");
			foreach ($nav_list as $key => &$val) {
				if (($val["nav_type"] ?? 0) != 2) {
					continue;
				}
				$val["senior"] = 0;
				$val["templatePage"] = $this->getTemplatePage($val["relid"] ?? "");
				$val["orderFuc"] = 1;
				$val["is_custom"] = 0;
				$val["orderFucUrl"] = $this->getOrderFucUrl($val["relid"] ?? "");
			}
			return $this->editDefaultNav($nav_list);
		} catch (\Throwable $e) {
			\think\facade\Log::record(date("Y-m-d H:i:s") . $e->getMessage(), "MENUS_ERROR");
			return [];
		}
	}
}
