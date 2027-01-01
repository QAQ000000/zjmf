<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Shop;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartPricingBehaviorTest extends TestCase
{
    use CartPriceCalculationCases;
    use CartPurchaseCases;
    use CartFulfillmentCases;
    use CartPricingTables;
    use \Tests\Support\ProductEditDatabase;

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        Queue::fake();
        $this->createTables();
        $this->createProductEditTables(['run_maping']);
        (require base_path('database/migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-pricing-client'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            'id' => 7,
            'username' => 'Pricing Client',
            'currency' => 1,
            'groupid' => 0,
            'defaultgateway' => 'balance',
            'phonenumber' => '',
        ]);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '', 'rate' => 1, 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'suffix' => '', 'rate' => 0.14, 'default' => 0],
        ]);
        DB::table('products')->insert([
            'id' => 11,
            'name' => 'Plan Alpha',
            'qty' => 20,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"test","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '100.00', 'msetupfee' => '20.00'],
            ['type' => 'product', 'relid' => 11, 'currency' => 2, 'monthly' => '15.00', 'msetupfee' => '3.00'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalCookies)) {
            $_COOKIE = $this->originalCookies;
        }
        parent::tearDown();
    }

    public static function channels(): array
    {
        return [
            'home' => ['home'],
            'openapi' => ['openapi'],
        ];
    }

    public static function upstreamQuotaResponses(): iterable
    {
        $cases = [
            'no per-client override' => [['status' => 200, 'data' => ['product' => []]], 2, 0, true],
            'empty override keeps the local limit' => [['status' => 200, 'data' => ['product' => []]], 1, 1, false],
            'explicit positive quota is enforced' => [['status' => 200, 'data' => ['product' => ['qty' => '1']]], 5, 1, false],
            'explicit zero quota remains unlimited' => [['status' => 200, 'data' => ['product' => ['qty' => 0]]], 1, 1, true],
            'resource stock is not a client quota' => [['status' => 200, 'data' => ['product' => ['api_type' => 'resource', 'qty' => 99]]], 1, 1, false],
            'failed upstream cannot clear a local limit' => [['status' => 400, 'data' => ['product' => ['qty' => 0]]], 1, 1, false],
            'missing response data is rejected' => [['status' => 200], 5, 0, false],
            'missing quota key is rejected' => [['status' => 200, 'data' => ['product' => ['ontrial' => 1]]], 5, 0, false],
            'nonnumeric quota is rejected' => [['status' => 200, 'data' => ['product' => ['qty' => 'unknown']]], 5, 0, false],
            'invalid product structure is rejected' => [['status' => 200, 'data' => ['product' => 'invalid']], 5, 0, false],
        ];
        foreach (['home', 'openapi'] as $channel) {
            foreach ($cases as $label => $case) {
                yield $channel.' '.$label => [$channel, ...$case];
            }
        }
    }

    #[DataProvider('upstreamQuotaResponses')]
    public function test_upstream_quota_contract_preserves_limits_and_checkout_atomicity(
        string $channel, array $response, int $localLimit, int $existing, bool $accepted
    ): void {
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('is_resource')->default(0);
            foreach (['hostname', 'username', 'password'] as $column) {
                $table->string($column)->default('');
            }
        });
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://quota.example.invalid']);
        DB::table('products')->where('id', 11)->update([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_pid' => 51, 'clientscount' => $localLimit,
        ]);
        if ($existing) {
            DB::table('host')->insert(['uid' => 7, 'productid' => 11, 'domainstatus' => 'Active']);
        }
        $this->seedCart([$this->boundaryCartLine()]);
        $original = DB::table('cart_session')->value('cart_data');
        Cache::put('zjmf_finance_jwt_1', 'synthetic-quota-token', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://quota.example.invalid/cart/ontrialmax', ['pid' => 51], 5, 'GET', ['Authorization: Bearer synthetic-quota-token'])
            ->andReturn($response);
        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $result = $this->postJson($route, [])->assertOk();

        $result->assertJsonPath('status', $accepted ? 200 : ($channel === 'home' ? 406 : 400));
        $this->assertDatabaseCount('orders', $accepted ? 1 : 0);
        $this->assertDatabaseCount('invoices', $accepted ? 1 : 0);
        $this->assertDatabaseCount('host', $existing + ($accepted ? 1 : 0));
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => $accepted ? 19 : 20]);
        if ($accepted) {
            $this->assertEquals(120, DB::table('invoices')->sole()->total);
            $this->assertEquals(120, DB::table('orders')->sole()->amount);
        } else {
            $this->assertSame($original, DB::table('cart_session')->value('cart_data'));
            $this->assertDatabaseEmpty('invoice_items');
        }
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_explicit_selection_without_a_match_rejects_and_omitted_selection_buys_the_cart(string $channel): void
    {
        $this->seedCart([$this->boundaryCartLine()]);
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $key = $channel === 'home' ? 'pos' : 'position';
        $original = DB::table('cart_session')->value('cart_data');
        foreach ([[], [90], [['bad']], '0', null] as $selection) {
            $this->postJson($path, [$key => $selection])->assertOk()
                ->assertJsonPath('status', $channel === 'home' ? 406 : 400);
            $this->assertNoCheckoutWrites($original);
        }

        $this->postJson($path, [])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 19]);
    }

    public function test_home_guest_cart_merges_only_when_checkout_commits(): void
    {
        $guest = json_encode(['products' => [$this->boundaryCartLine()]]);
        $_COOKIE['shop_cookie'] = $guest;
        $this->authenticateCustomer();

        $this->postJson('/cart/settle', ['pos' => [90]])->assertOk()->assertJsonPath('status', 406);
        $this->assertNoCheckoutWrites(null);
        $this->assertSame($guest, $_COOKIE['shop_cookie']);

        $this->postJson('/cart/settle', ['pos' => [0]])->assertOk()->assertJsonPath('status', 200);
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame([], json_decode(DB::table('cart_session')->value('cart_data'), true)['products']);
    }

    public function test_market_app_route_is_retired_without_product_queries(): void
    {
        DB::enableQueryLog();

        $this->getJson('/cart/market_app?type=server&app_type=addons&keywords=fixture')->assertNotFound();

        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/\b(?:products|pricing|developer)\b/i', $query['query']);
        }
    }

    #[DataProvider('channels')]
    public function test_legacy_cart_defaults_match_preview_without_rewriting_the_saved_cart(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly']]);
        $original = DB::table('cart_session')->value('cart_data');
        $shop = new Shop(7, false);
        $preview = $channel === 'home' ? $shop->getShopPageData() : $shop->getShopPageDataOpenAPI();

        $this->assertSame('180.00', $preview['total_price']);
        $this->assertSame($original, DB::table('cart_session')->value('cart_data'));
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path)->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(180, DB::table('invoices')->sole()->total);
        $this->assertEquals(180, DB::table('invoice_items')->sum('amount'));
        $this->assertDatabaseHas('host_config_options', ['configid' => 31, 'optionid' => 131]);
    }

    #[DataProvider('channels')]
    public function test_direct_and_saved_checkout_reject_invalid_quantities_and_malformed_lines(string $channel): void
    {
        $this->seedCart([$this->boundaryCartLine()]);
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $status = $channel === 'home' ? 406 : 400;
        $original = DB::table('cart_session')->value('cart_data');
        foreach (['invalid', [], $this->boundaryCartLine(['configoptions' => 'invalid']),
            $this->boundaryCartLine(['qty' => 0]), $this->boundaryCartLine(['qty' => -1]),
            $this->boundaryCartLine(['qty' => 1.5]), $this->boundaryCartLine(['os' => 'invalid'])] as $line) {
            $this->postJson($path, ['cart_data' => $line])->assertOk()->assertJsonPath('status', $status);
            $this->assertNoCheckoutWrites($original);
        }

        $this->seedCart([$this->boundaryCartLine(['qty' => -1])]);
        $original = DB::table('cart_session')->value('cart_data');
        $this->postJson($path)->assertOk()->assertJsonPath('status', $status);
        $this->assertNoCheckoutWrites($original);
    }

    #[DataProvider('channels')]
    public function test_contact_requires_orders_permission_before_checkout(string $channel): void
    {
        Schema::create('contacts', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->integer('status');
            $table->string('permissions');
        });
        DB::table('contacts')->insert([
            ['id' => 34, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 35, 'uid' => 7, 'status' => 0, 'permissions' => 'orders'],
            ['id' => 36, 'uid' => 8, 'status' => 1, 'permissions' => 'orders'],
            ['id' => 37, 'uid' => 7, 'status' => 1, 'permissions' => 'products, orders'],
        ]);
        $this->seedCart([$this->boundaryCartLine()]);
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $original = DB::table('cart_session')->value('cart_data');
        foreach ([34, 35, 36, 99] as $contactId) {
            $this->authenticateCustomer($contactId);
            $this->postJson($path, ['contactid' => 37])->assertOk()
                ->assertJsonPath('status', $channel === 'home' ? 406 : 403);
            $this->assertNoCheckoutWrites($original);
        }
        $this->authenticateCustomer(37);
        $this->postJson($path)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['productid' => 11, 'uid' => 7]);
    }

    #[DataProvider('channels')]
    public function test_direct_checkout_validates_required_dropdown_and_pattern_fields(string $channel): void
    {
        Schema::table('customfields', function (Blueprint $table): void {
            $table->integer('required')->default(0);
            foreach (['fieldname', 'fieldtype', 'fieldoptions', 'regexpr'] as $field) {
                $table->string($field)->default('');
            }
        });
        DB::table('customfields')->insert([
            ['id' => 80, 'relid' => 11, 'type' => 'product', 'required' => 1, 'fieldname' => 'Region', 'fieldtype' => 'dropdown', 'fieldoptions' => 'east,west', 'regexpr' => ''],
            ['id' => 81, 'relid' => 11, 'type' => 'product', 'required' => 1, 'fieldname' => 'Label', 'fieldtype' => 'text', 'fieldoptions' => '', 'regexpr' => '^[A-Z]+$'],
        ]);
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        foreach ([[], [80 => 'north', 81 => 'OK'], [80 => 'east', 81 => 'invalid']] as $values) {
            $line = $this->boundaryCartLine(['customfield' => $values]);
            $this->postJson($path, ['cart_data' => $line])->assertOk()
                ->assertJsonPath('status', $channel === 'home' ? 406 : 400);
            $this->assertNoCheckoutWrites(null);
        }
        $line = $this->boundaryCartLine(['customfield' => [80 => 'east', 81 => 'OK']]);
        $this->postJson($path, ['cart_data' => $line])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 80, 'value' => 'east']);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 81, 'value' => 'OK']);
    }

    #[DataProvider('channels')]
    public function test_developer_application_uses_only_owned_host_and_does_not_discount_next_product(string $channel): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('professional_discount', 10, 2)->default(0);
            $table->string('config_option2')->default('');
        });
        Schema::table('customfields', function (Blueprint $table): void {
            $table->string('fieldname')->default('');
        });
        Schema::create('app_activity', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['object', 'discount', 'start_time', 'end_time'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('app_activity_rel', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('activity_id');
            $table->integer('pid');
        });
        $ordinary = array_replace((array) DB::table('products')->find(11), ['id' => 12, 'name' => 'Ordinary product', 'config_option2' => 'professional']);
        DB::table('products')->insert($ordinary);
        DB::table('products')->where('id', 11)->update(['p_uid' => 8, 'professional_discount' => 50]);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => 60, 'msetupfee' => 5]);
        DB::table('host')->insert([
            ['id' => 50, 'uid' => 8, 'productid' => 12],
            ['id' => 51, 'uid' => 7, 'productid' => 12],
        ]);
        DB::table('customfields')->insert(['id' => 82, 'relid' => 11, 'type' => 'product', 'fieldname' => 'hostid']);
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path, ['cart_data' => $this->boundaryCartLine(['hostid' => 50])])->assertOk()
            ->assertJsonPath('status', $channel === 'home' ? 406 : 400);
        $this->seedCart([$this->boundaryCartLine(['hostid' => 50])]);
        $this->postJson($path)->assertOk()->assertJsonPath('status', $channel === 'home' ? 406 : 400);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseCount('host', 2);

        $this->seedCart([
            $this->boundaryCartLine(['hostid' => 51, 'customfield' => [82 => '50']]),
            $this->boundaryCartLine(['pid' => 12]),
        ]);
        $this->postJson($path)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('host', ['productid' => 11, 'firstpaymentamount' => 70, 'amount' => 50]);
        $this->assertDatabaseHas('host', ['productid' => 12, 'firstpaymentamount' => 65, 'amount' => 60]);
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 82, 'value' => '51']);
        $this->assertDatabaseMissing('customfieldsvalues', ['fieldid' => 82, 'value' => '50']);
        $this->assertEquals(135, DB::table('invoices')->sole()->total);
        $this->assertEquals(135, DB::table('invoice_items')->sum('amount'));
    }

    private function boundaryCartLine(array $overrides = []): array
    {
        return $overrides + ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []];
    }

    private function assertNoCheckoutWrites(?string $cart): void
    {
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('host');
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 20]);
        $this->assertSame($cart, DB::table('cart_session')->value('cart_data'));
    }

    private function registerDownstreamLookupFunctions(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('IF', fn ($condition, $yes, $no) => $condition ? $yes : $no);
        $pdo->sqliteCreateFunction('JSON_UNQUOTE', fn ($value) => $value);
    }

    private function authenticateCustomer(int $contactId = 0): void
    {
        config(['zjmf.jwt_key' => str_repeat('cart-checkout-test', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'Pricing Client', 'contactid' => $contactId],
            'nbf' => time() - 10,
            'exp' => time() + 600,
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function invokeSettle(string $channel, array $positions, array $inputs = [], bool $isApi = false): array
    {
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $request = Request::create('/cart/settle', 'POST', $inputs + [$positionKey => $positions, 'checkout' => 0]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', (int) $isApi);
        $this->app->instance('request', $request);
        $controller = $channel === 'home' ? new CartController() : new OpenApiCartController();
        $response = $channel === 'home' ? $controller->settle(new ThinkRequest()) : $controller->cartCheckout();

        return $response->getData(true);
    }

    private function seedCart(array $products, string $promo = ''): void
    {
        DB::table('cart_session')->updateOrInsert(
            ['uid' => 7],
            ['cart_data' => json_encode(['products' => $products, 'promo' => $promo])]
        );
    }

    private function seedDiscountableConfigOption(): void
    {
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 21]);
        DB::table('product_config_options')->insert([
            'id' => 31,
            'gid' => 21,
            'option_type' => 1,
            'option_name' => 'spec|Spec',
            'is_discount' => 1,
            'is_rebate' => 1,
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => 131,
            'config_id' => 31,
            'option_name' => 'high|High Spec',
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions',
            'relid' => 131,
            'currency' => 1,
            'monthly' => '50.00',
            'msetupfee' => '10.00',
        ]);
    }
}
