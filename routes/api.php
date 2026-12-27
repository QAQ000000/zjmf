<?php

use App\Http\Controllers\Api\AgentMcpController;
use App\Http\Middleware\AuthenticateAgent;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST', 'DELETE', 'OPTIONS'], 'agent-mcp/v1', AgentMcpController::class)
    ->middleware(AuthenticateAgent::class);

Route::middleware(['api.check'])->group(function () {
    Route::post("host_server", [App\Http\Controllers\Api\HostController::class, 'getDcimServerSetting']);
    Route::post("host", [App\Http\Controllers\Api\HostController::class, 'editDcimHost']);
    Route::post("host/free", [App\Http\Controllers\Api\HostController::class, 'freeDcimHost']);
});
Route::post("host/sync", [App\Http\Controllers\Api\HostController::class, 'syncInfo']);
Route::post("ticket_reply/sync", [App\Http\Controllers\Api\HostController::class, 'syncTicketReply']);
Route::post("ticket_reply", [App\Http\Controllers\Api\HostController::class, 'replyTicket']);
Route::match(['GET', 'POST'], "exec_module_func", [App\Http\Controllers\Api\HostController::class, 'execProvision']);
Route::prefix("upgrade")->middleware(['web', 'cross.domain', 'admin.check'])->group(function () {
    Route::get("version", [App\Http\Controllers\Api\UpgradeSystemController::class, 'sysVersion']);
    Route::get("autoupdate", [App\Http\Controllers\Api\UpgradeSystemController::class, 'getAutoUpdate']);
    Route::get("checkautoupdate", [App\Http\Controllers\Api\UpgradeSystemController::class, 'getCheckAutoUpdate']);
    Route::post("checkupdateunzip", [App\Http\Controllers\Api\UpgradeSystemController::class, 'getCheckUpdateUnzip']);
    Route::post("checkupdatecopy", [App\Http\Controllers\Api\UpgradeSystemController::class, 'getCheckUpdateCopy']);
    Route::get("sqlupdate", [App\Http\Controllers\Api\UpgradeSystemController::class, 'getSqlUpdate']);
});
Route::get("oauth/logined", [App\Http\Controllers\Api\OauthController::class, 'logined']);
Route::post("oauth/accountGetAccessTokenDirect", [App\Http\Controllers\Api\OauthController::class, 'accountGetAccessTokenDirect']);
Route::post("oauth/accountGetAccessToken", [App\Http\Controllers\Api\OauthController::class, 'accountGetAccessToken']);
Route::post("oauth/automaticGetAccessToken", [App\Http\Controllers\Api\OauthController::class, 'automaticGetAccessToken']);
Route::get("oauth/getUserInfo", [App\Http\Controllers\Api\OauthController::class, 'getUserInfo']);
// [missing in source] Route::post("botMessage", [App\Http\Controllers\Api\BotController::class, 'botMessage']);
Route::get("product/proinfo", [App\Http\Controllers\Api\ProductController::class, 'proInfo']);
Route::get("product/prodetail", [App\Http\Controllers\Api\ProductController::class, 'proDetail']);
Route::get("product/list", [App\Http\Controllers\Api\ProductController::class, 'proList']);
Route::get("product/upgrade_product", [App\Http\Controllers\Api\ProductController::class, 'getUpgradeProduct']);
Route::get("product/{id}", [App\Http\Controllers\Api\ProductController::class, 'detail']);
Route::get("product/{id}/resource", static fn () => abort(410));

Route::get('mccert/video/{token}/{extension}/{expires}/{signature}', App\Http\Controllers\Api\MccertVideoAssetController::class)
    ->where(['token' => '[a-f0-9]{64}', 'extension' => 'mp4|webm', 'expires' => '[0-9]{10}', 'signature' => '[a-f0-9]{64}'])
    ->middleware('throttle:12,1')->name('mccert.video.asset');
