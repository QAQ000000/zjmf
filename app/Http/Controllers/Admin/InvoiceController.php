<?php

namespace App\Http\Controllers\Admin;

/**
 * @title 后台账单管理
 * @group 后台账单管理
 */
class InvoiceController extends GetUserController
{
    /** @see \App\Services\Billing\Admin\InvoiceDirectory::searchPage() */
    public function searchPage()
    {
        return (new \App\Services\Billing\Admin\InvoiceDirectory($this->billingContext()))->searchPage();
    }

    /** @see \App\Services\Billing\Admin\InvoiceDirectory::index() */
    public function index()
    {
        return (new \App\Services\Billing\Admin\InvoiceDirectory($this->billingContext()))->index();
    }

    /** @see \App\Services\Billing\Admin\ManualPayments::paid() */
    public function paid()
    {
        return (new \App\Services\Billing\Admin\ManualPayments($this->billingContext()))->paid();
    }

    /** @see \App\Services\Billing\Admin\InvoiceStatusTransitions::unpaid() */
    public function unpaid()
    {
        return (new \App\Services\Billing\Admin\InvoiceStatusTransitions($this->billingContext()))->unpaid();
    }

    /** @see \App\Services\Billing\Admin\InvoiceStatusTransitions::cancelled() */
    public function cancelled()
    {
        return (new \App\Services\Billing\Admin\InvoiceStatusTransitions($this->billingContext()))->cancelled();
    }

    /** @see \App\Services\Billing\Admin\InvoiceStatusTransitions::delete() */
    public function delete()
    {
        return (new \App\Services\Billing\Admin\InvoiceStatusTransitions($this->billingContext()))->delete();
    }

    /** @see \App\Services\Billing\Admin\InvoiceStatusTransitions::duplicate() */
    public function duplicate()
    {
        return (new \App\Services\Billing\Admin\InvoiceStatusTransitions($this->billingContext()))->duplicate();
    }

    /** @see \App\Services\Billing\Admin\InvoiceSummary::summary() */
    public function summary()
    {
        return (new \App\Services\Billing\Admin\InvoiceSummary($this->billingContext()))->summary();
    }

    /** @see \App\Services\Billing\Admin\ManualPayments::addPayPage() */
    public function addPayPage()
    {
        return (new \App\Services\Billing\Admin\ManualPayments($this->billingContext()))->addPayPage();
    }

    /** @see \App\Services\Billing\Admin\ManualPayments::addPay() */
    public function addPay()
    {
        return (new \App\Services\Billing\Admin\ManualPayments($this->billingContext()))->addPay();
    }

    /** @see \App\Services\Billing\Admin\InvoiceOptions::optionPage() */
    public function optionPage()
    {
        return (new \App\Services\Billing\Admin\InvoiceOptions($this->billingContext()))->optionPage();
    }

    /** @see \App\Services\Billing\Admin\InvoiceOptions::option() */
    public function option()
    {
        return (new \App\Services\Billing\Admin\InvoiceOptions($this->billingContext()))->option();
    }

    /** @see \App\Services\Billing\Admin\InvoiceWalletApplications::addPayInvoicePage() */
    public function addPayInvoicePage()
    {
        return (new \App\Services\Billing\Admin\InvoiceWalletApplications($this->billingContext()))->addPayInvoicePage();
    }

    /** @see \App\Services\Billing\Admin\InvoiceWalletApplications::addPayInvoice() */
    public function addPayInvoice()
    {
        return (new \App\Services\Billing\Admin\InvoiceWalletApplications($this->billingContext()))->addPayInvoice();
    }

    /** @see \App\Services\Billing\Admin\InvoiceWalletApplications::applyCreditLimit() */
    public function applyCreditLimit()
    {
        return (new \App\Services\Billing\Admin\InvoiceWalletApplications($this->billingContext()))->applyCreditLimit();
    }

    /** @see \App\Services\Billing\Admin\InvoiceWalletApplications::deletePayInvoice() */
    public function deletePayInvoice()
    {
        return (new \App\Services\Billing\Admin\InvoiceWalletApplications($this->billingContext()))->deletePayInvoice();
    }

    /** @see \App\Services\Billing\Admin\InvoiceRefunds::refundPage() */
    public function refundPage()
    {
        return (new \App\Services\Billing\Admin\InvoiceRefunds($this->billingContext()))->refundPage();
    }

    /** @see \App\Services\Billing\Admin\InvoiceRefunds::refund() */
    public function refund()
    {
        return (new \App\Services\Billing\Admin\InvoiceRefunds($this->billingContext()))->refund();
    }

    /** @see \App\Services\Billing\Admin\InvoiceNotesAndMail::notesPage() */
    public function notesPage()
    {
        return (new \App\Services\Billing\Admin\InvoiceNotesAndMail($this->billingContext()))->notesPage();
    }

    /** @see \App\Services\Billing\Admin\InvoiceNotesAndMail::notes() */
    public function notes()
    {
        return (new \App\Services\Billing\Admin\InvoiceNotesAndMail($this->billingContext()))->notes();
    }

    /** @see \App\Services\Billing\Admin\InvoiceNotesAndMail::invoceEmail() */
    public function invoceEmail()
    {
        return (new \App\Services\Billing\Admin\InvoiceNotesAndMail($this->billingContext()))->invoceEmail();
    }

    /** @see \App\Services\Billing\Admin\InvoiceAccountingItems::editItem() */
    public function editItem()
    {
        return (new \App\Services\Billing\Admin\InvoiceAccountingItems($this->billingContext()))->editItem();
    }

    /** @see \App\Services\Billing\Admin\InvoiceAccountingItems::deleteItems() */
    public function deleteItems()
    {
        return (new \App\Services\Billing\Admin\InvoiceAccountingItems($this->billingContext()))->deleteItems();
    }

    /** @see \App\Services\Billing\Admin\InvoiceAccountingItems::delAccount() */
    public function delAccount()
    {
        return (new \App\Services\Billing\Admin\InvoiceAccountingItems($this->billingContext()))->delAccount();
    }

    /** @see \App\Services\Billing\Admin\LegacyInvoiceSettlement::createRenew() */
    public function createRenew()
    {
        return (new \App\Services\Billing\Admin\LegacyInvoiceSettlement($this->billingContext()))->createRenew();
    }

    /** @see \App\Services\Billing\Admin\LegacyInvoiceSettlement::invoicePayAfterHandle() */
    public function invoicePayAfterHandle($invoiceId)
    {
        return (new \App\Services\Billing\Admin\LegacyInvoiceSettlement($this->billingContext()))->invoicePayAfterHandle($invoiceId);
    }

    /** @see \App\Services\Billing\Admin\InvoiceCombination::getCombineInvoices() */
    public function getCombineInvoices()
    {
        return (new \App\Services\Billing\Admin\InvoiceCombination($this->billingContext()))->getCombineInvoices();
    }

    /** @see \App\Services\Billing\Admin\InvoiceCombination::combineInvoices() */
    public function combineInvoices()
    {
        return (new \App\Services\Billing\Admin\InvoiceCombination($this->billingContext()))->combineInvoices();
    }

    /** @see \App\Services\Billing\Admin\InvoiceDirectory::renew() */
    public function renew()
    {
        return (new \App\Services\Billing\Admin\InvoiceDirectory($this->billingContext()))->renew();
    }

    /** @see \App\Services\Billing\Admin\InvoiceDirectory::invoiceLog() */
    public function invoiceLog()
    {
        return (new \App\Services\Billing\Admin\InvoiceDirectory($this->billingContext()))->invoiceLog();
    }

    private function billingContext(): \App\Services\Billing\Admin\InvoiceContext
    {
        return new \App\Services\Billing\Admin\InvoiceContext(
            request: fn () => $this->request,
            user: fn () => $this->user,
            str: fn () => $this->str,
            lang: fn () => $this->lang,
            mayAccessClient: $this->mayAccessClient(...),
            mayAccessClientId: $this->mayAccessClientId(...),
            restrictsClientScope: $this->restrictsClientScope(...),
            effects: [
                'hook' => static fn (...$arguments) => hook(...$arguments),
                'credit_log' => static fn (...$arguments) => credit_log(...$arguments),
                'active_log_final' => static fn (...$arguments) => active_log_final(...$arguments),
                'check_type_is_use' => static fn (...$arguments) => check_type_is_use(...$arguments),
                'get_product_condition' => static fn (...$arguments) => get_product_condition(...$arguments),
                'get_system_lang' => static fn (...$arguments) => get_system_lang(...$arguments),
                'getNextTime' => static fn (...$arguments) => getNextTime(...$arguments),
                'trace' => static fn (...$arguments) => trace(...$arguments),
                'date' => static fn (...$arguments) => date(...$arguments),
                'time' => static fn (...$arguments) => time(...$arguments),
            ],
        );
    }
}
