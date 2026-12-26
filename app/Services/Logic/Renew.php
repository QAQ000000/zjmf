<?php

namespace App\Services\Logic;

use App\Services\Renewals as Renewal;

class Renew
{
	public $lang;
	public $is_admin = false;
	public $uid;
	private $params = [];
	private $pay_type;
	private array $pricingInputs = [];
	public function __construct()
	{
	}
	public function initialize()
	{
		$this->lang = get_system_langs();
	}
	public function setOtherParams($amount)
	{
		$this->params = $amount;
		return $this;
	}
	public function getOtherParams()
	{
		return $this->params;
	}
	public function setPayType($pay_type)
	{
		$this->pay_type = $pay_type;
		return $this;
	}
	public function getPayType()
	{
		return $this->pay_type;
	}
	public static function isBatchRenewalCycle(mixed $cycle): bool
	{
		return is_string($cycle) && isset(config("price_type", [])[$cycle], config("billing_cycle", [])[$cycle])
			&& !in_array($cycle, ["onetime", "ontrial"], true);
	}
	public static function customAmount(array $amounts, int $hostId): ?string
	{
		$amount = $amounts[$hostId] ?? null;
		if ((!is_int($amount) && !is_float($amount) && !is_string($amount)) || !is_numeric($amount) || !is_finite((float) $amount)) {
			return null;
		}
		return $amount <= 0 ? "0.00" : sprintf("%.2F", $amount);
	}
	/** @see Renewal\RenewalQuote::resourceBatchPrice() */
	public function resourceBatchPrice(int $hostId, string $cycle, int $flag): array
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->resourceBatchPrice($hostId, $cycle, $flag);
	}
	public function deleteRenewInvoice($hid)
	{
		$renew_invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("a.id")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.rel_id", $hid)->where("b.type", "renew")->where("a.status", "Unpaid")->select()->toArray();
		$invoice_ids = array_column($renew_invoices, "id");
		\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->delete();
	}
	public function deleteHostUnpaidUpgradeInvoice($hid)
	{
		$upgrade_invoices = \App\Support\ThinkDbBridge::name("invoices")->alias("a")->field("a.id")->leftJoin("invoice_items b", "a.id = b.invoice_id")->where("b.rel_id", $hid)->where("b.type", "upgrade")->where("a.status", "Unpaid")->select()->toArray();
		$invoice_ids = array_column($upgrade_invoices, "id");
		\App\Support\ThinkDbBridge::name("invoices")->whereIn("id", $invoice_ids)->delete();
		return true;
	}
	/** @see Renewal\BatchRenewal::batchRenew() */
	public function batchRenew($hids, $billingcycles, ?Renewal\RenewalPromotion $promotion = null)
	{
		$this->pricingInputs = [];
		return (new Renewal\BatchRenewal($this->renewalContext()))->batchRenew($hids, $billingcycles, $promotion);
	}
	/** @see Renewal\SingleRenewal::renew() */
	public function renew($hid, $billingcycle, ?Renewal\RenewalPromotion $promotion = null)
	{
		$this->pricingInputs = [];
		return (new Renewal\SingleRenewal($this->renewalContext()))->renew($hid, $billingcycle, $promotion);
	}
	/** @see Renewal\RenewalQuote::renewalEndTime() */
	public function renewalEndTime(array $host, string $cycle): ?int
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->renewalEndTime($host, $cycle);
	}
	/** @see Renewal\RenewalQuote::previewCyclePrice() */
	public function previewCyclePrice(array $host, mixed $requested, array $options, int $hostId, int $currencyId): ?array
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->previewCyclePrice($host, $requested, $options, $hostId, $currencyId);
	}
    public function previewResourceCycles(array $options, int $hostId, int $flag): array
    {
        return (new Renewal\RenewalQuote($this->renewalContext()))->previewResourceCycles($options, $hostId, $flag);
    }
	/** @see Renewal\RenewalQuote::calculatedPrice() */
	public function calculatedPrice($hostid, $compute_cycle = "", $type = 0, $flags = 1)
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->calculatedPrice($hostid, $compute_cycle, $type, $flags);
	}
	/** Explicitly reuse immutable inputs while rendering several renewal preview cycles. */
	public function preparePricingInput(int $hostId, array $known = []): array
	{
		return $this->pricingInputs[$hostId] = (new Renewal\RenewalQuote($this->renewalContext()))->preparePricingInput($hostId, $known);
	}
	/** Prepare only the selected customer's hosts for this preview instance. */
	public function prepareBatchPricingInput(array $hosts, array $currency): array
	{
		return $this->pricingInputs = (new Renewal\RenewalQuote($this->renewalContext()))->prepareBatchPricingInput($hosts, $currency);
	}
	public function pricingInput(int $hostId): ?array
	{
		return $this->pricingInputs[$hostId] ?? null;
	}
	/** @see Renewal\FreeRenewalFulfillment::renewHandleIn() */
	protected function renewHandleIn($billingcycle, $hid)
	{
		return (new Renewal\FreeRenewalFulfillment($this->renewalContext()))->renewHandleIn($billingcycle, $hid);
	}
	/** @see Renewal\PaidRenewalFulfillment::renewHandle() */
	public function renewHandle($id, bool $retryUpstream = false)
	{
		return (new Renewal\PaidRenewalFulfillment($this->renewalContext()))->renewHandle($id, $retryUpstream);
	}

	/** @see Renewal\PaidRenewalFulfillment::completePaidRenewal() */
	public function completePaidRenewal(int $itemId, int $hostId): array
	{
		return (new Renewal\PaidRenewalFulfillment($this->renewalContext()))->completePaidRenewal($itemId, $hostId);
	}

	/** @see Renewal\RenewalQuote::unchangePrice() */
	public function unchangePrice($hid, $billingcycle, $currency_id)
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->unchangePrice($hid, $billingcycle, $currency_id);
	}

    private function renewalContext(): Renewal\RenewalContext
    {
        return new Renewal\RenewalContext(
            $this,
            fn () => $this->params,
            fn (...$arguments) => $this->renewHandleIn(...$arguments),
            [
                'active_log_final' => static fn (...$arguments) => active_log_final(...$arguments),
                'credit_log' => static fn (...$arguments) => credit_log(...$arguments),
                'check_type_is_use' => static fn (...$arguments) => check_type_is_use(...$arguments),
                'trace' => static fn (...$arguments) => trace(...$arguments),
                'date' => static fn (...$arguments) => date(...$arguments),
                'time' => static fn (...$arguments) => time(...$arguments),
                'getNextTime' => static fn (...$arguments) => getNextTime(...$arguments),
                'getUserCurrency' => static fn (...$arguments) => getUserCurrency(...$arguments),
                'getSaleProductUser' => static fn (...$arguments) => getSaleProductUser(...$arguments),
                'gateway_list' => static fn (...$arguments) => gateway_list(...$arguments),
                'quantityStagePrice' => static fn (...$arguments) => quantityStagePrice(...$arguments),
                'resourceUserGradePercent' => static fn (...$arguments) => resourceUserGradePercent(...$arguments),
                'configuration' => static fn (...$arguments) => configuration(...$arguments),
                'judgeQuantity' => static fn (...$arguments) => judgeQuantity(...$arguments),
                'judgeQuantityStage' => static fn (...$arguments) => judgeQuantityStage(...$arguments),
            ],
        );
    }
}
