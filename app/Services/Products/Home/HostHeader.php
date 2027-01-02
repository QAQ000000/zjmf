<?php

namespace App\Services\Products\Home;

use App\Services\Upgrades\Home\ConfigurationWorkflow;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ClientHostModuleDetails;
use App\Services\Logic\HostHeaderUpstream;
use Illuminate\Support\Facades\DB;

final class HostHeader
{
	public function __construct(private readonly ?\think\Request $request)
	{
	}

	/**
	 * @title 产品内页数据
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/header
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
	 * @return module_client_area:模块页面输出@
	 * @module_client_area  key:键值用于获取内容
	 * @module_client_area  name:名称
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
	 * @flow_packet_use_list  leave:剩余流量
	 * @return  cloud_os:云操作系统@
	 * @cloud_os  id:操作系统ID
	 * @cloud_os  name:名称
	 * @cloud_os  group:分组id
	 * @return  cloud_os_group:云操作系统分组@
	 * @cloud_os_group  id:分组id
	 * @cloud_os_group  name:分组名称
	 * @return  system_config.company_name:系统公司名
	 * @return  dcimcloud.nat_acl:远程地址
	 * @return  dcimcloud.nat_web:建站解析
	 * @return  module_power_status:是否请求电源状态
	 */
	public function getHeader(\think\Request $request)
	{
		$uid = (int) $request->uid;
		$host_id = ClientHostDetails::positiveId($request->host_id);
		$details = new ClientHostDetails();
		$host_data = $details->find(request(), $host_id, ClientHostDetails::HEADER);
		if (!$host_data) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$finish = static function (array $data) use ($request, $host_id, $uid) {
			if (!ClientHostDetails::stillOwned($host_id, $uid)) {
				return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
			}
			if ($request->source == "API") {
				$desc = "客户User ID:{$uid}在" . date("Y-m-d H:i:s") . "调取host/header接口,获取已购买产品信息";
				apiResourceLog($uid, $desc);
			}
			return jsons(["status" => 200, "data" => $data]);
		};
		$returndata = ["upstream_info_available" => $this->supportsUpstreamInfo($host_data)];
		$host_data["group"] = $details->navigationGroup($host_data["groupid"]);
		$host = ClientHostDetails::renewalHost($host_id, $uid);
		if (!$host) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		if ($host["billingcycle"] != "onetime" && $host["billingcycle"] != "free" && $host["billingcycle"] != "hour" && $host["billingcycle"] != "day") {
			if ($host["nextduedate"] - $host["regdate"] < 3600) {
				if ($host["status"] == "Cancelled") {
					$host["status"] = "Paid";
				} else {
					$host["status"] = "Unpaid";
				}
			} else {
				$host["status"] = "Paid";
			}
		}
		$host_data["status"] = $host["status"];
		$host_data["invoice_id"] = $host["id"];
		$host_data["password_rule"] = json_decode((string) ($host_data["password_rule"] ?? ""), true);
		if ($host_data["type"] == "ssl") {
			$domainstatus_config = config("sslDomainStatus");
			$this->setSslConfig($host_data);
		} else {
			$domainstatus_config = config("domainstatus");
		}
		$currency = getUserCurrency($uid);
		$hasProductUpgrades = $details->hasProductUpgrades($host_data["productid"]);
		if ($host_data["domainstatus"] === "Active" && $host_data["config_options_upgrade"]) {
			$upgradeConfig = (new ConfigurationWorkflow($request->withInput(["hid" => $host_id])))->index();
			if ($upgradeConfig instanceof \Illuminate\Http\JsonResponse) {
				$upgradeConfig = $upgradeConfig->getData(true);
			} elseif (is_string($upgradeConfig)) {
				$upgradeConfig = json_decode($upgradeConfig, true);
			}
			if (!empty($upgradeConfig["data"]["host_config_options"]) || !empty($upgradeConfig["data"]["host"])) {
				$host_data["allow_upgrade_config"] = 1;
			} else {
				$host_data["allow_upgrade_config"] = 0;
			}
		} else {
			$host_data["allow_upgrade_config"] = 0;
		}
		$host_data["allow_upgrade_product"] = (int) ($host_data["domainstatus"] === "Active" && $hasProductUpgrades);
		$host_data = $details->displayHome($host_data, $currency, $domainstatus_config);
		$host_data["ocreate_time"] = date("Y-m-d", $host_data["ocreate_time"]);
		$returndata["host_data"] = $host_data;
		$productid = $host_data["productid"];
		$domainstatus = $host_data["domainstatus"];
		$returndata["server_data"] = "";
		$custom_field_data = $details->customFields($productid, $host_id, true);
		$reinstall_random_port = $reinstall_format_data_disk = false;
		foreach ($custom_field_data as $field) {
			if (in_array($field["fieldname"], ["port", "端口"], true)) {
				$reinstall_random_port = true;
			}
			if (in_array($field["fieldname"], ["format_data_disk", "格式化数据盘"], true)) {
				$reinstall_format_data_disk = true;
			}
		}
		$returndata["custom_field_data"] = $custom_field_data;
		$returndata["module_button"] = ["control" => [], "console" => []];
		$returndata["module_client_area"] = [];
		$returndata["module_chart"] = [];
		$returndata["module_client_main_area"] = [];
		$returndata["module_power_status"] = false;
		$returndata["reinstall_random_port"] = false;
		$returndata["reinstall_format_data_disk"] = false;
		$modules = new ClientHostModuleDetails();
		$upstream_data = [];
		if ($host_data["type"] != "ssl") {
			if (in_array($host_data["api_type"], ["zjmf_api", "resource"], true)) {
				$zjmf = $host_data["api_type"] == "zjmf_api";
				$nat = $zjmf && (bool) $request->nat;
				if ($zjmf) {
					$returndata["host_data"]["serverid"] = $host_data["zjmf_api_id"];
					$upstream_data = HostHeaderUpstream::zjmf($host_data, $nat);
				} else {
					$upstream_data = HostHeaderUpstream::resource($host_data);
				}
				if (!ClientHostDetails::stillOwned($host_id, $uid)) {
					return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
				}
				if (!$host_data["dedicatedip"]) {
					$returndata["host_data"] = array_replace(
						$returndata["host_data"],
						HostHeaderUpstream::backfill(
							(int) $host_id, (int) $uid, (int) $host_data["dcimid"], $upstream_data["host_data"] ?? []
						)
					);
				}
				if ($zjmf || $upstream_data !== []) {
					$returndata = array_replace($returndata, HostHeaderUpstream::moduleSections($upstream_data, $zjmf, $host_data));
				}
				if ($nat) {
					return $finish($returndata);
				}
			} elseif ($host_data["api_type"] == "manual") {
				$returndata = $modules->manual($returndata, $host_id, $host_data);
			} elseif ($host_data["api_type"] == "whmcs") {
				$dcimid = DB::table("customfieldsvalues as v")->leftJoin("customfields as f", "v.fieldid", "=", "f.id")
					->where("v.relid", $host_id)->where("f.type", "product")->where("f.relid", $host_data["pid"])
					->where("f.fieldname", "hostid")->value("v.value");
				$returndata["host_data"]["dcimid"] = $dcimid;
			} elseif ($host_data["api_type"] != "resource") {
				$returndata = array_replace($returndata, $modules->activeLocal($host_id, $host_data, $request->nat || !$request->tplcloud));
				if ($host_data["domainstatus"] === "Active" && $host_data["type"] === "dcimcloud") {
					$returndata["reinstall_random_port"] = $reinstall_random_port;
					$returndata["reinstall_format_data_disk"] = $reinstall_format_data_disk;
					if ($request->nat) {
						return $finish($returndata);
					}
				}
			}
		}
		if ($host_data["api_type"] == "zjmf_api" || $host_data["api_type"] == "resource") {
			$returndata["host_data"]["show_traffic_usage"] = (bool) ($upstream_data["host_data"]["show_traffic_usage"] ?? false);
		} else {
			if ($host_data["api_type"] == "manual") {
				$returndata["host_data"]["show_traffic_usage"] = false;
			} else {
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
						$returndata["host_data"]["show_traffic_usage"] = $host_data["api_type"] !== "whmcs" && $modules->showsUsage($host_id);
					}
				} else {
					$returndata["host_data"]["show_traffic_usage"] = false;
				}
			}
		}
		$returndata["currency"] = $currency;
		$system_button = [];
		if ($hasProductUpgrades) {
			$system_button["upgrade"] = ["name" => lang("UPGRADE_DOWNGRADE"), "func" => "upgrade"];
			if ($domainstatus == "Active") {
				$system_button["upgrade"]["disabled"] = false;
			} else {
				$system_button["upgrade"]["disabled"] = true;
			}
		}
		if ($host_data["config_options_upgrade"] == 1) {
			$system_button["upgrade_option"] = ["name" => lang("UPGRADE_DOWNGRADE_OPTIONS"), "func" => "upgrade_option"];
			if ($domainstatus == "Active") {
				$system_button["upgrade_option"]["disabled"] = false;
			} else {
				$system_button["upgrade_option"]["disabled"] = true;
			}
		}
		if ($domainstatus == "Active" && $host_data["payment_type"] == "prepayment" && !in_array($host_data["billingcycle"], ["ontrial", "hour", "day"])) {
			$system_button["product_transfer"] = ["name" => lang("PRODUCT_TRANSFER"), "func" => "product_transfer", "disabled" => false];
		}
		if (in_array($domainstatus, ["Active", "Suspended"])) {
			if ($host_data["payment_type"] == "prepayment" && !in_array($host_data["billingcycle"], ["onetime", "free", "hour", "day"])) {
				$system_button["renew_cycle"] = ["name" => lang("RENEW"), "func" => "renew_cycle", "disabled" => false];
			} else {
				if ($host_data["payment_type"] == "postpaid" || in_array($host_data["billingcycle"], ["hour", "day"])) {
					$system_button["pay_cycle"] = ["name" => lang("PAYMENT_CURRENT_PERIOD"), "func" => "pay_cycle", "disabled" => false];
				}
			}
		}
		if (in_array($domainstatus, ["Pending", "Active", "Suspended"])) {
			$system_button["request_cancel"] = ["name" => lang("UPGRADE_DOWNGRADE_OPTIONS"), "func" => "request_cancel", "disabled" => false];
		}
		$configuration = $details->configuration($host_data, $host_id, $currency);
		$returndata["config_options"] = $configuration["options"];
		$returndata["download_data"] = $details->downloads($productid, $domainstatus, true);
		$returndata["dcim"]["flowpacket"] = [];
		$returndata["dcim"]["flow_packet_use_list"] = [];
		if ($host_data["api_type"] == "zjmf_api") {
			$upstream_host = $upstream_data["host_data"] ?? [];
			$upstream_dcim = $upstream_data["dcim"] ?? [];
			$returndata["dcim"]["flowpacket"] = HostHeaderUpstream::flowPackets($upstream_dcim["flowpacket"] ?? null, $host_data);
			$returndata["host_data"] = array_replace($returndata["host_data"], HostHeaderUpstream::usage($upstream_host));
			$returndata["dcim"]["flow_packet_use_list"] = HostHeaderUpstream::arraySection($upstream_dcim["flow_packet_use_list"] ?? null);
			if ($host_data["type"] == "dcim" && $host_data["config_option1"] != "bms") {
				$returndata["dcim"]["auth"] = is_array($upstream_dcim["auth"] ?? null) ? $upstream_dcim["auth"] : ["bmc" => "off", "crack_pass" => "off", "ikvm" => "off", "kvm" => "off", "novnc" => "off", "off" => "off", "on" => "off", "reboot" => "off", "reinstall" => "off", "rescue" => "off", "traffic" => "off"];
				$returndata["dcim"]["svg"] = $upstream_dcim["svg"] ?? "";
				$returndata["host_data"]["os_ostype"] = $upstream_host["os_ostype"] ?? "";
				$returndata["host_data"]["os_osname"] = $upstream_host["os_osname"] ?? "";
				$returndata["host_data"]["disk_num"] = $upstream_host["disk_num"] ?? 1;
			}
		} else {
			$localDcim = $details->localDcim($host_data, $host_id, $uid, forHeader: true);
			$returndata["dcim"] = array_replace($returndata["dcim"], $localDcim["dcim"]);
			$returndata["host_data"] = array_replace($returndata["host_data"], $localDcim["host_data"]);
		}
		$cloudOs = $details->cloudOs($productid, $host_id, $configuration["selections"],
			$host_data["api_type"] == "whmcs" ? fn () => $this->whmcsOsOptions($host_id) : null,
		);
		$os_config_option_id = $cloudOs["os_config_option_id"];
		$returndata["cloud_os"] = $cloudOs["cloud_os"];
		$returndata["cloud_os_group"] = $cloudOs["cloud_os_group"];
		if (empty($returndata["host_data"]["username"])) {
			$returndata["host_data"]["username"] = $details->defaultUsername($host_id, $os_config_option_id, $configuration["selections"]);
		}
		$returndata["system_config"]["company_name"] = configuration("company_name");
		$returndata += $details->cancellation($host_id);
		unset($returndata["host_data"]["zjmf_api_id"]);
		unset($returndata["host_data"]["api_type"]);
		$userinfo = \App\Support\ClientRequestRecord::project((int) $uid, "second_verify");
		$returndata["second"]["second_verify"] = $userinfo["second_verify"];
		$returndata["second"]["allow_second_verify"] = intval(configuration("second_verify_home"));
		$returndata["second"]["second_verify_action_home"] = explode(",", configuration("second_verify_action_home"));
		$returndata["system_button"] = $system_button;
		return $finish($returndata);
	}

	private function supportsUpstreamInfo(array $host): bool
	{
		$driver = $host["api_type"] ?? null;
		if (!in_array($driver, ["zjmf_api", "resource"], true) || (int) ($host["dcimid"] ?? 0) <= 0) {
			return false;
		}
		if ($driver === "zjmf_api" && (int) ($host["zjmf_api_id"] ?? 0) <= 0) {
			return false;
		}

		return $driver !== "resource" || function_exists("resourceCurl");
	}

	private function whmcsOsOptions(int $hostId): array
	{
		$options = HostHeaderUpstream::whmcsOs($hostId);
		foreach ($options as &$option) {
			$name = $option["name"];
			$group = "";
			if (!empty($option["group_name"])) {
				$group = $option["group_name"];
			} else {
				$systems = config("system_list");
				foreach ([explode(" ", $name)[0], explode("-", $name)[0]] as $prefix) {
					if (in_array(strtolower($prefix), $systems)) {
						$group = $prefix;
					}
				}
			}
			$option["option_name"] = $option["id"] . "|" . $group . "^" . $name;
			unset($option["name"]);
		}
		return $options;
	}

	public function setSslConfig(&$host_data)
	{
		$host_data["certssl_orderinfo"] = [];
		if ($host_data["api_type"] == "zjmf_api") {
			$cert_info = zjmfCurl($host_data["zjmf_api_id"], "/provision/sslCertFunc", ["id" => $host_data["dcimid"], "func" => "getAllInfo"]);
			if ($cert_info["status"] == "200") {
				$host_data["certssl_orderinfo"] = $cert_info["data"]["orderInfo"];
			}
			if ($host_data["certssl_orderinfo"]) {
				$host_data["cert_pinfo"] = $cert_info["data"]["cert_pinfo"];
			}
		} else {
			$host_data["certssl_orderinfo"] = \App\Support\ThinkDbBridge::name("certssl_orderinfo")->where("hostid", $host_data["id"])->order("id", "desc")->find();
			if ($host_data["certssl_orderinfo"]) {
				$host_data["certssl_orderinfo"]["domainNames_arr"] = explode(PHP_EOL, $host_data["certssl_orderinfo"]["domainNames"]);
				$host_data["certssl_orderinfo"]["domainNames_arr"] = array_filter($host_data["certssl_orderinfo"]["domainNames_arr"]);
				$host_data["cert_pinfo"] = \App\Support\ThinkDbBridge::name("certssl_product")->where("p_id", $host_data["certssl_orderinfo"]["cert_pid"])->where("server_name", $host_data["certssl_orderinfo"]["server_name"])->find();
			}
		}
		if ($host_data["certssl_orderinfo"]) {
			if ($host_data["certssl_orderinfo"]["country"]) {
				$host_data["certssl_orderinfo"]["country_name"] = \App\Support\ThinkDbBridge::name("sms_country")->where("iso", $host_data["certssl_orderinfo"]["country"])->value("name_zh");
			}
			$host_data["certssl_orderinfo"]["telephone"] = $host_data["certssl_orderinfo"]["telephone"] ? substr_replace($host_data["certssl_orderinfo"]["telephone"], "****", 3, 4) : "";
			$host_data["certssl_orderinfo"]["company_phone"] = $host_data["certssl_orderinfo"]["company_phone"] ? substr_replace($host_data["certssl_orderinfo"]["company_phone"], "****", 3, 4) : "";
			$host_data["certssl_orderinfo"]["issus_time"] = $host_data["certssl_orderinfo"]["issus_time"] ? date("Y-m-d H:i", $host_data["certssl_orderinfo"]["issus_time"]) : "-";
			if ($host_data["certssl_orderinfo"]["due_time"]) {
				if ($host_data["certssl_orderinfo"]["due_time"] > time() && $host_data["certssl_orderinfo"]["due_time"] < time() + 5184000) {
					$host_data["domainstatus"] = "Overdue_Active";
				}
				if ($host_data["certssl_orderinfo"]["due_time"] <= time()) {
					$host_data["domainstatus"] = "Deleted";
				}
				$host_data["certssl_orderinfo"]["due_time_day"] = ceil(($host_data["certssl_orderinfo"]["due_time"] - time()) / 86400);
			}
			$host_data["certssl_orderinfo"]["due_time"] = $host_data["certssl_orderinfo"]["due_time"] ? date("Y-m-d H:i", $host_data["certssl_orderinfo"]["due_time"]) : "-";
		} else {
			$certifi_log = \App\Support\ThinkDbBridge::name("certifi_log")->where("uid", $this->request->uid)->where("type", 1)->find();
			if ($certifi_log) {
				$host_data["certssl_orderinfo"]["lastname"] = mb_substr($certifi_log["certifi_name"], 0, 1);
				$host_data["certssl_orderinfo"]["firstname"] = mb_substr($certifi_log["certifi_name"], 1);
				$host_data["certssl_orderinfo"]["orgName"] = $certifi_log["company_name"] ?: "";
				$host_data["certssl_orderinfo"]["creditCode"] = $certifi_log["company_organ_code"] ?: "";
			}
		}
		$host_data["iso_arr"] = \App\Support\ThinkDbBridge::name("sms_country")->field("iso,name_zh")->select()->toArray();
	}
}
