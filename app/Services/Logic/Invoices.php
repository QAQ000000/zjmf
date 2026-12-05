<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;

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
    public function createRenew($hostid, $pay = 0, $is_cron = false, ?int $expectedDue = null)
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation($this->billingContext()))->createRenew($hostid, $pay, $is_cron, $expectedDue);
    }

    /** @see \App\Services\Billing\Core\RenewalInvoiceCreation::renewalInvoices() */
    private function renewalInvoices(int $hostid): Builder
    {
        return (new \App\Services\Billing\Core\RenewalInvoiceCreation($this->billingContext()))->renewalInvoices($hostid);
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

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::persistCreditLimitInvoice() */
    private function persistCreditLimitInvoice(int $uid, bool $prepayment): array
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation($this->billingContext()))->persistCreditLimitInvoice($uid, $prepayment);
    }

    /** @see \App\Services\Billing\Core\CreditLimitInvoiceCreation::creditLimitDebt() */
    private function creditLimitDebt(int $uid): Builder
    {
        return (new \App\Services\Billing\Core\CreditLimitInvoiceCreation($this->billingContext()))->creditLimitDebt($uid);
    }

    /** @see \App\Services\Billing\Core\RenewalBalancePayment::useCreditPay() */
    public function useCreditPay($invoice_id)
    {
        return (new \App\Services\Billing\Core\RenewalBalancePayment($this->billingContext()))->useCreditPay($invoice_id);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillBalanceRenewal() */
    public function fulfillBalanceRenewal(int $invoiceId, int $paidTime, int $dispatchId): bool
    {
        return (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->fulfillBalanceRenewal($invoiceId, $paidTime, $dispatchId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::processPaidInvoice() */
    public function processPaidInvoice($invoiceid, $email = true)
    {
        return (new \App\Services\Billing\Core\PaidInvoicePublication($this->billingContext()))->processPaidInvoice($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::publishPaidInvoice() */
    private function publishPaidInvoice(PaidInvoiceDispatches $dispatches, int $dispatchId): bool
    {
        return (new \App\Services\Billing\Core\PaidInvoicePublication($this->billingContext()))->publishPaidInvoice($dispatches, $dispatchId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoicePublication::recordPaidInvoiceDispatch() */
    public function recordPaidInvoiceDispatch($invoiceid, $email = true): void
    {
        (new \App\Services\Billing\Core\PaidInvoicePublication($this->billingContext()))->recordPaidInvoiceDispatch($invoiceid, $email);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::processPaidInvoiceFinal() */
    public function processPaidInvoiceFinal($invoiceid, $email = true, ?int $expectedPaidTime = null, ?int $dispatchId = null)
    {
        return (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->processPaidInvoiceFinal($invoiceid, $email, $expectedPaidTime, $dispatchId);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillStep() */
    private function fulfillStep(?PaidInvoiceEffects $steps, int $itemId, string $action, callable $operation, bool $atomic = false): void
    {
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->fulfillStep($steps, $itemId, $action, $operation, $atomic);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillHost() */
    private function fulfillHost(int $itemId, int $relid, bool $email, array $invoice, ?PaidInvoiceEffects $steps, array &$async, array &$tracked): void
    {
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->fulfillHost($itemId, $relid, $email, $invoice, $steps, $async, $tracked);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::dispatchHostEffect() */
    private function dispatchHostEffect(?PaidInvoiceEffects $steps, int $itemId, string $action, string $url, array $payload, array &$async, array &$tracked): void
    {
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->dispatchHostEffect($steps, $itemId, $action, $url, $payload, $async, $tracked);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::fulfillCreditLimit() */
    private function fulfillCreditLimit(int $itemId, array $invoice, ?PaidInvoiceEffects $steps): void
    {
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->fulfillCreditLimit($itemId, $invoice, $steps);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::unsuspendPaidHost() */
    private function unsuspendPaidHost(int $hostId, $send = 1): bool
    {
        return (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->unsuspendPaidHost($hostId, $send);
    }

    /** @see \App\Services\Billing\Core\PaidInvoiceFulfillment::postRecharge() */
    private function postRecharge(int $invoiceId, int $uid, string $amount, ?string $notes, int $occurrence): void
    {
        (new \App\Services\Billing\Core\PaidInvoiceFulfillment($this->billingContext()))->postRecharge($invoiceId, $uid, $amount, $notes, $occurrence);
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
                'hook' => static fn (...$arguments) => hook(...$arguments),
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
