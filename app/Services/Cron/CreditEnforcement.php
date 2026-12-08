<?php

namespace App\Services\Cron;

use App\Services\Logic\Host;

final class CreditEnforcement
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function creditLimit($config)
	{
		$logic_host = new \app\common\logic\Host();
		$logic_host->is_admin = true;
		$now = CronEffects::time();
		$shd_credit_limit_liquidated_damages = CronEffects::configuration("shd_credit_limit_liquidated_damages") ?? 0;
		$shd_credit_limit_liquidated_damages_percent = CronEffects::configuration("shd_credit_limit_liquidated_damages_percent") ?? 0;
		if ($shd_credit_limit_liquidated_damages == 1 && (float) $shd_credit_limit_liquidated_damages_percent > 0) {
			$this->applyCreditLimitLateFees($now, (float) $shd_credit_limit_liquidated_damages_percent);
		}
		$time = intval($config["cron_credit_limit_suspend_time"]);
		if ($time > 0) {
			$invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
				return $value . $data["suffix"];
			})->where("b.status", "Unpaid")->where("b.due_time", ">=", 0)->where("b.due_time", "<=", CronEffects::time() - $time * 24 * 3600)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
			if (count($invoices) > 0) {
				$host = \App\Support\ThinkDbBridge::name("host")->alias("b")->field("b.id,b.uid,b.domain,b.nextinvoicedate,e.name")->leftJoin("orders c", "c.id = b.orderid")->leftJoin("invoices d", "d.id=c.invoiceid")->leftJoin("products e", "e.id = b.productid")->whereIn("b.domainstatus", "Active")->whereIn("d.invoice_id", array_column($invoices, "id"))->select()->toArray();
				$reason = CronEffects::lang("SERVICE_HAS_EXPIRED");
				$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
				if (!empty($host[0])) {
					foreach ($host as $v) {
						$result = $logic_host->suspend($v["id"], "due", $reason, 0, '信用额账单未支付暂停产品');
						$logic_run_map = new \app\common\logic\RunMap();
						$model_host = new \app\common\model\HostModel();
						$data_i = [];
						$data_i["host_id"] = $v["id"];
						$data_i["active_type_param"] = [$v["id"], "due", $reason, 0];
						$is_zjmf = $model_host->isZjmfApi($data_i["host_id"]);
						if ($result["status"] == 200) {
							$data_i["description"] = "信用额账单未支付 - 暂停 Host ID:{$data_i["host_id"]}的产品成功";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 400, 2);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 1, 100, 2);
							}
							$this->context->audit(3, 2, 1, $v["id"]);
							$logic_run_map->cronSuccess(CronEffects::time(), 3, $v["id"]);
						} else {
							$data_i["description"] = "信用额账单未支付 - 暂停 Host ID:{$data_i["host_id"]}的产品失败：{$result["msg"]}";
							if ($is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 400, 2);
							}
							if (!$is_zjmf) {
								$logic_run_map->saveMap($data_i, 0, 100, 2);
							}
							$this->context->audit(3, 2, 0, $v["id"]);
						}
						$email = new \app\common\logic\Email();
						$result = $email->sendEmailBase($v["id"], "信用额账单未支付暂停产品", "product", true);
						$sms = new \app\common\logic\Sms();
						$client = CronEffects::check_type_is_use($message_template_type[strtolower("credit_limit_invoice_payment_reminder_host_suspend")], $v["uid"], $sms);
						if ($client) {
							$params = ["product_name" => $v["name"], "hostname" => $v["domain"], "product_end_time" => CronEffects::date("Y-m-d H:i:s", $v["nextinvoicedate"]), "product_terminate_time" => CronEffects::date("Y-m-d H:i:s", $v["nextinvoicedate"])];
							$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_payment_reminder_host_suspend")], $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
						}
						if ($result["status"] == 200) {
							CronEffects::active_log_final("信用额账单未支付产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "成功", $v["uid"], 5);
						} else {
							CronEffects::active_log_final("信用额账单未支付产品到期暂停 - 暂停产品 Host ID:" . $v["id"] . "失败,失败原因:" . $result["msg"], $v["uid"], 5);
						}
					}
				}
			}
		}
	}
	public function applyCreditLimitLateFees(int $now, float $percent): void
	{
		$invoiceIds = \App\Support\ThinkDbBridge::name("invoices")->where("status", "Unpaid")->where("payment_status", "<>", "Paid")
			->where("due_time", ">", 0)->where("due_time", "<=", $now)->where("delete_time", 0)->where("type", "credit_limit")->column("id");
		$description = CronEffects::date("Y-m-d", $now) . "逾期违约金";
		foreach ($invoiceIds as $invoiceId) {
			\App\Support\ThinkDbBridge::transaction(static function () use ($invoiceId, $now, $percent, $description): void {
				$invoice = \App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->where("status", "Unpaid")
					->where("payment_status", "<>", "Paid")->where("due_time", ">", 0)->where("due_time", "<=", $now)
					->where("delete_time", 0)->where("type", "credit_limit")->lock()->find();
				if (!$invoice || \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
					->where("type", "liquidated_damages")->where("description", $description)->find()) {
					return;
				}
				$principal = \App\Support\ThinkDbBridge::name("invoice_items")->where("invoice_id", $invoiceId)
					->where("type", "credit_limit")->where("delete_time", 0)->sum("amount");
				$amount = round($principal * $percent / 100, 2);
				if ($amount <= 0) {
					return;
				}
				\App\Support\ThinkDbBridge::name("invoice_items")->insert([
					"invoice_id" => $invoiceId, "uid" => $invoice["uid"], "type" => "liquidated_damages", "rel_id" => 0,
					"description" => $description, "amount" => $amount,
				]);
				\App\Support\ThinkDbBridge::name("invoices")->where("id", $invoiceId)->update([
					"subtotal" => bcadd($invoice["subtotal"], $amount, 2), "total" => bcadd($invoice["total"], $amount, 2),
				]);
			});
		}
	}
}
