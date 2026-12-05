<?php

namespace App\Http\Controllers\Admin;

use App\Services\Admin\Logs;

/**
 * @title 日志记录
 * @description 接口描述
 */
class LogRecordController extends AdminBaseController
{
	/**
	 * @title 系统日志
	 * @description 接口说明:系统日志
	 * @author 萧十一郎
	 * @url /admin/log_record/systemlog
	 * @method GET
	 * @time 2019-11-27
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页条数
	 * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
	 * @param name:search_name type:string  require:0  default: other: desc:查找用户名
	 * @param name:search_desc type:string  require:0  default: other: desc:通过描述查询
	 * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  description:描述
	 * @log_list  new_desc:带跳转链接的描述
	 * @log_list  user:用户
	 * @log_list  ipaddr:ip地址
	 *
	 * @return search_time:搜索特定某一天
	 * @return search_name:搜索操作用户
	 * @return search_desc:搜索描述
	 * @return search_ip:搜索ip地址
	 * @return pagecount:每页显示条数
	 * @return page:当前页码
	 * @return orderby:排序字段
	 * @return sorting:asc/desc,顺序或倒叙
	 * @return total_page:总页码
	 * @return count:总新闻数量
	 */
	public function getSystemLog(\think\Request $request)
	{
		return $this->activityLog($request, cron: false);
	}
	/**
	 * @title 自动任务日志
	 * @description 接口说明:自动任务系统日志
	 * @author 萧十一郎
	 * @url /admin/log_record/cronsystemlog
	 * @method GET
	 * @time 2019-11-27
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页条数
	 * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
	 * @param name:search_name type:string  require:0  default: other: desc:查找用户名
	 * @param name:search_desc type:string  require:0  default: other: desc:通过描述查询
	 * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  description:描述
	 * @log_list  new_desc:带跳转链接的描述
	 * @log_list  user:用户
	 * @log_list  ipaddr:ip地址
	 *
	 * @return search_time:搜索特定某一天
	 * @return search_name:搜索操作用户
	 * @return search_desc:搜索描述
	 * @return search_ip:搜索ip地址
	 * @return pagecount:每页显示条数
	 * @return page:当前页码
	 * @return orderby:排序字段
	 * @return sorting:asc/desc,顺序或倒叙
	 * @return total_page:总页码
	 * @return count:总新闻数量
	 */
	public function getCronSystemLog(\think\Request $request)
	{
		return $this->activityLog($request, cron: true);
	}

	private function activityLog(\think\Request $request, bool $cron)
	{
		return app(Logs\ActivityLogReader::class)->read($request, $cron);
	}
	/**
	 * @title 系统管理员登录日志
	 * @description 接口说明:系统管理员登录日志
	 * @author 萧十一郎
	 * @url /admin/log_record/adminlog
	 * @method GET
	 * @time 2019-11-30
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:search_time type:int  require:0  default: other: desc:传入时间戳，返回当天日志
	 * @param name:search_name type:string  require:0  default: other: desc:查找用户名
	 * @param name:search_ip type:string  require:0  default: other: desc:ip地址查询
	 * @return page:页码
	 * @return log_list:日志数据@
	 * @log_list  admin_username:管理员名
	 * @log_list  logintime:登录时间
	 * @log_list  logouttime:注销时间
	 * @log_list  ipaddress:ip 地址
	 * @log_list  lastvisit:最后访问
	 */
	public function getAdminLog(\think\Request $request)
	{
		return app(Logs\AdministratorLogReader::class)->getAdminLog($request);
	}
	/**
	 * @title 通知日志
	 * @description 接口说明:通知日志
	 * @author 萧十一郎
	 * @url /admin/log_record/notifylog
	 * @method GET
	 * @time 2019-11-30
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:search_time type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:message type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:type type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @return page:页码
	 * @return log_list:日志数据@
	 * @log_list to:接收人
	 * @log_list create_time:发送时间
	 * @log_list message:消息内容
	 * @log_list type:类型（微信，短信，邮件）
	 * @log_list subject:主题
	 * @log_list uid:用户id
	 */
	public function getNotifyLog(\think\Request $request)
	{
		return app(Logs\NotificationLogReader::class)->getNotifyLog($request);
	}
	/**
	 * @title 系统邮件日志
	 * @description 接口说明:系统邮件日志
	 * @author wyh
	 * @url /admin/log_record/emaillog
	 * @method GET
	 * @time 2019-11-30
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:，顺序或倒叙
	 * @param name:search_time type:string  require:0  default: other: desc:，查询时间
	 * @param name:subject type:string  require:0  default: other: desc:，主题
	 * @param name:username type:string  require:0  default: other: desc:，收件人
	 * @param name:uid type:string  require:0  default: other: desc:，收件人id
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  subject:主题
	 * @log_list  username:收件人
	 * @log_list  status:状态1成功 0 失败
	 * @log_list  fail_reason:原因
	 */
	public function getEmailLog()
	{
		return app(Logs\EmailLogReader::class)->getEmailLog($this->request);
	}
	/**
	 * @title 查看邮件信息
	 * @description 接口说明:查看邮件信息
	 * @author wyh
	 * @url /admin/log_record/emaildetail/:id
	 * @method GET
	 * @time 2019-11-30
	 * @param .name:id type:int require:0 default:1 other: desc:id
	 * @return detail:日志数据@
	 * @detail username:发送给
	 * @detail to:邮件
	 * @detail subject:主题
	 * @detail message:信息
	 */
	public function getEmailDetail()
	{
		return app(Logs\EmailLogReader::class)->getEmailDetail($this->request);
	}
	public function getWechatLog()
	{
	}
	/**
	 * @title 系统短信日志
	 * @description 接口说明:系统短信日志
	 * @author 刘国栋
	 * @url /admin/log_record/smslog
	 * @method GET
	 * @time 2020-05-26
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:search_time type:string  require:0  default:asc other: desc时间
	 * @param name:phone type:int  require:0  default: other: desc:手机
	 * @param name:username type:string  require:0  default: other: desc:姓名
	 * @param name:uid type:int  require:0  default: other: desc:用户id
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  phone:手机
	 * @log_list  content:内容
	 * @log_list  phone_code:手机验证码
	 * @log_list  uid:接收人
	 * @log_list  username:接收人
	 * @log_list  status:0失败1成功
	 * @log_list  fail_reason:失败原因
	 */
	public function getSmsLog()
	{
		return app(Logs\SmsLogReader::class)->getSmsLog($this->request);
	}
	/**
	 * @title 系统短信日志
	 * @description 接口说明:系统短信日志
	 * @author 刘国栋
	 * @url /admin/log_record/smslogm
	 * @method GET
	 * @time 2020-05-26
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:uid type:int  require:0  default: other: desc:uid
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  phone:手机
	 * @log_list  content:内容
	 * @log_list  phone_code:手机验证码
	 * @log_list  uid:接收人
	 * @log_list  username:接收人
	 * @log_list  status:0失败1成功
	 * @log_list  fail_reason:失败原因
	 */
	public function getSmsLogM()
	{
		return app(Logs\SmsLogReader::class)->getSmsLogM($this->request);
	}
	/**
	 * @title 站内信日志列表
	 * @description 接口说明: 站内信日志列表
	 * @url /admin/log_record/system_message_log
	 * @method GET
	 * @param .name:search_time type:array require:0 default: other: desc:时间段search_time[0] 开始时间，search_time[1]结束时间
	 * @param .name:read_type type:int require:0 default:-1 other: desc:状态：-1全部，0-未读，1-已读
	 * @param .name:keywords type:string require:0 default: other: desc:搜索关键字-主题
	 * @param .name:username type:string require:0 default: other: desc:搜索关键字-客户名
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:uid type:int  require:0  default: other: desc:uid
	 */
	public function getSystemMessageLog(\think\Request $request)
	{
		return app(Logs\SystemMessageLogReader::class)->getSystemMessageLog($request, $this->request);
	}
	/**
	 * @title Api日志列表
	 * @description 接口说明: Api日志列表
	 * @url /admin/log_record/api_log
	 * @method GET
	 * @param .name:keywords type:string require:0 default: other: desc:搜索关键字
	 * @param .name:time type:string require:0 default: other: desc:按时间搜索
	 * @param .name:uid type:string require:0 default: other: desc:按用户搜索,公共接口调列表,与产品内页客户列表那里调用相同
	 * @param .name:page type:int require:0 default:1 other: desc:页码
	 * @param .name:limit type:int require:0 default:1 other: desc:每页条数
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @param name:uid type:int  require:0  default: other: desc:uid
	 */
	public function getApiLog()
	{
		return app(Logs\ApiLogReader::class)->getApiLog($this->request);
	}
	/**
	 * @title 删除日志页面
	 * @description 接口说明: 删除日志页面
	 * @author wyh
	 * @time 2020-12-02
	 * @url /admin/log_record/delete_log_page
	 * @method GET
	 * @param .name:type type:string require:0 default: other: desc:日志类型
	 * @return  count:总数
	 * @return  type:类型
	 */
	public function getDeleteLogPage()
	{
		return app(Logs\CleanupPreview::class)->getDeleteLogPage($this->request);
	}
	/**
	 * @title 删除日志页面(二次确认)
	 * @description 接口说明: 删除日志页面(二次确认)
	 * @author wyh
	 * @time 2020-12-02
	 * @url /admin/log_record/affirm_delete_log_page
	 * @method GET
	 * @param .name:type type:string require:1 default: other: desc:日志类型
	 * @param .name:time type:string require:1 default: other: desc:时间 没选择，就不传此参数
	 */
	public function getAffirmDeleteLogPage()
	{
		return app(Logs\CleanupPreview::class)->getAffirmDeleteLogPage($this->request);
	}
	/**
	 * @title 删除日志
	 * @description 接口说明: 删除日志：确认删除
	 * @author wyh
	 * @time 2020-12-02
	 * @url /admin/log_record/delete_log
	 * @method DELETE
	 * @param .name:type type:string require:1 default: other: desc:日志类型
	 */
	public function deleteLog()
	{
		$param = $this->request->param();
		$type = $param["type"] ?? "";
		if (!in_array($type, array_keys(config("log_type")), true)) {
			return jsonrule(["status" => 400, "msg" => "日志类型错误"]);
		}
		$time = $this->logTimestamp($param["time"] ?? null);
		if (!$time) {
			return jsonrule(["status" => 400, "msg" => "请选择有效的日志删除时间"]);
		}
		$column = $type === "admin_log" ? "logintime" : "create_time";
		$where = [[$column, "<=", $time]];
		$hook_data = ["adminid" => cmf_get_current_admin_id(), "type" => $type];
		hook("before_delete_log", $hook_data);
		switch ($type) {
			case "system_log":
				$count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where("user", "neq", "System")->delete();
				break;
			case "admin_log":
				$count = \App\Support\ThinkDbBridge::name("admin_log")->where($where)->delete();
				break;
			case "email_log":
				$count = \App\Support\ThinkDbBridge::name("email_log")->where($where)->delete();
				break;
			case "sms_log":
				$count = \App\Support\ThinkDbBridge::name("message_log")->where($where)->delete();
				break;
			case "system_message_log":
				$count = \App\Support\ThinkDbBridge::name("system_message")->where($where)->delete();
				break;
			case "cron_system_log":
				$count = \App\Support\ThinkDbBridge::name("activity_log")->where($where)->where("user", "like", "System")->delete();
				break;
			case "api_log":
				$count = \App\Support\ThinkDbBridge::name("api_resource_log")->where($where)->delete();
				break;
			default:
				$count = 0;
				break;
		}
		return jsonrule(["status" => 200, "msg" => lang("DELETE SUCCESS")]);
	}

	/**
	 * @title 客户操作日志
	 * @description 该接口在源系统（ThinkPHP 5.1 版）中即无实现，属于上游死链。
	 *              迁移时保留路由以保证前端调用不 404，此处返回明确提示而非 500。
	 * @method 混合
	 */
	public function getUserLog()
	{
		return jsonrule(["status" => 501, "msg" => "该接口在当前版本中未实现（客户操作日志）"]);
	}


	private function logTimestamp(mixed $value, bool $acceptMilliseconds = false): ?int
	{
		return Logs\LogTimeInput::timestamp($value, $acceptMilliseconds);
	}
	private function invalidLogTime()
	{
		return Logs\LogTimeInput::invalidResponse();
	}
}
