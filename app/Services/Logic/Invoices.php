<?php

namespace App\Services\Logic;

class Invoices
{
    public $is_admin = false;
    /** @see \App\Services\Billing\Core\InvoiceRecords::clientSubtotal() */
    public function clientSubtotal(int $uid, string $status): array
    {
        return (new \App\Services\Billing\Core\InvoiceRecords($this->billingContext()))->clientSubtotal($uid, $status);
    }

    /** @see \App\Services\Billing\Core\RenewalInvoiceCreation::hasRenew() */
    public function hasRenew($hostid)
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation($this->billingContext()))->hasRenew($hostid);
    }

    /** @see \App\Services\Billing\Core\RenewalInvoiceCreation::createRenew() */
    public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null, bool $deferEmail = false)
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation($this->billingContext()))->createRenew($hostid, $pay, $is_cron, $expectedDue, $deferEmail);
    }

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::createCreditLimit() */
    public function createCreditLimit($uid, $pay = 0, $is_cron = false)
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation($this->billingContext()))->createCreditLimit($uid, $pay, $is_cron);
    }

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::createCreditLimitPrepayment() */
    public function createCreditLimitPrepayment(int $uid): array
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation($this->billingContext()))->createCreditLimitPrepayment($uid);
    }

    /** @see \App\Services\Billing\Core\RenewalBalancePayment::useCreditPay() */
    public function useCreditPay($invoice_id, ?int $expectedHostId = null)
    {
        return (new \App\Services\Billing\Core\RenewalBalancePayment($this->billingContext()))->useCreditPay($invoice_id, $expectedHostId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillBalanceRenewal() */
    public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
    {
        return app(InvoiceFulfillmentLock::class)->fulfillment($invoiceId,
            fn () => (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->fulfillBalanceRenewal($invoiceId, $paidTime, $dispatchId));
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::retryBalanceRenewal() */
    public function retryBalanceRenewal(int $dispatchId, int $itemId, int $hostId): array
    {
        return (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->retryBalanceRenewal($dispatchId, $itemId, $hostId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::processPaidInvoice() */
    public function processPaidInvoice($invoiceid, $email = true)
    {
        return (new \App\Services\Billing\Core\PaidInvoicePublication($this->billingContext()))->processPaidInvoice($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::recordPaidInvoiceDispatch() */
    public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
    {
        (new \App\Services\Billing\Core\PaidInvoicePublication($this->billingContext()))->recordPaidInvoiceDispatch($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::processPaidInvoiceFinal() */
    public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null, ?int $dispatchId = null)
    {
        return app(InvoiceFulfillmentLock::class)->fulfillment((int) $invoiceid,
            fn () => (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->processPaidInvoiceFinal($invoiceid, $email, $expectedPaidTime, $dispatchId));
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::cancelInvoices() */
    public function cancelInvoices($hid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords($this->billingContext()))->cancelInvoices($hid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::refundAndApply() */
    public function refundAndApply($invoiceid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords($this->billingContext()))->refundAndApply($invoiceid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::creditRefund() */
    public function creditRefund($invoiceid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords($this->billingContext()))->creditRefund($invoiceid);
    }

    /** @see \App\Services\Billing\Core\InvoiceRecords::productDivertCancelInvoices() */
    public function productDivertCancelInvoices($hostid)
    {
        return (new \App\Services\Billing\Core\InvoiceRecords($this->billingContext()))->productDivertCancelInvoices($hostid);
    }

    private function billingContext(): \App\Services\Billing\Core\InvoiceContext
    {
        return new \App\Services\Billing\Core\InvoiceContext(
            invoices: $this,
            effects: [
                'credit_log' => static fn (...$arguments) => credit_log(...$arguments),
                'active_log_final' => static fn (...$arguments) => active_log_final(...$arguments),
                'check_type_is_use' => static fn (...$arguments) => check_type_is_use(...$arguments),
                'getNextTime' => static fn (...$arguments) => getNextTime(...$arguments),
                'getConfig' => static fn (...$arguments) => getConfig(...$arguments),
                'dcim_callback' => static fn (...$arguments) => dcim_callback(...$arguments),
                'asyncCurlMulti' => static fn (...$arguments) => asyncCurlMulti(...$arguments),
                'get_client_ip6' => static fn (...$arguments) => get_client_ip6(...$arguments),
                'getReceiveAdmin' => static fn (...$arguments) => getReceiveAdmin(...$arguments),
                'get_product_condition' => static fn (...$arguments) => get_product_condition(...$arguments),
                'date' => static fn (...$arguments) => date(...$arguments),
                'time' => static fn (...$arguments) => time(...$arguments),
            ],
        );
    }
}
