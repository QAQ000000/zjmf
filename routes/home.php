<?php

use App\Http\Middleware\AdminOAuthCallback;
use App\Http\Middleware\RequireContactPermission;
use App\Support\ContactPermissions;
use Illuminate\Support\Facades\Route;

// Stable public documents precede the legacy one/two/three-segment theme catch-alls.
Route::get('catalog', [App\Http\Controllers\Home\CatalogController::class, 'index'])->name('catalog.index');
Route::get('catalog/index.md', [App\Http\Controllers\Home\CatalogController::class, 'documents']);
Route::get('{section}content/{id}.md', [App\Http\Controllers\Home\ArticleDocumentsController::class, 'show'])
    ->where(['section' => 'news|help', 'id' => '[1-9][0-9]{0,9}'])->name('article.markdown');
Route::get('llms.txt', [App\Http\Controllers\Home\CatalogController::class, 'llms']);
Route::get('articles/index.md', [App\Http\Controllers\Home\CatalogController::class, 'articleIndex']);
Route::get('{errorPage}', static fn () => abort(404))->where('errorPage', '404(?:\.html)?');
Route::get('catalog/groups/{id}.md', [App\Http\Controllers\Home\CatalogController::class, 'group'])->where('id', '[1-9][0-9]{0,9}');
Route::get('catalog/groups/{id}', [App\Http\Controllers\Home\CatalogController::class, 'group'])->where('id', '[1-9][0-9]{0,9}')->name('catalog.group');
Route::get('catalog/products/{id}.md', [App\Http\Controllers\Home\CatalogController::class, 'product'])->where('id', '[1-9][0-9]{0,9}');
Route::get('catalog/products/{id}', [App\Http\Controllers\Home\CatalogController::class, 'product'])->where('id', '[1-9][0-9]{0,9}')->name('catalog.product');
Route::get('catalog/sitemap/{type}-{page}.xml', [App\Http\Controllers\Home\CatalogController::class, 'sitemapPage'])
    ->where(['type' => 'catalog|groups|products|news|help', 'page' => '[1-9][0-9]{0,8}']);
Route::get('sitemap.xml', [App\Http\Controllers\Home\CatalogController::class, 'sitemap']);
Route::get('robots.txt', [App\Http\Controllers\Home\CatalogController::class, 'robots']);
Route::get('catalog/{unmatched}', static fn () => abort(404))->where('unmatched', '.*');

// Payment providers must reach callbacks without a client login session.
Route::any('gateway/{_plugin}/{_controller}/{_action}', [App\Http\Controllers\Home\GatewayController::class, 'index'])
    ->where([
        '_plugin' => '[A-Za-z][A-Za-z0-9_]*',
        '_controller' => '[A-Za-z][A-Za-z0-9_]*',
        '_action' => '[A-Za-z][A-Za-z0-9_]*',
    ])
    ->name('gateway.callback');

Route::post("logout", [App\Http\Controllers\Home\ViewClientsController::class, 'logout']);
Route::middleware(['user.check'])->group(function () {
    Route::get("page", [App\Http\Controllers\Home\ViewClientsController::class, 'page']);
    Route::get("login", [App\Http\Controllers\Home\ViewClientsController::class, 'login']);
    Route::post("login", [App\Http\Controllers\Home\ViewClientsController::class, 'login']);
    Route::get("register", [App\Http\Controllers\Home\ViewClientsController::class, 'register']);
    Route::post("register", [App\Http\Controllers\Home\ViewClientsController::class, 'register']);
    Route::get("pwreset", [App\Http\Controllers\Home\ViewClientsController::class, 'pwreset']);
    Route::post("pwreset", [App\Http\Controllers\Home\ViewClientsController::class, 'pwreset']);
    Route::get("bind", [App\Http\Controllers\Home\ViewClientsController::class, 'bind']);
    Route::post("bind", [App\Http\Controllers\Home\ViewClientsController::class, 'bind']);
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("details", [App\Http\Controllers\Home\ViewClientsController::class, 'details']);
        Route::post("details", [App\Http\Controllers\Home\ViewClientsController::class, 'details']);
        Route::get("security", [App\Http\Controllers\Home\ViewClientsController::class, 'security']);
        Route::get("verified", [App\Http\Controllers\Home\ViewClientsController::class, 'verified']);
        Route::post("verified", [App\Http\Controllers\Home\ViewClientsController::class, 'verified']);
        Route::get("message", [App\Http\Controllers\Home\ViewClientsController::class, 'message']);
        Route::get("systemlog", [App\Http\Controllers\Home\ViewClientsController::class, 'systemlog']);
        Route::get("loginlog", [App\Http\Controllers\Home\ViewClientsController::class, 'loginlog']);
        Route::get("apilog", [App\Http\Controllers\Home\ViewClientsController::class, 'apilog']);
    });
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get("billing", [App\Http\Controllers\Home\ViewClientsController::class, 'billing']);
        Route::any("combinebilling", [App\Http\Controllers\Home\ViewClientsController::class, 'combinebilling']);
        Route::get("viewbilling", [App\Http\Controllers\Home\ViewClientsController::class, 'ViewBilling']);
        Route::get("transaction", [App\Http\Controllers\Home\ViewClientsController::class, 'transaction']);
        Route::get("invoicelist", [App\Http\Controllers\Home\ViewClientsController::class, 'invoicelist']);
        Route::post("invoicelist", [App\Http\Controllers\Home\ViewClientsController::class, 'invoicelist']);
        Route::get("invoicecompany", [App\Http\Controllers\Home\ViewClientsController::class, 'invoicecompany']);
        Route::post("invoicecompany", [App\Http\Controllers\Home\ViewClientsController::class, 'invoicecompany']);
        Route::get("invoiceaddress", [App\Http\Controllers\Home\ViewClientsController::class, 'invoiceaddress']);
        Route::post("invoiceaddress", [App\Http\Controllers\Home\ViewClientsController::class, 'invoiceaddress']);
        Route::get("addfunds", [App\Http\Controllers\Home\ViewClientsController::class, 'addfunds']);
    });
    Route::middleware(RequireContactPermission::class.':tickets')->group(function () {
        Route::get("supporttickets", [App\Http\Controllers\Home\ViewClientsController::class, 'supporttickets']);
        Route::get("submitticket", [App\Http\Controllers\Home\ViewClientsController::class, 'submitticket']);
        Route::get("viewticket", [App\Http\Controllers\Home\ViewClientsController::class, 'viewticket']);
        Route::post("viewticket", [App\Http\Controllers\Home\ViewClientsController::class, 'viewticket']);
        Route::post("submitticket", [App\Http\Controllers\Home\ViewClientsController::class, 'submitticket']);
    });
    Route::get("affiliates", [App\Http\Controllers\Home\ViewClientsController::class, 'affiliates'])->middleware(RequireContactPermission::class.':affiliates');
    // The application store and developer marketplace were retired in b208657 together
    // with DeveloperCatalogue, but these five entries kept pointing at a controller method
    // whose Developer controller no longer exists, so they answered 500 instead of 404.
    Route::any("apps", static fn () => abort(404));
    Route::any("appincome", static fn () => abort(404));
    Route::any("apptransaction", static fn () => abort(404));
    Route::any("applog", static fn () => abort(404));
    Route::get("clientarea", [App\Http\Controllers\Home\ViewClientsController::class, 'clientarea'])
        ->middleware(RequireContactPermission::class.':'.implode(',', ContactPermissions::DASHBOARD));
    Route::get("service", [App\Http\Controllers\Home\ViewClientsController::class, 'service'])->middleware(RequireContactPermission::class.':products');
    // HostPages keeps the legacy ownership redirect before checking the requested order action.
    Route::get("servicedetail", [App\Http\Controllers\Home\ViewClientsController::class, 'servicedetail']);
    Route::post("servicedetail", [App\Http\Controllers\Home\ViewClientsController::class, 'servicedetail']);
    Route::any("mulitrenew", [App\Http\Controllers\Home\ViewClientsController::class, 'mulitrenew'])->middleware(RequireContactPermission::class.':products');
    Route::post("pay", [App\Http\Controllers\Home\ViewClientsController::class, 'pay'])->middleware(RequireContactPermission::class.':invoices');
    Route::get("verify", [App\Http\Controllers\Home\ViewClientsController::class, 'verify']);
    Route::get("news", [App\Http\Controllers\Home\ViewClientsController::class, 'news']);
    Route::get("newslist", [App\Http\Controllers\Home\ViewClientsController::class, 'news']);
    Route::get("newsview", [App\Http\Controllers\Home\ViewClientsController::class, 'newsview']);
    Route::get("knowledgebase", [App\Http\Controllers\Home\ViewClientsController::class, 'knowledgebase']);
    Route::get("knowledgebase/{alias}", [App\Http\Controllers\Home\ViewClientsController::class, 'knowledgebase']);
    Route::get("knowledgebaselist", [App\Http\Controllers\Home\ViewClientsController::class, 'knowledgebase']);
    Route::get("knowledgebaseview", [App\Http\Controllers\Home\ViewClientsController::class, 'knowledgebaseview']);
    Route::get("downloads", [App\Http\Controllers\Home\ViewClientsController::class, 'downloads']);
    Route::get("creditlimit", [App\Http\Controllers\Home\ViewClientsController::class, 'credit'])->middleware(RequireContactPermission::class.':invoices');
    Route::get("apimanage", [App\Http\Controllers\Home\ViewClientsController::class, 'apimanage'])->middleware(RequireContactPermission::class.':profile');
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("contracthost", [App\Http\Controllers\Home\ViewClientsController::class, 'contractHost']);
        Route::get("contract", [App\Http\Controllers\Home\ViewClientsController::class, 'contract']);
    });
    Route::get("authorDown", [App\Http\Controllers\Home\ViewClientsController::class, 'authorDown']);
    Route::get("cart", [App\Http\Controllers\Home\ViewCartController::class, 'cart'])->middleware(App\Http\Middleware\CatalogPurchaseMetadata::class);
    Route::post("cart", [App\Http\Controllers\Home\ViewCartController::class, 'cart'])->middleware(App\Http\Middleware\CatalogPurchaseMetadata::class);
    Route::any("store/{alias}", [App\Http\Controllers\Home\ViewCartController::class, 'cart'])->middleware(App\Http\Middleware\CatalogPurchaseMetadata::class);
    Route::any("buy/{alias}", [App\Http\Controllers\Home\ViewCartController::class, 'cart'])->middleware(App\Http\Middleware\CatalogPurchaseMetadata::class);
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get("credit", [App\Http\Controllers\Home\ViewClientsController::class, 'credit']);
        Route::get("creditdetail", [App\Http\Controllers\Home\ViewClientsController::class, 'creditdetail']);
    });
    Route::get("getLinkAgeList", [App\Http\Controllers\Home\ViewCartController::class, 'getLinkAgeList']);
    Route::get("link_list", [App\Http\Controllers\Home\CartController::class, 'getLinkAgeListJson']);
});
Route::get("", [App\Http\Controllers\Home\ViewController::class, 'index'])->name('web.home');
Route::get("demo/{pid?}", [App\Http\Controllers\Home\DemoController::class, 'demo']);
// Route::get("del_cwxt_home_login", [App\Http\Controllers\Home\IndexController::class, 'del_cwxt_home_login']);
Route::middleware(['zjmf.check'])->group(function () {
    Route::get("index", [App\Http\Controllers\Home\IndexController::class, 'index'])
        ->middleware(RequireContactPermission::class.':'.implode(',', ContactPermissions::DASHBOARD));
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("user_info", [App\Http\Controllers\Home\UserController::class, 'index']);
        Route::put("user_info", [App\Http\Controllers\Home\UserController::class, 'update']);
        Route::post("toggle_second_verify", [App\Http\Controllers\Home\UserController::class, 'toggleSecondVerify']);
        Route::get("second_verify_page", [App\Http\Controllers\Home\UserController::class, 'getSecondVerifyPage']);
        Route::post("second_verify_send", [App\Http\Controllers\Home\UserController::class, 'secondVerifySend']);
        Route::get("get_api_pwd", [App\Http\Controllers\Home\UserController::class, 'getApiPwd']);
        Route::post("modify_api_pwd", [App\Http\Controllers\Home\UserController::class, 'modifyApiPwd']);
        Route::get("auto_api_pwd", [App\Http\Controllers\Home\UserController::class, 'autoApiPwd']);
        Route::get("user_action_log/{page?}", [App\Http\Controllers\Home\UserController::class, 'user_action_log']);
        Route::get("check_origin_phone", [App\Http\Controllers\Home\UserController::class, 'checkOriginPhone']);
        Route::post("bind_phone", [App\Http\Controllers\Home\UserController::class, 'bind_phone_send']);
        Route::post("bind_phone_handle", [App\Http\Controllers\Home\UserController::class, 'bind_phone_handle']);
        Route::post("bind_phone_code", [App\Http\Controllers\Home\UserController::class, 'bind_phone_code']);
        Route::post("bind_phone_change", [App\Http\Controllers\Home\UserController::class, 'bind_phone_change']);
        Route::post("login_sms_reminder", [App\Http\Controllers\Home\UserController::class, 'loginSmsReminder']);
        Route::post("login_email_reminder", [App\Http\Controllers\Home\UserController::class, 'loginEmailReminder']);
        Route::post("remind_send", [App\Http\Controllers\Home\UserController::class, 'remindSend']);
        Route::post("remind_email_send", [App\Http\Controllers\Home\UserController::class, 'remindEmailSend']);
        Route::get("bind_wechat", [App\Http\Controllers\Home\UserController::class, 'bind_wechat']);
        Route::get("bind_wechat_handle/{id}/", [App\Http\Controllers\Home\UserController::class, 'bind_wechat_handle']);
        Route::post("bind_email", [App\Http\Controllers\Home\UserController::class, 'bind_email']);
        Route::post("bind_email_handle", [App\Http\Controllers\Home\UserController::class, 'bind_email_handle']);
        Route::post("change_email", [App\Http\Controllers\Home\UserController::class, 'change_email']);
        Route::post("change_email_handle", [App\Http\Controllers\Home\UserController::class, 'change_email_handle']);
        Route::post('mccert/consent', [App\Http\Controllers\Home\MccertController::class, 'consent']);
        Route::post('mccert/verify', [App\Http\Controllers\Home\MccertController::class, 'verify']);
        Route::get("certifi", [App\Http\Controllers\Home\CertificationController::class, 'Certifi']);
        Route::post("person_certifi_post", [App\Http\Controllers\Home\CertificationController::class, 'personCertifiPost']);
        // Route::post("person_query_post", [App\Http\Controllers\Home\CertificationController::class, 'personQueryPost']);
        Route::post("company_certifi_post", [App\Http\Controllers\Home\CertificationController::class, 'companyCertifiPost']);
        // Route::post("company_query_post", [App\Http\Controllers\Home\CertificationController::class, 'companyQueryPost']);
        Route::post("person_to_company", [App\Http\Controllers\Home\CertificationController::class, 'personToCompany']);
        Route::get("oauthBind", [App\Http\Controllers\Home\OauthBindController::class, 'listing']);
        // Route::post("oauthBind/bind/{dirName?}", [App\Http\Controllers\Home\OauthBindController::class, 'bind']);
        Route::post("oauthBind/untie/{dirName?}", [App\Http\Controllers\Home\OauthBindController::class, 'untie']);
        Route::post("zjmf_finance_api/reset", [App\Http\Controllers\Home\ZjmfFinanceApiController::class, 'resetApiPwd']);
        Route::post("zjmf_finance_api/open", [App\Http\Controllers\Home\ZjmfFinanceApiController::class, 'apiOpen']);
        Route::get("zjmf_finance_api/summary", [App\Http\Controllers\Home\ZjmfFinanceApiController::class, 'summary']);
        Route::get("interflow/accountbind", [App\Http\Controllers\Home\InterflowController::class, 'interflowAccountBindInfo']);
        Route::post("interflow/accountbind", [App\Http\Controllers\Home\InterflowController::class, 'interflowAccountBind']);
    });
    Route::get("get_areas", [App\Http\Controllers\Home\UserController::class, 'getAreas']);
    Route::post("modify_password", [App\Http\Controllers\Home\UserController::class, 'modifyPassword']);
    Route::post("logOut", [App\Http\Controllers\Home\UserController::class, 'logOut']);
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("sys_messgage", [App\Http\Controllers\Home\SystemMessageController::class, 'getMessageList']);
        Route::get("sys_messgage_unread", [App\Http\Controllers\Home\SystemMessageController::class, 'getUnreadList']);
        Route::post("read_messgage", [App\Http\Controllers\Home\SystemMessageController::class, 'readSystemMessage']);
        Route::post("delete_messgage", [App\Http\Controllers\Home\SystemMessageController::class, 'deleteSystemMessage']);
    });
    Route::middleware(RequireContactPermission::class.':affiliates')->group(function () {
        Route::get("affpage", [App\Http\Controllers\Home\UserAffiliateController::class, 'affpage']);
        Route::get("activation", [App\Http\Controllers\Home\UserAffiliateController::class, 'activation']);
        Route::get("affindex", [App\Http\Controllers\Home\UserAffiliateController::class, 'affindex']);
        Route::get("useraffi_list", [App\Http\Controllers\Home\UserAffiliateController::class, 'useraffilist']);
        Route::post("withdraw", [App\Http\Controllers\Home\UserAffiliateController::class, 'withdraw']);
        Route::any("withdrawrecord", [App\Http\Controllers\Home\UserAffiliateController::class, 'withdrawrecord']);
        Route::any("affbuyrecord", [App\Http\Controllers\Home\UserAffiliateController::class, 'affbuyrecord']);
    });
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("certifi_ping", [App\Http\Controllers\Home\CertificationController::class, 'ping']);
        Route::get("contract/host", [App\Http\Controllers\Home\ContractController::class, 'host']);
        Route::post("contract/base_info", [App\Http\Controllers\Home\ContractController::class, 'contractBaseInfo']);
        Route::post("contract/contract", [App\Http\Controllers\Home\ContractController::class, 'contractCreate']);
        Route::get("contract/contract_page", [App\Http\Controllers\Home\ContractController::class, 'contract']);
        Route::post("contract/contract_sign", [App\Http\Controllers\Home\ContractController::class, 'contractSign']);
        Route::post("contract/contract/{id}", [App\Http\Controllers\Home\ContractController::class, 'contractPost']);
        Route::get("contract/contract", [App\Http\Controllers\Home\ContractController::class, 'contractList']);
        Route::get("contract/download/{id}", [App\Http\Controllers\Home\ContractController::class, 'download']);
        Route::get("contract/post/{id}", [App\Http\Controllers\Home\ContractController::class, 'postPage']);
        Route::post("contract/post/{id}", [App\Http\Controllers\Home\ContractController::class, 'postPost']);
        // Route::get("contract/post_cancel/{id}", [App\Http\Controllers\Home\ContractController::class, 'postCancel']);
        Route::post("contract/cancel/{id}", [App\Http\Controllers\Home\ContractController::class, 'cancel']);
        Route::delete("contract/delete/{id}", [App\Http\Controllers\Home\ContractController::class, 'delete']);
        Route::get("contract/mail/{id}", [App\Http\Controllers\Home\ContractController::class, 'mail']);
    });
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::post("orders", [App\Http\Controllers\Home\OrderController::class, 'orders']);
        Route::post("check_order", [App\Http\Controllers\Home\OrderController::class, 'checkOrder']);
        // [missing in source] Route::post("queryMerchantOrder", [App\Http\Controllers\Plugin\Wx_payController::class, 'index']);
        Route::get("get_gateways/{module?}", [App\Http\Controllers\Home\PayController::class, 'getGatewayList']);
        Route::get("recharge_page", [App\Http\Controllers\Home\PayController::class, 'rechargePage']);
        Route::post("recharge", [App\Http\Controllers\Home\PayController::class, 'recharge']);
        // Route::get("order_list", [App\Http\Controllers\Home\PayController::class, 'orderList']);
        Route::post("start_pay", [App\Http\Controllers\Home\PayController::class, 'startPay']);
        Route::get("use_credit_page", [App\Http\Controllers\Home\PayController::class, 'useCreditPage']);
        Route::post("invoice_page", [App\Http\Controllers\Home\PayController::class, 'invoicePage']);
        Route::post("apply_credit", [App\Http\Controllers\Home\PayController::class, 'applyCredit']);
    });
    Route::middleware(RequireContactPermission::class.':tickets')->group(function () {
        Route::post("ticket/evaluate", [App\Http\Controllers\Home\TicketController::class, 'evaluate']);
        Route::get("ticket/list", [App\Http\Controllers\Home\TicketController::class, 'getList']);
    });
    // Checkout checks orders before settlement and preserves its legacy 406 response.
    Route::post("cart/settle", [App\Http\Controllers\Home\CartController::class, 'settle']);
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get("cartgateway", [App\Http\Controllers\Home\CartController::class, 'getGateway']);
        Route::delete("invoices/{id}", [App\Http\Controllers\Home\UserInvoiceController::class, 'deleteOrder']);
        Route::get("get_invoices", [App\Http\Controllers\Home\UserInvoiceController::class, 'getInvoices']);
        Route::get("get_invoices_detail", [App\Http\Controllers\Home\UserInvoiceController::class, 'getInvoicesDetail']);
        // Route::get("finance_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'financeRecord']);
        Route::get("accounts_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'accountsRecord']);
        Route::get("credit_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'creditRecord']);
        // Route::get("consume_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'consumeRecord']);
        Route::get("recharge_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'rechargeRecord']);
        Route::get("refund_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'refundRecord']);
        Route::get("withdraw_record", [App\Http\Controllers\Home\UserInvoiceController::class, 'withdrawRecord']);
        Route::get("get_combine_invoices", [App\Http\Controllers\Home\UserInvoiceController::class, 'getCombineInvoices']);
        Route::post("combine_invoices", [App\Http\Controllers\Home\UserInvoiceController::class, 'combineInvoices']);
    });
    // These detail actions use the products guard in their services and preserve legacy empty/400/406 responses.
    Route::get("getHostStatus", [App\Http\Controllers\Home\HostController::class, 'getHostStatus']);
    // Existing actions previously exposed by TP5 Route::controller("host", "home/Host").
    Route::get("host/upgradehost", [App\Http\Controllers\Home\HostController::class, 'getUpgradeHost']);
    Route::get("host/details", [App\Http\Controllers\Home\HostController::class, 'getDetails']);
    Route::get("host/product", [App\Http\Controllers\Home\HostController::class, 'getProduct']);
    Route::get("host/chart", [App\Http\Controllers\Home\HostController::class, 'getChart']);
    Route::get("host/moudle", [App\Http\Controllers\Home\HostController::class, 'getMoudle']);
    Route::get("host/flowpacket", [App\Http\Controllers\Home\HostController::class, 'getFlowpacket']);
    Route::get("host/header", [App\Http\Controllers\Home\HostController::class, 'getHeader']);
    Route::get("host/renewpage", [App\Http\Controllers\Home\HostController::class, 'getRenewPage']);
    Route::get("host/renewpageview", [App\Http\Controllers\Home\HostController::class, 'getRenewPageView']);
    Route::get("host/hostrecharge", [App\Http\Controllers\Home\HostController::class, 'getHostRecharge']);
    Route::get("host/dedicatedserver", [App\Http\Controllers\Home\HostController::class, 'getDedicatedServer']);
    Route::get("host/hoststatus", [App\Http\Controllers\Home\HostController::class, 'getHostStatus']);
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::get("host/list", [App\Http\Controllers\Home\HostController::class, 'getList']);
        Route::get("host/down", [App\Http\Controllers\Home\HostController::class, 'getDown']);
        Route::get("host/cancel", [App\Http\Controllers\Home\HostController::class, 'getCancel']);
        Route::get("host/cloudos", [App\Http\Controllers\Home\HostController::class, 'getCloudOs']);
        Route::get("host/cancelpage", [App\Http\Controllers\Home\HostController::class, 'getCancelPage']);
        Route::get("host/trafficusage", [App\Http\Controllers\Home\HostController::class, 'getTrafficUsage']);
        Route::post("host/batchrenewpage", [App\Http\Controllers\Home\HostController::class, 'postBatchRenewPage']);
        Route::get("/upgrade/index/{hid}", [App\Http\Controllers\Home\UpgradeController::class, 'index']);
        Route::get("/upgrade/upgrade_config_page", [App\Http\Controllers\Home\UpgradeController::class, 'getUpgradeConfigPage']);
        Route::get("/upgrade/upgrade_product/{hid}", [App\Http\Controllers\Home\UpgradeController::class, 'upgradeProduct']);
        Route::get("/upgrade/upgrade_product_page", [App\Http\Controllers\Home\UpgradeController::class, 'getUpgradeProductPage']);
    });
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post("host/remark", [App\Http\Controllers\Home\HostController::class, 'postRemark']);
        Route::post("host/savecate", [App\Http\Controllers\Home\HostController::class, 'postSaveCate']);
        Route::delete("host/cate", [App\Http\Controllers\Home\HostController::class, 'deleteCate']);
        Route::post("host/transfercate", [App\Http\Controllers\Home\HostController::class, 'postTransferCate']);
        Route::post("host/nametouser", [App\Http\Controllers\Home\HostController::class, 'postNameToUser']);
        Route::post("host/transfer", [App\Http\Controllers\Home\HostController::class, 'postTransfer']);
        Route::post("host/canceltranfer", [App\Http\Controllers\Home\HostController::class, 'postCancelTranfer']);
        Route::post("host/receivetranfer", [App\Http\Controllers\Home\HostController::class, 'postReceiveTranfer']);
        Route::post("host/refusetranfer", [App\Http\Controllers\Home\HostController::class, 'postRefuseTranfer']);
        Route::post("host/autorenew", [App\Http\Controllers\Home\HostController::class, 'postAutoRenew']);
        Route::post("host/setdownstream", [App\Http\Controllers\Home\HostController::class, 'postSetDownStream']);
    });
    Route::middleware(RequireContactPermission::class.':orders')->group(function () {
        Route::post("host/renew", [App\Http\Controllers\Home\HostController::class, 'postRenew']);
        Route::post("host/batchrenew", [App\Http\Controllers\Home\HostController::class, 'postBatchRenew']);
        Route::post("host/hourdayrenew", [App\Http\Controllers\Home\HostController::class, 'postHourDayRenew']);
        Route::post("host/cycletomonyear", [App\Http\Controllers\Home\HostController::class, 'postCycleToMonYear']);
        Route::post("host/cancel", [App\Http\Controllers\Home\HostController::class, 'postCancel']);
        Route::delete("host/cancel", [App\Http\Controllers\Home\HostController::class, 'deleteCancel']);
        Route::post("/upgrade/upgrade_config_post", [App\Http\Controllers\Home\UpgradeController::class, 'upgradeConfigPost']);
        Route::post("/upgrade/add_promo_code", [App\Http\Controllers\Home\UpgradeController::class, 'addPromoCodeToConfig']);
        Route::post("/upgrade/remove_promo_code", [App\Http\Controllers\Home\UpgradeController::class, 'removePromoCodeFromConfig']);
        Route::post("/upgrade/checkout_config_upgrade", [App\Http\Controllers\Home\UpgradeController::class, 'checkoutConfigUpgrade']);
        Route::post("/upgrade/upgrade_product_post", [App\Http\Controllers\Home\UpgradeController::class, 'upgradeProductPost']);
        Route::post("/upgrade/add_promo_code_product", [App\Http\Controllers\Home\UpgradeController::class, 'addPromoToProduct']);
        Route::post("/upgrade/remove_promo_code_product", [App\Http\Controllers\Home\UpgradeController::class, 'RemovePromoFromProduct']);
        Route::post("/upgrade/checkout_upgrade_product", [App\Http\Controllers\Home\UpgradeController::class, 'checkoutProductUpgrade']);
    });
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get("credit_limit", [App\Http\Controllers\Home\CreditLimitController::class, 'index']);
        Route::get("credit_limit/list", [App\Http\Controllers\Home\CreditLimitController::class, 'list']);
        Route::get("credit_limit/user_invoice", [App\Http\Controllers\Home\CreditLimitController::class, 'userInvoice']);
        Route::get("credit_limit/user_invoice_detail", [App\Http\Controllers\Home\CreditLimitController::class, 'creditLimitInvoice']);
        Route::post("credit_limit/prepayment", [App\Http\Controllers\Home\CreditLimitController::class, 'creditLimitPrepayment']);
    });
    Route::middleware(RequireContactPermission::class.':contacts')->group(function () {
        Route::get("contacts/index", [App\Http\Controllers\Home\ContactsController::class, 'index']);
        Route::post("contacts/save", [App\Http\Controllers\Home\ContactsController::class, 'save']);
        Route::delete("contacts/del", [App\Http\Controllers\Home\ContactsController::class, 'delete']);
    });
    Route::get("user_logs", [App\Http\Controllers\Home\RecordLogController::class, 'getUserLogs'])->middleware(RequireContactPermission::class.':profile');
    Route::get("user_logdcims", [App\Http\Controllers\Home\RecordLogController::class, 'getUserLogDcs'])->middleware(RequireContactPermission::class.':products');
    Route::middleware(RequireContactPermission::class.':tickets')->group(function () {
        Route::get("ticket/department", [App\Http\Controllers\Home\TicketController::class, 'getDepartmentList']);
        Route::get("ticket/get_custom", [App\Http\Controllers\Home\TicketController::class, 'getTicketCustom']);
        Route::get("ticket/ticket_page", [App\Http\Controllers\Home\TicketController::class, 'getOpenTicketPage']);
        Route::post("ticket/create", [App\Http\Controllers\Home\TicketController::class, 'createTicket']);
        Route::get("ticket/detail", [App\Http\Controllers\Home\TicketController::class, 'ticketDetail']);
        Route::post("ticket/reply", [App\Http\Controllers\Home\TicketController::class, 'replyTicket']);
        Route::post("ticket/close", [App\Http\Controllers\Home\TicketController::class, 'closeTicket']);
        Route::post("ticket/download", [App\Http\Controllers\Home\TicketController::class, 'downloadAttachment']);
    });
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::post("dcim/check_reinstall", [App\Http\Controllers\Home\DcimController::class, 'checkReinstall']);
        Route::get("dcim/resintall_status", [App\Http\Controllers\Home\DcimController::class, 'getReinstallStatus']);
        Route::get("dcim/traffic_usage", [App\Http\Controllers\Home\DcimController::class, 'getTrafficUsage']);
        Route::post("dcim/refresh_all_power_status", [App\Http\Controllers\Home\DcimController::class, 'refreshPowerStatus']);
        Route::post("dcim/traffic", [App\Http\Controllers\Home\DcimController::class, 'traffic']);
        Route::post("dcim/check_all_status", [App\Http\Controllers\Home\DcimController::class, 'checkAllReinstallStatus']);
        Route::get("dcim/detail", [App\Http\Controllers\Home\DcimController::class, 'detail']);
        Route::post("dcim/refresh_power_status", [App\Http\Controllers\Home\DcimController::class, 'refreshServerPowerStatus']);
        Route::get('hosts/{id}/security-groups', [App\Http\Controllers\Home\SecurityGroupController::class, 'handle'])->whereNumber('id');
    });
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post("dcim/buy_flow_packet", [App\Http\Controllers\Home\DcimController::class, 'buyFlowPacket']);
        Route::post("dcim/buy_reinstall_times", [App\Http\Controllers\Home\DcimController::class, 'buyReinstallTimes']);
        Route::post("dcim/on", [App\Http\Controllers\Home\DcimController::class, 'on']);
        Route::post("dcim/off", [App\Http\Controllers\Home\DcimController::class, 'off']);
        Route::post("dcim/reboot", [App\Http\Controllers\Home\DcimController::class, 'reboot']);
        Route::post("dcim/bmc", [App\Http\Controllers\Home\DcimController::class, 'bmc']);
        Route::post("dcim/kvm", [App\Http\Controllers\Home\DcimController::class, 'kvm']);
        Route::post("dcim/ikvm", [App\Http\Controllers\Home\DcimController::class, 'ikvm']);
        Route::post("dcim/reinstall", [App\Http\Controllers\Home\DcimController::class, 'reinstall']);
        Route::post("dcim/rescue", [App\Http\Controllers\Home\DcimController::class, 'rescue']);
        Route::post("dcim/crack_pass", [App\Http\Controllers\Home\DcimController::class, 'crackPass']);
        Route::post("dcim/cancel_task", [App\Http\Controllers\Home\DcimController::class, 'cancelReinstall']);
        Route::post("dcim/unsuspend_reinstall", [App\Http\Controllers\Home\DcimController::class, 'unsuspendReload']);
        Route::post("dcim/novnc", [App\Http\Controllers\Home\DcimController::class, 'novnc']);
        Route::post("dcim/hide_result", [App\Http\Controllers\Home\DcimController::class, 'hideLastResult']);
        Route::post('hosts/{id}/security-groups/{action}', [App\Http\Controllers\Home\SecurityGroupController::class, 'handle'])
            ->whereNumber('id')->whereIn('action', ['create', 'save', 'delete', 'apply', 'unlink']);
    });
    // The default provision action selects products or manageproducts by operation.
    Route::post("provision/default", [App\Http\Controllers\Home\ProvisionController::class, 'execute']);
    Route::post("provision/upstream-info", [App\Http\Controllers\Home\ProvisionController::class, 'upstreamInfo'])->middleware(RequireContactPermission::class.':products');
    Route::post("provision/custom/{id}", [App\Http\Controllers\Home\ProvisionController::class, 'customFunc'])->middleware(RequireContactPermission::class.':manageproducts');
    Route::get("provision/chart/{id}", [App\Http\Controllers\Home\ProvisionController::class, 'getChartData']);
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post("/provision/button", [App\Http\Controllers\Home\ProvisionController::class, 'execCustomButton']);
        Route::post("/provision/sslCertFunc", [App\Http\Controllers\Home\ProvisionController::class, 'sslCertCustomButton']);
    });
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::get("/provision/certDown/{orderNo}", [App\Http\Controllers\Home\ProvisionController::class, 'sslCertDown']);
        Route::post("/zjmf_api/provision/custom/content", [App\Http\Controllers\Home\ProvisionController::class, 'postClientAreaContent']);
    });
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("navindex", [App\Http\Controllers\Home\CommonController::class, 'index']);
        Route::get("addindex_page", [App\Http\Controllers\Home\CommonController::class, 'addindexPage']);
        Route::post("addindex_post", [App\Http\Controllers\Home\CommonController::class, 'addindexPost']);
        Route::post("addindex_del", [App\Http\Controllers\Home\CommonController::class, 'addindexDel']);
    });
    Route::get("create_list", [App\Http\Controllers\Home\IndexController::class, 'createList'])->middleware(RequireContactPermission::class.':products');
    Route::post("cart/clear", [App\Http\Controllers\Home\CartController::class, 'clearCart'])->middleware(RequireContactPermission::class.':orders');
    Route::post("uploads", [App\Http\Controllers\Home\UploadController::class, 'upload'])->middleware(RequireContactPermission::class.':tickets,profile');
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post("upper/dcim_client/reinstall", [App\Http\Controllers\Home\UpperReachesController::class, 'dcimClientReinstall']);
        Route::post("upper/dcim_client/crack_pass", [App\Http\Controllers\Home\UpperReachesController::class, 'dcimClientCrackPass']);
        Route::post("upper/dcim_client/cancel_task", [App\Http\Controllers\Home\UpperReachesController::class, 'dcimClientCancelReinstall']);
    });
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::post("upper/dcim_client/resintall_status", [App\Http\Controllers\Home\UpperReachesController::class, 'dcimClientReinstallStatus']);
        Route::post("upper/dcim_client/get_os", [App\Http\Controllers\Home\UpperReachesController::class, 'dcimClientGetOs']);
    });
    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        // Existing actions previously exposed by TP5 Route::controller("voucher", "home/Voucher").
        Route::get("voucher/arealist", [App\Http\Controllers\Home\VoucherController::class, 'getAreaList']);
        Route::get("voucher/currency", [App\Http\Controllers\Home\VoucherController::class, 'getCurrency']);
        Route::get("voucher/voucherlist", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherList']);
        Route::get("voucher/voucherdetail", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherDetail']);
        Route::get("voucher/voucherrequest", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherRequest']);
        Route::get("voucher/issuevoucher", [App\Http\Controllers\Home\VoucherController::class, 'getIssueVoucher']);
        Route::post("voucher/issuevoucher", [App\Http\Controllers\Home\VoucherController::class, 'postIssueVoucher']);
        Route::get("voucher/voucherinfolist", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherInfoList']);
        Route::get("voucher/voucherinfo", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherInfo']);
        Route::post("voucher/voucherinfo", [App\Http\Controllers\Home\VoucherController::class, 'postVoucherInfo']);
        Route::delete("voucher/voucherinfo", [App\Http\Controllers\Home\VoucherController::class, 'deleteVoucherInfo']);
        Route::get("voucher/voucherpostlist", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherPostList']);
        Route::get("voucher/voucherpost", [App\Http\Controllers\Home\VoucherController::class, 'getVoucherPost']);
        Route::post("voucher/voucherpost", [App\Http\Controllers\Home\VoucherController::class, 'postVoucherPost']);
        Route::delete("voucher/voucherpost", [App\Http\Controllers\Home\VoucherController::class, 'deleteVoucherPost']);
        Route::post("voucher/voucherdefaultpost", [App\Http\Controllers\Home\VoucherController::class, 'postVoucherDefaultPost']);
    });
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::any("product_divert/pushserver", [App\Http\Controllers\Home\ViewProductDivertController::class, 'pushserver']);
        Route::get("product_divert/pushpulllist", [App\Http\Controllers\Home\ViewProductDivertController::class, 'pushpulllist']);
        Route::any("product_divert/pullserver", [App\Http\Controllers\Home\ViewProductDivertController::class, 'pullserver']);
        Route::post("product_divert/postNameToUser", [App\Http\Controllers\Home\ProductDivertController::class, 'postNameToUser']);
        Route::post("product_divert/pushrefuse", [App\Http\Controllers\Home\ViewProductDivertController::class, 'pushrefuse']);
        Route::post("product_divert/pullrefuse", [App\Http\Controllers\Home\ViewProductDivertController::class, 'pullrefuse']);
        Route::post("product_divert/verificationResult", [App\Http\Controllers\Home\ViewProductDivertController::class, 'verificationResult']);
    });
    Route::any("product_divert/servicedetail", [App\Http\Controllers\Home\ViewClientsController::class, 'servicedetail']);
});
Route::middleware(['user.check'])->group(function () {
    Route::get("login_register_index", [App\Http\Controllers\Home\LoginController::class, 'LoginRegisterIndex']);
    Route::post("register_phone_send", [App\Http\Controllers\Home\RegisterController::class, 'registerPhoneSend']);
    Route::post("register_email_send", [App\Http\Controllers\Home\RegisterController::class, 'registerEmailSend']);
    Route::post("register_phone", [App\Http\Controllers\Home\RegisterController::class, 'registerPhone']);
    Route::post("register_email", [App\Http\Controllers\Home\RegisterController::class, 'registerEmail']);
    Route::post("reset_phone_send", [App\Http\Controllers\Home\RegisterController::class, 'resetPhoneSend']);
    Route::post("reset_email_send", [App\Http\Controllers\Home\RegisterController::class, 'resetEmailSend']);
    Route::post("reset_phone", [App\Http\Controllers\Home\RegisterController::class, 'passPhoneReset']);
    Route::post("reset_email", [App\Http\Controllers\Home\RegisterController::class, 'passEmailReset']);
    Route::get("wechat_login", [App\Http\Controllers\Home\WechatController::class, 'index']);
    Route::get("get_wechat_config", [App\Http\Controllers\Home\WechatController::class, 'get_wechat_config']);
    Route::get("wechat_login_handle", [App\Http\Controllers\Home\WechatController::class, 'login_handle']);
    Route::get("mobile_login_page", [App\Http\Controllers\Home\LoginController::class, 'mobileLoginVerifyPage']);
    Route::post("login_send", [App\Http\Controllers\Home\LoginController::class, 'mobileSend']);
    Route::post("mobile_login", [App\Http\Controllers\Home\LoginController::class, 'mobileLoginVerify']);
    Route::post("login_pass_phone", [App\Http\Controllers\Home\LoginController::class, 'phonePassLogin']);
    Route::post("login_pass_email", [App\Http\Controllers\Home\LoginController::class, 'emailLogin']);
    // Route::post("resource_login_supplier", [App\Http\Controllers\Home\LoginController::class, 'resourceLogin']);
    Route::any("loginAccessToken", [App\Http\Controllers\Home\ViewClientsController::class, 'loginAccessToken']);
    Route::get("cart/all", [App\Http\Controllers\Home\CartController::class, 'getProducts']);
    Route::get("cart/get_product_config", [App\Http\Controllers\Home\CartController::class, 'getProductConfig']);
    Route::get("cart/summary", [App\Http\Controllers\Home\CartController::class, 'summary']);
    Route::get("cart/ontrialmax", [App\Http\Controllers\Home\CartController::class, 'ontrialAndMax'])->middleware(RequireContactPermission::class.':orders');
    Route::get("cart/hostinfo", [App\Http\Controllers\Home\CartController::class, 'hostInfo'])->middleware(RequireContactPermission::class.':products');
    Route::get("cart/credit", [App\Http\Controllers\Home\CartController::class, 'getCredit'])->middleware(RequireContactPermission::class.':invoices');
    Route::get("cart/stock_control", [App\Http\Controllers\Home\CartController::class, 'getQty']);
    Route::post("cart/productsgroups", [App\Http\Controllers\Home\CartController::class, 'postProductGroups']);
    Route::get("cart/global_search", [App\Http\Controllers\Home\CartController::class, 'globalSearch']);
    Route::get("cart/index", [App\Http\Controllers\Home\CartController::class, 'index']);
    Route::get("cart/set_config", [App\Http\Controllers\Home\CartController::class, 'setConfig']);
    // Route::get("cart/advanced_config", [App\Http\Controllers\Home\CartController::class, 'advancedConfig']);
    // Route::get("cart/set_config_post", [App\Http\Controllers\Home\CartController::class, 'setConfigPost']);
    Route::post("cart/get_total", [App\Http\Controllers\Home\CartController::class, 'getTotal']);
    Route::middleware(RequireContactPermission::class.':orders')->group(function () {
        Route::post("cart/add_to_shop", [App\Http\Controllers\Home\CartController::class, 'addToShop']);
        Route::post("cart/modify_product_qty", [App\Http\Controllers\Home\CartController::class, 'modifyProductQty']);
        Route::get("cart/edit_to_shop_page", [App\Http\Controllers\Home\CartController::class, 'editToShopPage']);
        Route::post("cart/edit_to_shop", [App\Http\Controllers\Home\CartController::class, 'editToShop']);
        Route::get("cart/get_shop_data", [App\Http\Controllers\Home\CartController::class, 'getShopDataPage']);
        Route::post("cart/add_promo", [App\Http\Controllers\Home\CartController::class, 'addPromoToShop']);
        Route::post("cart/remove_promo", [App\Http\Controllers\Home\CartController::class, 'removePromoToShop']);
        Route::post("cart/remove_product", [App\Http\Controllers\Home\CartController::class, 'removeProduct']);
        Route::get("cart/check_page", [App\Http\Controllers\Home\CartController::class, 'checkoutPage']);
    });
    Route::get("cart/prolist", [App\Http\Controllers\Home\CartController::class, 'proList']);
    Route::get("news/list", [App\Http\Controllers\Home\NewsController::class, 'getList']);
    Route::get("news/notice", [App\Http\Controllers\Home\NewsController::class, 'getNotice']);
    Route::get("news/content", [App\Http\Controllers\Home\NewsController::class, 'getContent']);
    Route::get("news/catelist", [App\Http\Controllers\Home\NewsController::class, 'getCateList']);
    Route::get("news/noticelist", [App\Http\Controllers\Home\NewsController::class, 'getNoticeList']);
    Route::get("news/noticecontent", [App\Http\Controllers\Home\NewsController::class, 'getNoticeContent']);
    Route::get("notice/list", [App\Http\Controllers\Home\NewsController::class, 'getNoticeList']);
    Route::get("notice/content", [App\Http\Controllers\Home\NewsController::class, 'getNoticeContent']);
    Route::get("news/{alias}", [App\Http\Controllers\Home\ViewClientsController::class, 'news']);
    Route::get("areas/{pid?}", [App\Http\Controllers\Home\UserController::class, 'areas']);
    Route::get("country", [App\Http\Controllers\Home\UserController::class, 'country']);
    Route::get("knowledge_base/index", [App\Http\Controllers\Home\KnowledgeBaseController::class, 'index']);
    Route::post("knowledge_base/search_article", [App\Http\Controllers\Home\KnowledgeBaseController::class, 'searchArticle']);
    Route::post("knowledge_base/tags_list", [App\Http\Controllers\Home\KnowledgeBaseController::class, 'tagsList']);
    Route::get("knowledge_base/view_article/{id}", [App\Http\Controllers\Home\KnowledgeBaseController::class, 'viewArticle']);
    Route::get("sale_list", [App\Http\Controllers\Home\IndexController::class, 'SaleList']);
    Route::get("ticket/download", [App\Http\Controllers\Home\TicketController::class, 'download'])->middleware(RequireContactPermission::class.':tickets');
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get("get_saler", [App\Http\Controllers\Home\UserController::class, 'getSaler']);
        Route::post("set_saler", [App\Http\Controllers\Home\UserController::class, 'setSaler']);
    });
    Route::get("dcim/download", [App\Http\Controllers\Home\DcimController::class, 'download'])->middleware(RequireContactPermission::class.':products');
    Route::get("dcim/novnc", [App\Http\Controllers\Home\DcimController::class, 'novncPage']);
    Route::post("dcim/novnc/paste", [App\Http\Controllers\Home\DcimController::class, 'novncPage']);
    Route::get("product_list_page", [App\Http\Controllers\Home\LoginController::class, 'getProuductlistPage']);
    Route::get("config_general/header", [App\Http\Controllers\Home\IndexController::class, 'getHeader']);
    Route::post("upload_image", [App\Http\Controllers\Home\UploadController::class, 'uploadImage'])->middleware(RequireContactPermission::class.':tickets,profile');
    Route::post("home/upload_file", [App\Http\Controllers\Home\UploadController::class, 'uploadFile'])->middleware(RequireContactPermission::class.':tickets,profile');
    Route::get("download/product_file", [App\Http\Controllers\Home\DownController::class, 'productFile']);
    Route::get("download/cates", [App\Http\Controllers\Home\DownController::class, 'cates']);
    Route::post("download/search", [App\Http\Controllers\Home\DownController::class, 'search']);
    Route::get("login/second_verify_page", [App\Http\Controllers\Home\LoginController::class, 'getSecondVerifyPage']);
    Route::post("login/second_verify_send", [App\Http\Controllers\Home\LoginController::class, 'secondVerifySend']);
    Route::any('cart/market_app', static fn () => abort(404));
    Route::get("oauth", [App\Http\Controllers\Home\OauthController::class, 'listing']);
    Route::get("oauth/url/{dirName?}", [App\Http\Controllers\Home\OauthController::class, 'url']);
    Route::get("oauth/callbackInfo", [App\Http\Controllers\Home\OauthController::class, 'callbackInfo']);
    Route::post("oauth/bind_login_email", [App\Http\Controllers\Home\OauthController::class, 'bindLoginEmail']);
    Route::post("oauth/bind_login_phone", [App\Http\Controllers\Home\OauthController::class, 'bindLoginPhone']);
    Route::post("oauth/bind_email_send", [App\Http\Controllers\Home\OauthController::class, 'bindEmailSend']);
    Route::post("oauth/bind_phone_send", [App\Http\Controllers\Home\OauthController::class, 'bindPhoneSend']);
    Route::get("config_general/friendlyLinks", [App\Http\Controllers\Home\IndexController::class, 'getFriendlyLinks']);
});
Route::get('oauth/callback/{dirName?}', [App\Http\Controllers\Home\OauthController::class, 'callback'])
    ->middleware([AdminOAuthCallback::class, 'user.check']);
Route::get("verify", [App\Http\Controllers\Home\LoginController::class, 'verify']);
Route::get("aff/{identy?}", [App\Http\Controllers\Home\LoginController::class, 'aff']);
Route::get("provision/custom/content", [App\Http\Controllers\Home\ProvisionController::class, 'getClientAreaContent']);
$adminPrefix = preg_quote(trim((string) config('zjmf.admin_prefix', 'admin'), '/'), '#');
$clientTemplate = "(?!{$adminPrefix}(?:/|$))[^/]+";
Route::get("{html}", [App\Http\Controllers\Home\ViewController::class, 'index'])->where('html', $clientTemplate);
Route::get("{html}/{html2}", [App\Http\Controllers\Home\ViewController::class, 'index'])->where('html', $clientTemplate);
Route::get("{html}/{html2}/{html3}", [App\Http\Controllers\Home\ViewController::class, 'index'])->where('html', $clientTemplate);
