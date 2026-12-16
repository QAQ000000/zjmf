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
		$allRules = app(SiteDataCache::class)->remember("admin_rules:navigation", static fn () =>
			ThinkDbBridge::name("auth_rule")->order("order")->order("id", "ASC")->select()->toArray());
		$superAdmin = AdminAccess::isSuperAdmin((int) $uid);
		$granted = $superAdmin ? null : array_fill_keys(AdminAccess::grants((int) $uid)->distinct()->pluck("ar.id")->all(), true);
		$language = \think\facade\Request::param("languagesys") ?? (AdminRequestRecord::read((int) $uid)["language"] ?? null);
		$rules = [];
		$children = [];
		foreach ($allRules as $rule) {
			$metadata = json_decode($rule["navigation"] ?? "", true);
			$rule["navigation"] = (is_array($metadata) ? $metadata : []) + ["presentation" => "sidebar", "target" => "internal"];
			if ((int) $rule["is_display"] !== 1 || (int) $rule["status"] !== 1
				|| (!$superAdmin && ($rule["navigation"]["audience"] ?? "") === "super_admin")) {
				continue;
			}
			$translations = json_decode($rule["language_map"] ?? "", true);
			$rule["title"] = $translations[$language] ?? $rule["title"];
			$rules[$rule["id"]] = $rule;
		}
		$visible = array_filter($rules, fn (array $rule): bool => $this->hasVisibleAncestors($rule, $rules));
		$groups = array_fill_keys(array_column($visible, "pid"), true);
		$permitted = $granted === null ? $visible : array_intersect_key($visible, $granted);
		foreach ($permitted as $rule) {
			$parent = isset($permitted[$rule["pid"]]) ? $rule["pid"] : 0;
			$children[$parent][] = $rule["id"];
		}
		return self::array_deal($this->menuBranch(0, $permitted, $children, $groups));
	}

	private function hasVisibleAncestors(array $rule, array $rules): bool
	{
		$seen = [];
		while ((int) $rule["pid"] !== 0) {
			$parent = $rule["pid"];
			if (isset($seen[$parent]) || !isset($rules[$parent])) {
				return false;
			}
			$seen[$parent] = true;
			$rule = $rules[$parent];
		}
		return true;
	}

	private function menuBranch(int $parent, array $rules, array $children, array $groups): array
	{
		$result = [];
		foreach ($children[$parent] ?? [] as $id) {
			$rule = $rules[$id];
			$branch = $this->menuBranch((int) $id, $rules, $children, $groups);
			if (isset($groups[$id]) && !$branch) {
				continue;
			}
			if ($branch) {
				$rule["list"] = $branch;
				if (!empty($rule["navigation"]["inherit"]) || trim((string) ($rule["url"] ?? "")) === "") {
					$destination = $this->firstDestination($branch, (string) ($rule["url"] ?? ""));
					$rule["url"] = $destination["url"];
					$rule["navigation"]["target"] = $destination["target"];
				}
			}
			$result[] = $rule;
		}
		return $result;
	}

	private function firstDestination(array $branch, string $preferred): array
	{
		foreach ($branch as $rule) {
			if ($preferred !== "" && ($rule["url"] ?? "") === $preferred) {
				return ["url" => $rule["url"], "target" => $rule["navigation"]["target"]];
			}
		}
		foreach ($branch as $rule) {
			if (trim((string) ($rule["url"] ?? "")) !== "") {
				return ["url" => $rule["url"], "target" => $rule["navigation"]["target"]];
			}
		}
		return ["url" => "", "target" => "internal"];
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
