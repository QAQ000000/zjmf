<?php

namespace App\Services\Renewals;

use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use App\Services\Logic\Email;
use App\Services\Logic\Sms;
use App\Support\ThinkDbBridge;
use Illuminate\Support\Facades\DB;

final class FreeRenewalFulfillment
{
    public function __construct(private readonly RenewalContext $context) {}

	public function renewHandleIn($billingcycle, $hid)
	{
		$renewal = ThinkDbBridge::transaction(function () use ($billingcycle, $hid) {
			$res = ThinkDbBridge::name("host")->field("id as hostid,uid,productid,nextduedate,domainstatus,dedicatedip,port")
				->where("id", $hid)->lock()->find();
			if (!$res || !in_array($res["domainstatus"], ["Active", "Suspended"], true)) {
				return null;
			}
			$product = ThinkDbBridge::name("products")->field("name,pay_type")->where("id", $res["productid"])->find();
			$res["name"] = $product["name"] ?? "";
			$nextTime = $billingcycle === "onetime" ? 0
				: $this->context->renewal->renewalEndTime($res + ["pay_type" => $product["pay_type"] ?? ""], $billingcycle);
			if ($nextTime === null) {
				return null;
			}
			$up = ThinkDbBridge::name("host")->where("id", $res["hostid"])->update([
				"nextduedate" => $nextTime, "nextinvoicedate" => $nextTime, "update_time" => $this->context->time(),
				"amount" => 0, "billingcycle" => $billingcycle,
			]);
			return [$res, $nextTime, $up];
		});
		if (!$renewal) {
			return false;
		}
		[$res, $next_time, $up] = $renewal;
		DB::afterCommit(function () use ($res, $next_time, $up): void {
			app(\App\Services\Bots\BotNotifications::class)->hostChanged((int) $res['hostid'], 'renewed',
				'host:renewed:'.$res['hostid'].':'.$next_time);
			$Host = new Host();
			$Host->is_admin = $this->context->renewal->is_admin;
			try {
				if ($res["domainstatus"] == "Suspended" && !!$this->context->configuration("cron_host_unsuspend")) {
					$result = $Host->unsuspend($res["hostid"], $this->context->configuration("cron_host_unsuspend_send") ?? 0);
					$logic_run_map = new RunMap();
					$model_host = new \app\common\model\HostModel();
					$data_i = [];
					$data_i["host_id"] = $res["hostid"];
					$data_i["active_type_param"] = [$res["hostid"], $this->context->configuration("cron_host_unsuspend_send") ?? 0, "", 0];
					$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
					if ($result["status"] == 200) {
						$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品成功";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 1, 300, 3);
						}
					} else {
						$data_i["description"] = " 产品续费 - 解除暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
						if ($is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 400, 3);
						}
						if (!$is_zjmf) {
							$logic_run_map->saveMap($data_i, 0, 300, 3);
						}
					}
				} else {
					$email = new Email();
					$email->sendEmailBase($res["hostid"], "Service_Unsuspension_Notification", "product", true);
				}
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				$message_template_type = array_column((array) config("message_template_type"), "id", "name");
				$template = $message_template_type["service_unsuspension_notification"] ?? null;
				$sms = new Sms();
				$client = $template ? $this->context->check_type_is_use($template, $res["uid"], $sms) : null;
				if ($client) {
					$params = ["product_name" => $res["name"], "product_terminate_time" => $this->context->date("Y-m-d H:i:s", $next_time), "product_mainip" => $res["dedicatedip"]];
					$params["product_mainip"] .= $res["port"] ? ":" . $res["port"] : "";
					$sms->sendSms($template, $client["phone_code"] . $client["phonenumber"], $params, false, $res["uid"]);
				}
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				if ($up) {
					$description = "产品续费成功 - Host ID:" . $res["hostid"] . "，到期时间修改为：" . $this->context->date("Y-m-d H:i:s", $next_time);
					$this->context->trace("wyh测试使用--续费操作2:" . $description, "info_ali_notice_log");
				} else {
					$description = "产品续费失败 - Host ID:" . $res["hostid"];
				}
				$this->context->active_log_final($description, $res["uid"], 2, $res["hostid"]);
			} catch (\Throwable $error) {
				report($error);
			}
			try {
				$result = $Host->renew($res["hostid"]);
				$logic_run_map = new RunMap();
				$model_host = new \app\common\model\HostModel();
				$data_i = [];
				$data_i["host_id"] = $res["hostid"];
				$data_i["active_type_param"] = [$res["hostid"]];
				$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
				if ($result["status"] == 200) {
					$data_i["description"] = " 账单支付成功 - 进行续费 Host ID:{$data_i["host_id"]}的产品成功";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 400, 5);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 1, 300, 5);
					}
				} else {
					$data_i["description"] = " 账单支付成功 - 进行续费 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
					if ($is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 400, 5);
					}
					if (!$is_zjmf) {
						$logic_run_map->saveMap($data_i, 0, 300, 5);
					}
				}
			} catch (\Throwable $error) {
				report($error);
			}
		});
		return true;
	}
}
