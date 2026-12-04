<?php

/**
 * 获取管理员所在工单部门
 * @param $admin_id：管理员ID
 * @return bool|mixed|string
 */
function admin_dept($admin_id)
{
	if (!intval($admin_id)) {
		return false;
	}
	$depts = \App\Support\ThinkDbBridge::name("ticket_department")->alias("a")->field("a.name")->leftJoin("ticket_department_admin b", "a.id = b.dptid")->leftJoin("user c", "c.id = b.admin_id")->where("c.id", $admin_id)->select()->toArray();
	return array_map(function ($v) {
		return is_string($v) ? htmlspecialchars_decode($v, ENT_QUOTES) : $v;
	}, array_column($depts, "name"));
}

function search_users($name)
{
	return db("clients")->field("id,username")->where("username|phonenumber|email", "like", "%{$name}%")->limit(50)->select();
}

/**
 * 时间 2020/5/27 15:11
 * @title 获取所有销售
 * @return  array $ret 返回所有销售集合
 * @author 菜鸟
 */
function get_sale()
{
	$where = [["is_sale", "=", 1], ["user_status", "=", 1]];
	$field = "id,user_nickname";
	$tmp = \App\Support\ThinkDbBridge::name("user")->where($where)->field($field)->select();
	$ret = $tmp ? $tmp->toArray() : [];
	array_unshift($ret, ["id" => 0, "user_nickname" => lang("NULL")]);
	return $ret;
}

function getClientsList()
{
	$groups = \App\Support\ThinkDbBridge::name("client_groups")->field("id,group_name")->select()->toArray();
	foreach ($groups as $k => $v) {
		$groupid = $v["id"];
		$groups[$k]["client"] = db("clients")->field("id,username")->where("groupid", $groupid)->select()->toArray();
	}
	return $groups;
}

function userLevel($uid)
{
	$res = [];
	$expense = \App\Support\ThinkDbBridge::name("accounts")->where("uid", $uid)->sum("amount_in");
	$buy_num = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->count();
	$login_times = \App\Support\ThinkDbBridge::name("activity_log")->where("uid", $uid)->where("type", 1)->count();
	$renew_times = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.type", "renew")->where("b.uid", $uid)->where("a.status", "Paid")->count();
	$rules = \App\Support\ThinkDbBridge::name("clients_level_rule")->select()->toArray();
	if (!empty($rules[0])) {
		foreach ($rules as $rule) {
			$expense_rule = json_decode($rule["expense"], true);
			if ($expense_rule["min"] != 0 || $expense_rule["max"] != 0) {
				if ($expense_rule["min"] < $expense && $expense <= $expense_rule["max"]) {
					$rule1 = true;
				} else {
					$rule1 = false;
				}
			} else {
				$rule1 = true;
			}
			$buy_num_rule = json_decode($rule["buy_num"], true);
			if ($buy_num_rule["min"] != 0 || $buy_num_rule["max"] != 0) {
				if ($buy_num_rule["min"] < $buy_num && $buy_num <= $buy_num_rule["max"]) {
					$rule2 = true;
				} else {
					$rule2 = false;
				}
			} else {
				$rule2 = true;
			}
			$login_times_rule = json_decode($rule["login_times"], true);
			if ($login_times_rule["min"] != 0 || $login_times_rule["max"] != 0) {
				if ($login_times_rule["min"] < $login_times && $login_times <= $login_times_rule["max"]) {
					$rule3 = true;
				} else {
					$rule3 = false;
				}
			} else {
				$rule3 = true;
			}
			$renew_times_rule = json_decode($rule["renew_times"], true);
			if ($renew_times_rule["min"] != 0 || $renew_times_rule["max"] != 0) {
				if ($renew_times_rule["min"] < $renew_times && $renew_times <= $renew_times_rule["max"]) {
					$rule4 = true;
				} else {
					$rule4 = false;
				}
			} else {
				$rule4 = true;
			}
			if ($rule1 && $rule2 && $rule3 && $rule4) {
				$last_login_times_rule = json_decode($rule["last_login_times"], true);
				if ($last_login_times_rule["min"] != 0 || $last_login_times_rule["max"] != 0) {
					$login_day = $last_login_times_rule["day"];
					$login_day_before = strtotime("-{$login_day} day", time());
					$last_login_times = \App\Support\ThinkDbBridge::name("activity_log")->where("create_time", ">=", $login_day_before)->where("uid", $uid)->where("type", 1)->count();
					if ($last_login_times_rule["min"] < $last_login_times && $last_login_times <= $last_login_times_rule["max"]) {
						$rule5 = true;
					} else {
						$rule5 = false;
					}
				} else {
					$rule5 = true;
				}
				if ($rule5) {
					$last_renew_times_rule = json_decode($rule["last_renew_times"], true);
					if ($last_renew_times_rule["min"] != 0 || $last_renew_times_rule["max"] != 0) {
						$renew_day = $last_renew_times_rule["day"];
						$renew_day_before = strtotime("-{$renew_day} day", time());
						$last_renew_times = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.type", "renew")->where("b.uid", $uid)->where("a.status", "Paid")->where("paid_time", ">=", $renew_day_before)->count();
						if ($last_renew_times_rule["min"] < $last_renew_times && $last_renew_times <= $last_renew_times_rule["max"]) {
							$rule6 = true;
						} else {
							$rule6 = false;
						}
					} else {
						$rule6 = true;
					}
					if ($rule6) {
						$res["id"] = $rule["id"];
						$res["level_name"] = $rule["level_name"];
						break;
					}
				}
			}
		}
	}
	return $res;
}

function buyProductMustBindPhone($uid)
{
	if (intval(configuration("buy_product_must_bind_phone")) && empty(\App\Support\ClientRequestRecord::read((int) $uid)["phonenumber"])) {
		return false;
	}
	return true;
}
