<?php

namespace App\Http\Controllers\Home;


trait TicketWrites
{
	/**
	 * @title 创建工单
	 * @description 创建工单
	 * @param       .name:name type:string require:0 default: other: desc:姓名
	 * @param       .name:email type:string require:0 default: other: desc:邮箱
	 * @param       .name:dptid type:int require:1 default: other: desc:部门id
	 * @param       .name:service type:int require:0 default: other: desc:服务id
	 * @param       .name:priority type:string require:0 default: other: desc:优先级
	 * @param       .name:title type:string require:1 default: other: desc:标题
	 * @param       .name:content type:string require:1 default: other: desc:内容
	 * @param       .name:attachment type:file require:0 default: other: desc:附件
	 * @param       .name:customfield type:array require:0 default: other: desc:自定义字段的值
	 * @param       .name:hostid type:array require:0 default: other: desc:产品ID
	 * @return      .tid:工单号
	 * @return      .c:验证标识
	 * @author huanghao
	 * @url         ticket/create
	 * @method      POST
	 * @time        2019-11-29
	 */
	public function createTicket(\think\Request $request)
	{
		return (new \App\Services\Tickets\Home\TicketMutations($this->lang))->createTicket($request);
	}

	/**
	 * @title 回复工单
	 * @description 回复工单
	 * @param       .name:tid type:string require:1 default: other: desc:工单tid
	 * @param       .name:c type:string require:0 default: other: desc:工单随机字串
	 * @param       .name:name type:string require:0 default: other: desc:姓名
	 * @param       .name:email type:string require:0 default: other: desc:邮箱
	 * @param       .name:content type:string require:0 default: other: desc:内容
	 * @param       .name:attachment type:string require:0 default: other: desc:附件
	 * @author huanghao
	 * @url         ticket/reply
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function replyTicket(\think\Request $request)
	{
		return (new \App\Services\Tickets\Home\TicketMutations($this->lang))->replyTicket($request);
	}

	/**
	 * @title 关闭工单
	 * @description 关闭工单
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:c type:string require:0 default: other: desc:工单标识
	 * @author huanghao
	 * @url         ticket/close
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function closeTicket(\think\Request $request)
	{
		return (new \App\Services\Tickets\Home\TicketMutations($this->lang))->closeTicket($request);
	}

	/**
	 * @title 评价工单回复
	 * @description 评价工单回复
	 * @param       .name:tid type:string require:1 default: other: desc:工单号
	 * @param       .name:rid type:int require:1 default: other: desc:回复id
	 * @param       .name:star type:int require:1 default: other: desc:评价星级
	 * @param       .name:type type:string require:0 default:r other: desc:回复类下r or t字段type
	 * @author huanghao
	 * @url         ticket/evaluate
	 * @method      POST
	 * @time        2019-12-01
	 */
	public function evaluate(\think\Request $request)
	{
		return (new \App\Services\Tickets\Home\TicketMutations($this->lang))->evaluate($request);
	}
}
