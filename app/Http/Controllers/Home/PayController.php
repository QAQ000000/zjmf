<?php

namespace App\Http\Controllers\Home;

use App\Services\Billing\Home as BillingHome;

/**
 * @title 支付
 * @description 接口说明
 */
class PayController extends CommonController
{
	/**
	 * @title 可用【支付】网关列表
	 * @description 接口说明
	 * @author 上官🔪
	 * @url /get_gateways/[:gateways]/
	 * @method get
	 * @param .name:gateways type:string require:1 default:gateways other: desc:模块名[gateways,addons]
	 * @return .id:id
	 * @return .name:网关名
	 * @return .title:描述
	 * @return .module:所属模块
	 */
	public function getGatewayList($module = "gateways")
	{
		$data = gateway_list($module);
		return jsons(["status" => 200, "data" => $data, "msg" => lang("SUCCESS MESSAGE")]);
	}
	/** @see BillingHome\Recharge::rechargePage() */
	public function rechargePage()
	{
		return (new BillingHome\Recharge($this->paymentContext()))->rechargePage();
	}
	/** @see BillingHome\Recharge::recharge() */
	public function recharge()
	{
		return (new BillingHome\Recharge($this->paymentContext()))->recharge();
	}
	/** @see BillingHome\Recharge::checkActivate() */
	private function checkActivate($uid)
	{
		return (new BillingHome\Recharge($this->paymentContext()))->checkActivate($uid);
	}
	/** @see BillingHome\Recharge::checkEnabled() */
	private function checkEnabled()
	{
		return (new BillingHome\Recharge($this->paymentContext()))->checkEnabled();
	}
	/** @see BillingHome\PaymentInvoiceAccess::invoicePage() */
	public function invoicePage(\think\Request $request)
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->invoicePage($request);
	}
	/** @see BillingHome\PaymentInvoiceAccess::useCreditPage() */
	public function useCreditPage()
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->useCreditPage();
	}

	/** @see BillingHome\PaymentInvoiceAccess::canUseTemplateInvoice() */
	public function canUseTemplateInvoice(\think\Request $request): bool
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->canUseTemplateInvoice($request);
	}

	/** @see BillingHome\PaymentInvoiceAccess::templateInvoice() */
	public function templateInvoice(int $uid, mixed $invoiceId, bool $lock = false): ?array
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->templateInvoice($uid, $invoiceId, $lock);
	}

	/** @see BillingHome\PaymentInvoiceAccess::isTemplateInvoicePayable() */
	public function isTemplateInvoicePayable(array $invoice): bool
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->isTemplateInvoicePayable($invoice);
	}

	/** @see BillingHome\PaymentInvoiceAccess::creditPageData() */
	public function creditPageData(array $invoice, int $uid): array
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->creditPageData($invoice, $uid);
	}

	/** @see BillingHome\PaymentInvoiceAccess::creditLimitPageData() */
	public function creditLimitPageData(array $invoice, int $uid): array
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->creditLimitPageData($invoice, $uid);
	}

	/** @see BillingHome\PaymentInvoiceAccess::templatePaymentAmounts() */
	public function templatePaymentAmounts(array $invoice, string $wallet, bool $useBalance): array
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->templatePaymentAmounts($invoice, $wallet, $useBalance);
	}
	/** @see BillingHome\BalancePayment::applyCredit() */
	public function applyCredit(\think\Request $request)
	{
		return (new BillingHome\BalancePayment($this->paymentContext()))->applyCredit($request);
	}

	/** @see BillingHome\BalancePayment::finishBalancePayment() */
	private function finishBalancePayment(array $invoice): array
	{
		return (new BillingHome\BalancePayment($this->paymentContext()))->finishBalancePayment($invoice);
	}
	/** @see BillingHome\CreditPayment::applyCreditLimit() */
	public function applyCreditLimit(\think\Request $request, bool $fromTemplate = false)
	{
		return (new BillingHome\CreditPayment($this->paymentContext()))->applyCreditLimit($request, $fromTemplate);
	}
	/** @see BillingHome\GatewayPayment::startPay() */
	public function startPay(\think\Request $request)
	{
		return (new BillingHome\GatewayPayment($this->paymentContext()))->startPay($request);
	}
	/** @see BillingHome\PaymentInvoiceAccess::checkInvoice() */
	private function checkInvoice($uid, $invoiceid)
	{
		return (new BillingHome\PaymentInvoiceAccess($this->paymentContext()))->checkInvoice($uid, $invoiceid);
	}
	/** @see BillingHome\GatewayPayment::changePaymt() */
	public function changePaymt(\think\Request $request)
	{
		return (new BillingHome\GatewayPayment($this->paymentContext()))->changePaymt($request);
	}

	/** @see BillingHome\GatewayPayment::confirmTemplatePayment() */
	public function confirmTemplatePayment(\think\Request $request, int $invoiceId, bool $useBalance): array
	{
		return (new BillingHome\GatewayPayment($this->paymentContext()))->confirmTemplatePayment($request, $invoiceId, $useBalance);
	}

	/** @see BillingHome\GatewayPayment::switchGatewayInvoice() */
	private function switchGatewayInvoice(array $invoice, string $total): int
	{
		return (new BillingHome\GatewayPayment($this->paymentContext()))->switchGatewayInvoice($invoice, $total);
	}

	/** @see BillingHome\GatewayPayment::recordGatewayInvoice() */
	private function recordGatewayInvoice(int $oldId, int $newId, string $total): void
	{
		(new BillingHome\GatewayPayment($this->paymentContext()))->recordGatewayInvoice($oldId, $newId, $total);
	}

    private function paymentContext(): BillingHome\HomePaymentContext
    {
        return new BillingHome\HomePaymentContext(
            request: $this->request,
            canUseTemplateInvoice: fn (...$arguments) => $this->canUseTemplateInvoice(...$arguments),
            templateInvoice: fn (...$arguments) => $this->templateInvoice(...$arguments),
            isTemplateInvoicePayable: fn (...$arguments) => $this->isTemplateInvoicePayable(...$arguments),
            creditPageData: fn (...$arguments) => $this->creditPageData(...$arguments),
            templatePaymentAmounts: fn (...$arguments) => $this->templatePaymentAmounts(...$arguments),
            startPay: fn (...$arguments) => $this->startPay(...$arguments),
            checkInvoice: fn (...$arguments) => $this->checkInvoice(...$arguments),
            finishBalancePayment: fn (...$arguments) => $this->finishBalancePayment(...$arguments),
            switchGatewayInvoice: fn (...$arguments) => $this->switchGatewayInvoice(...$arguments),
            recordGatewayInvoice: fn (...$arguments) => $this->recordGatewayInvoice(...$arguments),
            hook: static fn (...$arguments) => hook(...$arguments),
            startGateway: static fn (...$arguments) => start_pay(...$arguments),
            gatewayEnabled: static fn (...$arguments) => get_gateway_status(...$arguments),
            gatewayClass: static fn (...$arguments) => cmf_get_plugin_class_shd(...$arguments),
            authorizeGateway: static fn (...$arguments) => pluginIdcsmartauthorize(...$arguments),
        );
    }
}
