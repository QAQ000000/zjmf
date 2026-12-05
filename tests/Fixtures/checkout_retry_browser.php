<?php

// Router for an isolated browser test. Never bootstrap the live checkout.
$root = realpath((string) getenv('ZJMF_CHECKOUT_BROWSER_ROOT'));
$state = realpath((string) getenv('ZJMF_CHECKOUT_BROWSER_STATE'));
if (!$root || !$state || !str_starts_with($root, '/tmp/zjmf-checkout-') || !str_starts_with($state, '/tmp/zjmf-checkout-browser-')) {
    http_response_code(500);
    exit('An isolated checkout root and state directory are required.');
}
foreach ([
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $state.'/fixture.sqlite', 'CACHE_STORE' => 'file', 'SESSION_DRIVER' => 'file',
    'SESSION_COOKIE' => 'synthetic_checkout_browser', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array',
] as $name => $value) {
    $_ENV[$name] = $value;
    $_SERVER[$name] = $value;
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->instance('request', \Illuminate\Http\Request::capture());
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\LoginController;
use App\Http\Controllers\Home\PayController;
use App\Http\Controllers\Home\UserController;
use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\Home\ViewClientsController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;

config([
    'app.key' => 'base64:'.base64_encode(str_repeat('b', 32)),
    'zjmf.jwt_key' => 'synthetic-checkout-browser-jwt-key',
    'session.files' => $state.'/sessions',
    'cache.stores.file.path' => $state.'/cache', 'cache.stores.file.lock_path' => $state.'/cache',
]);
Queue::fake();

if (!\Illuminate\Support\Facades\Schema::hasTable('clients')) {
    foreach ([
        'CREATE TABLE configuration (setting TEXT, value TEXT)',
        'CREATE TABLE clients (id INTEGER PRIMARY KEY, username TEXT, status INTEGER DEFAULT 1, credit NUMERIC, currency INTEGER DEFAULT 1, is_open_credit_limit INTEGER DEFAULT 0, credit_limit NUMERIC DEFAULT 0)',
        'CREATE TABLE cart_session (id INTEGER PRIMARY KEY, uid INTEGER, cart_data TEXT, status INTEGER DEFAULT 1)',
        "CREATE TABLE invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, status TEXT DEFAULT 'Unpaid', payment_status TEXT DEFAULT '', type TEXT DEFAULT 'product', url TEXT DEFAULT '', payment TEXT DEFAULT '', use_credit_limit INTEGER DEFAULT 0, subtotal NUMERIC, total NUMERIC, credit NUMERIC DEFAULT 0, paid_time INTEGER DEFAULT 0, delete_time INTEGER DEFAULT 0, is_delete INTEGER DEFAULT 0, invoice_id INTEGER DEFAULT 0)",
        "CREATE TABLE invoice_items (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER, uid INTEGER DEFAULT 7, rel_id INTEGER DEFAULT 0, type TEXT DEFAULT 'host', delete_time INTEGER DEFAULT 0)",
        'CREATE TABLE accounts (id INTEGER PRIMARY KEY, invoice_id INTEGER, delete_time INTEGER DEFAULT 0, amount_in NUMERIC DEFAULT 0, amount_out NUMERIC DEFAULT 0)',
        'CREATE TABLE credit (id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, description TEXT, amount NUMERIC, relid INTEGER, notes TEXT, balance NUMERIC, create_time INTEGER, aff_refund INTEGER)',
        'CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, uid INTEGER, invoiceid INTEGER)',
        'CREATE TABLE fixture_control (id INTEGER PRIMARY KEY, attempts INTEGER DEFAULT 0, failures INTEGER DEFAULT 0)',
    ] as $sql) {
        DB::statement($sql);
    }
    (require $root.'/database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php')->up();
    foreach (['domain' => 'http://'.$_SERVER['HTTP_HOST'], 'cookie_clientarea_nmae' => 'synthetic_browser_client', 'shd_process_paid_invoice' => '1'] as $setting => $value) {
        DB::table('configuration')->insert(compact('setting', 'value'));
    }
}
$jwt = \Firebase\JWT\JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Synthetic browser client']], config('zjmf.jwt_key'), 'HS256');
Cache::put('client_user_login_token_'.$jwt, 7, 600);
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer '.$jwt;

// Preserve real ViewBase construction and checkout; replace only unrelated display work.
$app->bind(ViewCartController::class, fn () => new class extends ViewCartController {
    public function cartGroupTpl($order_frm_tpl = '', $tpl_type = '') { return true; }
    public function view($tplName, $data = [], $config = []) {
        return fixtureCheckoutForm($data['ErrorMsg'] ?? '');
    }
});
$pay = (new ReflectionClass(PayController::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(\think\Controller::class, 'request'))->setValue($pay, new \think\Request());
$app->instance(PayController::class, $pay);
$app->instance(LoginController::class, new class {
    public function LoginRegisterIndex() { return ['data' => ['saler' => [], 'setsaler' => 0]]; }
});
$app->instance(UserController::class, new class { public function setSaler() {} });
$app->instance(CartController::class, new class {
    public function settle($request) {
        DB::table('fixture_control')->where('id', 1)->increment('attempts');
        if (DB::table('fixture_control')->value('failures') > 0) {
            DB::table('fixture_control')->where('id', 1)->decrement('failures');
            return ['status' => 400, 'msg' => 'Synthetic checkout rejection; retry allowed'];
        }
        if (!DB::table('cart_session')->where('uid', 7)->value('cart_data')) {
            return ['status' => 400, 'msg' => 'Synthetic cart is empty'];
        }
        $id = DB::table('invoices')->insertGetId(['uid' => 7, 'subtotal' => 10, 'total' => 10]);
        DB::table('orders')->insert(['uid' => 7, 'invoiceid' => $id]);
        DB::table('cart_session')->where('uid', 7)->update(['cart_data' => '']);
        return ['status' => 200, 'data' => ['invoiceid' => $id]];
    }
    public function getShopDataPage($request) { return ['data' => ['cart_products' => [], 'total_price' => 10]]; }
    public function setConfToShopData($data, $param) { return $data; }
});
$app->bind(ViewClientsController::class, fn () => new class extends ViewClientsController {
    public function __construct() {}
    public function ViewBilling(\think\Request $request) {
        $invoice = DB::table('invoices')->find((int) $request->param('id'));
        return '<h1>账单 #'.e($invoice->id).'</h1><p data-status>'.e($invoice->status).'</p>'.fixtureCheckoutForm();
    }
});

class FixtureCheckoutLegacyPost
{
    public function handle($request, $next) {
        if ($request->isMethod('POST') && $request->path() === 'cart' && session('fixture_seed_legacy_post')) {
            session(['post' => md5(json_encode($request->param()))]);
            session()->forget('fixture_seed_legacy_post');
        }
        return $next($request);
    }
}
$app['router']->pushMiddlewareToGroup('web', FixtureCheckoutLegacyPost::class);
Route::middleware('web')->get('/__test__/browser/checkout/setup', function () {
    foreach (['clients', 'cart_session', 'invoices', 'invoice_items', 'accounts', 'credit', 'orders', 'paid_invoice_dispatches', 'fixture_control'] as $table) {
        DB::table($table)->delete();
    }
    session()->flush();
    Cache::flush();
    DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic browser client', 'credit' => request('wallet', '3.25')]);
    DB::table('cart_session')->insert(['id' => 1, 'uid' => 7, 'cart_data' => '{"products":[{"pid":11,"qty":1}]}']);
    DB::table('fixture_control')->insert(['id' => 1, 'failures' => (int) request('failures', 0)]);
    session(['fixture_seed_legacy_post' => (bool) request('legacy', 0)]);
    return ['seeded' => true];
});
Route::middleware('web')->get('/__test__/browser/checkout/add', function () {
    DB::table('cart_session')->where('uid', 7)->update(['cart_data' => '{"products":[{"pid":12,"qty":1}]}']);
    return redirect('/cart?action=viewcart');
});
Route::middleware('web')->get('/__test__/browser/checkout/state', function () {
    return [
        'wallet' => (float) DB::table('clients')->where('id', 7)->value('credit'),
        'invoices' => DB::table('invoices')->orderBy('id')->get()->toArray(),
        'orders' => DB::table('orders')->count(), 'ledger' => DB::table('credit')->count(),
        'dispatches' => DB::table('paid_invoice_dispatches')->count(),
        'attempts' => DB::table('fixture_control')->value('attempts'),
    ];
});

function fixtureCheckoutForm($error = ''): string
{
    return '<!doctype html><html lang="zh"><meta charset="utf-8"><title>合成购物车支付验收</title><body>'
        .'<h2>支付订单</h2><p data-error>'.e($error).'</p>'
        .'<form id="submit-form" method="post" action="/cart?action=viewcart&amp;statuscart=checkout">'
        .csrf_field()
        .'<input type="hidden" name="register_or_login" value="register">'
        .'<label><input type="checkbox" name="paymt" value="credit" checked>使用余额支付</label>'
        .'<label><input type="checkbox" name="terms" value="1" required checked>同意服务条款</label>'
        .'<input type="hidden" name="notes" value=""><button type="submit">立即支付</button></form></body></html>';
}

$request = \Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
