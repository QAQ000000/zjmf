<?php

/**
 * 处理日志中的可替换id
 * @param log_list:日志数组
 * @param desc_file:处理的字段
 */
function handle_log($log_list = [], $desc_file = "description")
{
	$log_relation = config("log_relation");
	foreach ($log_list as $key => $val) {
		$new_desc = "";
		$description = $val[$desc_file];
		$desc_array = explode("-", $description);
		foreach ($desc_array as $value) {
			$relation = explode(":", $value)[0];
			$id = explode(":", $value)[1];
			if ($id) {
				$relation = trim($relation);
				$id = trim($id);
				if (!empty($log_relation[$relation])) {
					$new_desc .= " - " . sprintf($log_relation[$relation], $id, $value);
				} else {
					$new_desc .= " - " . trim($value);
				}
			} else {
				$new_desc .= trim($value);
			}
		}
		$log_list[$key]["new_desc"] = $new_desc;
		unset($log_list[$key]["description"]);
	}
	return $log_list;
}

/**
 * @author x
 * @title 添加系统活动日志
 * @description 在所有系统中关键节点操作上添加日志（订单创建，账单创建，产品修改，产品配置修改，货币相关，自动任务，邮件发送，模块执行，）
 * @param [description]:描述信息格式eg: "创建续费账单 - Invoice ID: 1 - Host ID: 1 - 错误：余额不足", (动作描述 - 关键ID: 1 - [执行错误的结果])
 * @param [userid]:此记录属于的用户id【客户端用户，后台系统用户】
 * @param [type]:日志类型  [0：默认类型日志] [1：注册登录日志]  [2：host相关日志]  [4：config相关][5：cron任务][6：账单相关日志]
 * @param [type_data_id]: type类型对应数据id [type为2【type_data_id保存：表host下id】] [type为6【type_data_id保存：表invoices下id】]
 * @param [from_type]:操作类型 默认：[1：后台] | [2：客户端] | [1,2之外全部划分为系统任务] (区分userid来于场景)
 * TODO:由于公共方法里面会存在此方法使用，而此参数默认是系统管理员操作，当前台用户行为触发公共方法，就会导致系统识别管理员标识为空，会误认为此操作日志为系统自主执行（解决方案：在处理前,进行一次标识的检测判定）
 * @other 统一ID记录， 账单id: Invoice ID, 订单id: Order ID, 主机id：Host ID, 用户id: User ID,子账户id:Contacts ID, 工单id:Ticket ID,
 * @other 产品id:Product ID, ip地址：IP, 服务器id:Service ID, 交易流水id:Transaction ID, 管理员id:Admin ID,角色id:Role ID
 * @other (如有其他，请在后面添加，描述务必写成示例格式，日志中相应ID会被替换成可跳转)
 * @other 用户日志读取本日志
 */
function active_log_final($description, $userid = 0, $type = 0, $type_data_id = 0, $from_type = 1, bool $afterCommit = false)
{
	$remote_ip = get_client_ip6();
	$remote_port = get_remote_port();
	$session_id = session_id();
	$jwt = usergetcookie();
	$user_id = \think\facade\Cache::get("client_user_login_token_" . $jwt);
	$admin_id = cmf_get_current_admin_id();
	if (empty($description) || $description == "") {
		$module = \think\facade\Request::module();
		$controller = \think\facade\Request::controller();
		$action = \think\facade\Request::action();
		$rule = "app\\" . $module . "\\controller\\" . $controller . "controller::" . $action;
		if (empty($module) || empty($controller) || empty($action)) {
			$rule = request()->url();
		}
		$description = $rule;
	}
	if (strpos($description, "password") !== false) {
		$description = preg_replace("/(password(?:hash)?`=')(.*)(',|' )/", "\${1}--REDACTED--\${3}", $description);
	}
	if (empty($admin_id) && empty($user_id) && $remote_ip == "0.0.0.0") {
		$from_type = 0;
	} else {
		if (!empty($admin_id) && empty($user_id)) {
			$from_type = 1;
		} else {
			if (empty($admin_id) && !empty($user_id)) {
				$from_type = 2;
			} else {
				$module = \think\facade\Request::module();
				$domain = config("database.admin_application") ?? "admin";
				if ($module == "home" || $module == "openapi") {
					$from_type = 2;
				} else {
					if ($module == $domain) {
						$from_type = 1;
					}
				}
			}
		}
	}
	switch ($from_type) {
		case 1:
			$userid = $userid ?: 0;
			if (empty($admin_id)) {
				$admin_id = $userid;
			}
			$username = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
			$usertype = "Admin";
			$activeid = $admin_id;
			break;
		case 2:
			$userid = $userid ?: $user_id;
			if (empty($user_id)) {
				$user_id = $userid;
			}
			$username = \App\Support\ThinkDbBridge::name("clients")->where("id", $user_id)->value("username");
			$usertype = "Client";
			$activeid = $user_id;
			break;
	}
	if (empty($username) || $remote_ip == "0.0.0.0") {
		$username = "System";
		$usertype = "System";
		$description = "Cron_" . $description;
	}
	$idata = ["create_time" => time(), "description" => $description, "user" => $username ?? "", "usertype" => $usertype ?? "", "uid" => $userid ?? 0, "ipaddr" => $remote_ip, "type" => $type, "activeid" => $activeid ?? 0, "port" => $remote_port, "type_data_id" => $type_data_id ?? 0];
	\App\Support\ThinkDbBridge::name("activity_log")->insert($idata);
	if ($from_type == 1) {
		$exists_data = \App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->find();
		if (!empty($exists_data) && empty($exists_data["logouttime"])) {
			\App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->update(["lastvisit" => time()]);
		}
	}
	$activity = ["description" => $description, "user" => $username, "uid" => intval($userid), "ipaddress" => $remote_ip];
	if ($afterCommit) {
		\Illuminate\Support\Facades\DB::afterCommit(static function () use ($activity): void {
			try {
				hook("log_activity", $activity);
			} catch (\Throwable $error) {
				report($error);
			}
		});
	} else {
		hook("log_activity", $activity);
	}
}

/**
 * @title 添加系统活动日志
 * @description 在所有系统中关键节点操作上添加日志（订单创建，账单创建，产品修改，产品配置修改，货币相关，自动任务，邮件发送，模块执行，）
 * @param [description]:描述信息格式eg: "创建续费账单 - Invoice ID: 1 - Host ID: 1 - 错误：余额不足", (动作描述 - 关键ID: 1 - [执行错误的结果])
 * @param [type]:日志类型  1登录  2主机  空
 * @param [table]:1后台  2前台
 * @other 统一ID记录， 账单id: Invoice ID, 订单id: Order ID, 主机id：Host ID, 用户id: User ID,子账户id:Contacts ID, 工单id:Ticket ID,
 * @other 产品id:Product ID, ip地址：IP, 服务器id:Service ID, 交易流水id:Transaction ID, 管理员id:Admin ID,角色id:Role ID
 * @other (如有其他，请在后面添加，描述务必写成示例格式，日志中相应ID会被替换成可跳转)
 * @param [userid]: 后台管理员操作时或系统任务操作时,涉及到用户相关,需要传递用户id
 * @other 用户日志读取本日志
 * type  是代表登录日志  还是host日志   table代表前端日志还是后端日志  flag代表外部日志还是系统日志
 */
function active_log($description, $userid = 0, $type = "", $table = 1, $flag = 1, $admin = false)
{
	if ($table == 1) {
		active_log_final($description, $userid);
	}
	return true;
}

/**
 * @title 添加前台活动日志
 * @description 在所有系统中关键节点操作上添加日志（订单创建，账单创建，产品修改，产品配置修改，货币相关，自动任务，邮件发送，模块执行，）
 * @param [description]:描述信息格式eg: "创建续费账单 - Invoice ID: 1 - Host ID: 1 - 错误：余额不足", (动作描述 - 关键ID: 1 - [执行错误的结果])
 * @param [type]:日志类型  1登录  2主机  空
 * @param [table]:1后台  2前台
 * @other 统一ID记录， 账单id: Invoice ID, 订单id: Order ID, 主机id：Host ID, 用户id: User ID,子账户id:Contacts ID, 工单id:Ticket ID,
 * @other 产品id:Product ID, ip地址：IP, 服务器id:Service ID, 交易流水id:Transaction ID, 管理员id:Admin ID,角色id:Role ID
 * @other (如有其他，请在后面添加，描述务必写成示例格式，日志中相应ID会被替换成可跳转)
 * @param [userid]: 后台管理员操作时或系统任务操作时,涉及到用户相关,需要传递用户id
 * @other 用户日志读取本日志
 */
function active_logs($description, $userid = 0, $type = "", $table = 1)
{
	if ($table == 1) {
		active_log_final($description, $userid, 0, 0, 2);
	}
	return true;
}

/**
 * @title 添加系统活动日志【弃用】
 * @description 在所有系统中关键节点操作上添加日志（订单创建，账单创建，产品修改，产品配置修改，货币相关，自动任务，邮件发送，模块执行，）
 * @param [description]:描述信息格式eg: "创建续费账单 - Invoice ID: 1 - Host ID: 1 - 错误：余额不足", (动作描述 - 关键ID: 1 - [执行错误的结果])
 * @param [type]:日志类型  1登录  2主机  空
 * @param [table]:1后台  2前台
 * @other 统一ID记录， 账单id: Invoice ID, 订单id: Order ID, 主机id：Host ID, 用户id: User ID,子账户id:Contacts ID, 工单id:Ticket ID,
 * @other 产品id:Product ID, ip地址：IP, 服务器id:Service ID, 交易流水id:Transaction ID, 管理员id:Admin ID,角色id:Role ID
 * @other (如有其他，请在后面添加，描述务必写成示例格式，日志中相应ID会被替换成可跳转)
 * @param [userid]: 后台管理员操作时或系统任务操作时,涉及到用户相关,需要传递用户id
 * @other 用户日志读取本日志
 */
function active_loglogin($description, $userid = 0, $type = "", $table = 1)
{
	$uid = request()->uid ?: $userid;
	$remote_ip = get_client_ip6();
	$session_id = session_id();
	$admin_name = \App\Support\ThinkDbBridge::name("user")->field("user_login,user_nickname")->where("id", $userid)->find();
	$username = $admin_name["user_nickname"];
	$username1 = $admin_name["user_login"];
	if (empty($description) || $description == "") {
		$module = \think\facade\Request::module();
		$controller = \think\facade\Request::controller();
		$action = \think\facade\Request::action();
		$rule = "app\\" . $module . "\\controller\\" . $controller . "controller::" . $action;
		if (empty($module) || empty($controller) || empty($action)) {
			$rule = request()->url();
		}
		$description = $rule;
		return null;
	}
	if (strpos($description, "password") !== false) {
		$description = preg_replace("/(password(?:hash)?`=')(.*)(',|' )/", "\${1}--REDACTED--\${3}", $description);
	}
	if ($username == "System") {
		$description = "Cron_" . $description;
	}
	$idata = ["create_time" => time(), "description" => $description, "user" => $username ?? "", "usertype" => $username1 ?? "", "uid" => $uid ?? "", "ipaddr" => $remote_ip, "type" => $type, "activeid" => $uid ?? 0];
	if ($table == 1) {
		\App\Support\ThinkDbBridge::name("activity_log")->insert($idata);
	} else {
		\App\Support\ThinkDbBridge::name("activity_log_home")->insert($idata);
	}
	if (!is_null($userid)) {
		$exists_data = \App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->find();
		if (!empty($exists_data) && empty($exists_data["logouttime"])) {
			\App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->update(["lastvisit" => time()]);
		}
	}
	hook("log_activity", ["description" => $description, "user" => $username, "uid" => intval($uid), "ipaddress" => $remote_ip]);
}

function logLink($description, $uid = "", $admin = 0)
{
	$pattern = "/(?P<name>\\w+ ID): (?P<digit>\\d+)/";
	preg_match_all($pattern, $description, $matches);
	$name = $matches["name"];
	$digit = $matches["digit"];
	if (!empty($name)) {
		foreach ($name as $k => $v) {
			$relid = $digit[$k];
			$str = $v . ": " . $relid;
			if ($v == "Invoice ID") {
			} elseif ($v == "User ID") {
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/customer-view/abstract?id=" . $relid . "\"><span class=\"el-link--inner\">" . $str . "</span></a>";
				$description = str_replace($str, $url, $description);
			} elseif ($v == "Host ID") {
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/customer-view/product-innerpage?id=" . $uid . "\"><span class=\"el-link--inner\">" . $str . "</span></a>";
				$description = str_replace($str, $url, $description);
			} elseif ($v == "Order ID") {
			} elseif ($v == "Host ID") {
			} elseif ($v == "Admin ID") {
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/admin-management?id=" . $relid . "\"><span class=\"el-link--inner\">" . $str . "</span></a>";
				$description = str_replace($str, $url, $description);
			} elseif ($v == "Contacts ID") {
			} elseif ($v == "Ticket ID") {
			} elseif ($v == "Product ID") {
			} elseif ($v == "IP") {
			} elseif ($v == "Service ID") {
			} elseif ($v == "Transaction ID") {
			} elseif ($v == "Role ID") {
				$url = "<a class=\"el-link el-link--primary is-underline\" href=\"#/permissions-managment?id=" . $relid . "\"><span class=\"el-link--inner\">" . $str . "</span></a>";
				$description = str_replace($str, $url, $description);
			}
		}
		return $description;
	} else {
		return $description;
	}
}

/**
 * @title 管理员登录日志
 * @description 后台用户登录成功后设置session后调用一次，用户登出，注销session前执行一次
 */
function admin_log()
{
	$admin_id = cmf_get_current_admin_id();
	$session_id = session()->getId();
	$remote_ip = get_client_ip();
	$username = "";
	if (empty($admin_id) || empty($session_id)) {
		return null;
	}
	$admin_name = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
	$username = $admin_name;
	$exists_data = \App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->find();
	if (!empty($exists_data) && empty($exists_data["logouttime"])) {
		\App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->update(["lastvisit" => time(), "logouttime" => 0]);
	} else {
		$idata = ["admin_username" => $username, "logintime" => time(), "ipaddress" => $remote_ip, "sessionid" => $session_id, "port" => get_remote_port()];
		\App\Support\ThinkDbBridge::name("admin_log")->insert($idata);
	}
}

/**
 * @title 管理员登出日志
 * @description 后台用户登录成功后设置session后调用一次，用户登出，注销session前执行一次
 */
function admin_log1()
{
	$admin_id = cmf_get_current_admin_id();
	$session_id = session()->getId();
	$remote_ip = get_client_ip();
	$username = "";
	if (empty($admin_id) || empty($session_id)) {
		return null;
	}
	$admin_name = \App\Support\ThinkDbBridge::name("user")->where("id", $admin_id)->value("user_login");
	$username = $admin_name;
	$exists_data = \App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->find();
	if (!empty($exists_data)) {
		\App\Support\ThinkDbBridge::name("admin_log")->where("sessionid", $session_id)->update(["sessionid" => $session_id . "-" . time(), "lastvisit" => time(), "logouttime" => time()]);
	} else {
		$idata = ["admin_username" => $username ?? "", "logintime" => time(), "logouttime" => time(), "lastvisit" => time(), "ipaddress" => $remote_ip ?? "", "sessionid" => $session_id . "-" . time(), "port" => get_remote_port()];
		\App\Support\ThinkDbBridge::name("admin_log")->insert($idata);
	}
}

function userErrorHandler($errno, $errmsg, $filename, $linenum, $vars)
{
	$dt = date("Y-m-d H:i:s (T)");
	$errortype = [1 => "Error", 2 => "Warning", 4 => "Parsing Error", 8 => "Notice", 16 => "Core Error", 32 => "Core Warning", 64 => "Compile Error", 128 => "Compile Warning", 256 => "User Error", 512 => "User Warning", 1024 => "User Notice", 2048 => "Runtime Notice", 4096 => "Catchable Fatal Error"];
	$user_errors = [256, 512, 1024];
	$err = "<errorentry>\n";
	$err .= "\t<datetime>" . $dt . "</datetime>\n";
	$err .= "\t<errornum>" . $errno . "</errornum>\n";
	$err .= "\t<errortype>" . $errortype[$errno] . "</errortype>\n";
	$err .= "\t<errormsg>" . $errmsg . "</errormsg>\n";
	$err .= "\t<scriptname>" . $filename . "</scriptname>\n";
	$err .= "\t<scriptlinenum>" . $linenum . "</scriptlinenum>\n";
	if (in_array($errno, $user_errors)) {
		$err .= "\t<vartrace>" . wddx_serialize_value($vars, "Variables") . "</vartrace>\n";
	}
	$err .= "</errorentry>\n\n";
	error_log($err, 3, "../data/user_log/error.log");
}

function developer_app_log($pid, $desc, $reason, $type = 0, $amdin = 0)
{
	\App\Support\ThinkDbBridge::name("developer_app_log")->insert(["pid" => $pid ?? 0, "desc" => $desc ?? "", "reason" => $reason ?? "", "type" => $type ?? 0, "create_time" => time(), "admin" => $amdin]);
	return true;
}
