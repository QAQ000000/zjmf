<?php

namespace App\Services\Products\Home;

use App\Http\HostOperationRequest;
use App\Services\Logic\ClientHostDetails;
use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\HostDriverDispatcher;
use App\Services\Logic\HostHeaderUpstream;
use App\Services\Logic\Provision;

final class HostTraffic
{
	/**
	 * @title 产品内页流量包数据
	 * @description 接口说明:
	 * @author 萧十一郎
	 * @url host/flowpacket
	 * @method GET
	 * @param .name:host_id type:int require:1 default: other: desc:主机id
	 */
	public function getFlowpacket(\think\Request $request)
	{
		$host = ClientHostDetails::moduleHost(request());
		if (!$host) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		$uid = (int) $request->uid;
		$host_id = (int) $host["id"];
		$api_type = $host["api_type"];
		$upstream_price_type = $host["upstream_price_type"];
		$upstream_price_value = (float) $host["upstream_price_value"];
		$type = $host["type"];
		$bwlimit = $host["bwlimit"];
		$bwusage = $host["bwusage"];
		$productid = (int) $host["productid"];
		$serverid = $host["serverid"];
		$config_option1 = $host["config_option1"];
		$returndata["dcim"]["flowpacket"] = [];
		$returndata["dcim"]["flow_packet_use_list"] = [];
		if (in_array($api_type, ["zjmf_api", "resource"], true)) {
			$upstream_data = $api_type === "zjmf_api" ? HostHeaderUpstream::zjmf($host) : HostHeaderUpstream::resource($host);
			$packets = $upstream_data["dcim"]["flowpacket"] ?? [];
			if (is_array($packets)) {
				foreach ($packets as $key => $packet) {
					if (!is_array($packet) || !is_numeric($packet["price"] ?? null)) {
						continue;
					}
					if ($upstream_price_type === "percent") {
						$packet["price"] = round($packet["price"] * $upstream_price_value / 100, 2);
					}
					$returndata["dcim"]["flowpacket"][$key] = $packet;
				}
			}
			$usage = $upstream_data["dcim"]["flow_packet_use_list"] ?? null;
			$returndata["dcim"]["flow_packet_use_list"] = is_array($usage) ? $usage : [];
			if ($type == "dcim" && $config_option1 != "bms") {
				$returndata["dcim"]["auth"] = $upstream_data["dcim"]["auth"] ?? ["bmc" => "off", "crack_pass" => "off", "ikvm" => "off", "kvm" => "off", "novnc" => "off", "off" => "off", "on" => "off", "reboot" => "off", "reinstall" => "off", "rescue" => "off", "traffic" => "off"];
				$returndata["dcim"]["svg"] = $upstream_data["dcim"]["svg"] ?? "";
				$returndata["host_data"]["os_ostype"] = $upstream_data["host_data"]["os_ostype"] ?? "";
				$returndata["host_data"]["os_osname"] = $upstream_data["host_data"]["os_osname"] ?? "";
				$returndata["host_data"]["disk_num"] = $upstream_data["host_data"]["disk_num"] ?? 1;
			}
		} else {
			if ($bwlimit > 0) {
				$flowpacket = \App\Support\ThinkDbBridge::name("dcim_flow_packet")->field("id,name,capacity,price,sale_times,stock")->where("status", 1)->whereRaw("FIND_IN_SET(?, allow_products)", [$productid])->select()->toArray();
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
			if ($type == "dcim" && $config_option1 != "bms") {
				$server = \App\Support\ThinkDbBridge::name("servers")->alias("a")->field("b.*")->leftJoin("dcim_servers b", "a.id=b.serverid")->where("a.id", $serverid)->find();
				$returndata["dcim"]["auth"] = json_decode((string) ($server["auth"] ?? ""), true);
				if ($bwlimit > 0) {
					$returndata["dcim"]["flow_packet_use_list"] = get_dcim_traffic_usage_table($host_id, $uid, $server["bill_type"] ?? "", $bwusage, $bwlimit);
				}
				$os = json_decode((string) ($server["os"] ?? ""), true);
				$osGroups = is_array($os["group"] ?? null) ? $os["group"] : null;
				$operatingSystems = is_array($os["os"] ?? null) ? $os["os"] : null;
				$returndata["dcim"]["os_group"] = $osGroups;
				$returndata["dcim"]["os"] = $operatingSystems;
				$returndata["dcim"]["area_code"] = "";
				$returndata["dcim"]["area_name"] = "";
				if (!empty($host["dcim_area"])) {
					$area = json_decode((string) ($server["area"] ?? ""), true);
					foreach (is_array($area) ? $area : [] as $v) {
						if (($v["id"] ?? null) == $host["dcim_area"]) {
							$returndata["dcim"]["area_code"] = $v["area"] ?? "";
							$returndata["dcim"]["area_name"] = $v["name"] ?? "";
							break;
						}
					}
				}
				$os_info = get_dcim_os_info($host["dcim_os"], $operatingSystems ?? [], $osGroups ?? []);
				$returndata["host_data"]["os_ostype"] = $os_info["ostype"] ?? "";
				$returndata["host_data"]["os_osname"] = $os_info["os_name"] ?? "";
				$returndata["host_data"]["disk_num"] = 1;
				$returndata["dcim"]["svg"] = $os_info["svg"];
			} else {
				if ($bwlimit > 0) {
					$returndata["dcim"]["flow_packet_use_list"] = get_dcim_traffic_usage_table($host_id, $uid, "", $bwusage, $bwlimit);
				}
			}
		}
		if (!ClientHostDetails::stillOwned($host_id, $uid)) {
			return json(["status" => 406, "msg" => lang("THE_PRODUCT_WAS_NOT_FOUND")]);
		}
		return jsons(["status" => 200, "data" => $returndata]);
	}

	/**
	 * @time 2020-07-12
	 * @title 获取用量信息
	 * @description 获取用量信息
	 * @url host/trafficusage
	 * @method  GET
	 * @author huanghao
	 * @version v1
	 * @param   .name:id type:int require:1 desc:host ID
	 * @param   .name:start type:string require:0 desc:开始日期(YYYY-MM-DD)
	 * @param   .name:end type:string require:0 desc:结束日期(YYYY-MM-DD)
	 * @return  0:流量数据@
	 * @0  time:横坐标值
	 * @0  value:纵坐标值(单位Mbps)
	 */
	public function getTrafficUsage(\think\Request $request)
	{
		$id = HostOperationRequest::id($request->get("id"));
		$uid = (int) $request->uid;
		$host = ClientHostDetails::operationHost(request(), $id);
		if (!$host || !in_array($host["domainstatus"], ["Active", "Suspended"], true)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}
		$dates = HostOperationRequest::trafficDates($request->get("start"), $request->get("end"), (int) $host["regdate"]);
		if ($dates === null) {
			return json(["status" => 400, "msg" => "开始时间不能大于结束时间"]);
		}
		if (!ClientHostDetails::stillOwned($id, $uid)) {
			return json(["status" => 400, "msg" => lang("ID_ERROR")]);
		}

		[$start, $end] = $dates;
		if (in_array($host["api_type"], ["zjmf_api", "resource"], true)) {
			return json(HostDriverDispatcher::remote($host, "/host/trafficusage", [
				"id" => $host["dcimid"], "start" => $start, "end" => $end,
			], 30, "GET"));
		}

		return json(match ($host["type"]) {
			"dcim" => app(Dcim::class)->getTrafficUsage($id, $start, $end, $uid),
			"dcimcloud" => app(DcimCloud::class)->getTrafficUsage($id, $start, $end, $uid),
			default => app(Provision::class)->trafficUsage($id, $start, $end),
		});
	}
}
