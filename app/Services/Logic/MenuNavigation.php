<?php

namespace App\Services\Logic;

use App\Support\SiteDataCache;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class MenuNavigation
{
	public function __construct(private string $menu_table, private array $menuTypes, private array $webNavType)
	{
	}

	public function getNavs($type, $language, $is_admin, int &$order, \Closure $hiddenNavIds)
	{
		try {
			$nav_list = $this->activeNavigation($type, $order);
			if (!$nav_list) {
				return [];
			}
			$nav_list_ids = array_column($nav_list, "id");
			$nav_model = $this->navigationRows($nav_list_ids, true);
			$display_nav = $hiddenNavIds();
			$new_nav_list = [];
			foreach ($nav_model as $val) {
				if (in_array($val["id"], $display_nav) || ($this->isCreditPage($val["url"]) && !$this->hasCreditHistory())) {
					continue;
				}
				$entry = $nav_list[$val["id"]];
				$entry["url"] = $val["url"];
				$entry["lang"] = !empty($entry["muti"]) ? ($entry["lang"] ?? $val["lang"]) : $val["lang"];
				if (!empty($language)) {
					$lang = $this->decodeLanguage($entry["lang"]);
					$entry["name"] = ($lang[$language] ?? null) ?: ($entry["name"] ?? "");
				}
				if ($this->isCreditPage($val["url"])) {
					$entry["name"] = $this->creditHistoryLabel($language);
				}
				if (!$is_admin) {
					unset($entry["nav_type"], $entry["relid"], $entry["is_display"], $entry["other_name"]);
				}
				$new_nav_list[] = $entry;
			}
			usort($new_nav_list, static fn ($a, $b) => ($a["order"] ?? 0) <=> ($b["order"] ?? 0));
			return MenuTree::build($new_nav_list, "child");
		} catch (\Throwable $e) {
			return [];
		}
	}
	public function getWebNav($type, int &$order)
	{
		try {
			$nav_list = $this->activeNavigation($type, $order);
			if (!$nav_list) {
				return [];
			}
			$nav_list_ids = array_column($nav_list, "id");
			$nav_model = $this->navigationRows($nav_list_ids, false);
			$new_nav_list = $this->webPackData($nav_list, $nav_model);
			usort($new_nav_list, static fn ($a, $b) => ($a["order"] ?? 0) <=> ($b["order"] ?? 0));
			return MenuTree::build($new_nav_list, "child");
		} catch (\Throwable $e) {
			return [];
		}
	}
	public function activeMenuId($type): int
	{
		$cache = app(SiteDataCache::class);
		if (!in_array($type, $this->menuTypes, true)) {
			return $cache->remember('menus:active:'.$type, static fn () => (int) DB::table('menu_active')->where('type', $type)->value('menuid'));
		}
		$active = $cache->remember('menus:active', function (): array {
			$ids = [];
			$rows = DB::table('menu_active')->whereIn('type', $this->menuTypes)->get(['type', 'menuid']);
			foreach ($rows as $row) {
				$row = (array) $row;
				$ids[strtolower($row['type'])] ??= (int) $row['menuid'];
			}
			return $ids;
		});
		return $active[$type] ?? 0;
	}
	private function activeNavigation($type, int &$order): array
	{
		$menuId = $this->activeMenuId($type);
		if (!$menuId) {
			return [];
		}
		return array_column(MenuTree::flatten($order, $this->navigationDefinition($menuId), 'son', false), null, 'id');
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
		return app(SiteDataCache::class)->remember('menus:core-rows:'.$key, function () use ($ids, $client): array {
			$query = DB::table('nav')->select($client ? ['id', 'url', 'lang', 'nav_type'] : ['id', 'url', 'nav_type'])->whereIn('id', $ids)->where('plugin', '');
			if ($client) {
				$query->where('nav_type', '<>', 3);
			}
			return $query->get()->map(static fn ($row): array => (array) $row)->all();
		});
	}
	private function isCreditPage(?string $url): bool
	{
		return in_array(ltrim($url ?? '', '/'), ['credit', 'creditlimit'], true);
	}
	private function hasCreditHistory(): bool
	{
		$request = request();
		$uid = (int) $request->attributes->get('uid');
		if ($uid < 1) {
			return false;
		}
		$key = 'zjmf.credit-history.'.$uid;
		if (!$request->attributes->has($key)) {
			$hasHistory = DB::table('invoices')->where('uid', $uid)->where('is_delete', 0)->where('delete_time', 0)
				->where(static fn (Builder $query) => $query->where('type', 'credit_limit')
					->orWhere(static fn (Builder $paid) => $paid->where('use_credit_limit', 1)->whereIn('status', ['Paid', 'Refunded'])))
				->exists();
			$request->attributes->set($key, $hasHistory);
		}
		return $request->attributes->getBoolean($key);
	}
	private function creditHistoryLabel(?string $language): string
	{
		return match ($language) {
			'english' => 'Credit history',
			'chinese_tw' => '歷史信用帳單',
			default => '历史信用账单',
		};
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
		return MenuTree::build($result);
	}
	private function getProductGroups($data)
	{
		return app(\App\Services\Theme\WebProductNavigation::class)->groups($data);
	}
	private function getTopGroupData($data)
	{
		return app(\App\Services\Theme\WebProductNavigation::class)->groups($data, true);
	}
	public function getOneNavs($type, $id, $p_name, int &$order)
	{
		try {
			$menuid = $this->activeMenuId($type);
			if (!$menuid) {
				return [];
			}
			$nav_list = array_column(MenuTree::flatten($order, $this->navigationDefinition($menuid)), null, "id");
			$rows = array_column($this->navigationRows(array_keys($nav_list), $type === "client"), null, "id");
			$nav_list = array_intersect_key($nav_list, $rows);
			$missingTypes = array_filter($nav_list, static fn ($entry) => !isset($entry["nav_type"]) || $entry["nav_type"] === "");
			$storedTypes = array_column($rows, "nav_type", "id");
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
	public function getNav($menuid, $pid = 0, $domain = "", $is_admin = false, $language = "")
	{
		if (!is_array($pid)) {
			$pid = [$pid];
		}
		$data = DB::table("nav")
			->whereIn("pid", $pid)->where("menuid", $menuid)->where("plugin", "")
			->orderBy("order")->orderBy("id")
			->get(["id", "name", "url", "fa_icon", "pid", "nav_type", "relid", "lang"])
			->map(static fn ($row): array => (array) $row)
			->filter(fn (array $row) => !$this->isCreditPage($row["url"]) || $this->hasCreditHistory())
			->values()->all();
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
			if ($this->isCreditPage($v["url"])) {
				$data[$k]["name"] = $this->creditHistoryLabel($language);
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
}
