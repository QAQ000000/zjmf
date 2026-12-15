<?php

namespace app\admin\model;

use App\Support\AdminAccess;
use App\Support\AdminRequestRecord;
use App\Support\SiteDataCache;
use App\Support\ThinkDbBridge;

class AdminUserModel extends \think\Model
{
	protected $pk = "id";
	protected $type = ["more" => "array"];
	public function adminVerify($adminuser)
	{
		$re = [];
		$result = $this->where("username", $adminuser["username"])->find();
		if (!empty($result)) {
			$comparePasswordResult = cmf_compare_password($adminuser["password"], $result["password"]);
			$clientIP = get_client_ip(0, true);
			if ($comparePasswordResult) {
				$user = is_array($result) ? $result : $result->toArray();
				session(["user" => $user]);
				$data = ["last_login_time" => time(), "last_login_ip" => $clientIP];
				$this->where("id", $result["id"])->update($data);
				$re["jwt"] = createJwt(array_replace($user, ["credential_type" => "admin"]));
				$re["status"] = 200;
				$re["msg"] = "登录成功";
				return $re;
			}
		}
		$re["status"] = 401;
		$re["msg"] = "此管理员不存在";
		return $re;
	}
	/**
	 * 获取用户角色权限列表
	 */
	public function get_auth_role($uid)
	{
		if (!AdminAccess::isSuperAdmin((int) $uid)) {
			$ids = AdminAccess::grants((int) $uid)->orderBy("ar.id")->distinct()->pluck("ar.id");
			return ["auth_role" => $ids->implode(",")];
		}

		$rules = app(SiteDataCache::class)->remember("admin_rules:ids", static fn () =>
			ThinkDbBridge::name("auth_rule")->field("id")->order("pid", "ASC")->order("id", "ASC")->select()->toArray());
		return ["auth_role" => implode(",", array_column($rules, "id"))];
	}
	/**
	 * 获取用户所有权限并递归
	 */
	public function get_rule($uid)
	{
		$resourceGroup = static function (array $rule): array {
			// Legacy 1895 groups both the store and UpperReaches menus.
			if ((int) $rule["id"] === 1895 && (int) $rule["pid"] === 0) {
				$rule["name"] = "resources";
				$rule["url"] = "";
			}
			return $rule;
		};
		$visibleRules = array_map($resourceGroup, app(SiteDataCache::class)->remember("admin_rules:visible", static fn () =>
			ThinkDbBridge::name("auth_rule")->where("is_display", 1)->order("order")->order("id", "ASC")->select()->toArray()));
		if (!AdminAccess::isSuperAdmin((int) $uid)) {
			$role = AdminAccess::grants((int) $uid)->where("ar.is_display", 1)
				->where(static fn ($rules) => $rules->whereNull("ar.url")
					->orWhere("ar.url", "<>", \App\Services\AgentIntegration\IntegrationMenu::PAGE))
				->select("ar.*")->orderBy("ar.order")->orderBy("ar.id")->distinct()
				->get()->map(static fn (object $rule): array => $resourceGroup((array) $rule))->all();
			$permittedParents = array_fill_keys(array_column($role, "pid"), true);
			$visibleParents = array_fill_keys(array_column($visibleRules, "pid"), true);
			$role = array_values(array_filter($role, static fn (array $rule): bool =>
				isset($permittedParents[$rule["id"]]) || !isset($visibleParents[$rule["id"]])));
		} else {
			$role = $visibleRules;
		}
		$retired = [];
		do {
			$count = count($retired);
			foreach ([...$visibleRules, ...$role] as $rule) {
				if ((int) $rule["id"] === 1903 || isset($retired[$rule["pid"]])
					|| trim((string) ($rule["url"] ?? ""), "/") === "credit-setting"
					|| preg_match('~(?:(?:ViewPlugins|AppStore|Developer)Controller|(?:^|[\\\\/])(?:plugins?|addons|behavior|module-plugin|app_store)(?:[\\\\/]|$))~i', (string) ($rule["name"] ?? ""))
					|| preg_match('~/(?:plugins?|addons|behavior|module-plugin|app_store|app-store|app-detail|app-inner|app-leaderboard|app-list|my-app|install-progress|customer-developer|application-list|application-detail|appcheck-list|comment-list|hot-app|highly-recommended|customer-view/developer)(?:[/?#]|$)~i', (string) ($rule["url"] ?? ""))) {
					$retired[$rule["id"]] = true;
				}
			}
		} while (count($retired) !== $count);
		$role = array_values(array_filter($role, static fn (array $rule): bool => !isset($retired[$rule["id"]])));
		if (!isset($role[0])) {
			return [];
		}
		$ret = [];
		$tmp = array_column($role, "pid", "id");
		$user_language = AdminRequestRecord::read((int) $uid)["language"] ?? null;
		$languagesys = \think\facade\Request::param("languagesys");
		$now_language = $languagesys ?? $user_language;
		foreach ($role as &$v) {
			if (trim((string) ($v["url"] ?? ""), "/") === "credit-management") {
				$v["title"] = match ($now_language) {
					'english' => 'Credit history',
					'chinese_tw' => '歷史信用帳單',
					default => '历史信用账单',
				};
				continue;
			}
			$language_map = json_decode($v["language_map"] ?? "", true);
			if (empty($language_map)) {
				continue;
			}
			if (!$now_language) {
				continue;
			}
			$v["title"] = $language_map[$now_language] ?? $v["title"];
		}
		$ret = $this->getTree($role);
		$ret = self::array_deal(array_values($ret));
		return $ret;
	}
	private function getTree($data, $son = "list")
	{
		if (empty($data)) {
			return [];
		}
		$_data = array_column($data, null, "id");
		$result = [];
		foreach ($_data as $key => $val) {
			if (isset($_data[$val["pid"]])) {
				if ((int) $val["pid"] === 1895 && (int) $val["id"] === 1899) {
					$_data[$val["pid"]]["url"] = $val["url"];
				}
				if (!empty($val["url"]) && empty($_data[$val["pid"]]["url"])) {
					if ($val["url"] == "/dcim-traffic") {
						$val["url"] = "/product-server";
					}
					$_data[$val["pid"]]["url"] = $val["url"];
				}
				$_data[$val["pid"]][$son][] =& $_data[$key];
			} else {
				$result[] =& $_data[$key];
			}
		}
		return $result;
	}
	public static function array_deal($arr = null)
	{
		foreach ($arr as $k => $v) {
			if (empty($v["list"]) || !is_array($v["list"])) {
				unset($arr[$k]);
			}
		}
		return array_values($arr);
	}
}
