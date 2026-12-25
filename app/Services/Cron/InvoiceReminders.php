<?php

namespace App\Services\Cron;

use App\Services\Billing\Core\RenewalInvoiceCreation;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceClosureGuard;
use Illuminate\Support\Facades\DB;

final class InvoiceReminders
{
    public function __construct(private readonly CronTaskContext $context) {}

	public function invoice($config)
	{
		if (!empty($config["cron_invoice_recharge_delete"])) {
			$this->deleteUnpaidRecharges(CronEffects::time() - $config["cron_invoice_recharge_delete_time"] * 86400);
		}
		$renewalNotices = [];
		$host_second = [];
		$days = $config["cron_invoice_create_default_days"];
		$host = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,a.uid,a.initiative_renew,a.nextduedate")->leftJoin("clients b", "a.uid=b.id")->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate", ">", 0)->where("a.nextduedate", "<=", CronEffects::strtotime(CronEffects::date("Y-m-d")) + $days * 24 * 3600 + 86400)->where("a.billingcycle", "<>", "free")->where("a.billingcycle", "<>", "onetime")->where("a.billingcycle", "<>", "ontrial");
		$invoice = new \app\common\logic\Invoices();
		$found = false;
		foreach (CandidateSnapshot::capture($host)->batches() as $batch) {
			$found = true;
			// Only a single, current Cron invoice can be retried. Never replace a customer's selection.
			$billed = RenewalInvoiceCreation::renewalLines()->whereIn('ii.rel_id', array_column($batch, 'id'))
				->whereIn('i.status', InvoiceBalance::PAYABLE_STATUSES)
				->get(['ii.rel_id', 'i.id', 'i.uid', 'i.status', 'i.is_cron', 'i.due_time'])->groupBy('rel_id');
			foreach ($batch as $v) {
				$existing = $billed->get($v['id']);
				if ($existing !== null) {
					$bill = $existing->first();
					if ($existing->count() === 1 && $v['initiative_renew'] && $bill->is_cron && $bill->status === 'Unpaid'
						&& $bill->uid == $v['uid'] && $bill->due_time == $v['nextduedate'] && !CronEffects::checkHostIsCancel($v['id'])) {
						$payment = $invoice->useCreditPay($bill->id, (int) $v['id']);
						CronEffects::active_log_final("自动续费补扣 Host ID:{$v['id']} Invoice ID:{$bill->id} " . $payment['msg'], $v['uid']);
					}
					continue;
				}
				if (CronEffects::checkHostIsCancel($v['id'])) {
					continue;
				}
				$result = $invoice->createRenew($v["id"], $v["initiative_renew"], true, (int) $v["nextduedate"], true);
				if (isset($result["renewal_notice"])) {
					$renewalNotices[] = $result["renewal_notice"];
				}
				if ($result["status"] == 200) {
					$this->context->audit(13, 0, 1);
				}
			}
		}
		if (!$found) {
			CronEffects::active_log_final("续费账单 - 无续费账单", 0, 5);
		}
		if ($config["cron_invoice_pay_email"] > 0 && $config["cron_invoice_unpaid_email"] > 0) {
			$day = $config["cron_invoice_unpaid_email"];
			$host_second = \App\Support\ThinkDbBridge::name("host")->alias("a")->field("a.id,b.initiative_renew,a.uid,p.name,a.domain,a.nextinvoicedate,a.create_time,a.nextduedate")->leftJoin("clients b", "a.uid=b.id")->join("products p", "p.id=a.productid")->whereIn("a.domainstatus", "Active,Suspended")->where("a.nextduedate", ">=", CronEffects::strtotime(CronEffects::date("Y-m-d")) + $day * 24 * 3600)->where("a.nextduedate", "<=", CronEffects::strtotime(CronEffects::date("Y-m-d")) + $day * 24 * 3600 + 86400 - 1)->where("a.billingcycle", "<>", "free")->where("a.billingcycle", "<>", "onetime")->where("a.billingcycle", "<>", "ontrial")->select()->toArray();
			if (!empty($host_second[0])) {
				foreach ($host_second as $vv) {
					if (!CronEffects::cancelRequest($vv["id"])) {
						$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
						$sms = new \app\common\logic\Sms();
						$client = CronEffects::check_type_is_use($message_template_type[strtolower("second_renew_product_reminder")], $vv["uid"], $sms);
						if ($client) {
							$params = ["product_name" => $vv["name"], "hostname" => $vv["domain"], "product_end_time" => CronEffects::date("Y-m-d H:i:s", $vv["nextduedate"]), "product_terminate_time" => CronEffects::date("Y-m-d H:i:s", $vv["nextduedate"])];
							$sms->sendSms($message_template_type[strtolower("second_renew_product_reminder")], $client["phone_code"] . $client["phonenumber"], $params, false, $vv["uid"]);
						}
					}
				}
			} else {
				CronEffects::active_log_final("产品到期汇总提醒 - 无临近到期产品", 0, 5);
			}
		}
		app(\App\Services\Notifications\Email\ProductExpiryDigest::class)->dispatch($renewalNotices, $host_second,
            function (int $uid, int $count, bool $accepted): void {
                CronEffects::active_log_final("产品到期汇总提醒 - User ID:{$uid} 候选 {$count} 台，" . ($accepted ? "发送或入队成功" : "未发送"), $uid, 5);
                if ($accepted) $this->context->audit(12, 0, 1);
            });
		if (!empty($config["cron_invoice_pay_email"])) {
			if ($config["cron_invoice_third_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 2);
			}
			if ($config["cron_invoice_second_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 1);
			}
			if ($config["cron_invoice_first_overdue_email"] > 0) {
				$this->invoiceDueSend($config, 0);
			}
		}
	}

    private function deleteUnpaidRecharges(int $cutoff): void
    {
        $unpaid = DB::table('invoices')->where([
            'type' => 'recharge', 'status' => 'Unpaid', 'delete_time' => 0, 'paid_time' => 0, 'credit' => 0,
        ])->where('payment_status', '<>', 'Paid')->whereBetween('create_time', [0, $cutoff]);

        $deleted = 0;
        foreach ((clone $unpaid)->select('id')->lazyById() as $candidate) {
            $deleted += DB::transaction(static function () use ($unpaid, $candidate): int {
                $query = (clone $unpaid)->where('id', $candidate->id);
                $invoice = $query->lockForUpdate()->first();
                if ($invoice === null) {
                    return 0;
                }

                if (InvoiceClosureGuard::protects((array) $invoice)) {
                    return 0;
                }

                DB::table('invoice_items')->where('invoice_id', $invoice->id)->delete();
                $query->delete();

                CronEffects::active_log_final("删除未付款充值账单成功 - User ID:{$invoice->uid} - Invoice ID:{$invoice->id}", $invoice->uid, 5);
                return 1;
            });
        }

        if ($deleted === 0) {
            CronEffects::active_log_final('未付款充值账单 - 无可清理账单', 0, 5);
        }
    }

	public function invoiceDueSend($config, $times = 0)
	{
		if ($times == 0) {
			$str = "first";
		} elseif ($times == 1) {
			$str = "second";
		} else {
			$str = "third";
		}
		$day = $config["cron_invoice_{$str}_overdue_email"];
		$before_day_start_time = CronEffects::strtotime("-{$day} days", CronEffects::strtotime(CronEffects::date("Y-m-d")));
		$before_day_end_time = CronEffects::strtotime("+1 days -1 seconds", $before_day_start_time);
		$host = \App\Support\ThinkDbBridge::name("invoices")->alias("b")->field("b.id,c.email,c.phone_code,c.phonenumber,b.total,d.suffix,b.uid,f.id as hostid,p.name,f.domain,e.create_time")->leftJoin("clients c", "b.uid=c.id")->leftJoin("currencies d", "d.id = c.currency")->leftJoin("orders e", "e.invoiceid = b.id")->leftJoin("host f", "e.id = f.orderid")->leftJoin("products p", "p.id = f.productid")->withAttr("total", function ($value, $data) {
			return $value . $data["suffix"];
		})->where("b.status", "Unpaid")->where("b.due_time", "<=", $before_day_end_time)->where("b.due_email_times", $times)->where("b.delete_time", 0)->select()->toArray();
		if (!empty($host[0])) {
			$message_template_type = array_column(CronEffects::config("message_template_type"), "id", "name");
			$hostids = [];
			foreach ($host as $v) {
				if ($times == 0) {
					$times_zh = "First";
					$email_name = "订单未支付提示(第一次)";
				} elseif ($times == 1) {
					$times_zh = "Second";
					$email_name = "订单未支付提示(第二次)";
				} else {
					$email_name = "订单未支付提示(第三次)";
					$times_zh = "Third";
				}
				if ($v["hostid"]) {
					$email = new \app\common\logic\Email();
					$result = $email->sendEmailBase($v["hostid"], $email_name, "invoice", true);
					$smsType = $message_template_type[strtolower($times_zh . "_Invoice_Payment_Reminder")] ?? null;
					if ($smsType !== null) {
						$sms = new \app\common\logic\Sms();
						$client = CronEffects::check_type_is_use($smsType, $v["uid"], $sms);
						if ($client) {
							$params = ["product_first_time" => CronEffects::date("Y-m-d", (int) $v["create_time"]), "product_name" => $v["name"], "hostname" => $v["domain"]];
							$sms->sendSms($smsType, $client["phone_code"] . $client["phonenumber"], $params, false, $v["uid"]);
						}
					}
					if ($result) {
						CronEffects::active_log_final("账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒成功", $v["uid"], 5);
						\App\Support\ThinkDbBridge::name("invoices")->where("id", $v["id"])->where("delete_time", 0)->where("due_email_times", $times)->setInc("due_email_times");
						$this->context->audit(12, 0, 1);
					} else {
						CronEffects::active_log_final("账单逾期提醒 - User ID:" . $v["uid"] . "逾期账单#Invoice ID:" . $v["id"] . "第" . ($times + 1) . "次邮件提醒失败", $v["uid"], 5);
					}
				} else {
					$hostids[] = $v["id"];
				}
			}
			if (count($host) == count($hostids)) {
				CronEffects::active_log_final("账单逾期提醒 - 无第" . ($times + 1) . "次逾期提醒账单", 0, 5);
			}
		} else {
			CronEffects::active_log_final("账单逾期提醒 - 无第" . ($times + 1) . "次逾期提醒账单", 0, 5);
		}
	}
}
