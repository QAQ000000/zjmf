<?php

namespace App\Services\Billing\Home;

use Closure;

/** Share payment operations and preserve overrides on the legacy API entry point. */
final readonly class HomePaymentContext
{
    public function __construct(
        public mixed $request,
        private ?Closure $canUseTemplateInvoice = null,
        private ?Closure $templateInvoice = null,
        private ?Closure $isTemplateInvoicePayable = null,
        private ?Closure $creditPageData = null,
        private ?Closure $templatePaymentAmounts = null,
        private ?Closure $startPay = null,
    ) {}

    public function canUseTemplateInvoice(...$arguments)
    {
        return $this->canUseTemplateInvoice !== null
            ? ($this->canUseTemplateInvoice)(...$arguments)
            : (new PaymentInvoiceAccess($this))->canUseTemplateInvoice(...$arguments);
    }

    public function templateInvoice(...$arguments)
    {
        return $this->templateInvoice !== null
            ? ($this->templateInvoice)(...$arguments)
            : (new PaymentInvoiceAccess($this))->templateInvoice(...$arguments);
    }

    public function isTemplateInvoicePayable(...$arguments)
    {
        return $this->isTemplateInvoicePayable !== null
            ? ($this->isTemplateInvoicePayable)(...$arguments)
            : (new PaymentInvoiceAccess($this))->isTemplateInvoicePayable(...$arguments);
    }

    public function creditPageData(...$arguments)
    {
        return $this->creditPageData !== null
            ? ($this->creditPageData)(...$arguments)
            : (new PaymentInvoiceAccess($this))->creditPageData(...$arguments);
    }

    public function templatePaymentAmounts(...$arguments)
    {
        return $this->templatePaymentAmounts !== null
            ? ($this->templatePaymentAmounts)(...$arguments)
            : (new PaymentInvoiceAccess($this))->templatePaymentAmounts(...$arguments);
    }

    public function startPay(...$arguments)
    {
        return $this->startPay !== null
            ? ($this->startPay)(...$arguments)
            : (new GatewayPayment($this))->startPay(...$arguments);
    }

    public function checkInvoice(...$arguments)
    {
        return (new PaymentInvoiceAccess($this))->checkInvoice(...$arguments);
    }

    public function finishBalancePayment(...$arguments)
    {
        return (new BalancePayment($this))->finishBalancePayment(...$arguments);
    }

    public function switchGatewayInvoice(...$arguments)
    {
        return (new GatewayPayment($this))->switchGatewayInvoice(...$arguments);
    }

    public function recordGatewayInvoice(...$arguments)
    {
        return (new GatewayPayment($this))->recordGatewayInvoice(...$arguments);
    }

    public function startGateway(...$arguments)
    {
        return start_pay(...$arguments);
    }

    public function gatewayEnabled(...$arguments)
    {
        return get_gateway_status(...$arguments);
    }

    public function gatewayClass(...$arguments)
    {
        return cmf_get_plugin_class_shd(...$arguments);
    }

    public function authorizeGateway(...$arguments)
    {
        return pluginIdcsmartauthorize(...$arguments);
    }
}
