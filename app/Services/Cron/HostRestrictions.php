<?php

namespace App\Services\Cron;

use App\Services\Logic\Host;

final class HostRestrictions
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function cancellations()
	{
		$cancels = \App\Support\ThinkDbBridge::name("cancel_requests")->field("id,relid")->where("type", "Immediate")->where("delete_time", 0)->select()->toArray();
		$host_logic = new \app\common\logic\Host();
		foreach ($cancels as $cancel) {
			$hid = $cancel["relid"];
			$host = \App\Support\ThinkDbBridge::name("host")->where("id", $hid)->find();
			if ($host && $host["domainstatus"] != "Deleted") {
				$logic_run_map = new \app\common\logic\RunMap();
				$task = $logic_run_map->findRecord((int) $hid, 4, 0);
				$args = json_decode($task['active_type_param'] ?? '', true);
				if (($task['status'] ?? 1) == 0 && isset($args['termination_binding'])
					&& \App\Services\Logic\UpstreamTermination::binding(\App\Services\Logic\HostUpstreamBinding::apply($host)) !== $args['termination_binding']) {
					continue;
				}
				$result = $host_logic->terminate($hid);
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $hid;
				$data_i["active_type_param"] = \App\Services\Logic\UpstreamTermination::arguments($hid, 'cron', $result);
				if ($result['status'] === 202) {
					$data_i['description'] = " 用户提交 - 删除 Host ID:{$hid}的产品待确认：{$result['msg']}";
					$logic_run_map->saveMap($data_i, 0, 400, 4);
					continue;
				}
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 用户提交 - 删除 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 4);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 100, 4);
					}
				} else {
					$data_i["description"] = " 用户提交 - 删除 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 4);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 100, 4);
					}
				}
				if ($result["status"] == 200) {
					\App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $cancel["id"])->update(["delete_time" => CronEffects::time(), "status" => 1]);
				} else {
					\App\Support\ThinkDbBridge::name("cancel_requests")->where("id", $cancel["id"])->update(["status" => 2]);
				}
			}
		}
	}
	public function unCertifi($config)
	{
		$use = $config["certifi_is_stop"];
		$day = intval($config["certifi_stop_day"]);
		$certifi_open = intval($config["certifi_open"]);
		if (!empty($use) && $day >= 0 && $certifi_open == 1) {
			$before_day_start_time = CronEffects::strtotime("-{$day} days", CronEffects::strtotime(CronEffects::date("Y-m-d")));
			$before_day_end_time = CronEffects::strtotime("+1 days -1 seconds", $before_day_start_time);
			$hosts = CandidateSnapshot::capture(\App\Support\ThinkDbBridge::name("host")->whereIn("domainstatus", "Active")->where("regdate", "<=", $before_day_end_time), ["id", "uid"]);
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			foreach ($hosts as $host) {
				$uid = $host["uid"];
				if (!CronEffects::checkCertify($uid)) {
					$host_logic = new \app\common\logic\Host();
					$host_logic->is_admin = true;
					$res = $host_logic->suspend($host["id"], "uncertifi", "未实名认证");
					if ($res["status"] == 200) {
						$email = new \app\common\logic\Email();
						$email->sendEmailBase($host["id"], "未实名暂停提示", "product", true);
						$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
						$tmp = \App\Support\ThinkDbBridge::name("host")->field("uid,productid,domain,billingcycle,regdate")->where("id", $host["id"])->find();
						$product = \App\Support\ThinkDbBridge::name("products")->field("name")->where("id", $tmp["productid"])->find();
						$sms = new \app\common\logic\Sms();
						$client = CronEffects::check_type_is_use($message_template_type[strtolower("uncertify_reminder")], $tmp["uid"], $sms);
						if ($client && $tmp["billingcycle"] != "free") {
							$params = ["product_name" => $product["name"], "hostname" => $tmp["domain"], "product_end_time" => CronEffects::date("Y-m-d H:i:s", $tmp["regdate"])];
							$sms->sendSms($message_template_type[strtolower("uncertify_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $tmp["uid"]);
						}
						CronEffects::active_log_final("未实名客户产品暂停 - 暂停 Host ID:{$host["id"]}的产品成功", $host["uid"], 5);
						$data_i["host_id"] = $host["id"];
						$data_i["description"] = "未实名客户产品暂停 Host ID:{$host["id"]}成功";
						$data_i["active_type_param"] = [$host["id"], "uncertifi", "未实名认证", 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
						$this->context->audit(2, 2, 1, $host["id"]);
						$logic_run_map->cronSuccess(CronEffects::time(), 2, $host["id"]);
					} else {
						CronEffects::active_log_final("未实名客户产品暂停 - 暂停 Host ID:{$host["id"]}的产品失败,失败原因:" . $res["msg"], $host["uid"], 5);
						$data_i["host_id"] = $host["id"];
						$data_i["description"] = "未实名客户产品暂停 Host ID:{$host["id"]}失败。原因:{$res["msg"]}";
						$data_i["active_type_param"] = [$host["id"], "uncertifi", "未实名认证", 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
						$this->context->audit(2, 2, 0, $host["id"]);
					}
				}
			}
		}
	}
	public function contractHostSuspended()
	{
		$host_logic = new \app\common\logic\Host();
		$host_logic->is_admin = true;
		$contracts = \App\Support\ThinkDbBridge::name("contract")->where("status", 1)->where("force", 1)->select()->toArray();
		$all = [];
		foreach ($contracts as $contract) {
			if ($contract["suspended_type"] === "suspended" && $contract["base"]) {
				$all = \App\Support\ThinkDbBridge::name("clients")->column("id");
				break;
			}
		}
		foreach ($contracts as $contract) {
			if ($contract["suspended_type"] !== "suspended") {
				continue;
			}
			$signed = \App\Support\ThinkDbBridge::name("contract_pdf")->where("contract_id", $contract["id"])->whereIn("status", [1, 3, 4])->column("uid");
			$day = intval($contract["suspended"]);
			$hosts = [];
			if ($contract["base"]) {
				$unsigned = array_diff($all, $signed);
				if ($unsigned !== []) {
					$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("uid", $unsigned)->where("domainstatus", "Active")->where("regdate", "<", CronEffects::time() - $day * 24 * 3600)->select()->toArray();
				}
			} else {
				$pids = array_filter(explode(",", (string) $contract["product_id"]));
				if ($pids !== []) {
					$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("productid", $pids)->whereNotIn("uid", $signed)->where("domainstatus", "Active")->where("regdate", "<", CronEffects::time() - $day * 24 * 3600)->select()->toArray();
				}
			}
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			$reason = "强制合同未签订暂停";
			$send = 0;
			if ($hosts !== []) {
				foreach ($hosts as $v) {
					$result = $host_logic->suspend($v["id"], "contract", $reason);
					if ($result["status"] == 200) {
						CronEffects::active_log_final("强制合同未签订暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "强制合同未签订暂停 Host ID:{$v["id"]}成功";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 100, 2);
						}
						$this->context->audit(1, 2, 1, $v["id"]);
						$logic_run_map->cronSuccess(CronEffects::time(), 1, $v["id"]);
					} else {
						CronEffects::active_log_final("强制合同未签订暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
						$data_i["host_id"] = $v["id"];
						$data_i["description"] = "强制合同未签订暂停 Host ID:{$v["id"]}失败。原因:{$result["msg"]}";
						$data_i["active_type_param"] = [$v["id"], "due", $reason, $send];
						$is_zjmf = $model_host->isZjmfApi($v["id"]);
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 2);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 100, 2);
						}
						$this->context->audit(1, 2, 0, $v["id"]);
					}
				}
			}
		}
		return true;
	}
}
