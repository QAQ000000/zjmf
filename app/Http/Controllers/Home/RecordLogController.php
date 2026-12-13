<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\ClientRecordHistory;

/**
 * @title 前台日志（所有日志接口）
 * @description 接口说明:包括所有前台的日志列表,展示给客户看的日志！
 */
class RecordLogController extends CommonController
{
	/**
	 * @title 操作日志
	 * @description 接口说明:系统日志
	 * @author wyh
	 * @url user_logs
	 * @method GET
	 * @time 2020-05-18
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页条数
	 * @param name:keywords type:int  require:0  default: other: desc:关键字
	 * @param name:orderby type:string  require:0  default:id other: desc:排序字段
	 * @param name:sorting type:string  require:0  default:asc other: desc:desc/asc，顺序或倒叙
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  description:描述
	 * @log_list  user:用户
	 * @log_list  ipaddr:ip地址
	 * @return count:数量
	 */
	public function getUserLogs(\think\Request $request)
	{
		return app(ClientRecordHistory::class)->getUserLogs($request);
	}
	/**
	 * @title 操作主机日志
	 * @description 接口说明:系统主机日志
	 * @author wyh
	 * @url user_logdcims
	 * @method GET
	 * @time 2020-05-18
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:1 other: desc:每页条数
	 * @param name:keywords type:string  require:0  default: other: desc:通过关键字查询
	 * @return log_list:日志数据@
	 * @log_list  create_time:时间
	 * @log_list  description:描述
	 * @log_list  user:用户
	 * @log_list  ipaddr:ip地址
	 * @return count:数量
	 */
	public function getUserLogDcs(\think\Request $request)
	{
		return app(ClientRecordHistory::class)->getUserLogDcs($request);
	}
}
