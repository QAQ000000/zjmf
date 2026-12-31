<?php

namespace App\Services\Cron;

use App\Services\Billing\Core\RenewalInvoiceCreation;
use App\Services\Logic\InvoiceBalance;
use App\Services\Logic\InvoiceClosureGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        if (!empty($config['cron_invoice_pay_email'])) {
            // 从后往前处理，防止同一张账单在一次执行中连续触发多个阶段。
            foreach ([2, 1, 0] as $index) {
                $this->invoiceDueSend($config, $index);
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
        $stage = OverdueReminderStage::fromConfig($config, (int) $times);
        if ($stage === null) {
            return;
        }

        $invoices = DB::table('invoices as i')
            ->join('orders as o', 'o.invoiceid', '=', 'i.id')
            ->join('host as h', 'h.orderid', '=', 'o.id')
            ->leftJoin('products as p', 'p.id', '=', 'h.productid')
            ->when(Schema::hasColumn('invoices', 'is_delete'), fn ($query) => $query->where('i.is_delete', 0))
            ->where('i.status', 'Unpaid')->where('i.delete_time', 0)
            ->select('i.id', 'i.uid', 'h.id as hostid', 'p.name', 'h.domain', 'o.create_time');
        if (Schema::hasColumn('orders', 'uid')) {
            $invoices->whereColumn('o.uid', 'i.uid')->whereColumn('h.uid', 'i.uid');
        } else {
            $invoices->where(fn ($query) => $query->whereColumn('h.uid', 'i.uid')->orWhere('h.uid', 0));
        }
        if (Schema::hasColumn('invoices', 'type')) {
            $invoices->where('i.type', '<>', 'credit_limit');
        }

        $rows = $stage->candidates($invoices)->orderBy('i.id')->orderBy('h.id')->get();
        if ($rows->isEmpty()) {
            CronEffects::active_log_final("账单逾期提醒 - 无第{$stage->number}阶段逾期提醒账单", 0, 5);

            return;
        }

        $label = ['first' => '第一次', 'second' => '第二次', 'third' => '第三次'][$stage->name];
        $templates = array_column(CronEffects::config('message_template_type') ?? [], 'id', 'name');
        $smsType = $templates[$stage->name.'_invoice_payment_reminder'] ?? null;
        $lastInvoice = null;
        foreach ($rows as $row) {
            // 订单可以有多台主机。每张账单只发一次邮件，短信仍带各主机的信息。
            if ($lastInvoice !== $row->id) {
                $lastInvoice = $row->id;
                $email = new \app\common\logic\Email();
                $reply = $email->sendEmailBase($row->hostid, "订单未支付提示({$label})", 'invoice', true, invoiceId: (int) $row->id);
                $stage->record($this->context, $row, $reply);
            }

            if ($smsType !== null) {
                $sms = new \app\common\logic\Sms();
                $client = CronEffects::check_type_is_use($smsType, $row->uid, $sms);
                if ($client) {
                    $params = [
                        'product_first_time' => CronEffects::date('Y-m-d', (int) $row->create_time),
                        'product_name' => $row->name, 'hostname' => $row->domain,
                    ];
                    $sms->sendSms($smsType, $client['phone_code'].$client['phonenumber'], $params, false, $row->uid);
                }
            }
        }
    }
}
