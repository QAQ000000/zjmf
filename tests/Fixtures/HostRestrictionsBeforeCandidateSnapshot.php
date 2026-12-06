<?php

namespace Tests\Fixtures;

use App\Services\Cron\CronEffects;
use App\Services\Cron\CronTaskContext;

/** Frozen F4 baseline, before candidate projection and disk snapshots. */
final class HostRestrictionsBeforeCandidateSnapshot
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function unCertifi($config)
	{
		$use = $config["certifi_is_stop"];
		$day = intval($config["certifi_stop_day"]);
		$certifi_open = intval($config["certifi_open"]);
		if (!empty($use) && $day >= 0 && $certifi_open == 1) {
			$before_day_start_time = CronEffects::strtotime("-{$day} days", CronEffects::strtotime(CronEffects::date("Y-m-d")));
			$before_day_end_time = CronEffects::strtotime("+1 days -1 seconds", $before_day_start_time);
			$hosts = \App\Support\ThinkDbBridge::name("host")->whereIn("domainstatus", "Active")->where("regdate", "<=", $before_day_end_time)->select()->toArray();
			$hids = [];
			$logic_run_map = new \app\common\logic\RunMap();
			$model_host = new \app\common\model\HostModel();
			foreach ($hosts as $host) {
				$uid = $host["uid"];
				if (!CronEffects::checkCertify($uid)) {
					$hids[] = $host["id"];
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
}
