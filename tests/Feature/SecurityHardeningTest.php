<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CreditLimitController;
use App\Http\Controllers\Home\LoginController as HomeLoginController;
use App\Http\Controllers\Home\ZjmfFinanceApiController;
use App\Http\Controllers\OpenApi\AffiliateController as OpenApiAffiliateController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Http\Controllers\OpenApi\LogController as OpenApiLogController;
use App\Http\Controllers\OpenApi\PublicController as OpenApiPublicController;
use App\Models\Download;
use App\Services\Logic\ClientActivityLog;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\Renew;
use App\Services\Logic\Upgrade;
use App\Support\ThinkDbBridge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    public function test_all_registered_routes_resolve_and_disabled_legacy_endpoints_are_removed(): void
    {
        $broken = [];
        $uris = [];

        foreach (Route::getRoutes() as $route) {
            $uris[] = $route->uri();
            $action = $route->getActionName();
            if ($action === 'Closure' || !str_contains($action, '@')) {
                continue;
            }
            [$controller, $method] = explode('@', $action, 2);
            if (!class_exists($controller) || !method_exists($controller, $method)) {
                $broken[] = $route->uri() . ' -> ' . $action;
            }
        }

        $this->assertSame([], $broken, 'Broken controller routes detected: ' . implode('; ', $broken));
        $this->assertNotContains('del_cwxt_home_login', $uris);
        $this->assertNotContains('resource_login_supplier', $uris);
    }

    public function test_api_product_routes_preserve_catalogue_data_with_a_table_prefix(): void
    {
        $matched = Route::getRoutes()->match(Request::create('/api/product/upgrade_product', 'GET'));
        $this->assertSame(
            \App\Http\Controllers\Api\ProductController::class . '@getUpgradeProduct',
            $matched->getActionName()
        );

        DB::connection()->setTablePrefix('catalogue_');
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('product_first_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('hidden')->default(0);
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('gid')->default(1);
            $table->integer('hidden')->default(0);
        });
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->default('dcimcloud');
            $table->integer('gid')->default(1);
            $table->string('name')->default('');
            $table->string('description')->default('');
            $table->string('pay_method')->default('prepayment');
            $table->integer('tax')->default(0);
            $table->integer('order')->default(0);
            $table->string('pay_type')->default('');
            $table->string('api_type')->default('normal');
            $table->integer('upstream_version')->default(0);
            $table->string('upstream_price_type')->default('');
            $table->string('upstream_price_value')->default('0');
            $table->integer('stock_control')->default(0);
            $table->integer('qty')->default(0);
            $table->integer('hidden')->default(0);
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->string('code');
            $table->boolean('default');
        });
        Schema::create('product_upgrade_products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('product_id');
            $table->integer('upgrade_product_id');
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->default('product');
            $table->integer('currency')->default(1);
            $table->integer('relid');
            $table->decimal('hour', 10, 2)->default(-1);
            $table->decimal('day', 10, 2)->default(-1);
            $table->decimal('monthly', 10, 2)->default(-1);
            $table->decimal('msetupfee', 10, 2)->default(0);
        });
        Schema::create('product_config_groups', function (Blueprint $table) {
            $table->increments('id');
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('gid')->default(0);
            $table->integer('pid')->default(0);
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('gid')->default(0);
            $table->integer('option_type')->default(1);
            $table->integer('qty_minimum')->default(0);
            $table->integer('is_discount')->default(0);
            $table->string('option_name')->default('');
            $table->integer('is_rebate')->default(0);
            $table->integer('hidden')->default(0);
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('products')->default(0);
            $table->integer('user')->default(0);
            $table->integer('type')->default(1);
            $table->decimal('bates', 10, 2)->default(0);
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('gid')->default(0);
            $table->integer('pid')->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('groupid')->default(0);
        });

        DB::table('product_first_groups')->insert(['id' => 1, 'hidden' => 0]);
        DB::table('product_groups')->insert(['id' => 1, 'gid' => 1, 'hidden' => 0]);
        DB::table('products')->insert([
            'id' => 11,
            'type' => 'dcimcloud',
            'gid' => 1,
            'name' => 'Upgraded Cloud VM',
            'pay_type' => json_encode(['pay_type' => 'recurring']),
            'api_type' => 'normal',
            'hidden' => 0,
        ]);
        DB::table('product_upgrade_products')->insert(['product_id' => 10, 'upgrade_product_id' => 11]);
        DB::table('currencies')->insert(['code' => 'CNY', 'default' => true]);
        DB::table('pricing')->insert([
            'type' => 'product',
            'currency' => 1,
            'relid' => 11,
            'monthly' => 120.00,
            'msetupfee' => 0.00,
        ]);

        $this->getJson('/api/product/upgrade_product?id=10')
            ->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.list.0.id', 11)
            ->assertJsonPath('data.list.0.name', 'Upgraded Cloud VM')
            ->assertJsonPath('data.list.0.price', '120.00');
        $this->getJson('/api/product/upgrade_product?id=99')->assertOk()->assertJsonPath('data.list', []);

        $cachedInfo = ['id' => 11, 'name' => 'Upgraded Cloud VM', 'location_version' => 1];
        $cachedDetail = $cachedInfo + ['customfields' => [['id' => 81, 'fieldname' => 'Server Label']]];
        Cache::put('shd_all_products_info', json_encode([$cachedInfo], JSON_THROW_ON_ERROR));
        Cache::put('shd_all_products_detail_11', json_encode([11 => $cachedDetail], JSON_THROW_ON_ERROR));

        $this->getJson('/api/product/proinfo')->assertOk()
            ->assertJsonPath('data.currency', 'CNY')->assertJsonPath('data.info', [$cachedInfo]);
        $this->getJson('/api/product/prodetail')->assertOk()->assertJsonPath('data.detail.11', $cachedDetail);
        $list = $this->getJson('/api/product/list')->assertOk()->assertJsonPath('data.list.0.price', '120.00');
        $this->getJson('/api/product/11')->assertOk()
            ->assertJsonPath('data.product', $list->json('data.list.0') + ['customfields' => $cachedDetail['customfields']]);
    }

    public function test_download_search_parameterizes_quotes_and_preserves_client_filter(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('downloadcats', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->default('');
            $table->integer('parentid')->default(0);
            $table->integer('hidden')->default(0);
        });
        Schema::create('downloads', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->default('zip');
            $table->string('title')->default('');
            $table->string('description')->default('');
            $table->integer('clientsonly')->default(0);
            $table->integer('downloads')->default(0);
        });

        DB::table('downloads')->insert([
            [
                'id' => 1, 'type' => 'zip', 'title' => "it's a public guide",
                'description' => 'public guide', 'clientsonly' => 0, 'downloads' => 0,
            ],
            [
                'id' => 2, 'type' => 'zip', 'title' => 'alpha public',
                'description' => 'public manual', 'clientsonly' => 0, 'downloads' => 0,
            ],
            [
                'id' => 3, 'type' => 'zip', 'title' => 'alpha private',
                'description' => 'clients only alpha', 'clientsonly' => 1, 'downloads' => 0,
            ],
        ]);

        $injectionResult = Download::seachFileHome("' OR '1'='1", 0);
        $this->assertSame([], $injectionResult);

        $quoteResult = Download::seachFileHome("it's", 0);
        $this->assertCount(1, $quoteResult);
        $this->assertSame(1, $quoteResult[0]['id']);

        $publicOnly = Download::seachFileHome('alpha', 0);
        $this->assertCount(1, $publicOnly);
        $this->assertSame(2, $publicOnly[0]['id']);
    }

    public function test_openapi_second_verify_parameterizes_account_and_consumes_otp(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('phone_code')->default('86');
            $table->string('phonenumber')->default('');
            $table->string('email')->default('');
            $table->string('password')->default('');
            $table->integer('second_verify')->default(1);
            $table->integer('status')->default(1);
            $table->string('username')->default('user');
        });
        DB::table('clients')->insert([
            'id' => 7,
            'email' => 'verify@example.invalid',
            'phonenumber' => '13800000000',
            'password' => cmf_password('secret123'),
        ]);

        Cache::put('verification_code_second_emailverify@example.invalid', '654321', 600);

        // Injection attempt must not match any client.
        $this->bindThinkRequest('/second_verify', 'POST', [
            'account' => "missing@example.invalid\" OR \"1\"=\"1",
            'type' => 'email',
            'code' => '654321',
        ]);
        $controller = new OpenApiPublicController();
        $badPayload = $this->jsonPayload($controller->secondVerify());
        $this->assertSame(400, $badPayload['status']);
        $this->assertSame('Account does not exist', $badPayload['msg']);

        // Valid verification succeeds once and consumes the OTP.
        $this->bindThinkRequest('/second_verify', 'POST', [
            'account' => 'verify@example.invalid',
            'type' => 'email',
            'code' => '654321',
        ]);
        $okPayload = $this->jsonPayload($controller->secondVerify());
        $this->assertSame(200, $okPayload['status']);

        // Replaying the same OTP must be rejected.
        $replayPayload = $this->jsonPayload($controller->secondVerify());
        $this->assertSame(400, $replayPayload['status']);
        $this->assertSame('Verification code error', $replayPayload['msg']);
    }

    public function test_renew_and_upgrade_enforce_host_ownership_and_ignore_client_multipliers(): void
    {
        $this->createBillingTables();

        DB::table('host')->insert([
            [
                'id' => 101, 'uid' => 8, 'orderid' => 201, 'productid' => 10,
                'domain' => 'other.example.invalid', 'amount' => 100,
                'firstpaymentamount' => 100, 'billingcycle' => 'monthly',
                'domainstatus' => 'Active', 'nextduedate' => time() + 86400,
                'nextinvoicedate' => time(), 'regdate' => time() - 86400,
                'payment' => 'balance', 'promoid' => 0, 'flag' => 0,
            ],
            [
                'id' => 102, 'uid' => 7, 'orderid' => 202, 'productid' => 10,
                'domain' => 'mine.example.invalid', 'amount' => 100,
                'firstpaymentamount' => 100, 'billingcycle' => 'monthly',
                'domainstatus' => 'Active', 'nextduedate' => time() + 86400,
                'nextinvoicedate' => time(), 'regdate' => time() - 86400,
                'payment' => 'balance', 'promoid' => 0, 'flag' => 0,
            ],
        ]);
        // Unpaid order belonging to victim user #8 should still return ownership error, not leak unpaid status.
        DB::table('orders')->insert(['id' => 201, 'uid' => 8, 'invoiceid' => 301, 'delete_time' => 0]);
        DB::table('invoices')->insert(['id' => 301, 'uid' => 8, 'status' => 'Unpaid', 'delete_time' => 0]);

        $this->bindThinkRequest('/renew', 'POST', [
            'id' => 101,
            'resource_handling' => '0.01',
        ], uid: 7);

        $renew = new Renew();
        $single = $renew->renew(101, 'monthly');
        $this->assertSame(400, $single['status']);
        $this->assertSame('非法操作', $single['msg']);

        $batch = $renew->batchRenew([102, 101], [102 => 'monthly', 101 => 'monthly']);
        $this->assertSame(400, $batch['status']);
        $this->assertSame('非法操作', $batch['msg']);

        $upgrade = new Upgrade();
        try {
            $upgrade->judgeUpgradeConfigError(101, 'configoptions', 7);
            $this->fail('Expected ownership exception in judgeUpgradeConfigError.');
        } catch (\Throwable $e) {
            $this->assertSame('产品未激活', $e->getMessage());
        }

        $previewConfig = $upgrade->upgradeConfigCommon(101, [], 1, false);
        $this->assertSame(400, $previewConfig['status']);
        $this->assertSame('非法操作', $previewConfig['msg']);

        $previewProduct = $upgrade->upgradeProductCommon(101, 10, 'monthly', 1, '', '', false);
        $this->assertSame(400, $previewProduct['status']);
        $this->assertSame('非法操作', $previewProduct['msg']);
    }

    public function test_openapi_cart_checkout_validates_cart_data_structure(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('defaultgateway')->default('balance');
        });
        Schema::create('cart_session', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->text('cart_data')->nullable();
            $table->integer('update_time')->default(0);
        });
        DB::table('clients')->insert(['id' => 7, 'defaultgateway' => 'balance']);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => '{}']);

        $controller = new OpenApiCartController();

        $this->bindThinkRequest('/openapi/cart/settle', 'POST', ['cart_data' => 'not-an-array'], uid: 7);
        $invalidCart = $this->jsonPayload($controller->cartCheckout());
        $this->assertSame(400, $invalidCart['status']);
        $this->assertSame('Cart product data is invalid', $invalidCart['msg']);

        $this->bindThinkRequest('/openapi/cart/settle', 'POST', [
            'cart_data' => ['pid' => 1, 'configoptions' => 'not-an-array'],
        ], uid: 7);
        $invalidConfig = $this->jsonPayload($controller->cartCheckout());
        $this->assertSame(400, $invalidConfig['status']);
        $this->assertSame('Product configuration is invalid', $invalidConfig['msg']);
    }

    public function test_disabled_resource_login_returns_404_and_api_logs_strip_raw_html(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username')->default('tester');
        });
        Schema::create('api_resource_log', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('create_time')->default(0);
            $table->text('description');
            $table->string('ip')->default('127.0.0.1');
            $table->string('port')->default('8080');
        });
        DB::table('clients')->insert(['id' => 7, 'username' => 'tester']);
        DB::table('api_resource_log')->insert([
            'id' => 1,
            'uid' => 7,
            'create_time' => time(),
            'description' => '同步 <script>alert(1)</script> Host ID:42 与 Invoice ID:99',
            'ip' => '127.0.0.1',
            'port' => '8080',
        ]);

        $loginResp = $this->jsonPayload((new HomeLoginController())->resourceLogin());
        $this->assertSame(404, $loginResp['status']);

        $this->bindThinkRequest('/openapi/logs/api', 'GET', ['page' => 1, 'limit' => 10], uid: 7);
        $openApiLogs = $this->jsonPayload((new OpenApiLogController())->apiLog());
        $this->assertSame(200, (int) $openApiLogs['status']);
        $logRow = $openApiLogs['data']['log'][0];
        $this->assertStringNotContainsString('<script>', $logRow['description']);
        $this->assertStringNotContainsString('<a ', $logRow['description']);
        $this->assertSame('host', $logRow['description_parts'][1]['resource']);
        $this->assertSame('42', $logRow['description_parts'][1]['id']);

        $homeLogs = $this->jsonPayload((new ZjmfFinanceApiController())->apiLog());
        $this->assertSame(200, (int) $homeLogs['status']);
        $this->assertStringNotContainsString('<a ', $homeLogs['data']['logs'][0]['description']);
        $this->assertSame('invoice', $homeLogs['data']['logs'][0]['description_parts'][3]['resource']);
    }

    public function test_dcim_cloud_masks_supplier_failures_for_non_admins(): void
    {
        $cloud = (new \ReflectionClass(DcimCloud::class))->newInstanceWithoutConstructor();
        $cloud->serverid = 5;
        $cloud->is_admin = false;

        $clientResponse = $cloud->supplierFailureForClient([
            'status' => 'error',
            'msg' => 'https://admin:topsecret@upstream.example.invalid/fail token=abc123',
        ], 'boot');

        $this->assertSame('error', $clientResponse['status']);
        $this->assertSame('操作失败，请稍后重试或联系管理员', $clientResponse['msg']);

        $cloud->is_admin = true;
        $adminResponse = $cloud->supplierFailureForClient([
            'status' => 'error',
            'msg' => 'raw admin diagnostic',
        ], 'boot');
        $this->assertSame('raw admin diagnostic', $adminResponse['msg']);
    }

    public function test_client_activity_log_helpers_and_sms_send_limit(): void
    {
        $marked = ClientActivityLog::markInternal('API秘钥错误 token=123', 'supplier');
        $this->assertStringStartsWith('[internal:supplier]', $marked);
        $this->assertFalse(ClientActivityLog::isVisible($marked));
        $this->assertTrue(ClientActivityLog::isVisible('重启主机成功 - Host ID:5'));

        Schema::create('sendmsglimit', function (Blueprint $table) {
            $table->increments('id');
            $table->string('ip')->default('');
            $table->string('phone')->default('');
            $table->integer('time')->default(0);
        });
        $res = sendmsglimit('13800000000');
        $this->assertSame(200, $res['status']);
    }

    public function test_openapi_affiliate_user_masks_contacts_and_ignores_unsafe_sort(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('affiliates', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
        });
        Schema::create('affiliates_user', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('affid');
            $table->integer('uid');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('create_time')->default(0);
            $table->string('username')->default('');
            $table->string('companyname')->default('');
            $table->integer('lastlogin')->default(0);
            $table->string('email')->default('');
            $table->string('phonenumber')->default('');
        });
        DB::table('affiliates')->insert(['id' => 1, 'uid' => 7]);
        DB::table('affiliates_user')->insert(['id' => 1, 'affid' => 1, 'uid' => 8]);
        DB::table('configuration')->insert(['setting' => 'affiliate_enabled', 'value' => '1']);
        DB::table('clients')->insert([
            'id' => 8, 'create_time' => 1000, 'username' => 'alice',
            'companyname' => 'Acme', 'lastlogin' => 2000,
            'email' => 'alice@example.com', 'phonenumber' => '13812345678',
        ]);

        $this->bindThinkRequest('/openapi/affiliate/user', 'GET', [
            'order' => 'id, (SELECT 1)',
            'sort' => 'DESC; DROP TABLE clients',
            'limit' => 9999,
        ], uid: 7);

        $controller = new OpenApiAffiliateController();
        $res = $this->jsonPayload($controller->user());
        $this->assertSame(200, $res['status']);
        $this->assertSame('a***@example.com', $res['data']['user'][0]['email']);
        $this->assertSame('138****5678', $res['data']['user'][0]['phonenumber']);
    }

    public function test_credit_limit_ignores_forged_uid_parameter(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->increments('id');
            $table->string('prefix')->default('¥');
            $table->string('suffix')->default('');
        });
        DB::table('currencies')->insert(['id' => 1, 'prefix' => '¥', 'suffix' => '']);
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username')->default('');
            $table->string('phonenumber')->default('');
            $table->string('email')->default('');
            $table->integer('currency')->default(1);
            $table->integer('is_open_credit_limit')->default(0);
            $table->decimal('credit_limit', 10, 2)->default(0);
            $table->integer('repayment_date')->default(1);
            $table->integer('bill_generation_date')->default(1);
            $table->integer('bill_repayment_period')->default(1);
            $table->integer('credit_limit_create_time')->default(0);
        });
        Schema::create('credit_limit_invoice_payment_log', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->string('type')->default('credit_limit');
            $table->string('status')->default('Unpaid');
            $table->decimal('total', 10, 2)->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('certifi_person', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('auth_user_id');
            $table->integer('status')->default(1);
        });
        Schema::create('certifi_company', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('auth_user_id');
            $table->integer('status')->default(1);
        });
        DB::table('clients')->insert([
            ['id' => 7, 'username' => 'auth-user', 'currency' => 1],
            ['id' => 8, 'username' => 'victim-user', 'currency' => 1],
        ]);

        $this->bindThinkRequest('/credit_limit', 'GET', ['uid' => 8], uid: 7);
        $controller = new CreditLimitController();
        $res = $this->jsonPayload($controller->index());
        $this->assertSame(200, $res['status']);
        $this->assertSame('auth-user', $res['user']['username']);
    }

    private function createBillingTables(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$args) => implode('', array_map('strval', $args)));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->increments('id');
            $table->string('defaultgateway')->default('balance');
            $table->integer('currency')->default(1);
        });
        DB::table('clients')->insert([
            ['id' => 7, 'defaultgateway' => 'balance', 'currency' => 1],
            ['id' => 8, 'defaultgateway' => 'balance', 'currency' => 1],
        ]);
        Schema::create('currencies', function (Blueprint $table) {
            $table->increments('id');
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('¥');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 4)->default(1);
            $table->integer('default')->default(1);
        });
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1]);
        Schema::create('product_groups', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->default('Group');
        });
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Default']);
        Schema::create('products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('gid')->default(1);
            $table->string('name')->default('Plan A');
            $table->text('description')->nullable();
            $table->string('pay_method')->default('prepayment');
            $table->string('pay_type')->default('{"pay_type":"recurring"}');
            $table->string('api_type')->default('');
            $table->string('upstream_price_type')->default('');
            $table->decimal('upstream_price_value', 10, 2)->default(0);
            $table->integer('upstream_pid')->default(0);
            $table->integer('config_options_upgrade')->default(1);
            $table->integer('down_configoption_refund')->default(0);
            $table->integer('stock_control')->default(0);
            $table->integer('qty')->default(0);
        });
        DB::table('products')->insert(['id' => 10, 'gid' => 1, 'name' => 'Plan A']);
        Schema::create('product_upgrade_products', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('product_id');
            $table->integer('upgrade_product_id');
        });
        DB::table('product_upgrade_products')->insert(['product_id' => 10, 'upgrade_product_id' => 10]);
        Schema::create('host', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('orderid')->default(0);
            $table->integer('productid');
            $table->string('domain')->default('');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->integer('promoid')->default(0);
            $table->string('payment')->default('balance');
            $table->string('billingcycle')->default('monthly');
            $table->integer('nextduedate')->default(0);
            $table->integer('nextinvoicedate')->default(0);
            $table->integer('regdate')->default(0);
            $table->string('domainstatus')->default('Active');
            $table->string('dedicatedip')->default('');
            $table->integer('flag')->default(0);
            $table->decimal('agent_grade', 10, 2)->default(100);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid')->default(0);
            $table->integer('invoiceid')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('uid')->default(0);
            $table->string('status')->default('Paid');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('invoice_id')->default(0);
            $table->integer('rel_id')->default(0);
            $table->string('type')->default('');
            $table->integer('delete_time')->default(0);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type')->default('product');
            $table->integer('currency')->default(1);
            $table->integer('relid');
            $table->decimal('monthly', 10, 2)->default(100);
        });
        DB::table('pricing')->insert(['type' => 'product', 'currency' => 1, 'relid' => 10, 'monthly' => 100]);
        Schema::create('host_config_options', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty')->default(0);
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->default('balance');
            $table->string('title')->default('Balance');
            $table->integer('status')->default(1);
            $table->string('module')->default('gateways');
            $table->string('url')->default('');
            $table->string('author_url')->default('');
            $table->integer('order')->default(0);
        });
        DB::table('plugin')->insert(['name' => 'balance', 'title' => 'Balance', 'status' => 1, 'module' => 'gateways']);
    }

    private function bindThinkRequest(string $uri, string $method, array $params = [], int $uid = 0): void
    {
        $request = Request::create($uri, $method, $params, [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        if ($uid > 0) {
            $request->attributes->set('uid', $uid);
            @$request->uid = $uid;
        }
        $this->app->instance('request', $request);
    }

    private function jsonPayload(mixed $response): array
    {
        if ($response instanceof JsonResponse) {
            return $response->getData(true);
        }
        if (is_array($response)) {
            return $response;
        }
        return json_decode((string) $response->getContent(), true) ?? [];
    }
}
