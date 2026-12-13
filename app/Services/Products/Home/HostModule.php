<?php

namespace App\Services\Products\Home;

use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\ConfigOptions;
use App\Services\Logic\HostHeaderUpstream;

final class HostModule
{
	/**
	 * @title 产品内页系统
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/cloudos
	 * @method GET
	 * @param .name:productid type:int require:1 default: other: desc:产品id
	 * @param .name:os_config_option_id type:int require:1 default: other: desc:操作系统id
	 * @return  cloud_os:云操作系统@
	 * @cloud_os  id:操作系统ID
	 * @cloud_os  name:名称
	 * @cloud_os  group:分组id
	 * @return  cloud_os_group:云操作系统分组@
	 * @cloud_os_group  id:分组id
	 * @cloud_os_group  name:分组名称
	 */
	public function getCloudOs(\think\Request $request)
	{
		$productid = $request->productid;
		$os_config_option_id = $request->os_config_option_id;
		if (empty($productid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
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
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 产品内页图表
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/chart
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:主机id
	 * @return :基础数据@
	 */
	public function getChart(\think\Request $request)
	{
		$host = ClientHostDetails::moduleHost(request());
		if (!$host) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$returndata["module_chart"] = [];
		$hostId = (int) $host["id"];
		if ($host["api_type"] === "zjmf_api") {
			$returndata["host_data"]["serverid"] = null;
			$upstream = HostHeaderUpstream::zjmf($host);
			$returndata["module_chart"] = ($upstream["module_chart"] ?? null) ?: [];
		} elseif ($host["api_type"] === "resource") {
			$returndata["module_chart"] = HostHeaderUpstream::resource($host)["module_chart"] ?? [];
		} elseif ($host["domainstatus"] === "Active") {
			if ($host["type"] === "dcimcloud") {
				$returndata["module_chart"] = (new \app\common\logic\DcimCloud())->chart($host["dcimid"], $hostId);
			} elseif ($host["type"] !== "dcim") {
				$returndata["module_chart"] = (new \app\common\logic\Provision())->chart($hostId);
			}
		}
		if (!ClientHostDetails::stillOwned($hostId, (int) $request->uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @title 产品内页moudle
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/moudle
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:主机id
	 * @return :基础数据@
	 */
	public function getMoudle(\think\Request $request)
	{
		$host = ClientHostDetails::moduleHost(request());
		if (!$host) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$host_id = (int) $host["id"];
		$productid = (int) $host["productid"];
		$api_type = $host["api_type"];
		$domainstatus = $host["domainstatus"];
		$type = $host["type"];
		$dcimid = $host["dcimid"];
		$bwlimit = $host["bwlimit"];
		$config_option1 = $host["config_option1"];
		$download_data = \App\Support\ThinkDbBridge::name("downloads")->field("*")->alias("d")->leftJoin("product_downloads p", "p.download_id=d.id")->where("p.product_id", $productid)->limit(1)->select()->toArray();
		if (empty($download_data[0])) {
			$returndata["download_data"] = false;
		} else {
			$returndata["download_data"] = true;
		}
		$returndata["module_button"] = ["control" => [], "console" => []];
		$returndata["module_client_area"] = [];
		$returndata["module_chart"] = [];
		$returndata["module_client_main_area"] = [];
		$returndata["control_view"]["module_power_status"] = false;
		$returndata["control_view"]["reinstall_random_port"] = false;
		$upstream_data = [];
		if (in_array($api_type, ["zjmf_api", "resource"], true)) {
			if ($api_type === "zjmf_api") {
				$returndata["host_data"]["serverid"] = null;
			}
			$upstream_data = $api_type === "zjmf_api" ? HostHeaderUpstream::zjmf($host) : HostHeaderUpstream::resource($host);
			$returndata["module_button"]["control"] = ($upstream_data["module_button"]["control"] ?? null) ?: [];
			$returndata["module_button"]["console"] = ($upstream_data["module_button"]["console"] ?? null) ?: [];
			$returndata["module_client_area"] = ($upstream_data["module_client_area"] ?? null) ?: [];
			$returndata["module_chart"] = ($upstream_data["module_chart"] ?? null) ?: [];
			$returndata["module_client_main_area"] = ($upstream_data["module_client_main_area"] ?? null) ?: [];
			$returndata["dcimcloud"]["nat_acl"] = ($upstream_data["dcimcloud"]["nat_acl"] ?? null) ?: "";
			$returndata["dcimcloud"]["nat_web"] = ($upstream_data["dcimcloud"]["nat_web"] ?? null) ?: "";
			$returndata["control_view"]["module_power_status"] = (bool) ($upstream_data["module_power_status"] ?? false);
			$returndata["control_view"]["reinstall_random_port"] = (bool) ($upstream_data["reinstall_random_port"] ?? false);
		} elseif ($api_type == "manual") {
			$UpperReaches = new \app\common\logic\UpperReaches();
			$returndata["control_view"]["module_power_status"] = $UpperReaches->modulePowerStatus($host_id);
			$returndata["module_button"] = $UpperReaches->moduleClientButton($host_id);
		} else {
			$provision_logic = new \app\common\logic\Provision();
			if ($domainstatus == "Active") {
				if ($type == "dcimcloud") {
					$dcimcloud = new \app\common\logic\DcimCloud();
					$returndata["module_button"] = $dcimcloud->moduleClientButton($dcimid);
					$returndata["module_client_area"] = $dcimcloud->moduleClientArea($host_id);
					$returndata["module_chart"] = $dcimcloud->chart($dcimid, $host_id);
					$returndata["control_view"]["module_power_status"] = true;
					$nat_info = $dcimcloud->getNatInfo($host_id);
					$returndata["dcimcloud"]["nat_acl"] = $nat_info["nat_acl"] ?: "";
					$returndata["dcimcloud"]["nat_web"] = $nat_info["nat_web"] ?: "";
					$returndata["control_view"]["reinstall_random_port"] = $dcimcloud->supportReinstallRandomPort($host_id);
				} elseif ($type == "dcim") {
					if ($config_option1 == "bms") {
						$dcim = new \app\common\logic\Dcim();
						$returndata["module_button"] = $dcim->moduleClientButton($dcimid);
						$returndata["module_client_area"] = $dcim->moduleClientArea($host_id);
						$returndata["control_view"]["module_power_status"] = true;
					} else {
						$returndata["control_view"]["module_power_status"] = true;
					}
				} else {
					$module_button = $provision_logic->clientButtonOutput($host_id);
					$module_client_area = $provision_logic->clientArea($host_id);
					$returndata["module_button"] = $module_button;
					$returndata["module_client_area"] = $module_client_area;
					$returndata["module_chart"] = $provision_logic->chart($host_id);
					$returndata["control_view"]["module_power_status"] = $provision_logic->checkDefineFunc($host_id, "Status");
					$returndata["module_client_main_area"] = $provision_logic->clientAreaMainOutput($host_id);
				}
			}
		}
		if (in_array($api_type, ["zjmf_api", "resource"], true)) {
			$returndata["control_view"]["show_traffic_usage"] = !empty($upstream_data["host_data"]["show_traffic_usage"]);
		} elseif ($api_type == "manual") {
			$returndata["control_view"]["show_traffic_usage"] = false;
		} else {
			if ($bwlimit > 0) {
				if ($type == "dcim") {
					$returndata["control_view"]["show_traffic_usage"] = $config_option1 != "bms";
				} elseif ($type == "dcimcloud") {
					$returndata["control_view"]["show_traffic_usage"] = true;
				} else {
					$returndata["control_view"]["show_traffic_usage"] = $provision_logic->checkDefineUsage($host_id);
				}
			} else {
				$returndata["control_view"]["show_traffic_usage"] = false;
			}
		}
		$upgrade_logic = new \app\common\logic\Upgrade();
		if ($upgrade_logic->judgeUpgradeConfig($host_id)) {
			$returndata["control_view"]["allow_upgrade_config"] = 1;
		} else {
			$returndata["control_view"]["allow_upgrade_config"] = 0;
		}
		if ($upgrade_logic->judgeUpgradeConfig($host_id, "product")) {
			$returndata["control_view"]["allow_upgrade_product"] = 1;
		} else {
			$returndata["control_view"]["allow_upgrade_product"] = 0;
		}
		if (!ClientHostDetails::stillOwned($host_id, (int) $request->uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}

	public function getHostStatus(\think\Request $request)
	{
		try {
			$id = ClientHostDetails::positiveId($request->param("hid"));
			if ($id <= 0 || !ClientHostDetails::canView(request())) {
				return jsons(["status" => 200, "msg" => "success", "data" => 0]);
			}
			$status = \App\Support\ThinkDbBridge::name("host")->where("id", $id)->where("uid", (int) $request->uid)->value("domainstatus");
			return jsons(["status" => 200, "msg" => "success", "data" => $status === null || $status === "Pending" ? 0 : 1]);
		} catch (\Throwable $e) {
			return jsons(["status" => 400, "msg" => $e->getMessage(), "data" => 0]);
		}
	}
}
