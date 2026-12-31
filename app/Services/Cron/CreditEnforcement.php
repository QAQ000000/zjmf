<?php

namespace App\Services\Cron;

use app\common\model\HostModel;
use App\Services\Billing\Core\CreditSuspension;
use App\Services\Logic\Email;
use App\Services\Logic\Host;
use App\Services\Logic\RunMap;
use App\Services\Logic\Sms;
use Illuminate\Support\Facades\DB;
use Throwable;

final class CreditEnforcement
{
    private const TEMPLATE = '信用额账单未支付暂停产品';

    public function __construct(private readonly CronTaskContext $context) {}

    public function creditLimit($config)
    {
        $now = CronEffects::time();
        $fees = CronEffects::configuration('shd_credit_limit_liquidated_damages') ?? 0;
        $percent = (float) CronEffects::configuration('shd_credit_limit_liquidated_damages_percent');
        if ($fees == 1 && $percent > 0) {
            $this->applyCreditLimitLateFees($now, $percent);
        }

        $days = (int) ($config['cron_credit_limit_suspend_time'] ?? 0);
        if ($days <= 0) {
            return;
        }

        $cutoff = $now - $days * 86400;
        $candidates = CreditSuspension::overdueHosts($cutoff)->orderBy('h.id')
            ->get(['h.id', 'h.uid', 'debt.id as credit_invoice_id']);
        foreach ($candidates as $candidate) {
            $id = (int) $candidate->id;
            $uid = (int) $candidate->uid;
            $invoiceId = (int) $candidate->credit_invoice_id;
            $result = self::suspendOverdue($id, $uid, $invoiceId, $cutoff);
            if ($result === null) {
                continue;
            }

            $success = ($result['status'] ?? 0) == 200;
            $outcome = $success ? '成功' : '失败：'.($result['msg'] ?? '暂停失败');
            $tasks = new RunMap();
            $tasks->saveMap([
                'host_id' => $id,
                'active_type_param' => [$id, 'due', CreditSuspension::reason($invoiceId), 0, 'credit_invoice_id' => $invoiceId],
                'description' => "信用额账单未支付 - 暂停 Host ID:{$id}的产品{$outcome}",
            ], (int) $success, (new HostModel())->isZjmfApi($id) ? 400 : 100, 2);
            $this->context->audit(3, 2, (int) $success, $id);
            if ($success) {
                $tasks->cronSuccess(CronEffects::time(), 3, $id);
            }
            CronEffects::active_log_final("信用额账单未支付产品到期暂停 - 暂停产品 Host ID:{$id}{$outcome}", $uid, 5);
        }
    }

    public static function suspendOverdue(int $id, int $uid, int $invoiceId, int $cutoff): ?array
    {
        return DB::transaction(static function () use ($id, $uid, $invoiceId, $cutoff): ?array {
            // Serialize repayment and suspension in the same invoice-before-host order as expiry.
            $debt = DB::table('invoices')->where('id', $invoiceId)->where('uid', $uid)->lockForUpdate()->first(['id']);
            if (!$debt) {
                return null;
            }
            $host = CreditSuspension::overdueHosts($cutoff)->where('debt.id', $invoiceId)
                ->where('h.id', $id)->where('h.uid', $uid)->lockForUpdate()
                ->first(['h.id', 'h.uid', 'h.productid', 'h.domain', 'h.nextinvoicedate']);
            if (!$host) {
                return null;
            }

            $module = CronEffects::app(Host::class);
            $module->is_admin = true;
            $result = $module->suspend($id, 'due', CronEffects::lang('SERVICE_HAS_EXPIRED'), 0, self::TEMPLATE, $invoiceId);
            if (($result['status'] ?? 0) == 200) {
                DB::afterCommit(static fn () => self::notify($host));
            }

            return $result;
        });
    }

    private static function notify(object $host): void
    {
        try {
            $reply = CronEffects::app(Email::class)->sendEmailBase($host->id, self::TEMPLATE, 'product', true);
            $mail = CronMailResult::fromReply($reply);
            if (!$mail->accepted()) {
                CronEffects::active_log_final("信用额暂停通知邮件{$mail->value} - Host ID:{$host->id}", $host->uid, 5);
            }
        } catch (Throwable $error) {
            CronEffects::report($error);
        }

        try {
            $templates = array_column((array) CronEffects::config('message_template_type'), 'id', 'name');
            $template = $templates['credit_limit_invoice_payment_reminder_host_suspend'] ?? null;
            $sms = CronEffects::app(Sms::class);
            $client = $template ? CronEffects::check_type_is_use($template, $host->uid, $sms) : null;
            if (!$client || empty($client['phonenumber']) || !empty($client['send_close'])) {
                return;
            }
            $date = CronEffects::date('Y-m-d H:i:s', $host->nextinvoicedate);
            $sms->sendSms($template, ($client['phone_code'] ?? '').$client['phonenumber'], [
                'product_name' => DB::table('products')->where('id', $host->productid)->value('name'),
                'hostname' => $host->domain, 'product_end_time' => $date, 'product_terminate_time' => $date,
            ], false, $host->uid);
        } catch (Throwable $error) {
            CronEffects::report($error);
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
