<?php

namespace App\Http\Controllers\Home;


/**
 * @title 产品升降级
 * @description 接口说明：产品升降级
 */
class UpgradeController extends CommonController
{
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::index() */
	public function index()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->index();
	}
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::upgradeConfigPost() */
	public function upgradeConfigPost()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->upgradeConfigPost();
	}
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::getUpgradeConfigPage() */
	public function getUpgradeConfigPage()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->getUpgradeConfigPage();
	}
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::addPromoCodeToConfig() */
	public function addPromoCodeToConfig()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->addPromoCodeToConfig();
	}
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::removePromoCodeFromConfig() */
	public function removePromoCodeFromConfig()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->removePromoCodeFromConfig();
	}
	/** @see \App\Services\Upgrades\Home\ConfigurationWorkflow::checkoutConfigUpgrade() */
	public function checkoutConfigUpgrade()
	{
		return (new \App\Services\Upgrades\Home\ConfigurationWorkflow($this->request))->checkoutConfigUpgrade();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::upgradeProduct() */
	public function upgradeProduct()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->upgradeProduct();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::upgradeProductPost() */
	public function upgradeProductPost()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->upgradeProductPost();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::getUpgradeProductPage() */
	public function getUpgradeProductPage()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->getUpgradeProductPage();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::addPromoToProduct() */
	public function addPromoToProduct()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->addPromoToProduct();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::RemovePromoFromProduct() */
	public function RemovePromoFromProduct()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->RemovePromoFromProduct();
	}
	/** @see \App\Services\Upgrades\Home\ProductWorkflow::checkoutProductUpgrade() */
	public function checkoutProductUpgrade()
	{
		return (new \App\Services\Upgrades\Home\ProductWorkflow($this->request))->checkoutProductUpgrade();
	}
}
