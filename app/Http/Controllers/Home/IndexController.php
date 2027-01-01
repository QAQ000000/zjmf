<?php

namespace App\Http\Controllers\Home;

use App\Services\Clients\Home\ClientDashboard;
use App\Support\ContactPermissions;

/**
 * @title 前台首页
 */
class IndexController extends CommonController
{
	const SHOW_PRODUCT_TAB_NUM = 6;
	/**
	 * @title 前台首页
	 * @author wyh
	 * @url index
	 * @method GET
	 * @return  client:客户信息@
	 * @client  username:用户名
	 * @client  phonenumber:手机号
	 * @client  credit:余额
	 * @return  ticket_count:待处理工单
	 * @return  order_count:待支付订单
	 * @return  over_due:即将过期
	 * @return  intotal:用户消费
	 * @return  invoice_unpaid：本月待支付
	 * @return  news:公告通知
	 * @return  allow_recharge:是否允许充值，1允许，充值按钮可用，0不允许，充值按钮不可用
	 */
	public function index()
	{
		return app(ClientDashboard::class)->read($this->request);
	}
	/**
	 * @title 销售列表
	 * @description 接口说明:销售列表
	 * @return data:销售列表@
	 * @list  id:销售id
	 * @list  user_nickname:销售昵称
	 * @author liyongjun
	 * @url sale_list
	 * @method GET
	 */
	public function SaleList(\think\Request $request)
	{
		$data = \App\Support\ThinkDbBridge::name("user")->where([["is_sale", "=", 1], ["sale_is_use", "=", 1]])->field("id,user_nickname")->select()->toArray();
		return jsons(["status" => 200, "data" => $data]);
	}
	/**
	 * @title 已开通列表
	 * @description 接口说明:已开通列表
	 * @return data:销售列表@
	 * @list  id:销售id
	 * @list  user_nickname:销售昵称
	 * @author lgd
	 * @url create_list
	 * @method GET
	 */
	public function createList(\think\Request $request)
	{
		ContactPermissions::require($request->laravelRequest(), 'products');
		$uid = $this->request->uid;
		$data = \App\Support\ThinkDbBridge::name("nav_group")->field("*")->order("order", "asc")->select()->toArray();
		foreach ($data as $key => $value) {
			$host = \App\Support\ThinkDbBridge::name("host")->alias("h")->join("products p", "p.id=h.productid")->where("p.groupid", $value["id"])->where("h.domainstatus", "eq", "Active")->where("h.uid", $uid)->count();
			$data[$key]["count"] = $host;
			if ($value["groupname"] == "云服务器") {
				$data[$key]["type"] = "clound";
			} elseif ($value["groupname"] == "独立服务器") {
				$data[$key]["type"] = "server";
			} else {
				$data[$key]["type"] = "other";
			}
		}
		return jsons(["status" => 200, "data" => $data]);
	}
	/**
	 * @title 头部底部
	 * @description 接口说明:头部底部
	 * @author 萧十一郎
	 * @url /config_general/header
	 * @method GET
	 * @return header:头部
	 * @return footer:底部
	 */
	public function getHeader()
	{
		$config_files = ["header", "footer"];
		$config_data = \App\Support\ThinkDbBridge::name("configuration")->whereIn("setting", $config_files)->select()->toArray();
		$returndata = [];
		$config_value = [];
		foreach ($config_files as $key => $val) {
			if ($val == "per_page_limit") {
				$config_value[$val] = "50";
			} else {
				$config_value[$val] = "";
			}
		}
		foreach ($config_data as $key => $val) {
			if ($val["setting"] == "header" || $val["setting"] == "footer") {
				$config_value[$val["setting"]] = htmlspecialchars_decode($val["value"]);
			} else {
				$config_value[$val["setting"]] = $val["value"];
			}
		}
		$returndata["config_value"] = $config_value;
		$res = [];
		return jsonrule(["status" => 200, "data" => $returndata]);
	}
	/**
	 * @title 友情链接
	 * @description 接口说明:获取友情链接
	 * @author x
	 * @url config_general/friendlyLinks
	 * @method GET
	 * @return array
	 */
	public function getFriendlyLinks()
	{
		$config_data = \App\Support\ThinkDbBridge::name("friendly_links")->where("is_open", 1)->order("create_time", "DESC")->select()->toArray();
		return jsonrule(["status" => 200, "data" => $config_data]);
	}
}
