<?php

namespace App\Services\Logic;

class Invoices
{
    public $is_admin = false;
    /** @see \App\Services\Billing\Core\InvoiceRecords::clientSubtotal() */
    public function clientSubtotal(int $uid, string $status): array
    {
        return (new \App\Services\Billing\Core\InvoiceRecords(new InvoiceContext($this)))->clientSubtotal($uid, $status);
    }

    /** @see \App\Services\Billing\Core\RenewalInvoiceCreation::hasRenew() */
    public function hasRenew($hostid)
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation(new InvoiceContext($this)))->hasRenew($hostid);
    }

    /** @see \App\Services\Billing\Core\RenewalInvoiceCreation::createRenew() */
    public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null, bool $deferEmail = false)
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation(new InvoiceContext($this)))->createRenew($hostid, $pay, $is_cron, $expectedDue, $deferEmail);
    }

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::createCreditLimit() */
    public function createCreditLimit($uid, $pay = 0, $is_cron = false)
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation(new InvoiceContext($this)))->createCreditLimit($uid, $pay, $is_cron);
    }

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::createCreditLimitPrepayment() */
    public function createCreditLimitPrepayment(int $uid): array
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation(new InvoiceContext($this)))->createCreditLimitPrepayment($uid);
    }

    /** @see \App\Services\Billing\Core\RenewalBalancePayment::useCreditPay() */
    public function useCreditPay($invoice_id, ?int $expectedHostId = null)
    {
        return (new \App\Services\Billing\Core\RenewalBalancePayment(new InvoiceContext($this)))->useCreditPay($invoice_id, $expectedHostId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillBalanceRenewal() */
    public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
    {
        return app(InvoiceFulfillmentLock::class)->fulfillment($invoiceId,
            fn () => (new \App\Services\Billing\Core\PaidInvoiceFulfillment(new InvoiceContext($this)))->fulfillBalanceRenewal($invoiceId, $paidTime, $dispatchId));
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::retryBalanceRenewal() */
    public function retryBalanceRenewal(int $dispatchId, int $itemId, int $hostId): array
    {
        return (new \App\Services\Billing\Core\PaidInvoiceFulfillment(new InvoiceContext($this)))->retryBalanceRenewal($dispatchId, $itemId, $hostId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::processPaidInvoice() */
    public function processPaidInvoice($invoiceid, $email = true)
    {
        return (new \App\Services\Billing\Core\PaidInvoicePublication(new InvoiceContext($this)))->processPaidInvoice($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::recordPaidInvoiceDispatch() */
    public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
    {
        (new \App\Services\Billing\Core\PaidInvoicePublication(new InvoiceContext($this)))->recordPaidInvoiceDispatch($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::processPaidInvoiceFinal() */
    public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null, ?int $dispatchId = null)
    {
        return app(InvoiceFulfillmentLock::class)->fulfillment((int) $invoiceid,
            fn () => (new \App\Services\Billing\Core\PaidInvoiceFulfillment(new InvoiceContext($this)))->processPaidInvoiceFinal($invoiceid, $email, $expectedPaidTime, $dispatchId));
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::cancelInvoices() */
    public function cancelInvoices($hid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords(new InvoiceContext($this)))->cancelInvoices($hid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::refundAndApply() */
    public function refundAndApply($invoiceid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords(new InvoiceContext($this)))->refundAndApply($invoiceid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::creditRefund() */
    public function creditRefund($invoiceid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords(new InvoiceContext($this)))->creditRefund($invoiceid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::productDivertCancelInvoices() */
    public function productDivertCancelInvoices($hostid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords(new InvoiceContext($this)))->productDivertCancelInvoices($hostid);
    }
}
