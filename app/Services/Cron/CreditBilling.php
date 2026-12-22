<?php

namespace App\Services\Cron;

use App\Services\Billing\Core\CreditLimitInvoiceCreation;

final class CreditBilling
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function generateRepaymentBill()
	{
		$year = \intval(CronEffects::date("Y"));
		$month = \intval(CronEffects::date("m"));
		$day = \intval(CronEffects::date("d"));
		$days = CronEffects::date("t", CronEffects::strtotime($year . "-" . $month));
		if ($day == $days) {
			if ($day == 28) {
				$whereIn = [28, 29, 30, 31];
			} elseif ($day == 29) {
				$whereIn = [29, 30, 31];
			} elseif ($day == 30) {
				$whereIn = [30, 31];
			} else {
				$whereIn = [31];
			}
		} else {
			$whereIn = [$day];
		}
		$clients = \App\Support\ThinkDbBridge::name("clients")->field("id")->whereIn("bill_generation_date", $whereIn);
		$invoice = new \app\common\logic\Invoices();
		$found = false;
		foreach (CandidateSnapshot::capture($clients)->batches() as $batch) {
			$found = true;
			$debtors = CreditLimitInvoiceCreation::unbilledDebts()->whereIn('uid', array_column($batch, 'id'))
				->distinct()->pluck('uid')->flip();
			foreach ($batch as $value) {
				if ($debtors->has($value['id'])) {
					$invoice->createCreditLimit($value['id']);
				}
			}
		}
		if (!$found) {
			return false;
		}
	}
	public function creditLimitInvoice($config)
	{
		if ($config["cron_credit_limit_invoice_unpaid_email"] > 0) {
			$day = $config["cron_credit_limit_invoice_unpaid_email"];
			$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
				return $value . $data["suffix"];
			})->where("b.status", "Unpaid")->where("b.due_time", ">=", CronEffects::strtotime(CronEffects::date("Y-m-d")) + $day * 24 * 3600)->where("b.due_time", "<=", CronEffects::strtotime(CronEffects::date("Y-m-d")) + $day * 24 * 3600 + 86400 - 1)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
			if (!empty($host[0])) {
				foreach ($host as $vv) {
					if (!CronEffects::cancelRequest($vv["id"])) {
						$email = new \app\common\logic\Email();
						$result = $email->sendEmailBase($vv["id"], "信用额账单已生成", "credit_limit", true);
						$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
						$tmp = \App\Support\ThinkDbBridge::name("invoices")->field("id,total")->where("id", $vv["id"])->find();
						$sms = new \app\common\logic\Sms();
						$client = CronEffects::check_type_is_use($message_template_type[strtolower("credit_limit_invoice_notice")], $vv["uid"], $sms);
						if ($client) {
							$params = ["invoiceid" => $vv["id"], "total" => $vv["total"]];
							$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_notice")], $client["phone_code"] . $client["phonenumber"], $params, false, $vv["uid"]);
						}
						if ($result) {
							CronEffects::active_log_final("信用额账单未付款提醒 -  User ID:" . $vv["uid"] . "发送邮件成功", $vv["uid"], 5);
							$this->context->audit(10, 0, 1);
						} else {
							CronEffects::active_log_final("信用额账单未付款提醒 -  User ID:" . $vv["uid"] . "发送邮件失败", $vv["uid"], 5);
						}
					}
				}
			}
		}
		if ($config["cron_credit_limit_invoice_third_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 2);
		}
		if ($config["cron_credit_limit_invoice_second_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 1);
		}
		if ($config["cron_credit_limit_invoice_first_overdue_email"] > 0) {
			$this->creditLimitInvoiceDueSend($config, 0);
		}
	}
	public function creditLimitInvoiceDueSend($config, $times = 0)
	{
		if ($times == 0) {
			$str = "first";
		} elseif ($times == 1) {
			$str = "second";
		} else {
			$str = "third";
		}
		$day = $config["cron_credit_limit_invoice_{$str}_overdue_email"];
		$before_day_start_time = CronEffects::strtotime("-{$day} days", CronEffects::strtotime(CronEffects::date("Y-m-d")));
		$before_day_end_time = CronEffects::strtotime("+1 days -1 seconds", $before_day_start_time);
		$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->withAttr("total", function ($value, $data) {
			return $value . $data["suffix"];
		})->where("b.status", "Unpaid")->where("b.due_time", "<=", $before_day_end_time)->where("b.due_email_times", $times)->where("b.delete_time", 0)->where("b.type", "credit_limit")->select()->toArray();
		if (!empty($host[0])) {
			$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
			$hostids = [];
			foreach ($host as $v) {
				$email = new \app\common\logic\Email();
				$result = $email->sendEmailBase($v["id"], "信用额账单逾期提醒", "credit_limit", true);
				$sms = new \app\common\logic\Sms();
				$client = CronEffects::check_type_is_use($message_template_type[strtolower("credit_limit_invoice_payment_reminder")], $v["uid"], $sms);
				if ($client) {
					$params = ["invoiceid" => $v["id"], "total" => $v["total"]];
					$sms->sendSms($message_template_type[strtolower("credit_limit_invoice_payment_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
				}
				if ($result) {
					CronEffects::active_log_final("信用额账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒成功", $v["uid"], 5);
					\App\Support\ThinkDbBridge::name("invoices")->where("id", $v["id"])->where("delete_time", 0)->where("due_email_times", $times)->setInc("due_email_times");
					$this->context->audit(11, 0, 1);
				} else {
					CronEffects::active_log_final("信用额账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒失败", $v["uid"], 5);
				}
			}
		}
	}
}
