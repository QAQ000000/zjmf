<?php

namespace App\Services\Billing\Home;

use Closure;

/** Bind public overrides and legacy effects to the original payment entry point. */
final readonly class HomePaymentContext
{
    public function __construct(
        public mixed $request,
        private Closure $canUseTemplateInvoice,
        private Closure $templateInvoice,
        private Closure $isTemplateInvoicePayable,
        private Closure $creditPageData,
        private Closure $templatePaymentAmounts,
        private Closure $startPay,
        private Closure $checkInvoice,
        private Closure $finishBalancePayment,
        private Closure $switchGatewayInvoice,
        private Closure $recordGatewayInvoice,
        private Closure $hook,
        private Closure $startGateway,
        private Closure $gatewayEnabled,
        private Closure $gatewayClass,
        private Closure $authorizeGateway,
    ) {}

    public function canUseTemplateInvoice(...$arguments)
    {
        return ($this->canUseTemplateInvoice)(...$arguments);
    }

    public function templateInvoice(...$arguments)
    {
        return ($this->templateInvoice)(...$arguments);
    }

    public function isTemplateInvoicePayable(...$arguments)
    {
        return ($this->isTemplateInvoicePayable)(...$arguments);
    }

    public function creditPageData(...$arguments)
    {
        return ($this->creditPageData)(...$arguments);
    }

    public function templatePaymentAmounts(...$arguments)
    {
        return ($this->templatePaymentAmounts)(...$arguments);
    }

    public function startPay(...$arguments)
    {
        return ($this->startPay)(...$arguments);
    }

    public function checkInvoice(...$arguments)
    {
        return ($this->checkInvoice)(...$arguments);
    }

    public function finishBalancePayment(...$arguments)
    {
        return ($this->finishBalancePayment)(...$arguments);
    }

    public function switchGatewayInvoice(...$arguments)
    {
        return ($this->switchGatewayInvoice)(...$arguments);
    }

    public function recordGatewayInvoice(...$arguments)
    {
        return ($this->recordGatewayInvoice)(...$arguments);
    }

    public function hook(...$arguments)
    {
        return ($this->hook)(...$arguments);
    }

    public function startGateway(...$arguments)
    {
        return ($this->startGateway)(...$arguments);
    }

    public function gatewayEnabled(...$arguments)
    {
        return ($this->gatewayEnabled)(...$arguments);
    }

    public function gatewayClass(...$arguments)
    {
        return ($this->gatewayClass)(...$arguments);
    }

    public function authorizeGateway(...$arguments)
    {
        return ($this->authorizeGateway)(...$arguments);
    }
}
