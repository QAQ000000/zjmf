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
	public function batchRenew($hids, $billingcycles)
	{
		return (new Renewal\BatchRenewal($this->renewalContext()))->batchRenew($hids, $billingcycles);
	}
	/** @see Renewal\BatchRenewal::persistBatchRenewal() */
	private function persistBatchRenewal(int $uid, array $hids, array $billingcycles, array $amount_custom, array $expectedInvoices): array
	{
		return (new Renewal\BatchRenewal($this->renewalContext()))->persistBatchRenewal($uid, $hids, $billingcycles, $amount_custom, $expectedInvoices);
	}
	/** @see Renewal\SingleRenewal::renew() */
	public function renew($hid, $billingcycle)
	{
		return (new Renewal\SingleRenewal($this->renewalContext()))->renew($hid, $billingcycle);
	}
	/** @see Renewal\SingleRenewal::persistSingleRenewal() */
	private function persistSingleRenewal(int $uid, int $hid, string $billingcycle, array $expectedInvoices): array
	{
		return (new Renewal\SingleRenewal($this->renewalContext()))->persistSingleRenewal($uid, $hid, $billingcycle, $expectedInvoices);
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
	/** @see Renewal\RenewalInvoiceReplacement::latestRenewalInvoices() */
	private function latestRenewalInvoices(int $uid, array $hostIds, bool $lock = false): array
	{
		return (new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->latestRenewalInvoices($uid, $hostIds, $lock);
	}
	/** @see Renewal\RenewalInvoiceReplacement::removeReplaceableRenewalInvoices() */
	private function removeReplaceableRenewalInvoices(int $uid, array $expectedInvoices): ?string
	{
		return (new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->removeReplaceableRenewalInvoices($uid, $expectedInvoices);
	}
	/** @see Renewal\RenewalInvoiceReplacement::hasLiveCombination() */
	private function hasLiveCombination(int $uid, int $invoiceId, int $parentId): bool
	{
		return (new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->hasLiveCombination($uid, $invoiceId, $parentId);
	}
	/** @see Renewal\RenewalInvoiceReplacement::refundReplacementPayment() */
	private function refundReplacementPayment(int $uid, int $invoiceId, ?string $amount, string $description): void
	{
		(new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->refundReplacementPayment($uid, $invoiceId, $amount, $description);
	}
	/** @see Renewal\RenewalInvoiceReplacement::applyReplacementPayment() */
	private function applyReplacementPayment(int $invoiceId, int $uid, ?string $amountOld, string $total): bool
	{
		return (new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->applyReplacementPayment($invoiceId, $uid, $amountOld, $total);
	}
	/** @see Renewal\RenewalInvoiceReplacement::replacementError() */
	private function replacementError(\Throwable $error): array
	{
		return (new Renewal\RenewalInvoiceReplacement($this->renewalContext()))->replacementError($error);
	}
	/** @see Renewal\RenewalQuote::calculatedPrice() */
	public function calculatedPrice($hostid, $compute_cycle = "", $type = 0, $flags = 1)
	{
		return (new Renewal\RenewalQuote($this->renewalContext()))->calculatedPrice($hostid, $compute_cycle, $type, $flags);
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

	/** @see Renewal\PaidRenewalFulfillment::renewalHost() */
	private function renewalHost(int $itemId): \App\Support\ThinkQueryBuilder
	{
		return (new Renewal\PaidRenewalFulfillment($this->renewalContext()))->renewalHost($itemId);
	}

	/** @see Renewal\PaidRenewalFulfillment::recordRenewal() */
	private function recordRenewal(int $itemId, array $host, bool $completed, string $description): bool
	{
		return (new Renewal\PaidRenewalFulfillment($this->renewalContext()))->recordRenewal($itemId, $host, $completed, $description);
	}

	/** @see Renewal\PaidRenewalFulfillment::notifyRenewal() */
	private function notifyRenewal(Host $Host, array $res): void
	{
		(new Renewal\PaidRenewalFulfillment($this->renewalContext()))->notifyRenewal($Host, $res);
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
