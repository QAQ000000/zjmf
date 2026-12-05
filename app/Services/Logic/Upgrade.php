<?php

namespace App\Services\Logic;

use Illuminate\Database\Query\Builder;

class Upgrade
{
	public const INCOMPATIBLE_PRODUCT_BINDING = "目标产品与当前实例的供应商或模块绑定不兼容";

	public $lang;
	public function initialize()
	{
		$this->lang = get_system_langs();
	}
	/** @see \App\Services\Upgrades\UpgradeEligibility::judgeUpgradeConfig() */
	public function judgeUpgradeConfig($hid, $type = "configoptions")
	{
		return (new \App\Services\Upgrades\UpgradeEligibility())->judgeUpgradeConfig($hid, $type);
	}
	/** @see \App\Services\Upgrades\UpgradeEligibility::judgeUpgradeConfigError() */
	public function judgeUpgradeConfigError($hid, $type = "configoptions", $uid = 0)
	{
		return (new \App\Services\Upgrades\UpgradeEligibility())->judgeUpgradeConfigError($hid, $type, $uid);
	}
	/** @see \App\Services\Upgrades\UpgradeEligibility::renewInvoices() */
	public function renewInvoices($hid)
	{
		return (new \App\Services\Upgrades\UpgradeEligibility())->renewInvoices($hid);
	}
	public function deleteUpgradeInvoices($hid)
	{
		app(UpgradeOrderWriter::class)->deleteUpgradeInvoices($hid);
	}
	/** @see \App\Services\Upgrades\ConfigurationSelections::checkChange() */
	public function checkChange($hid, $configoptions)
	{
		return (new \App\Services\Upgrades\ConfigurationSelections())->checkChange($hid, $configoptions);
	}
	/** @see \App\Services\Upgrades\ConfigurationSelections::checkChangeText() */
	public function checkChangeText($hid, $configoptions)
	{
		return (new \App\Services\Upgrades\ConfigurationSelections())->checkChangeText($hid, $configoptions);
	}

	/** @see \App\Services\Upgrades\ConfigurationSelections::hostConfigSelections() */
	private function hostConfigSelections($hid): array
	{
		return (new \App\Services\Upgrades\ConfigurationSelections())->hostConfigSelections($hid);
	}

	/** @see \App\Services\Upgrades\ConfigurationSelections::filterDelConfigOptions() */
	protected function filterDelConfigOptions($conf, $filter_conf, $hid, $admin = false)
	{
		return (new \App\Services\Upgrades\ConfigurationSelections())->filterDelConfigOptions($conf, $filter_conf, $hid, $admin);
	}
	/** @see \App\Services\Upgrades\ConfigurationSelections::filterConfigOptions() */
	public function filterConfigOptions($pid, $configoptions, $admin = false)
	{
		return (new \App\Services\Upgrades\ConfigurationSelections())->filterConfigOptions($pid, $configoptions, $admin);
	}
	/** @see \App\Services\Upgrades\BillingDuration::cycleToTime() */
	protected function cycleToTime($billingcycle, $number = 1, $start = 0, $ontrial = "day", $other = false)
	{
		return (new \App\Services\Upgrades\BillingDuration())->cycleToTime($billingcycle, $number, $start, $ontrial, $other);
	}
	/** @see \App\Services\Upgrades\AdminConfigurationChange::upgradeConfigAdmin() */
	public function upgradeConfigAdmin($hid, $configoptions)
	{
		return (new \App\Services\Upgrades\AdminConfigurationChange($this->upgradeContext()))->upgradeConfigAdmin($hid, $configoptions);
	}
	public function upgradeConfigProduct($hid, $configoptions)
	{
	}
	/** @see \App\Services\Upgrades\ConfigurationUpgrade::configLabel() */
	private function configLabel(string $name): string
	{
		return (new \App\Services\Upgrades\ConfigurationUpgrade($this->upgradeContext()))->configLabel($name);
	}

	/** @see \App\Services\Upgrades\ConfigurationUpgrade::withUpgradeOptionPricing() */
	private function withUpgradeOptionPricing(Builder $query, $currencyId, string $cycle): Builder
	{
		return (new \App\Services\Upgrades\ConfigurationUpgrade($this->upgradeContext()))->withUpgradeOptionPricing($query, $currencyId, $cycle);
	}

	/** @see \App\Services\Upgrades\ProductOptionPricing::pricedUpgradeSuboptions() */
	private function pricedUpgradeSuboptions(int $optionId, $currencyId, string $cycle, string $setupField): array
	{
		return (new \App\Services\Upgrades\ProductOptionPricing())->pricedUpgradeSuboptions($optionId, $currencyId, $cycle, $setupField);
	}

	/** @see \App\Services\Upgrades\ConfigurationUpgrade::upgradeConfigCommon() */
	public function upgradeConfigCommon($hid, $configoptions, $currencyid, $admin = false, $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		return (new \App\Services\Upgrades\ConfigurationUpgrade($this->upgradeContext()))->upgradeConfigCommon($hid, $configoptions, $currencyid, $admin, $promo_code, $payment, $checkout, $percent_value);
	}

	/** @see \App\Services\Upgrades\ConfigurationUpgrade::projectConfigurationQuote() */
	private function projectConfigurationQuote(array $quote, $promoCode): array
	{
		return (new \App\Services\Upgrades\ConfigurationUpgrade($this->upgradeContext()))->projectConfigurationQuote($quote, $promoCode);
	}
	/** @see \App\Services\Upgrades\UpgradePromotion::checkUpgradePromo() */
	public function checkUpgradePromo($promo_code, $hid, $new_pid = "", $new_billingcycle = "", $type = "option", $orgin = false)
	{
		return (new \App\Services\Upgrades\UpgradePromotion($this->upgradeContext()))->checkUpgradePromo($promo_code, $hid, $new_pid, $new_billingcycle, $type, $orgin);
	}
	/** @see \App\Services\Upgrades\PaidUpgradeApplication::doUpgrade() */
	public function doUpgrade($upgrade_id)
	{
		return (new \App\Services\Upgrades\PaidUpgradeApplication($this->upgradeContext()))->doUpgrade($upgrade_id);
	}

	/** @see \App\Services\Upgrades\PaidUpgradeCompletion::completePaidUpgrade() */
	public function completePaidUpgrade(int $upgradeId, int $hostId, bool $isAdmin = false): array
	{
		return (new \App\Services\Upgrades\PaidUpgradeCompletion($this->upgradeContext()))->completePaidUpgrade($upgradeId, $hostId, $isAdmin);
	}

	/** @see \App\Services\Upgrades\PaidUpgradeCompletion::finishPaidModule() */
	private function finishPaidModule(int $hostId, ?array $target, ?array $sourceBinding, int $upgradeId, int $recordId, ?DcimUpgradeProgress $progress): bool
	{
		return (new \App\Services\Upgrades\PaidUpgradeCompletion($this->upgradeContext()))->finishPaidModule($hostId, $target, $sourceBinding, $upgradeId, $recordId, $progress);
	}

	/** @see \App\Services\Upgrades\UpgradeEligibility::allowUpgradeProducts() */
	public function allowUpgradeProducts($pid)
	{
		return (new \App\Services\Upgrades\UpgradeEligibility())->allowUpgradeProducts($pid);
	}

	/** @see \App\Services\Upgrades\ProductBinding::canChangeProductBinding() */
	public static function canChangeProductBinding(array $host, array $target, bool $runModule = true): bool
	{
		return \App\Services\Upgrades\ProductBinding::canChangeProductBinding($host, $target, $runModule);
	}

	/** @see \App\Services\Upgrades\ProductBinding::usesSameLocalModule() */
	private static function usesSameLocalModule(array $host, array $target): bool
	{
		return \App\Services\Upgrades\ProductBinding::usesSameLocalModule($host, $target);
	}

	/** @see \App\Services\Upgrades\ProductBinding::canChangeResourceBinding() */
	private static function canChangeResourceBinding(array $host, array $target, bool $runModule, bool $sameSupplier): bool
	{
		return \App\Services\Upgrades\ProductBinding::canChangeResourceBinding($host, $target, $runModule, $sameSupplier);
	}
	/** @see \App\Services\Upgrades\ProductOptionPricing::getProductUpgradeConfig() */
	public function getProductUpgradeConfig($hid, $pid, $billingcycle, $currencyid)
	{
		return (new \App\Services\Upgrades\ProductOptionPricing())->getProductUpgradeConfig($hid, $pid, $billingcycle, $currencyid);
	}
	/** @see \App\Services\Upgrades\ProductUpgrade::upgradeProductCommon() */
	public function upgradeProductCommon($hid, $new_pid, $new_billingcycle, $currency = "", $promo_code = "", $payment = "", $checkout = false, $percent_value = "")
	{
		return (new \App\Services\Upgrades\ProductUpgrade($this->upgradeContext()))->upgradeProductCommon($hid, $new_pid, $new_billingcycle, $currency, $promo_code, $payment, $checkout, $percent_value);
	}

	/** @see \App\Services\Upgrades\UpgradeQueryResults::selectPlanLabel() */
	private static function selectPlanLabel(Builder $query, string $alias): Builder
	{
		return \App\Services\Upgrades\UpgradeQueryResults::selectPlanLabel($query, $alias);
	}

	/** @see \App\Services\Upgrades\UpgradeQueryResults::firstRow() */
	private static function firstRow(Builder $query): ?array
	{
		return \App\Services\Upgrades\UpgradeQueryResults::firstRow($query);
	}

	/** @see \App\Services\Upgrades\UpgradeQueryResults::rows() */
	private static function rows(Builder $query): array
	{
		return \App\Services\Upgrades\UpgradeQueryResults::rows($query);
	}

    private function upgradeContext(): \App\Services\Upgrades\UpgradeContext
    {
        return new \App\Services\Upgrades\UpgradeContext(
            fn (...$arguments) => $this->filterConfigOptions(...$arguments),
            fn (...$arguments) => $this->filterDelConfigOptions(...$arguments),
            fn (...$arguments) => $this->cycleToTime(...$arguments),
            fn (...$arguments) => $this->checkUpgradePromo(...$arguments),
            fn (...$arguments) => $this->renewInvoices(...$arguments),
            fn (...$arguments) => $this->doUpgrade(...$arguments),
            fn (...$arguments) => $this->completePaidUpgrade(...$arguments),
            fn (...$arguments) => $this->allowUpgradeProducts(...$arguments),
            fn (...$arguments) => $this->getProductUpgradeConfig(...$arguments),
            static fn (...$arguments) => hook(...$arguments),
            static fn (...$arguments) => time(...$arguments),
            static fn (...$arguments) => date(...$arguments),
            static fn (...$arguments) => microtime(...$arguments),
        );
    }
}
