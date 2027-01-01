<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\SystemMessageList;
use App\Support\ContactPermissions;

/**
 * @title 系统消息
 * Class SystemMessage
 * @package app\home\controller
 */
class SystemMessageController extends \cmf\controller\HomeBaseController
{
	/**
	 * @title 获取系统消息列表
	 * @description 接口说明:
	 * @param name:type type:int  require:0  default:0 other: desc:消息类型：0-全部，1-工单消息，2-产品消息，3-站内信，4-活动消息
	 * @param name:page type:int  require:0  default:1 other: desc:页码
	 * @param name:limit type:int  require:0  default:10 other: desc:每页个数
	 * @return list:列表数据@
	 * @list  id:消息id
	 * @list  title:消息标题
	 * @list  content:内容
	 * @list  attachment:附件地址
	 * @list  create_time:创建时间
	 * @list  read_time:阅读时间，未阅读则为0
	 * @return count:总数量
	 * @return unread_count:未阅读统计@
	 * @unread_count id:消息分类id
	 * @unread_count name:消息分类名称
	 * @unread_count unread_num:消息分类-未读数量
	 *
	 * @return total_page:总页码
	 * @url /sys_messgage
	 * @method GET
	 */
	public function getMessageList(\think\Request $request)
	{
		return app(SystemMessageList::class)->read($request);
	}
	/**
	 * @title 系统消息列表-未读
	 * @description 接口说明: 返回上面的未读导航
	 *
	 * @url /sys_messgage_unread
	 * @method GET
	 */
	public function getUnreadList()
	{
		return app(SystemMessageList::class)->unread($this->request);
	}
	/**
	 * @title 阅读消息
	 * @description 接口说明: 可以批量阅读
	 * @param name:ids type:array  require:false  default: other: desc：指定要阅读的消息id，为空则是自己的未读消息【全部阅读】
	 * @param name:type type:string  require:0  default:0 other: desc：消息类型
	 *
	 * @url /read_messgage
	 * @method POST
	 */
	public function readSystemMessage()
	{
		ContactPermissions::require(request(), 'profile');
		$uid = (int) $this->request->uid;
		$param = $this->request->param();
		$ids = (array) ($param["ids"] ?? []);
		$type = $param["type"] ?? 0;
		$user_message_ids = \App\Support\ThinkDbBridge::name("system_message")->where("uid", $uid)->column("id");
		if (empty($user_message_ids)) {
			return jsonrule(["status" => 400, "msg" => "暂无可阅读消息"]);
		}
		if ($ids) {
			foreach ($ids as $item) {
				if (!in_array($item, $user_message_ids)) {
					return jsonrule(["status" => 400, "msg" => "参数错误，只能阅读自己的消息"]);
				}
			}
		}
		$result = \App\Support\ThinkDbBridge::name("system_message")->where("uid", $uid)->where(function (\think\db\Query $query) use($ids, $type) {
			if ($ids) {
				$query->where("id", "in", $ids);
			}
			if ($type) {
				$query->where("type", $type);
			}
		})->update(["read_time" => time()]);
		if ($result === false) {
			return jsonrule(["status" => 400, "msg" => "阅读失败"]);
		} else {
			return jsonrule(["status" => 200, "msg" => "阅读成功"]);
		}
	}
	/**
	 * @title 删除消息
	 * @description 接口说明: 可以批量删除
	 * @param name:ids type:array  require:false  default: other: desc：指定要删除的消息id，为空则是自己的消息【全部删除】
	 * @param name:type type:string  require:0  default:0 other: desc：消息类型
	 *
	 * @url /delete_messgage
	 * @method POST
	 */
	public function deleteSystemMessage()
	{
		ContactPermissions::require(request(), 'profile');
		$uid = (int) $this->request->uid;
		$param = $this->request->param();
		$ids = (array) ($param["ids"] ?? []);
		$type = $param["type"] ?? 0;
		$user_message_ids = \App\Support\ThinkDbBridge::name("system_message")->where("uid", $uid)->column("id");
		if (empty($user_message_ids)) {
			return jsonrule(["status" => 400, "msg" => "暂无可删除消息"]);
		}
		if ($ids) {
			foreach ($ids as $item) {
				if (!in_array($item, $user_message_ids)) {
					return jsonrule(["status" => 400, "msg" => "参数错误，只能删除自己的消息"]);
				}
			}
		}
		$result = \App\Support\ThinkDbBridge::name("system_message")->where("uid", $uid)->where(function (\think\db\Query $query) use($ids, $type) {
			if ($ids) {
				$query->where("id", "in", $ids);
			}
			if ($type) {
				$query->where("type", $type);
			}
		})->update(["delete_time" => time()]);
		if ($result === false) {
			return jsonrule(["status" => 400, "msg" => "删除失败"]);
		} else {
			return jsonrule(["status" => 200, "msg" => "删除成功"]);
		}
	}
}
