<?php

namespace App\Services\Cron;

use App\Services\Logic\Host;
use App\Services\Logic\HostUpstreamBinding;

final class PhysicalTraffic
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function dcimFlowCls()
	{
		$time = CronEffects::time();
		$date = CronEffects::date("Y-m-d");
		$month = CronEffects::date("Y-m-01");
		$today = CronEffects::strtotime(CronEffects::date("Y-m-d 00:00:00"));
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.dcimid,a.regdate,a.nextduedate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->leftJoin("dcim_servers d", "a.serverid=d.serverid")->leftJoin("dcim_percent e", "a.id=e.hostid")->where("c.server_type", "dcim")->where("a.dcimid", ">", 0)->whereRaw("a.domainstatus=\"Active\" OR a.domainstatus=\"Suspended\"")->whereRaw("a.nextduedate=0 OR a.nextduedate>?", [$time]);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcim");
		HostUpstreamBinding::where($hostQuery, "a", "b", "config_option1", "rent");
		$host = $hostQuery->select()->toArray();
		$dcim = new \app\common\logic\Dcim();
		foreach ($host as $v) {
			$dcim->init($v);
			if ($v["bill_type"] == "last_30days") {
				$diff = $today - $v["regdate"];
				$diff = floor($diff / 24 / 3600 / 30) - 1;
				$i = $diff >= 1 ? $diff : 1;
				$max = $i + 30;
				while ($i < $max) {
					$target = CronEffects::date("Y-m-d", CronEffects::strtotime(CronEffects::date("Y-m-d", $v["regdate"]) . " +" . $i . " month"));
					if ($target == $date) {
						$result = $dcim->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"]);
						$logic_run_map = new \app\common\logic\RunMap();
						$data_i = [];
						$data_i["host_id"] = $v["id"];
						$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"]];
						if ($result["status"] == 200) {
							$data_i["description"] = "DCIM流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品成功";
							$logic_run_map->saveMap($data_i, 1, 100, 7);
							$this->context->audit(7, 7, 1, $v["id"]);
							$logic_run_map->cronSuccess(CronEffects::time(), 7, $v["id"]);
						} else {
							$data_i["description"] = "DCIM流量 - 周期重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
							$logic_run_map->saveMap($data_i, 0, 100, 7);
							$this->context->audit(7, 7, 0, $v["id"]);
						}
					}
					$i++;
				}
			} else {
				if ($date == $month) {
					$result = $dcim->resetFlow($v["id"], $v["dcimid"], $v["nextduedate"]);
					$logic_run_map = new \app\common\logic\RunMap();
					$data_i = [];
					$data_i["host_id"] = $v["id"];
					$data_i["active_type_param"] = [$v, $v["id"], $v["dcimid"], $v["nextduedate"]];
					if ($result["status"] == 200) {
						$data_i["description"] = "DCIM流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品成功";
						$logic_run_map->saveMap($data_i, 1, 100, 7);
						$this->context->audit(7, 7, 1, $v["id"]);
						$logic_run_map->cronSuccess(CronEffects::time(), 7, $v["id"]);
					} else {
						$data_i["description"] = "DCIM流量 - 自然月重置 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						$logic_run_map->saveMap($data_i, 0, 100, 7);
						$this->context->audit(7, 7, 0, $v["id"]);
					}
				}
			}
		}
	}
	public function updateHostFlow()
	{
		$time = CronEffects::time();
		$hostQuery = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.serverid,a.dcimid,a.regdate,a.bwusage,a.bwlimit,a.lastupdate,c.secure,c.hostname,c.username,c.password,c.port,c.accesshash,d.bill_type,d.flow_remind,e.percent,e.send_email")->leftJoin("products b", "a.productid=b.id")->leftJoin("servers c", "a.serverid=c.id")->leftJoin("dcim_servers d", "a.serverid=d.serverid")->leftJoin("dcim_percent e", "a.id=e.hostid")->where("c.server_type", "dcim")->where("a.dcimid", ">", 0)->where("a.domainstatus", "Active")->whereRaw("a.nextduedate=0 OR a.nextduedate>?", [$time]);
		HostUpstreamBinding::where($hostQuery, "a", "b", "api_type", "normal");
		HostUpstreamBinding::where($hostQuery, "a", "b", "type", "dcim");
		HostUpstreamBinding::where($hostQuery, "a", "b", "config_option1", "rent");
		$host = $hostQuery->select()->toArray();
		$dcim = new \app\common\logic\Dcim();
		$dcim->is_admin = true;
		$email = new \app\common\logic\Email();
		$email->is_admin = true;
		foreach ($host as $v) {
			$dcim->init($v);
			$res = $dcim->serverDetailflowData($v["id"], $v["dcimid"]);
			if ($res["status"] == "success") {
				$bill_type = $v["bill_type"] ?: "month";
				if ($res["limit"] != 0) {
					$res["limit"] = $res["limit"] + $res["temp_traffic"];
				}
				$update["bwlimit"] = \intval($res["limit"]);
				$update["bwusage"] = round(str_replace("GB", "", $res["data"][$bill_type][$res["type"]]), 2);
				$update["lastupdate"] = $time;
				\App\Support\ThinkDbBridge::name("host")->where("id", $v["id"])->update($update);
				$data = $res["data"];
				$now_percent = str_replace("%", "", $data[$bill_type]["used_percent"]);
				$flow_remind = json_decode($v["flow_remind"] ?? "", true);
				if (is_array($flow_remind)) {
					$template = 0;
					$over = false;
					$set_over_percent = 0;
					foreach ($flow_remind as $threshold) {
						if ($threshold["percent"] < $now_percent && $threshold["percent"] >= $set_over_percent) {
							$over = true;
							$template = $threshold["tid"];
							$set_over_percent = $threshold["percent"];
						}
					}
					$alreadySent = $v["percent"] == $set_over_percent && $v["send_email"] == 1;
					if ($over) {
						app(\App\Services\Bots\BotTrafficNotifications::class)->crossed($v, (int) $template, (float) $set_over_percent);
					}
					if ($over && !$alreadySent) {
						$result = $email->sendEmail($template, $v["id"]);
						$sent = $result === true || ($result["status"] ?? null) === "success";
						if ($sent) {
							$template_name = \App\Support\ThinkDbBridge::name("email_templates")->where("id", $template)->value("name");
							$description = "流量使用超过{$set_over_percent}%, 邮件发送成功, 模板{$template_name} - Host ID:{$v["id"]}";
						} else {
							$description = "流量使用超过{$set_over_percent}%, 邮件发送失败 - Host ID:{$v["id"]}";
						}
						CronEffects::active_log_final($description, $v["uid"], 5);
						$is_set = \App\Support\ThinkDbBridge::name("dcim_percent")->where("hostid", $v["id"])->find();
						$reminder = ["percent" => $set_over_percent, "send_email" => (int) $sent];
						if (!empty($is_set)) {
							\App\Support\ThinkDbBridge::name("dcim_percent")->where("hostid", $v["id"])->update($reminder);
						} else {
							\App\Support\ThinkDbBridge::name("dcim_percent")->insert(["hostid" => $v["id"]] + $reminder);
						}
					}
				}
				if ($now_percent >= 100) {
					$dcim->overTraffic($v["id"], $v["dcimid"], $bill_type);
				}
			}
		}
	}
}
