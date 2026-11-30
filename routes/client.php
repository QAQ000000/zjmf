<?php

use App\Http\Controllers\Client\AccountController;
use App\Http\Controllers\Client\AuthController;
use App\Http\Controllers\Client\BootstrapController;
use App\Http\Controllers\Client\ContactsController;
use App\Http\Controllers\Client\ContractsController;
use App\Http\Controllers\Client\DownloadController;
use App\Http\Controllers\Client\HostCategoriesController;
use App\Http\Controllers\Client\ModulePanelController;
use App\Http\Controllers\Client\OAuthController;
use App\Http\Controllers\Client\ProfileController;
use App\Http\Controllers\Client\PublicContentController;
use App\Http\Controllers\Client\ResourceApiController;
use App\Http\Controllers\Client\TicketActionsController;
use App\Http\Controllers\Client\TicketController;
use App\Http\Controllers\Home\HostController;
use App\Http\Controllers\Home\UploadController;
use App\Http\Controllers\Home\UserController;
use App\Http\Controllers\Home\UserInvoiceController;
use App\Http\Controllers\Home\VoucherController;
use App\Http\Middleware\ClientCheck;
use App\Http\Middleware\ClientUserCheck;
use App\Http\Middleware\RequireContactPermission;
use Illuminate\Support\Facades\Route;

// Share existing mature resource actions while keeping /openapi and /v1 intact.
require __DIR__.'/openapi.php';

Route::middleware(ClientUserCheck::class)->group(function () {
    Route::get('bootstrap', [BootstrapController::class, 'show']);
    // Native envelopes initialize optional variables, then delegate mature write workflows.
    Route::get('login', [AuthController::class, 'loginPage']);
    Route::post('login', [AuthController::class, 'login']);
    Route::get('register', [AuthController::class, 'registerPage']);
    Route::post('register', [AuthController::class, 'register']);
    Route::get('pwreset', [AuthController::class, 'pwresetPage']);
    Route::post('pwreset', [AuthController::class, 'pwreset']);
    Route::post('code', [AuthController::class, 'code']);
    Route::post('second_verify', [AuthController::class, 'secondVerify']);
    Route::get('oauth/providers', [OAuthController::class, 'providers']);
    Route::post('oauth/{provider}/authorize', [OAuthController::class, 'authorize']);
    Route::post('oauth/exchange', [OAuthController::class, 'exchange']);
    Route::get('public/news', [PublicContentController::class, 'news']);
    Route::get('public/news/{id}', [PublicContentController::class, 'newsArticle'])->whereNumber('id');
    Route::get('public/knowledgebase', [PublicContentController::class, 'knowledgebase']);
    Route::get('public/knowledgebase/{id}', [PublicContentController::class, 'knowledgebaseArticle'])->whereNumber('id');
    Route::get('public/downloads', [PublicContentController::class, 'downloads']);
    Route::get('public/downloads/{id}/file', [DownloadController::class, 'file'])->whereNumber('id');
});

Route::middleware(ClientCheck::class)->group(function () {
    Route::post('logout', [BootstrapController::class, 'logout']);
    Route::get('dashboard', [AccountController::class, 'dashboard']);
    Route::get('messages', [AccountController::class, 'messages']);
    Route::put('messages/{message}/read', [AccountController::class, 'readMessage'])->whereNumber('message');
    Route::delete('messages/{message}', [AccountController::class, 'deleteMessage'])->whereNumber('message');

    Route::middleware(RequireContactPermission::class.':invoices')->group(function () {
        Route::get('invoices', [AccountController::class, 'invoices']);
        Route::get('transactions/credit', [UserInvoiceController::class, 'creditRecord']);
        Route::get('transactions/recharges', [UserInvoiceController::class, 'rechargeRecord']);
        Route::get('transactions/refunds', [UserInvoiceController::class, 'refundRecord']);
        Route::get('transactions/withdrawals', [UserInvoiceController::class, 'withdrawRecord']);
        Route::get('credit-limit', [AccountController::class, 'creditLimit']);
        Route::get('vouchers', [VoucherController::class, 'getVoucherList']);
        Route::get('vouchers/detail', [VoucherController::class, 'getVoucherDetail']);
        Route::get('vouchers/request', [VoucherController::class, 'getVoucherRequest']);
        Route::get('vouchers/issue', [VoucherController::class, 'getIssueVoucher']);
        Route::post('vouchers/issue', [VoucherController::class, 'postIssueVoucher']);
        Route::get('vouchers/addresses', [VoucherController::class, 'getVoucherPostList']);
        Route::get('vouchers/address', [VoucherController::class, 'getVoucherPost']);
        Route::post('vouchers/address', [VoucherController::class, 'postVoucherPost']);
        Route::delete('vouchers/address', [VoucherController::class, 'deleteVoucherPost']);
        Route::get('vouchers/titles', [VoucherController::class, 'getVoucherInfoList']);
        Route::get('vouchers/title', [VoucherController::class, 'getVoucherInfo']);
        Route::post('vouchers/title', [VoucherController::class, 'postVoucherInfo']);
        Route::delete('vouchers/title', [VoucherController::class, 'deleteVoucherInfo']);
        Route::get('vouchers/areas', [VoucherController::class, 'getAreaList']);
    });
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get('security', [AccountController::class, 'security']);
        Route::get('profile', [ProfileController::class, 'show']);
        Route::put('profile', [UserController::class, 'update']);
        Route::get('security/second-verification', [AccountController::class, 'secondVerification']);
        Route::post('security/second-verification/send', [AccountController::class, 'sendSecondVerification']);
        Route::put('security/second-verification', [UserController::class, 'toggleSecondVerify']);
        Route::get('security/api-key', [UserController::class, 'getApiPwd']);
        Route::post('security/api-key/reveal', [UserController::class, 'getApiPwd']);
        Route::put('security/api-key', [UserController::class, 'modifyApiPwd']);
        Route::post('security/api-key/regenerate', [UserController::class, 'autoApiPwd']);
        Route::get('security/resource-api', [ResourceApiController::class, 'show']);
        Route::put('security/resource-api', [ResourceApiController::class, 'update']);
        Route::post('security/resource-api/reset', [ResourceApiController::class, 'reset']);
        Route::get('oauth-bindings', [OAuthController::class, 'bindings']);
        Route::post('oauth-bindings/{dirName}/authorize', [OAuthController::class, 'bind']);
        Route::post('oauth-bindings/{dirName}/unbind', [OAuthController::class, 'unbind']);
        Route::post('oauth/link', [OAuthController::class, 'link']);
    });
    Route::middleware(RequireContactPermission::class.':contacts')->group(function () {
        Route::get('contacts', [ContactsController::class, 'index']);
        Route::post('contacts', [ContactsController::class, 'save']);
        Route::delete('contacts', [ContactsController::class, 'delete']);
    });
    Route::middleware(RequireContactPermission::class.':products')->group(function () {
        Route::get('host/details', [HostController::class, 'getDetails']);
        Route::get('host/categories', [HostCategoriesController::class, 'index']);
        Route::get('hosts/{id}/module/charts', [App\Http\Controllers\OpenApi\HostController::class, 'charts']);
        Route::get('hosts/{id}/module/status', [App\Http\Controllers\OpenApi\HostController::class, 'status']);
        Route::get('hosts/{id}/module/custom', [ModulePanelController::class, 'show'])->whereNumber('id');
    });
    Route::middleware(RequireContactPermission::class.':manageproducts')->group(function () {
        Route::post('host/remark', [HostController::class, 'postRemark']);
        Route::post('host/category', [HostCategoriesController::class, 'store']);
        Route::delete('host/category', [HostCategoriesController::class, 'destroy']);
        Route::post('host/category/transfer', [HostCategoriesController::class, 'transfer']);
        Route::post('host/auto-renew', [HostController::class, 'postAutoRenew']);
        foreach (['repassword', 'reinstall', 'on', 'off', 'reboot', 'hard_off', 'hard_reboot', 'bmc', 'kvm', 'ikvm', 'vnc', 'rescue'] as $action) {
            $method = ['hard_off' => 'hardOff', 'hard_reboot' => 'hardReboot'][$action] ?? $action;
            Route::put('hosts/{id}/module/'.$action, [App\Http\Controllers\OpenApi\HostController::class, $method]);
        }
    });
    Route::middleware(RequireContactPermission::class.':tickets')->group(function () {
        // Client JSON uses internal ids throughout; tid remains the displayed ticket number.
        Route::get('tickets', [TicketController::class, 'index']);
        Route::get('tickets/page', [TicketController::class, 'page']);
        Route::get('tickets/{id}', [TicketController::class, 'show'])->whereNumber('id');
        Route::post('tickets', [TicketController::class, 'store']);
        Route::post('tickets/{id}/reply', [TicketController::class, 'reply'])->whereNumber('id');
        Route::post('tickets/attachments', [TicketController::class, 'upload']);
        Route::get('tickets/{id}/attachments/{filename}', [TicketController::class, 'attachment'])->whereNumber('id');
        Route::post('tickets/{id}/close', [TicketActionsController::class, 'close'])->whereNumber('id');
        Route::post('tickets/{id}/evaluate', [TicketActionsController::class, 'evaluate'])->whereNumber('id');
    });
    Route::middleware(RequireContactPermission::class.':profile')->group(function () {
        Route::get('contracts', [ContractsController::class, 'index']);
        Route::get('contracts/hosts', [ContractsController::class, 'hosts']);
        Route::post('contracts', [ContractsController::class, 'store']);
        Route::post('contracts/signature', [ContractsController::class, 'signature']);
        Route::get('contracts/{id}', [ContractsController::class, 'show'])->whereNumber('id');
        Route::get('contracts/{id}/download', [ContractsController::class, 'download'])->whereNumber('id');
        Route::post('contracts/{id}/sign', [ContractsController::class, 'sign'])->whereNumber('id');
        Route::post('contracts/{id}/cancel', [ContractsController::class, 'cancel'])->whereNumber('id');
        Route::delete('contracts/{id}', [ContractsController::class, 'destroy'])->whereNumber('id');
    });
    Route::post('upload/image', [UploadController::class, 'uploadImage'])
        ->middleware(RequireContactPermission::class.':profile');
});

require __DIR__.'/client-commerce.php';
require __DIR__.'/client-addons.php';
require __DIR__.'/client-ssl.php';
require __DIR__.'/client-lifecycle.php';
require __DIR__.'/client-cloud.php';
require __DIR__.'/client-services.php';
