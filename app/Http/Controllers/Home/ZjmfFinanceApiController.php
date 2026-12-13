<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\ApiResourceHistory;

/**
 * @title 前台API管理
 * @description 接口说明:前台API管理
 */
class ZjmfFinanceApiController extends CommonController
{
	/**
	 * 时间 2021-05-27
	 * @title 重置秘钥
	 * @desc 重置秘钥
	 * @url /zjmf_finance_api/reset
	 * @method POST
	 * @author wyh
	 */
	public function resetApiPwd()
	{
		if ((int) request()->contactid > 0) {
			return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
		}
		$uid = request()->uid;
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update(["api_password" => aesPasswordEncode(randStrToPass(12, 0))]);
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/**
	 * 时间 2021-05-27
	 * @title 开启/关闭API功能
	 * @desc 开启/关闭API功能
	 * @url /zjmf_finance_api/open
	 * @param  .name:api_open type:int require:1 desc:1开启 0关闭
	 * @method POST
	 * @author wyh
	 */
	public function apiOpen()
	{
		if ((int) request()->contactid > 0) {
			return jsons(["status" => 403, "msg" => "This contact does not have permission for this action"]);
		}
		if (!configuration("allow_resource_api")) {
			return jsons(["status" => 400, "msg" => "暂未开启API功能"]);
		}
		$param = $this->request->param();
		$uid = request()->uid;
		$up = ["api_open" => intval($param["api_open"])];
		if ($param["api_open"] == 1) {
			$up["api_create_time"] = time();
		}
		\App\Support\ThinkDbBridge::name("clients")->where("id", $uid)->update($up);
		if ($param["api_open"] == 1) {
			return jsons(["status" => 200, "msg" => "开启成功"]);
		} else {
			return jsons(["status" => 200, "msg" => "关闭成功"]);
		}
	}
	/**
	 * 时间 2021-05-27
	 * @title API概览
	 * @desc API概览,上游管理下游
	 * @url /zjmf_finance_api/summary
	 * @param  .name:uid type:int require:1 desc:客户ID
	 * @method GET
	 * @author wyh
	 * @return  client:基础数据@
	 * @client api_password:api密钥
	 * @client api_create_time:开通时间
	 * @client agent_count:代理商品数量
	 * @client host_count:API产品数量 总量
	 * @client active_count:API产品数量 已激活
	 * @client api_count:昨日api请求次数
	 * @client ratio:日环比
	 * @client up:1上升，0下降
	 * @client lock_reason:锁定原因
	 * @client api_lock_time:锁定时间
	 * @return form_api:最近7天每天的api请求次数
	 * @return free_products:豁免产品@
	 * @free_products id:
	 * @free_products name:名称
	 * @free_products ontrial:试用数量
	 * @free_products qty:最大购买数量
	 */
	public function summary()
	{
		return (new ApiResourceHistory($this->request))->summary();
	}
	/**
	 * 时间 2021-06-03
	 * @title API日志
	 * @desc API日志
	 * @url /zjmf_finance_api/logs
	 * @method GET
	 * @author wyh
	 * @version v1
	 * @param   .name:uid type:int require:0 desc:客户ID，单个客户日志需要传 default:1
	 * @param   .name:page type:int require:0 desc:页数 default:1
	 * @param   .name:limit type:int require:0 desc:每页条数 default:10
	 * @param   .name:order type:string require:0 desc:排序(id,name,hostname,server_num,api_status) default:id
	 * @param   .name:sort type:string require:0 desc:排序方向(asc,desc) default:asc
	 * @param name:keyword type:int  require:0  default: other: desc:关键字查询
	 * @return  logs:日志@
	 * @list  id:ID
	 * @list  create_time:
	 * @list  description:
	 * @list  description_parts:结构化描述片段
	 * @list  ip:
	 * @list  username:
	 */
	public function apiLog()
	{
		return (new ApiResourceHistory($this->request))->apiLog();
	}
}
