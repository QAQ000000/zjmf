<?php

namespace App\Services\Products\Home;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostModuleDetails;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Support\Facades\DB;

final class HostDetails
{
	/**
	 * @title 产品内页数据
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/details
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:产品id
	 * @return host_data:基础数据@
	 * @host_data  ordernum:订单id
	 * @host_data  productid:产品id
	 * @host_data  serverid:服务器id
	 * @host_data  regdate:产品开通时间
	 * @host_data  domain:主机名
	 * @host_data  payment:支付方式
	 * @host_data  firstpaymentamount:首付金额
	 * @host_data  firstpaymentamount_desc:首付金额
	 * @host_data  amount:续费金额
	 * @host_data  amount_desc:续费金额
	 * @host_data  billingcycle:付款周期
	 * @host_data  billingcycle_desc:付款周期
	 * @host_data  nextduedate:到期时间
	 * @host_data  nextinvoicedate:下次帐单时间
	 * @host_data  dedicatedip:独立ip
	 * @host_data  assignedips:附加ip
	 * @host_data  ip_num:IP数量
	 * @host_data  domainstatus:产品状态
	 * @host_data  domainstatus_desc:产品状态
	 * @host_data  username:服务器用户名
	 * @host_data  password:服务器密码
	 * @host_data  suspendreason:暂停原因
	 * @host_data  auto_terminate_end_cycle:是否到期取消
	 * @host_data  auto_terminate_reason:取消原因
	 * @host_data  productname:产品名
	 * @host_data  groupname:产品组名
	 * @host_data  bwusage:当前使用流量
	 * @host_data  bwlimit:当前使用流量上限(0表示不限)
	 * @host_data  os:操作系统
	 * @host_data  port:端口
	 * @host_data  remark:备注
	 * @return config_options:可配置选项@
	 * @config_options  name:配置名
	 * @config_options  sub_name:配置项值
	 * @return custom_field_data:自定义字段@
	 * @custom_field_data  fieldname:字段名
	 * @custom_field_data  value:字段值
	 * @return download_data:可下载数据@
	 * @download_data  id:文件id
	 * @title  id:文件标题
	 * @down_link  id:下载链接
	 * @location  id:文件名
	 * @return module_button:模块按钮@
	 * @module_button  type:default:默认,custom:自定义
	 * @module_button  type:func:函数名
	 * @module_button  type:name:名称
	 * @return module_client_area:模块页面输出
	 * @return dcim.flowpacket:当前产品可购买的流量包@
	 * @dcim.flowpacket  id:流量包ID
	 * @dcim.flowpacket  name:流量包名称
	 * @dcim.flowpacket  price:价格
	 * @dcim.flowpacket  sale_times:销售次数
	 * @dcim.flowpacket  stock:库存(0不限)
	 * @return dcim.auth:服务器各种操作权限控制(on有权限off没权限)
	 * @return dcim.area_code:区域代码
	 * @return dcim.area_name:区域名称
	 * @return dcim.os_group:操作系统分组@
	 * @dcim.os_group  id:分组ID
	 * @dcim.os_group  name:分组名称
	 * @dcim.os_group  svg:分组svg号
	 * @return dcim.os:操作系统数据@
	 * @dcim.os  id:操作系统ID
	 * @dcim.os  name:操作系统名称
	 * @dcim.os  ostype:操作系统类型(1windows0linux)
	 * @dcim.os  os_name:操作系统真实名称(用来判断具体的版本和操作系统)
	 * @dcim.os  group_id:所属分组ID
	 * @return  flow_packet_use_list:流量包使用情况@
	 * @flow_packet_use_list  name:流量包名称
	 * @flow_packet_use_list  capacity:流量包大小
	 * @flow_packet_use_list  price:价格
	 * @flow_packet_use_list  pay_time:支付时间
	 * @flow_packet_use_list  used:已用流量
	 * @flow_packet_use_list  used:已用流量
	 * @return  host_cancel: 取消请求数据,空对象
	 */
	public function getDetails(\think\Request $request)
	{
		$uid = (int) $request->uid;
		$host_id = ClientHostDetails::positiveId($request->host_id);
		$details = new ClientHostDetails();
		$host_data = $details->find(request(), $host_id, ClientHostDetails::DETAILS);
		if (!$host_data) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$returndata = [];
		$domainstatus_config = config("domainstatus");
		$currency = getUserCurrency($uid);
		$host_data = $details->display($host_data, $currency, $domainstatus_config);
		$returndata["host_data"] = $host_data;
		$productid = $host_data["productid"];
		$domainstatus = $host_data["domainstatus"];
		$returndata["server_data"] = "";
		$modules = new ClientHostModuleDetails();
		$returndata += $modules->basic($host_id);
		$returndata["currency"] = $currency;
		$configuration = $details->configuration($host_data, $host_id, $currency);
		$returndata["config_options"] = $configuration["options"];
		$returndata["custom_field_data"] = $details->customFields($productid, $host_id);
		$returndata["download_data"] = $details->downloads($productid, $domainstatus, false);
		$returndata["dcim"]["flowpacket"] = [];
		$returndata["dcim"]["flow_packet_use_list"] = [];
		if ($host_data["bwlimit"] > 0) {
			$flowpacket = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->field("id,name,capacity,price,sale_times,stock")->where("status", 1)->whereRaw("FIND_IN_SET('{$host_data["productid"]}', allow_products)")->select()->toArray();
			if (!empty($flowpacket)) {
				foreach ($flowpacket as $k => $v) {
					$flowpacket[$k]["leave"] = 1;
					if ($v["stock"] > 0 && $v["sale_times"] >= $v["stock"]) {
						$flowpacket[$k]["leave"] = 0;
					}
					unset($flowpacket[$k]["sale_times"]);
					unset($flowpacket[$k]["stock"]);
				}
				$returndata["dcim"]["flowpacket"] = $flowpacket;
			}
		}
		if ($host_data["bwlimit"] > 0) {
			if ($host_data["type"] == "dcim") {
				if ($host_data["api_type"] == "whmcs") {
					$returndata["host_data"]["show_traffic_usage"] = false;
				} else {
					$returndata["host_data"]["show_traffic_usage"] = $host_data["config_option1"] != "bms";
				}
			} elseif ($host_data["type"] == "dcimcloud") {
				$returndata["host_data"]["show_traffic_usage"] = true;
			} else {
				$returndata["host_data"]["show_traffic_usage"] = $modules->showsUsage($host_id);
			}
		} else {
			$returndata["host_data"]["show_traffic_usage"] = false;
		}
		if ($host_data["type"] == "dcim" && $host_data["config_option1"] != "bms") {
			$server = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("b.*")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.id", $host_data["serverid"])->find();
			$returndata["dcim"]["auth"] = ClientHostDetails::decodeOptionalArray($server["auth"] ?? "");
			if ($host_data["bwlimit"] > 0) {
				$returndata["dcim"]["flow_packet_use_list"] = get_dcim_traffic_usage_table($host_id, $uid, $server["bill_type"] ?? "", $host_data["bwusage"], $host_data["bwlimit"]);
			}
			$os = ClientHostDetails::decodeOptionalArray($server["os"] ?? "");
			$os["group"] = is_array($os["group"] ?? null) ? array_filter($os["group"], "is_array") : [];
			$os["os"] = is_array($os["os"] ?? null) ? array_filter($os["os"], "is_array") : [];
			$returndata["dcim"]["os_group"] = $os["group"];
			$returndata["dcim"]["os"] = $os["os"];
			$returndata["dcim"]["area_code"] = "";
			$returndata["dcim"]["area_name"] = "";
			if (!empty($host_data["dcim_area"])) {
				$area = ClientHostDetails::decodeOptionalArray($server["area"] ?? "");
				foreach ($area as $v) {
					if (is_array($v) && ($v["id"] ?? null) == $host_data["dcim_area"]) {
						$returndata["dcim"]["area_code"] = $v["area"] ?? "";
						$returndata["dcim"]["area_name"] = $v["name"] ?? "";
						break;
					}
				}
			} else {
				$returndata["dcim"]["area_code"] = "";
				$returndata["dcim"]["area_name"] = "";
			}
			$os_info = get_dcim_os_info($host_data["dcim_os"], $os["os"], $os["group"]);
			$returndata["host_data"]["os_ostype"] = $os_info["ostype"] ?? "";
			$returndata["host_data"]["os_osname"] = $os_info["os_name"] ?? "";
			$returndata["host_data"]["disk_num"] = 1;
			$returndata["dcim"]["svg"] = $os_info["svg"];
		} else {
			if ($host_data["bwlimit"] > 0) {
				$returndata["dcim"]["flow_packet_use_list"] = get_dcim_traffic_usage_table($host_id, $uid, "", $host_data["bwusage"], $host_data["bwlimit"]);
			}
		}
		if ($host_data["type"] == "cloud" || $host_data["type"] == "dcimcloud") {
			$os_config_option_id = ConfigOptions::osOptionId($host_data["productid"]);
			$sub = ConfigOptions::visibleOsOptions($os_config_option_id);
			$cloud_os = [];
			$cloud_os_group = [];
			foreach ($sub as $v) {
				$label = explode("|", $v["option_name"])[1] ?? null;
				if (str_contains((string) $label, "^")) {
					$arr2 = explode("^", $label);
					if (empty($arr2[0]) || empty($arr2[1])) {
						continue;
					}
					if (!in_array($arr2[0], $cloud_os_group)) {
						$cloud_os_group[] = $arr2[0];
					}
					$cloud_os[] = ["id" => $v["id"], "name" => $arr2[1], "group" => $arr2[0]];
				} else {
					$cloud_os[] = ["id" => $v["id"], "name" => $label];
				}
			}
			if (!empty($cloud_os_group)) {
				foreach ($cloud_os_group as $k => $v) {
					$cloud_os_group[$k] = ["id" => $v, "name" => $v];
				}
				foreach ($cloud_os as $k => $v) {
					if (empty($v["group"])) {
						unset($cloud_os[$k]);
					}
				}
				$cloud_os = array_values($cloud_os);
			}
			$returndata["cloud_os"] = $cloud_os;
			$returndata["cloud_os_group"] = $cloud_os_group;
			if (empty($returndata["host_data"]["username"])) {
				$returndata["host_data"]["username"] = $details->defaultUsername($host_id, $os_config_option_id, $configuration["selections"]);
			}
		}
		$host_cancel = \App\Support\ThinkDbBridge::name("cancel_requests")->field("type,reason")->where("relid", $host_id)->find();
		$returndata["host_cancel"] = $host_cancel ?? [];
		if (!ClientHostDetails::stillOwned($host_id, $uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 产品内页数据
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/product
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:产品id
	 * @return host_data:基础数据@
	 * @host_data  ordernum:订单id
	 * @host_data  productid:产品id
	 * @host_data  serverid:服务器id
	 * @host_data  regdate:产品开通时间
	 * @host_data  domain:主机名
	 * @host_data  payment:支付方式
	 * @host_data  firstpaymentamount:首付金额
	 * @host_data  firstpaymentamount_desc:首付金额
	 * @host_data  amount:续费金额
	 * @host_data  amount_desc:续费金额
	 * @host_data  billingcycle:付款周期
	 * @host_data  billingcycle_desc:付款周期
	 * @host_data  nextduedate:到期时间
	 * @host_data  nextinvoicedate:下次帐单时间
	 * @host_data  dedicatedip:独立ip
	 * @host_data  assignedips:附加ip
	 * @host_data  ip_num:IP数量
	 * @host_data  domainstatus:产品状态
	 * @host_data  domainstatus_desc:产品状态
	 * @host_data  username:服务器用户名
	 * @host_data  password:服务器密码
	 * @host_data  suspendreason:暂停原因
	 * @host_data  auto_terminate_end_cycle:是否到期取消
	 * @host_data  auto_terminate_reason:取消原因
	 * @host_data  productname:产品名
	 * @host_data  groupname:产品组名
	 * @host_data  bwusage:当前使用流量
	 * @host_data  bwlimit:当前使用流量上限(0表示不限)
	 * @host_data  os:操作系统
	 * @host_data  port:端口
	 * @host_data  remark:备注
	 * @host_data  allow_upgrade_config:是否输出“升级配置项”按钮：1是
	 * @host_data  allow_upgrade_product:是否输出“升级产品”按钮：1是
	 * @host_data  show_traffic_usage:是否显示用量图
	 * @return config_options:可配置选项@
	 * @config_options  name:配置名
	 * @config_options  sub_name:配置项值
	 * @return module_button:模块按钮@
	 * @module_button  type:default:默认,custom:自定义
	 * @module_button  type:func:函数名
	 * @module_button  type:name:名称
	 */
	public function getProduct(\think\Request $request)
	{
		$uid = (int) $request->uid;
		$host_id = ClientHostDetails::positiveId($request->host_id);
		if (!$host_id || !ClientHostDetails::canView(request())) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$query = \App\Support\ThinkDbBridge::name("host")->field("h.orderid,h.id as host_id,h.uid,h.initiative_renew,h.productid,h.serverid,h.regdate,h.domain,h.payment,p.groupid,h.promoid,
                h.firstpaymentamount,h.amount,h.billingcycle,h.nextduedate,h.nextinvoicedate,
                h.dedicatedip,h.assignedips,h.domainstatus,h.username,h.password,h.suspendreason,p.id as pid,
                h.bwusage,h.bwlimit,h.os,h.remark,h.dcimid,h.dcim_area,h.dcim_os,h.port,p.name as productname,p.pay_method as payment_type,p.config_options_upgrade,p.upstream_price_type,p.upstream_price_value,g.name as groupname,o.ordernum")->alias("h")->leftJoin("products p", "p.id=h.productid")->leftJoin("product_groups g", "g.id=p.gid")->leftJoin("orders o", "o.id=h.orderid")->where("h.id", $host_id)->where("h.uid", $uid);
		$host_data = HostUpstreamBinding::project($query, 'h', 'p', ['type', 'api_type', 'zjmf_api_id', 'upper_reaches_id'])->find();
		if (!$host_data) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$grou = \App\Support\ThinkDbBridge::name("nav_group")->where("id", $host_data["groupid"])->find();
		$host_data["group"] = $grou;
		$domainstatus_config = config("domainstatus");
		$currency = getUserCurrency($uid);
		$details = new ClientHostDetails();
		$host_data = $details->display($host_data, $currency, $domainstatus_config);
		$returndata["host_data"] = $host_data;
		$configuration = $details->configuration($host_data, $host_id, $currency);
		$returndata["config_options"] = $configuration["options"];
		$returndata["custom_field_data"] = $details->customFields($host_data["productid"], $host_id);
		$upstream_data = [];
		if (in_array($host_data["api_type"], ["zjmf_api", "resource"], true)) {
			if ($host_data["api_type"] === "zjmf_api") {
				$returndata["host_data"]["serverid"] = $host_data["zjmf_api_id"];
			}
			$upstream_data = $host_data["api_type"] === "zjmf_api"
				? HostHeaderUpstream::zjmf($host_data)
				: HostHeaderUpstream::resource($host_data);
			if (!ClientHostDetails::stillOwned($host_id, $uid)) {
				return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
			$returndata["dcim"]["flowpacket"] = HostHeaderUpstream::arraySection($upstream_data["dcim"]["flowpacket"] ?? null);
			$returndata["host_data"] = array_replace($returndata["host_data"], HostHeaderUpstream::usage($upstream_data["host_data"] ?? []));
		} elseif ($host_data["api_type"] == "manual") {
			$upper_reaches = \App\Support\ThinkDbBridge::name("zjmf_finance_api")->where("id", $host_data["upper_reaches_id"])->find();
			$returndata["manual"] = ["id" => $host_data["upper_reaches_id"], "name" => $upper_reaches["name"]];
			$upper_reaches_res = \App\Support\ThinkDbBridge::name("upper_reaches_res")->where("hid", $host_id)->find();
			$returndata["host_data"]["upper_reaches_res"] = $upper_reaches_res["id"] ?? "";
			$returndata["host_data"]["upper_reaches_control_mode"] = $upper_reaches_res["control_mode"] ?? "";
		}
		$os_config_option_id = ConfigOptions::osOptionId($host_data["productid"]);
		$returndata["host_data"]["os_config_option_id"] = $os_config_option_id;
		if (empty($returndata["host_data"]["username"])) {
			$returndata["host_data"]["username"] = $details->defaultUsername($host_id, $os_config_option_id, $configuration["selections"]);
		}
		$userinfo = \App\Support\ClientRequestRecord::project((int) $uid, "second_verify");
		$returndata["second"]["second_verify"] = $userinfo["second_verify"];
		$returndata["second"]["allow_second_verify"] = intval(configuration("second_verify_home"));
		$returndata["second"]["second_verify_action_home"] = explode(",", configuration("second_verify_action_home"));
		if (!ClientHostDetails::stillOwned($host_id, $uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 产品内页下载数据
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/down
	 * @method GET
	 * @param .name:productid type:int require:1 default: other: desc:产品id
	 * @param .name:domainstatus type:int require:1 default: other: desc:主机状态
	 * @return download_data:基础数据@
	 */
	public function getDown(\think\Request $request)
	{
		$productid = $request->productid;
		$domainstatus = $request->domainstatus;
		if (empty($productid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$download_data = [];
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->field("d.*")->alias("d")->leftJoin("product_downloads p", "p.download_id=d.id")->where("p.product_id", $productid)->select()->toArray();
		foreach ($download_data as $key => $val) {
			if ($val["productdownload"] == 1 && !in_array($domainstatus, ["Active"])) {
				unset($download_data[$key]);
				continue;
			}
			$download_data[$key]["down_link"] = "download/product_file?id=" . $val["id"];
		}
		$returndata["download_data"] = $download_data;
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 产品内页取消原因
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/cancel
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:主机id
	 * @return download_data:基础数据@
	 */
	public function getCancel(\think\Request $request)
	{
		$host_id = (int) $request->host_id;
		$host = DB::table("host")->where("id", $host_id)->where("uid", $request->uid);
		if (!$host_id || !$host->exists()) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$cancelist = app(\App\Support\SiteDataCache::class)->remember("cancel_reasons", static fn () => \App\Support\ThinkDbBridge::name("cancel_reason")->field("reason")->select()->toArray());
		$returndata["cancelist"] = $cancelist;
		$host_cancel = DB::table("cancel_requests")->whereIn("relid", $host->select("id"))->where("delete_time", 0)->first(["type", "reason"]);
		$returndata["host_cancel"] = (array) $host_cancel;
		return jsons(["status" => 200, "data" => $returndata]);
	}
}
