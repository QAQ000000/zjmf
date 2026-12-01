<?php

namespace App\Http\Controllers\Home;

use App\Support\ClientRequestRecord;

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
		$uid = $this->request->uid;
		$data = [];
		$client_currency = getUserCurrency($uid);
		$suffix = $client_currency["suffix"];
		$client = ClientRequestRecord::project((int) $uid, "username,phonenumber,credit,marketing_emails_opt_in");
		$client["credit"] = $client["credit"] . $suffix;
		$data["client"] = $client;
		$ticket_count = \App\Support\ThinkDbBridge::name("ticket")->where("uid", $uid)->where("status", ["<>", 1], ["<>", 4])->count();
		$data["ticket_count"] = $ticket_count;
		$order_count = \App\Support\ThinkDbBridge::name("invoices")->where("uid", $uid)->where("delete_time", 0)->where("is_delete", 0)->where("status", "Unpaid")->where("type", "<>", "recharge")->where("type", "<>", "renew")->count();
		$data["order_count"] = $order_count;
		$data["host"] = \App\Support\ThinkDbBridge::name("host")->where("domainstatus", "<>", "Cancelled")->where("uid", $uid)->count();
		$this_month_start = strtotime(date("Y-m-01"));
		$this_month_end = strtotime("+1 month -1 seconds", $this_month_start);
		$inTotal = \App\Support\ThinkDbBridge::name("accounts")->whereBetweenTime("create_time", $this_month_start, $this_month_end)->where("uid", $uid)->sum("amount_in");
		$data["intotal"] = number_format(round($inTotal, 2), 2) . $suffix;
		$invoices_unpaid = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Unpaid")->where("uid", $uid)->where("delete_time", 0)->where("is_delete", 0)->where("type", "<>", "recharge")->whereBetweenTime("create_time", $this_month_start, $this_month_end)->sum("total");
		$data["invoice_unpaid"] = bcsub($invoices_unpaid, 0, 2) . $suffix;
		if (!!configuration("addfunds_enabled")) {
			$data["allow_recharge"] = 1;
		} else {
			$data["allow_recharge"] = 0;
		}
		$datan = [];
		$pid = \App\Support\ThinkDbBridge::name("host")->where("uid", $uid)->whereIn("domainstatus", ["Active", "Verifiy_Active", "Issue_Active"])->column("productid");
		$p_nav = (new \app\common\logic\Menu())->getOneNavs("client", null);
		if ($pid) {
			foreach ($p_nav as $key => $val) {
				if ($val["nav_type"] == 2) {
					$relid = explode(",", $val["relid"]);
					$count = array_filter($pid, function ($v) use($relid) {
						return in_array($v, $relid);
					});
					if (count($count) == 0) {
						continue;
					}
					if ($val["lang"]) {
						$_lang = json_decode($val["lang"], true);
						$lang = get_lang("all");
						$language = load_lang($lang);
						$val["name"] = $_lang[$language] ?? $val["name"];
					}
					$datan[] = ["groupname" => $val["name"], "id" => $val["id"], "count" => count($count), "type" => ""];
				}
			}
		}
		$data["host_nav"] = $datan;
		$where[] = ["nt.parent_id", "=", 1];
		$news_menu = \App\Support\ThinkDbBridge::name("news_type")->alias("nt")->join("news_menu nm", "nm.parent_id=nt.id")->order("push_time", "DESC")->where($where)->where("nm.hidden", 0)->where("nt.hidden", 0)->limit(10)->select()->toArray();
		$data["news"] = $news_menu;
		return jsons(["status" => 200, "msg" => lang("SUCCESS MESSAGE"), "data" => $data]);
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
