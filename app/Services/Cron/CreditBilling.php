<?php

namespace App\Services\Cron;

use App\Services\Billing\Core\CreditLimitInvoiceCreation;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $days = (int) ($config['cron_credit_limit_invoice_unpaid_email'] ?? 0);
        if ($days > 0) {
            $start = CronEffects::strtotime("+{$days} days", CronEffects::strtotime(CronEffects::date('Y-m-d')));
            $end = CronEffects::strtotime('+1 day -1 second', $start);
            // 信用额账单与同号主机无关，不能通过主机取消申请过滤账单。
            $invoices = $this->creditInvoices()->whereBetween('i.due_time', [$start, $end])->get();
            foreach ($invoices as $invoice) {
                $email = new \app\common\logic\Email();
                $reply = $email->sendEmailBase($invoice->id, '信用额账单已生成', 'credit_limit', true);
                $result = CronMailResult::fromReply($reply);
                CronEffects::active_log_final(
                    "信用额账单未付款提醒 - User ID:{$invoice->uid} Invoice ID:{$invoice->id} 邮件提醒{$result->value}",
                    $invoice->uid, 5
                );
                if ($result->accepted()) {
                    $this->context->audit(10, 0, 1);
                }
                $this->sendInvoiceSms($invoice, 'credit_limit_invoice_notice');
            }
        }

        foreach ([2, 1, 0] as $index) {
            $this->creditLimitInvoiceDueSend($config, $index);
        }
    }

    public function creditLimitInvoiceDueSend($config, $times = 0)
    {
        $stage = OverdueReminderStage::fromConfig($config, (int) $times, credit: true);
        if ($stage === null) {
            return;
        }

        foreach ($stage->candidates($this->creditInvoices())->get() as $invoice) {
            $email = new \app\common\logic\Email();
            $reply = $email->sendEmailBase($invoice->id, '信用额账单逾期提醒', 'credit_limit', true);
            $stage->record($this->context, $invoice, $reply);
            $this->sendInvoiceSms($invoice, 'credit_limit_invoice_payment_reminder');
        }
    }

    private function creditInvoices(): Builder
    {
        return DB::table('invoices as i')
            ->leftJoin('clients as c', 'i.uid', '=', 'c.id')
            ->leftJoin('currencies as cu', 'cu.id', '=', 'c.currency')
            ->when(Schema::hasColumn('invoices', 'is_delete'), fn ($query) => $query->where('i.is_delete', 0))
            ->where('i.status', 'Unpaid')->where('i.delete_time', 0)->where('i.type', 'credit_limit')
            ->select('i.id', 'i.uid', 'i.total', 'cu.suffix');
    }

    private function sendInvoiceSms(object $invoice, string $template): void
    {
        $templates = array_column(CronEffects::config('message_template_type') ?? [], 'id', 'name');
        $smsType = $templates[$template] ?? null;
        if ($smsType === null) {
            return;
        }
        $sms = new \app\common\logic\Sms();
        $client = CronEffects::check_type_is_use($smsType, $invoice->uid, $sms);
        if ($client) {
            $params = ['invoiceid' => $invoice->id, 'total' => $invoice->total.$invoice->suffix];
            $sms->sendSms($smsType, $client['phone_code'].$client['phonenumber'], $params, false, $invoice->uid);
        }
    }
}
