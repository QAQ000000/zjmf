<?php

namespace App\Http\Controllers\Home;

use App\Services\Cart\Home as HomeCart;
use App\Services\Logic\Cart;

/**
 * @title 前台购物车
 * @description 接口说明：前台购物车
 */
class CartController extends CommonController
{
	private $imageaddress;
	private $allowSystem;
	private $system;
	private $osIco;
	private $ext = "svg";
    private function homeCartContext(): HomeCart\HomeCartContext
    {
        return new HomeCart\HomeCartContext(
            $this->request, $this->imageaddress, $this->allowSystem, $this->system, $this->osIco, $this->ext,
            fn (...$arguments) => $this->currencyPriority(...$arguments),
            fn (...$arguments) => $this->getLinkAgeList(...$arguments),
            fn (...$arguments) => $this->handleLinkAgeLevel(...$arguments),
            fn (...$arguments) => $this->handleTreeArr(...$arguments),
            fn (...$arguments) => $this->getProductDetail(...$arguments),
            fn (...$arguments) => hook(...$arguments),
            fn (...$arguments) => hook_one(...$arguments),
            fn (...$arguments) => zjmfCurl(...$arguments),
            fn (...$arguments) => apiResourceLog(...$arguments),
            fn (...$arguments) => date(...$arguments),
        );
    }

	public function initialize()
	{
		parent::initialize();
		$this->allowSystem = config("allow_system");
		$this->system = config("system_list");
		$this->imageaddress = config("servers");
		$this->osIco = config("system");
	}
	/** @see HomeCart\ResourceProductImport::getProductType() */
	private function getProductType($pid = 0)
	{
		return (new HomeCart\ResourceProductImport($this->homeCartContext()))->getProductType($pid);
	}
	/** @see HomeCart\ResourceProductImport::setProToNav() */
	private function setProToNav($param, $id)
	{
		return (new HomeCart\ResourceProductImport($this->homeCartContext()))->setProToNav($param, $id);
	}
	/** @see HomeCart\ResourceProductImport::postProductGroups() */
	public function postProductGroups()
	{
		return (new HomeCart\ResourceProductImport($this->homeCartContext()))->postProductGroups();
	}
	/** @see HomeCart\ResourceProductImport::postCreateProducts() */
	public function postCreateProducts()
	{
		return (new HomeCart\ResourceProductImport($this->homeCartContext()))->postCreateProducts();
	}
	/** @see HomeCart\AccountPurchasingQueries::getCredit() */
	public function getCredit()
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->getCredit();
	}
	/** @see HomeCart\AccountPurchasingQueries::getQty() */
	public function getQty()
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->getQty();
	}
	/** @see HomeCart\AccountPurchasingQueries::hostInfo() */
	public function hostInfo()
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->hostInfo();
	}
	/** @see HomeCart\AccountPurchasingQueries::ontrialAndMax() */
	public function ontrialAndMax()
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->ontrialAndMax();
	}
	/** @see HomeCart\AccountPurchasingQueries::summary() */
	public function summary()
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->summary();
	}
	/** @see HomeCart\AccountPurchasingQueries::getEveryDayTotal() */
	private function getEveryDayTotal($month_start)
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->getEveryDayTotal($month_start);
	}
	/** @see HomeCart\AccountPurchasingQueries::getTotalSummary() */
	private function getTotalSummary($start, $end)
	{
		return (new HomeCart\AccountPurchasingQueries($this->homeCartContext()))->getTotalSummary($start, $end);
	}
	/** @see HomeCart\ProductExport::getProducts() */
	public function getProducts()
	{
		return (new HomeCart\ProductExport($this->homeCartContext()))->getProducts();
	}
	/** @see HomeCart\ProductExport::getProductConfig() */
	public function getProductConfig()
	{
		return (new HomeCart\ProductExport($this->homeCartContext()))->getProductConfig();
	}
	/** @see HomeCart\ProductCatalogue::globalSearch() */
	public function globalSearch()
	{
		return (new HomeCart\ProductCatalogue($this->homeCartContext()))->globalSearch();
	}
	/** @see HomeCart\PaymentMethods::getGateway() */
	public function getGateway()
	{
		return (new HomeCart\PaymentMethods($this->homeCartContext()))->getGateway();
	}
	/** @see HomeCart\ProductCatalogue::index() */
	public function index()
	{
		return (new HomeCart\ProductCatalogue($this->homeCartContext()))->index();
	}
	/** @see HomeCart\ProductConfiguration::setConfig() */
	public function setConfig()
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->setConfig();
	}
	/** @see HomeCart\ProductConfiguration::getLinkAgeListJson() */
	public function getLinkAgeListJson()
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->getLinkAgeListJson();
	}
	/** @see HomeCart\ProductConfiguration::getLinkAgeList() */
	public function getLinkAgeList()
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->getLinkAgeList();
	}
	/** @see HomeCart\ProductConfiguration::handleLinkAgeLevel() */
	public function handleLinkAgeLevel($data)
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->handleLinkAgeLevel($data);
	}
	/** @see HomeCart\ProductConfiguration::handleTreeArr() */
	public function handleTreeArr($data)
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->handleTreeArr($data);
	}
	/** @see HomeCart\ProductCatalogue::getProductGroups() */
	private function getProductGroups($first_gid = "")
	{
		return (new HomeCart\ProductCatalogue($this->homeCartContext()))->getProductGroups($first_gid);
	}
	/** @see HomeCart\ProductCatalogue::getProductFirstGroups() */
	private function getProductFirstGroups()
	{
		return (new HomeCart\ProductCatalogue($this->homeCartContext()))->getProductFirstGroups();
	}
	/** @see HomeCart\ProductQuote::getTotal() */
	public function getTotal()
	{
		return (new HomeCart\ProductQuote($this->homeCartContext()))->getTotal();
	}
	/** @see HomeCart\CartContents::getShopDataPage() */
	public function getShopDataPage(\think\Request $request)
	{
		return (new HomeCart\CartContents($this->homeCartContext()))->getShopDataPage($request);
	}
	/** @see HomeCart\CartContents::modifyProductQty() */
	public function modifyProductQty()
	{
		return (new HomeCart\CartContents($this->homeCartContext()))->modifyProductQty();
	}
	/**
	 * @title 结算购物车
	 * @description 结算购物车
	 * @author huanghao
	 * @url         /cart/settle
	 * @method      POST
	 * @time        2019-12-02
	 * @param 		.name:payment type:string require:0 default: other: desc:支付方式 网关列表的名称,不传表示余额支付
	 * @param       .name:pos[] type:array require:0 default: desc:产品在购物车位置标识,i=0,1,2……自然数
	 * @param       .name:checkout type:int require:0 default: desc:1直接结算，0加入购物车
	 * @return      [type]     [description]
	 * @return      invoiceid:账单id(跳转到网关支付页面，可不携带支付方式)
	 */
	public function settle(\think\Request $request)
	{
        $result = app(\App\Services\Cart\CheckoutOrchestrator::class)->checkout(
            $request, $this->request, \App\Services\Cart\CheckoutChannel::Home,
            fn () => [
                'order' => $this->lang['Cart_home_settle_success1'],
                'invoice' => $this->lang['Cart_home_settle_success'],
            ],
            new \App\Services\Cart\CheckoutCallbacks(
                upstream: static fn (...$arguments) => zjmfCurl(...$arguments),
                certified: static fn (...$arguments) => checkCertify(...$arguments),
                trialAllowed: static fn (...$arguments) => judgeOntrialNum(...$arguments),
                forgetGuestCart: static fn () => think_cookie('shop_cookie', null),
            ),
        );
        return jsons($result);
	}
	/** @see HomeCart\CartItems::addToShop() */
	public function addToShop(\think\Request $request)
	{
		return (new HomeCart\CartItems($this->homeCartContext()))->addToShop($request);
	}
	/** @see HomeCart\ProductConfiguration::editToshopPage() */
	public function editToshopPage()
	{
		return (new HomeCart\ProductConfiguration($this->homeCartContext()))->editToshopPage();
	}
	/** @see HomeCart\CartItems::editToShop() */
	public function editToShop(\think\Request $request)
	{
		return (new HomeCart\CartItems($this->homeCartContext()))->editToShop($request);
	}
	/** @see HomeCart\CartPromotions::addPromoToShop() */
	public function addPromoToShop(\think\Request $request)
	{
		return (new HomeCart\CartPromotions($this->homeCartContext()))->addPromoToShop($request);
	}
	/** @see HomeCart\CartPromotions::removePromoToShop() */
	public function removePromoToShop(\think\Request $request)
	{
		return (new HomeCart\CartPromotions($this->homeCartContext()))->removePromoToShop($request);
	}
	/** @see HomeCart\ProductOptions::getOptions() */
	public function getOptions($pid, $currencyid, $admin = false, $cycle = "")
	{
		return (new HomeCart\ProductOptions($this->homeCartContext()))->getOptions($pid, $currencyid, $admin, $cycle);
	}
	/** @see HomeCart\ProductOptions::optionPricing() */
	private function optionPricing($subId, $currencyId, $cycle, array $columns): ?array
	{
		return (new HomeCart\ProductOptions($this->homeCartContext()))->optionPricing($subId, $currencyId, $cycle, $columns);
	}

	/** @see HomeCart\ProductOptions::optionDisplayName() */
	private function optionDisplayName(string $name): string
	{
		return (new HomeCart\ProductOptions($this->homeCartContext()))->optionDisplayName($name);
	}
	/** @see HomeCart\PaymentMethods::currencyPriority() */
	public function currencyPriority($currencyId = "", $uid = "")
	{
		return (new HomeCart\PaymentMethods($this->homeCartContext()))->currencyPriority($currencyId, $uid);
	}
	/** @see HomeCart\CartContents::removeProduct() */
	public function removeProduct(\think\Request $request)
	{
		return (new HomeCart\CartContents($this->homeCartContext()))->removeProduct($request);
	}
	/** @see HomeCart\CartContents::checkoutPage() */
	public function checkoutPage(\think\Request $request)
	{
		return (new HomeCart\CartContents($this->homeCartContext()))->checkoutPage($request);
	}
	/** @see HomeCart\CartContents::clearCart() */
	public function clearCart(\think\Request $request)
	{
		return (new HomeCart\CartContents($this->homeCartContext()))->clearCart($request);
	}
	/** @see HomeCart\DeveloperProductDetails::getDeveloperAppDetail() */
	public function getDeveloperAppDetail()
	{
		return (new HomeCart\DeveloperProductDetails($this->homeCartContext()))->getDeveloperAppDetail();
	}
	/** @see HomeCart\DeveloperCatalogue::indexAppHome() */
	public function indexAppHome()
	{
		return (new HomeCart\DeveloperCatalogue($this->homeCartContext()))->indexAppHome();
	}
	/** @see HomeCart\DeveloperCatalogue::indexAppHomeOrigin() */
	public function indexAppHomeOrigin()
	{
		return (new HomeCart\DeveloperCatalogue($this->homeCartContext()))->indexAppHomeOrigin();
	}
	/** @see HomeCart\DeveloperCatalogue::getMarketApp() */
	public function getMarketApp($type = "", $app_type = "")
	{
		return (new HomeCart\DeveloperCatalogue($this->homeCartContext()))->getMarketApp($type, $app_type);
	}
	/** @see HomeCart\DeveloperCatalogue::appRankingList() */
	public function appRankingList()
	{
		return (new HomeCart\DeveloperCatalogue($this->homeCartContext()))->appRankingList();
	}
	/** @see HomeCart\DeveloperEvaluation::appEvaluation() */
	public function appEvaluation($id)
	{
		return (new HomeCart\DeveloperEvaluation($this->homeCartContext()))->appEvaluation($id);
	}
	/** @see HomeCart\CartConfigurationDetails::setConfToShopData() */
	public function setConfToShopData($data, $req)
	{
		return (new HomeCart\CartConfigurationDetails($this->homeCartContext()))->setConfToShopData($data, $req);
	}
	/** @see HomeCart\CartConfigurationDetails::getProductDetail() */
	public function getProductDetail($param)
	{
		return (new HomeCart\CartConfigurationDetails($this->homeCartContext()))->getProductDetail($param);
	}
	/** @see HomeCart\ProductCatalogue::proList() */
	public function proList()
	{
		return (new HomeCart\ProductCatalogue($this->homeCartContext()))->proList();
	}
}
