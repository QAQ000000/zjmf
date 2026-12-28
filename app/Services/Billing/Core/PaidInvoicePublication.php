<?php

namespace App\Services\Billing\Core;

use App\Services\Logic\InvoiceContext;

final class PaidInvoicePublication
{
    public function __construct(private readonly InvoiceContext $context) {}

	/**
	 * 作者: wyh
	 * 时间: 2020-05-30
	 * 账单支付成功后处理动作
	 * @param  int 	  $invoice_id  账单id
	 * @param  int 	  $email  发送账单支付邮件，默认发送
	 * @return
	 */
	public function processPaidInvoice($invoiceid, $email = true)
	{
		session_write_close();
		$dispatches = app(\App\Services\Logic\PaidInvoiceDispatches::class);
		$dispatchId = $dispatches->record((int) $invoiceid, (bool) $email, (bool) $this->context->invoices->is_admin);
		if ($dispatchId === null) {
			return false;
		}
		if (\Illuminate\Support\Facades\DB::transactionLevel() > 0) {
			\Illuminate\Support\Facades\DB::afterCommit(fn () => self::publishPaidInvoice($dispatches, $dispatchId));
			return true;
		}
		return self::publishPaidInvoice($dispatches, $dispatchId);
	}

	public static function publishPaidInvoice(\App\Services\Logic\PaidInvoiceDispatches $dispatches, int $dispatchId): bool
	{
		if (configuration("shd_process_paid_invoice")) {
			$dispatches->publish($dispatchId);
			return true;
		}
		return $dispatches->publish($dispatchId, inline: true);
	}

	public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
	{
		app(\App\Services\Logic\PaidInvoiceDispatches::class)->record((int) $invoiceid, (bool) $email, (bool) $this->context->invoices->is_admin);
	}

}
