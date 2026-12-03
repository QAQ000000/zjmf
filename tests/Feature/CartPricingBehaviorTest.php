<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\Home\OrderController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Http\Controllers\OpenApi\PayController;
use App\Http\LegacyRequest;
use App\Jobs\InvoicePaidJob;
use App\Jobs\LegacyThinkJob;
use App\Jobs\SendMailJob;
use App\Jobs\SendSmsJob;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\Shop;
use App\Services\Logic\Sms;
use App\Services\PluginManager;
use app\queue\job\AutoCreate;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartPricingBehaviorTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        Queue::fake();
        $this->createTables();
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

    public function test_market_app_route_retains_the_maintenance_response(): void
    {
        DB::enableQueryLog();

        $this->getJson('/cart/market_app?type=server&app_type=addons&keywords=fixture')->assertOk()->assertExactJson([
            'status' => 400,
            'msg' => '应用商店升级中，预计5月升级完成',
        ]);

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
                ->assertJsonPath('status', $channel === 'home' ? 406 : 400);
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

    #[DataProvider('channels')]
    public function test_percent_promo_with_config_options_calculates_firstpayment_and_recurring_amount(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('promo_code')->insert([
            'id' => 1,
            'code' => 'PCT20',
            'type' => 'percent',
            'value' => 80, // pay 80% -> 20% off
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []],
        ], 'PCT20');

        $response = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $response['status']);

        $invoice = (array) DB::table('invoices')->first();
        $host = (array) DB::table('host')->first();
        // Base: product (100+20=120) + option (50+10=60) = 180; 20% off => 144.00
        // Recurring: product (100) + option (50) = 150; 20% off => 120.00
        $this->assertSame('144.00', number_format((float) $invoice['total'], 2, '.', ''));
        $this->assertSame('144.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('120.00', number_format((float) $host['amount'], 2, '.', ''));
        $this->assertSame(1, (int) DB::table('promo_code')->where('id', 1)->value('used'));
    }

    #[DataProvider('channels')]
    public function test_fixed_and_override_promos_and_stacking_with_client_group_discount(string $channel): void
    {
        // Client gets 10% off (bates=90 -> pays 90%) on product 11 via groupid=5
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 1, 'bates' => 90, 'products' => 5, 'user' => 5]);

        // 1) is_discount = 0: client group rebate blocks promo code
        DB::table('promo_code')->insert([
            'id' => 2,
            'code' => 'NOSTACK',
            'type' => 'fixed',
            'value' => 15,
            'recurring' => 0,
            'is_discount' => 0,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'NOSTACK');

        $resp1 = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp1['status']);
        $host1 = (array) DB::table('host')->orderByDesc('id')->first();
        // 120 * 0.9 = 108.00, promo skipped => promoid=0
        $this->assertSame('108.00', number_format((float) $host1['firstpaymentamount'], 2, '.', ''));
        $this->assertSame(0, (int) $host1['promoid']);
        $this->assertSame(0, (int) DB::table('promo_code')->where('id', 2)->value('used'));
        $this->assertSame('', DB::table('orders')->where('id', $host1['orderid'])->value('promo_code'));

        // 2) is_discount = 1 with override=70 & recurring=1: stacked promo overrides recurring price to 70
        DB::table('promo_code')->insert([
            'id' => 3,
            'code' => 'OVR70',
            'type' => 'override',
            'value' => 70,
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'OVR70');

        $resp2 = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp2['status']);
        $host2 = (array) DB::table('host')->orderByDesc('id')->first();
        $this->assertSame('70.00', number_format((float) $host2['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('70.00', number_format((float) $host2['amount'], 2, '.', ''));
        $this->assertSame(3, (int) $host2['promoid']);
    }

    #[DataProvider('channels')]
    public function test_free_setup_promo_preserves_home_vs_openapi_recurring_behavior(string $channel): void
    {
        DB::table('promo_code')->insert([
            'id' => 4,
            'code' => 'FREESETUP',
            'type' => 'free',
            'value' => 0,
            'recurring' => 1,
            'is_discount' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'FREESETUP');

        $resp = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp['status']);
        $host = (array) DB::table('host')->first();
        $this->assertSame('100.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $expectedRecurring = $channel === 'openapi' ? '0.00' : '100.00';
        $this->assertSame($expectedRecurring, number_format((float) $host['amount'], 2, '.', ''));
    }

    #[DataProvider('channels')]
    public function test_multi_currency_client_uses_matching_currency_pricing(string $channel): void
    {
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $resp = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp['status']);
        $invoice = (array) DB::table('invoices')->first();
        $host = (array) DB::table('host')->first();
        // Currency 2 pricing: monthly 15.00 + msetupfee 3.00 = 18.00
        $this->assertSame('18.00', number_format((float) $invoice['total'], 2, '.', ''));
        $this->assertSame('18.00', number_format((float) $host['firstpaymentamount'], 2, '.', ''));
        $this->assertSame('15.00', number_format((float) $host['amount'], 2, '.', ''));
    }

    #[DataProvider('channels')]
    public function test_fixed_group_discount_uses_only_eligible_prices_and_reconciles(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('product_config_options')->where('id', 31)->update(['is_rebate' => 0]);
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 2, 'bates' => 50, 'products' => 5, 'user' => 5]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []],
        ]);

        $this->assertSame(200, $this->invokeSettle($channel, [0])['status']);
        $this->assertEquals(130, DB::table('invoices')->sole()->total);
        $this->assertEquals(130, DB::table('invoice_items')->sum('amount'));
        $this->assertEquals(130, DB::table('host')->sole()->firstpaymentamount);
        $this->assertEquals(108.33, DB::table('host')->sole()->amount);
    }

    public function test_authenticated_home_quotes_use_currency_of_the_account(): void
    {
        DB::table('clients')->where('id', 7)->update(['currency' => 2]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => []]]);
        $this->authenticateCustomer();

        $this->postJson('/cart/get_total', ['pid' => 11, 'billingcycle' => 'monthly', 'currencyid' => 1])
            ->assertOk()->assertJsonPath('currency.id', 2)->assertJsonPath('products.total', '18.00');
        $cart = (new Shop(7, false))->getShopPageData(1, [0]);
        $this->assertSame(2, $cart['currency']['id']);
        $this->assertSame('18.00', $cart['total_price']);

        $this->postJson('/cart/settle', ['pos' => [0], 'currencyid' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertEquals(18, DB::table('invoices')->sole()->total);
    }

    public function test_product_quotes_reject_invalid_quantity_and_configuration(): void
    {
        $this->authenticateCustomer();
        $params = ['pid' => 11, 'product_id' => 11, 'billingcycle' => 'monthly'];
        foreach (['/cart/get_total', '/openapi/products/total', '/openapi/goods/total'] as $path) {
            foreach ([['qty' => 0], ['qty' => -1], ['qty' => 1.5], ['configoption' => 'invalid'], ['configoption' => [[1]]]] as $invalid) {
                $this->postJson($path, $params + $invalid)->assertOk()->assertJsonPath('status', 400);
            }
        }
        $this->assertNoCheckoutWrites(null);
    }

    public static function supplierCheckoutCases(): iterable
    {
        foreach (self::channels() as [$channel]) {
            yield "$channel legacy ZJMF" => [$channel, 'zjmf_api', 0, 12.50, 10.25];
            yield "$channel percentage ZJMF" => [$channel, 'zjmf_api', 1, 18.75, 15.37];
            yield "$channel resource grade" => [$channel, 'resource', 0, 10.00, 8.20];
        }
    }

    #[DataProvider('supplierCheckoutCases')]
    public function test_supplier_checkout_reconciles_the_quoted_amount_with_all_invoice_lines(
        string $channel, string $driver, int $version, float $expected, float $recurring
    ): void
    {
        DB::table('products')->where('id', 11)->update([
            'api_type' => $driver, 'upstream_version' => $version, 'upstream_price_type' => 'percent',
            'upstream_price_value' => 150, 'zjmf_api_id' => 1, 'upstream_pid' => 51,
        ]);
        DB::table('pricing')->where('type', 'product')->where('relid', 11)->where('currency', 1)->update([
            'monthly' => '10.25', 'msetupfee' => '2.25',
        ]);
        if ($driver === 'resource') {
            require_once __DIR__.'/../Fixtures/cart-resource-pricing.php';
            Schema::create('res_products', function (Blueprint $table): void {
                $table->integer('productid')->primary();
                $table->string('price_type')->default('');
            });
            Schema::table('host', fn (Blueprint $table) => $table->integer('agent_grade')->default(0));
        } else {
            Schema::create('zjmf_finance_api', function (Blueprint $table): void {
                $table->integer('id')->primary();
                $table->integer('is_resource')->default(0);
                foreach (['hostname', 'username', 'password'] as $field) {
                    $table->string($field)->default('');
                }
            });
            DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://checkout-provider.example.invalid']);
            Cache::put('zjmf_finance_jwt_1', 'fixture-upstream-session', 60);
            $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
                ->withArgs(static fn ($url, $data, $timeout, $method) =>
                    str_ends_with($url, '/cart/ontrialmax') && $data === ['pid' => 51] && $method === 'GET')
                ->andReturn(['status' => 200, 'data' => ['product' => ['qty' => 5]]]);
        }

        $this->authenticateCustomer();
        $params = ['pid' => 11, 'product_id' => 11, 'qty' => 1, 'billingcycle' => 'monthly'];
        $quoteRoutes = [
            '/cart/get_total' => 'products.total',
            '/openapi/products/total' => 'data.total',
            '/openapi/goods/total' => 'data.products.total',
        ];
        foreach ($quoteRoutes as $path => $field) {
            $quote = $this->postJson($path, $params)->assertOk()->assertJsonPath('status', 200);
            $this->assertEquals($expected, $quote->json($field));
        }

        DB::table('promo_code')->insert(['id' => 89, 'code' => 'RECONCILE', 'type' => 'fixed', 'value' => 1, 'recurring' => 1]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly']], 'RECONCILE');
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $position = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$position => [0]])->assertOk()->assertJsonPath('status', 200);
        $total = round($expected - 1, 2);
        $this->assertEquals($total, DB::table('invoices')->sole()->total);
        $this->assertEquals($total, DB::table('orders')->sole()->amount);
        $this->assertEquals($total, DB::table('invoice_items')->sum('amount'));
        $host = DB::table('host')->sole();
        $this->assertEquals($total, $host->firstpaymentamount);
        $this->assertEquals(round($recurring - 1, 2), $host->amount);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 19]);
        $this->assertDatabaseHas('promo_code', ['id' => 89, 'used' => 1]);
    }

    #[DataProvider('channels')]
    public function test_zero_amount_with_fixed_group_discount_creates_a_paid_zero_invoice(string $channel): void
    {
        DB::table('pricing')->where('relid', 11)->update(['monthly' => 0, 'msetupfee' => 0]);
        DB::table('clients')->where('id', 7)->update(['groupid' => 5]);
        DB::table('user_products')->insert(['gid' => 5, 'pid' => 11]);
        DB::table('user_product_bates')->insert(['type' => 2, 'bates' => 50, 'products' => 5, 'user' => 5]);
        $this->seedCart([['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []]]);

        $this->assertSame(1001, $this->invokeSettle($channel, [0])['status']);
        $this->assertEquals(0, DB::table('invoices')->sole()->total);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertEquals(0, DB::table('invoice_items')->sum('amount'));
    }

    #[DataProvider('channels')]
    public function test_cart_preview_resolves_promo_requires_against_selected_lines(string $channel): void
    {
        DB::table('products')->insert(['id' => 12, 'name' => 'Required product', 'pay_type' => '{"pay_type":"recurring"}']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => 50]);
        DB::table('promo_code')->insert(['id' => 1, 'code' => 'CONDITIONAL', 'type' => 'fixed', 'value' => 10, 'requires' => '12', 'appliesto' => '11']);
        $this->seedCart([
            ['pid' => 12, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'CONDITIONAL');

        $shop = new Shop(7, false);
        $quote = $channel === 'home' ? $shop->getShopPageData(1, [1]) : $shop->getShopPageDataOpenAPI(1, [1]);
        $this->assertSame('120.00', $quote['total_price']);
        $this->assertArrayNotHasKey('promo', $quote);
        $this->assertSame(200, $this->invokeSettle($channel, [1])['status']);
        $this->assertEquals(120, DB::table('invoices')->sole()->total);
        $this->assertSame(0, DB::table('promo_code')->where('id', 1)->value('used'));
    }

    #[DataProvider('channels')]
    public function test_one_time_cart_discount_is_allocated_to_one_selected_unit(string $channel): void
    {
        DB::table('promo_code')->insert(['id' => 1, 'code' => 'ONCE', 'type' => 'fixed', 'value' => 10, 'one_time' => 1, 'recurring' => 1]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ONCE');

        $before = DB::table('cart_session')->sole();
        $shop = new Shop(7, false);
        $quote = $channel === 'home' ? $shop->getShopPageData(1, [2, 1]) : $shop->getShopPageDataOpenAPI(1, [2, 1]);
        $this->assertSame('350.00', $quote['total_price']);
        $this->assertEquals(10, $quote['promo']['promo_price']);
        $this->assertEquals($before, DB::table('cart_session')->sole());
        $this->assertSame(200, $this->invokeSettle($channel, [2, 1])['status']);
        $hosts = DB::table('host')->orderBy('id')->get();
        $this->assertEquals([110, 120, 120], $hosts->pluck('firstpaymentamount')->all());
        $this->assertEquals([90, 100, 100], $hosts->pluck('amount')->all());
        $this->assertEquals([1, 0, 0], $hosts->pluck('promoid')->all());
        $this->assertEquals(350, DB::table('invoices')->sole()->total);
        $this->assertEquals(350, DB::table('invoice_items')->sum('amount'));
        $this->assertDatabaseHas('invoice_items', ['type' => 'promo', 'rel_id' => $hosts[0]->id, 'amount' => -10]);
        $this->assertSame(1, DB::table('promo_code')->where('id', 1)->value('used'));
    }

    #[DataProvider('channels')]
    public function test_partial_cart_selection_retains_unselected_products_and_decrements_only_purchased_stock(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        DB::table('customfields')->insert(['id' => 41, 'relid' => 11, 'type' => 'product']);
        DB::table('products')->insert([
            'id' => 12,
            'name' => 'Plan Beta',
            'qty' => 10,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"beta","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => '50.00', 'msetupfee' => '0.00',
        ]);
        DB::table('promo_code')->insert([
            'id' => 5,
            'code' => 'ONETIME10',
            'type' => 'fixed',
            'value' => 10,
            'one_time' => 1,
            'appliesto' => '',
            'cycles' => '',
        ]);

        // Settle only index 0 (qty 2 of product 11); index 1 (product 12) stays in cart_session.
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => [41 => 'Customer reference']],
            ['pid' => 12, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ONETIME10');

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($path, [$positionKey => [90, 0, 0], 'notes' => '  Keep this order note  '])
            ->assertOk()->assertJsonPath('status', 200);
        $invoice = DB::table('invoices')->sole();
        $order = DB::table('orders')->sole();
        $hosts = DB::table('host')->where('orderid', $order->id)->orderBy('id')->pluck('id')->all();
        $this->assertSame('350.00', number_format((float) $invoice->total, 2, '.', '')); // (150 + 30) × 2 - 10
        $this->assertSame('Keep this order note', $order->notes);
        $this->assertCount(2, $hosts);

        $invoiceItems = DB::table('invoice_items')->where('invoice_id', $invoice->id);
        $discount = (clone $invoiceItems)->where('type', 'promo')->sole();
        $this->assertSame($hosts[0], $discount->rel_id);
        $this->assertSame(-10, $discount->amount);
        foreach (['host' => 150, 'setup' => 30] as $type => $amount) {
            $rows = (clone $invoiceItems)->where('type', $type)->orderBy('rel_id')->get(['rel_id', 'amount']);
            $this->assertSame($hosts, $rows->pluck('rel_id')->all());
            $this->assertSame([$amount, $amount], $rows->pluck('amount')->all());
        }

        $configOptions = DB::table('host_config_options')->where('configid', 31)->orderBy('relid')->get(['relid', 'optionid']);
        $this->assertSame($hosts, $configOptions->pluck('relid')->all());
        $this->assertSame([131, 131], $configOptions->pluck('optionid')->all());
        $fieldValues = DB::table('customfieldsvalues')->where('fieldid', 41)->orderBy('relid')->get(['relid', 'value']);
        $this->assertSame($hosts, $fieldValues->pluck('relid')->all());
        $this->assertSame(['Customer reference', 'Customer reference'], $fieldValues->pluck('value')->all());
        $this->assertSame(18, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(10, (int) DB::table('products')->where('id', 12)->value('qty'));

        $remaining = json_decode((string) DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
        $this->assertCount(1, $remaining['products']);
        $this->assertSame(12, $remaining['products'][0]['pid']);
    }

    #[DataProvider('channels')]
    public function test_stock_failure_inside_transaction_rolls_back_all_writes(string $channel): void
    {
        // Product 12 passes the initial stock check and fails the conditional decrement after product 11 inserts.
        DB::table('products')->insert([
            'id' => 12,
            'name' => 'Plan LowStock',
            'qty' => 1,
            'stock_control' => 1,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"beta","rule":[]}',
            'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 12, 'currency' => 1, 'monthly' => '50.00', 'msetupfee' => '0.00',
        ]);
        DB::table('promo_code')->insert([
            'id' => 6,
            'code' => 'ROLLBACK10',
            'type' => 'fixed',
            'value' => 10,
            'used' => 0,
            'appliesto' => '',
            'cycles' => '',
        ]);

        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 12, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ROLLBACK10');

        $resp = $this->invokeSettle($channel, [0, 1]);
        $this->assertSame($channel === 'home' ? 406 : 400, $resp['status']);
        $this->assertSame($channel === 'home' ? '产品Plan LowStock库存不足' : "Item 'Plan LowStock' is out of stock", $resp['msg']);
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('host')->count());
        $this->assertSame(0, DB::table('invoice_items')->count());
        $this->assertSame(20, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(1, (int) DB::table('products')->where('id', 12)->value('qty'));
        $this->assertSame(0, (int) DB::table('promo_code')->where('id', 6)->value('used'));
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_direct_purchase_updates_cart_only_after_successful_checkout(string $channel): void
    {
        $this->seedDiscountableConfigOption();
        $cartItem = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [31 => 131], 'customfield' => []];
        $this->seedCart([$cartItem], 'UNCHANGED');
        $guestCart = json_encode(['products' => [$cartItem], 'promo' => 'GUEST']);
        $_COOKIE['shop_cookie'] = $guestCart;
        DB::table('cart_session')->where('uid', 7)->update(['update_time' => 123]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        $errorStatus = $channel === 'home' ? 406 : 400;

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path, ['checkout' => 1, 'cart_data' => $cartItem, 'payment' => 'unavailable'])
            ->assertOk()->assertJsonPath('status', $errorStatus);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie']);

        $duringWrites = $this->postJson($path, [
            'checkout' => 1, 'cart_data' => array_replace($cartItem, ['qty' => 21]),
        ])->assertOk()->assertJsonPath('status', $errorStatus);
        $this->assertStringContainsString('Plan Alpha', $duringWrites->json('msg'));
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame($guestCart, $_COOKIE['shop_cookie']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, DB::transactionLevel());

        $this->postJson($path, ['checkout' => 1, 'cart_data' => $cartItem])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(131, DB::table('host_config_options')->where('configid', 31)->value('optionid'));
        $this->assertSame('', DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        $this->assertGreaterThan(123, DB::table('cart_session')->where('uid', 7)->value('update_time'));
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
    }

    #[DataProvider('channels')]
    public function test_first_direct_purchase_creates_cart_only_after_checkout_succeeds(string $channel): void
    {
        $purchase = [
            'checkout' => 1,
            'cart_data' => ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ];
        $this->invokeSettle($channel, [], $purchase + ['payment' => 'unavailable']);
        $this->assertDatabaseCount('cart_session', 0);

        $result = $this->invokeSettle($channel, [], $purchase);
        $this->assertSame(200, $result['status']);
        $this->assertDatabaseHas('cart_session', ['uid' => 7, 'cart_data' => '', 'status' => 1]);
    }

    #[DataProvider('channels')]
    public function test_direct_trial_checkout_ignores_saved_trials_but_enforces_existing_host_limit(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['pay_type' => json_encode([
            'pay_type' => 'recurring', 'pay_ontrial_status' => 1, 'pay_ontrial_cycle' => 1,
            'pay_ontrial_cycle_type' => 'day', 'pay_ontrial_num' => 1,
        ])]);
        DB::table('pricing')->where('relid', 11)->update(['ontrial' => '5.00']);
        $trialItem = ['pid' => 11, 'qty' => 1, 'billingcycle' => 'ontrial', 'configoptions' => [], 'customfield' => []];
        $this->seedCart([array_replace($trialItem, ['qty' => 2])]);
        $this->assertSame(400, $this->invokeSettle($channel, [0])['status']);

        $direct = ['checkout' => 1, 'cart_data' => $trialItem];
        $this->assertSame(200, $this->invokeSettle($channel, [], $direct)['status']);
        $this->assertDatabaseHas('host', ['uid' => 7, 'billingcycle' => 'ontrial']);

        $this->seedCart([$trialItem]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        DB::table('host')->insert(['uid' => 7, 'productid' => 11, 'billingcycle' => 'ontrial']);
        $this->assertSame(400, $this->invokeSettle($channel, [], $direct)['status']);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertDatabaseCount('invoices', 1);
    }

    #[DataProvider('channels')]
    public function test_downstream_retry_returns_original_host_without_another_order(string $channel): void
    {
        $this->registerDownstreamLookupFunctions();
        $this->partialMock(\App\Services\Http\PublicHttpEndpoint::class)
            ->shouldReceive('resolve')->with('fixture.example.invalid')->andReturn(['8.8.8.8']);
        DB::table('products')->where('id', 11)->update(['qty' => 1]);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $downstream = [
            'downstream_url' => 'https://fixture.example.invalid',
            'downstream_token' => str_repeat('c', 32),
            'downstream_id' => 84,
        ];
        $original = $this->invokeSettle($channel, [0], $downstream, isApi: true);
        $this->assertSame(200, $original['status']);
        $host = DB::table('host')->sole();
        $this->assertSame([$host->id], $original['data']['hostid']);
        $this->assertEquals($downstream, json_decode($host->stream_info, true));
        $this->assertSame(0, DB::table('products')->where('id', 11)->value('qty'));
        $cartAfterCheckout = (array) DB::table('cart_session')->where('uid', 7)->first();

        $retry = $this->invokeSettle($channel, [], $downstream, isApi: true);
        $this->assertSame(1001, $retry['status']);
        $this->assertSame([$host->id], $retry['data']['hostid']);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame((array) $host, (array) DB::table('host')->sole());
        $this->assertSame($cartAfterCheckout, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame(0, DB::transactionLevel());
    }

    #[DataProvider('channels')]
    public function test_downstream_checkout_rechecks_for_an_existing_host_before_writing(string $channel): void
    {
        $this->registerDownstreamLookupFunctions();
        $this->partialMock(\App\Services\Http\PublicHttpEndpoint::class)
            ->shouldReceive('resolve')->with('fixture.example.invalid')->andReturn(['8.8.8.8']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $originalCart = (array) DB::table('cart_session')->where('uid', 7)->first();
        $downstream = [
            'downstream_url' => 'https://fixture.example.invalid',
            'downstream_token' => str_repeat('d', 32),
            'downstream_id' => 84,
        ];

        // Model another checkout becoming visible between the initial lookup and the transaction.
        $initialLookupDone = false;
        DB::listen(function ($query) use (&$initialLookupDone, $downstream): void {
            if (!$initialLookupDone && str_contains($query->sql, 'JSON_UNQUOTE(')) {
                $initialLookupDone = true;
                DB::table('host')->insert(['id' => 31, 'uid' => 7, 'stream_info' => json_encode($downstream)]);
            }
        });

        $response = $this->invokeSettle($channel, [0], $downstream, isApi: true);
        $this->assertSame(1001, $response['status']);
        $this->assertSame([31], $response['data']['hostid']);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('host', 1);
        $this->assertSame($originalCart, (array) DB::table('cart_session')->where('uid', 7)->first());
        $this->assertSame(0, DB::transactionLevel());
        Queue::assertNothingPushed();
    }

    #[DataProvider('channels')]
    public function test_checkout_rejects_an_unusable_downstream_binding_before_writing_an_order(string $channel): void
    {
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $cart = DB::table('cart_session')->where('uid', 7)->value('cart_data');
        $result = $this->invokeSettle($channel, [0], [
            'downstream_url' => 'http://127.0.0.1/callback',
            'downstream_token' => str_repeat('b', 32),
            'downstream_id' => 71,
        ], isApi: true);
        $this->assertSame($channel === 'home' ? 406 : 400, $result['status']);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('host');
        $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
    }

    #[DataProvider('channels')]
    public function test_zero_cost_invoice_is_marked_paid_for_payment_status_queries(string $channel): void
    {
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $response = $this->invokeSettle($channel, [0]);
        $this->assertSame(1001, $response['status']);
        $invoice = (array) DB::table('invoices')->sole();
        $this->assertSame('Paid', $invoice['status']);
        $this->assertSame('Paid', $invoice['payment_status']);
        $this->assertNotSame(0, (int) $invoice['paid_time']);
        Queue::assertPushed(InvoicePaidJob::class, 1);

        $request = LegacyRequest::create('/invoice-status', 'GET', ['id' => $invoice['id']]);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $status = $channel === 'home' ? (new OrderController())->checkOrder() : (new PayController())->status();
        $this->assertSame(1000, $status->getData(true)['status']);
    }

    public static function provisioningCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable with order provisioning" => [$channel, 'order', 'monthly', false];
            yield "$channel, payable with payment provisioning" => [$channel, 'payment', 'monthly', false];
            yield "$channel, zero invoice with order provisioning" => [$channel, 'order', 'monthly', true];
            yield "$channel, zero invoice with payment provisioning" => [$channel, 'payment', 'monthly', true];
            yield "$channel, free without invoice with payment provisioning" => [$channel, 'payment', 'free', true];
        }
    }

    public static function checkoutNotificationCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, SMS allowed" => [$channel, false];
            yield "$channel, SMS disabled" => [$channel, true];
        }
    }

    #[DataProvider('checkoutNotificationCases')]
    public function test_payable_checkout_queues_native_notifications_after_writing_the_order(string $channel, bool $smsDisabled): void
    {
        $template = array_column(config('message_template_type'), 'id', 'name')['new_order_notice'];
        Schema::create('message_template_link', static function (Blueprint $table): void {
            $table->integer('type');
            $table->integer('range_type');
            $table->string('sms_operator');
            $table->boolean('is_use');
        });
        DB::table('message_template_link')->insert([
            'type' => $template, 'range_type' => 0, 'sms_operator' => 'fixture', 'is_use' => 1,
        ]);
        DB::table('configuration')->insert(['setting' => 'shd_allow_sms_send_queue', 'value' => '1']);
        DB::table('clients')->where('id', 7)->update([
            'phone_code' => '+86', 'phonenumber' => '13800138000', 'send_close' => $smsDisabled,
        ]);
        DB::table('user')->insert(['id' => 8, 'is_receive' => 1]);
        $this->mock(Sms::class)->shouldReceive('getSmsOperator')->with(0)->once()->andReturn('fixture');
        $this->seedCart([$this->boundaryCartLine()]);
        $dispatches = [];
        Queue::afterPushing(static function ($job) use (&$dispatches): void {
            if ($job instanceof SendMailJob || $job instanceof SendSmsJob) {
                $dispatches[] = [DB::transactionLevel(), DB::table('orders')->count()];
            }
        });
        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $this->postJson($path, [])->assertOk()->assertJsonPath('status', 200);

        $hostId = DB::table('host')->sole()->id;
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(array_fill(0, $smsDisabled ? 3 : 4, [0, 1]), $dispatches);
        Queue::assertPushed(SendMailJob::class, 3);
        Queue::assertPushedOn('mail', SendMailJob::class, static fn (SendMailJob $job): bool =>
            $job->payload['admin'] === true && ($job->payload['adminid'] ?? null) === 8
            && $job->payload['relid'] === $hostId && isset($job->payload['queue_req']['domain']));
        Queue::assertPushedOn('mail', SendMailJob::class, static fn (SendMailJob $job): bool =>
            $job->payload['admin'] === false && $job->payload['relid'] === $hostId);
        if ($smsDisabled) {
            Queue::assertNotPushed(SendSmsJob::class);
        } else {
            Queue::assertPushedOn('sms', SendSmsJob::class, static fn (SendSmsJob $job): bool =>
                $job->payload['type'] === $template
                && $job->payload['phone'] === ($channel === 'home' ? '13800138000' : '+8613800138000')
                && $job->payload['uid'] === 7 && $job->payload['param']['product_name'] === 'Plan Alpha');
        }
        Queue::assertNotPushed(LegacyThinkJob::class);
    }

    #[DataProvider('provisioningCases')]
    public function test_settlement_hook_observes_committed_order_and_legacy_provisioning_order(
        string $channel, string $autoSetup, string $cycle, bool $zeroTotal
    ): void {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => $autoSetup,
            'pay_type' => json_encode(['pay_type' => $cycle === 'free' ? 'free' : 'recurring']),
        ]);
        if ($zeroTotal) {
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []],
        ]);

        $events = [];
        Queue::afterPushing(function ($job, $data) use (&$events): void {
            if ($job instanceof InvoicePaidJob) {
                $events[] = [InvoicePaidJob::class, DB::transactionLevel(), DB::table('invoices')->value('status'),
                    DB::table('paid_invoice_dispatches')->where('id', $job->payload['dispatch_id'])->value('invoice_id')];
            } elseif ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $events[] = [AutoCreate::class, DB::transactionLevel(), DB::table('invoices')->value('status'), $data['data']['hid']];
            }
        });
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturnUsing(function ($name, $payload) use (&$events): array {
            if ($name === 'log_activity') {
                $events[] = [$name, DB::transactionLevel(), DB::table('invoices')->value('status')];
            }
            if ($name === 'shopping_cart_settle') {
                $events[] = [$name, DB::transactionLevel(), DB::table('invoices')->value('status'), $payload];
                $this->assertSame(1, DB::table('orders')->count());
                $this->assertSame(1, DB::table('host')->count());
            }

            return [];
        });
        $this->app->instance(PluginManager::class, $plugins);

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoiceId = (int) DB::table('invoices')->value('id');
        $hostId = DB::table('host')->sole()->id;
        $prePaymentStatus = $cycle === 'free' ? null : 'Unpaid';
        $expected = [['log_activity', 1, $prePaymentStatus]];
        if ($autoSetup === 'order') {
            $expected[] = [AutoCreate::class, 0, $prePaymentStatus, $hostId];
        }
        $expected[] = ['shopping_cart_settle', 0, $prePaymentStatus, [
            'orderid' => DB::table('orders')->sole()->id,
            'total' => $zeroTotal ? 0 : 120,
            'invoiceid' => $invoiceId,
            'hostid' => [$hostId],
        ]];
        if ($zeroTotal) {
            $expected[] = $cycle === 'free' ? [AutoCreate::class, 0, null, $hostId] : [InvoicePaidJob::class, 0, 'Paid', $invoiceId];
        }
        $this->assertEquals($expected, $events);
    }

    public static function hookFailureCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, zero invoice" => [$channel, 'monthly'];
            yield "$channel, free without invoice" => [$channel, 'free'];
        }
    }

    #[DataProvider('hookFailureCases')]
    public function test_failed_settlement_hook_preserves_zero_price_payment_and_fulfillment(string $channel, string $cycle): void
    {
        DB::table('products')->where('id', 11)->update([
            'auto_setup' => 'payment',
            'pay_type' => json_encode(['pay_type' => $cycle === 'free' ? 'free' : 'recurring']),
        ]);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []],
        ]);
        $queued = [];
        Queue::afterPushing(function ($job, $data) use (&$queued): void {
            if ($job instanceof InvoicePaidJob) {
                $queued[] = [InvoicePaidJob::class, DB::table('paid_invoice_dispatches')->where('id', $job->payload['dispatch_id'])->value('invoice_id')];
            } elseif ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $queued[] = [AutoCreate::class, $data['data']['hid']];
            }
        });
        $hookCalls = 0;
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturnUsing(function (string $name) use (&$hookCalls): array {
            if ($name === 'shopping_cart_settle') {
                $this->assertSame(0, DB::transactionLevel());
                $this->assertDatabaseCount('orders', 1);
                $hookCalls++;
                throw new \RuntimeException('synthetic settlement plugin failure');
            }
            return [];
        });
        $this->app->instance(PluginManager::class, $plugins);

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $response = $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $this->assertSame(1, $hookCalls);
        $hostId = DB::table('host')->sole()->id;
        $response->assertJsonPath('data.hostid', [$hostId]);
        if ($cycle === 'free') {
            $this->assertDatabaseCount('invoices', 0);
            $this->assertSame([[AutoCreate::class, $hostId]], $queued);
        } else {
            $invoice = DB::table('invoices')->sole();
            $this->assertSame('Paid', $invoice->status);
            $this->assertSame('Paid', $invoice->payment_status);
            $this->assertGreaterThan(0, $invoice->paid_time);
            $this->assertSame([[InvoicePaidJob::class, $invoice->id]], $queued);
        }
    }

    #[DataProvider('channels')]
    public function test_first_order_provisioning_failure_does_not_skip_remaining_hosts_or_zero_payment(string $channel): void
    {
        DB::table('products')->where('id', 11)->update(['auto_setup' => 'order']);
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $attempts = [];
        Queue::beforePushing(function ($job, $data) use (&$attempts): void {
            if ($job === LegacyThinkJob::class && $data['job'] === AutoCreate::class) {
                $attempts[] = $data['data']['hid'];
                if (count($attempts) === 1) {
                    throw new \RuntimeException('synthetic provisioning queue failure');
                }
            }
        });
        $plugins = Mockery::mock(PluginManager::class);
        $plugins->shouldReceive('hook')->andReturn([])->byDefault();
        $plugins->shouldReceive('hook')->with('shopping_cart_settle', Mockery::type('array'))->once()->andReturn([]);
        $this->app->instance(PluginManager::class, $plugins);

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $this->assertSame(DB::table('host')->orderBy('id')->pluck('id')->all(), $attempts);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        Queue::assertPushed(InvoicePaidJob::class);
    }

    #[DataProvider('channels')]
    public function test_failed_invoice_dispatch_does_not_undo_zero_invoice_payment(string $channel): void
    {
        DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
        DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);
        $dispatches = 0;
        Queue::beforePushing(function ($job) use (&$dispatches): void {
            if ($job instanceof InvoicePaidJob) {
                $dispatches++;
                throw new \RuntimeException('synthetic paid invoice queue failure');
            }
        });

        $this->authenticateCustomer();
        $route = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $this->postJson($route, [$positionKey => [0]])->assertOk()->assertJsonPath('status', 1001);
        $this->assertDatabaseHas('invoices', ['status' => 'Paid', 'payment_status' => 'Paid']);
        $this->assertDatabaseHas('paid_invoice_dispatches', ['invoice_id' => DB::table('invoices')->value('id'), 'status' => 'pending']);
        $this->assertSame(1, $dispatches);
        Queue::assertNothingPushed();
    }

    public static function multiHostNavigationCases(): iterable
    {
        foreach (['home', 'openapi'] as $channel) {
            yield "$channel, payable invoice" => [$channel, false];
            yield "$channel, zero-cost invoice" => [$channel, true];
        }
    }

    #[DataProvider('multiHostNavigationCases')]
    public function test_multiple_hosts_use_the_product_navigation_link_for_the_invoice(string $channel, bool $zeroTotal): void
    {
        if ($zeroTotal) {
            DB::table('configuration')->insert(['setting' => 'shd_process_paid_invoice', 'value' => '1']);
            DB::table('pricing')->where('relid', 11)->update(['monthly' => '0.00', 'msetupfee' => '0.00']);
        }
        DB::table('menu_active')->insert(['type' => 'client', 'menuid' => 1]);
        DB::table('menus')->insert(['id' => 1, 'nav_list' => json_encode([
            ['id' => 71, 'nav_type' => 2, 'relid' => '11'],
        ])]);
        DB::table('nav')->insert(['id' => 71, 'url' => 'service?id=71']);
        $this->seedCart([
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ]);

        $this->authenticateCustomer();
        $path = $channel === 'home' ? '/cart/settle' : '/openapi/cart/checkout';
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $response = $this->postJson($path, [$positionKey => [0]])->assertOk()->assertJsonPath('status', $zeroTotal ? 1001 : 200);

        $invoice = DB::table('invoices')->sole();
        $this->assertSame('service?id=71', $invoice->url);
        $hosts = DB::table('host')->where('orderid', DB::table('orders')->sole()->id)->orderBy('id')->pluck('id');
        $this->assertCount(2, $hosts);
        $this->assertSame($hosts->all(), DB::table('invoice_items')->where('invoice_id', $invoice->id)
            ->where('type', 'host')->orderBy('rel_id')->pluck('rel_id')->all());
        if ($zeroTotal) {
            $response->assertJsonPath('data.url', 'service?id=71')->assertJsonPath('data.hostid', $hosts->all());
        } else {
            $response->assertJsonPath('data.invoiceid', $invoice->id);
        }
    }

    private function registerDownstreamLookupFunctions(): void
    {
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

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status')->default(1);
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(0);
            $table->boolean('send_close')->default(false);
            foreach (['username', 'defaultgateway', 'phonenumber', 'phone_code'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('code')->default('CNY');
            $table->string('prefix')->default('¥');
            $table->string('suffix')->default('');
            $table->decimal('rate', 10, 4)->default(1);
            $table->integer('default')->default(0);
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->integer('uid')->primary();
            $table->text('cart_data');
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['is_truename', 'is_bind_phone', 'clientscount', 'upstream_pid', 'zjmf_api_id',
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'gid', 'groupid', 'upstream_version', 'upstream_price_value'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'auto_setup', 'type', 'upstream_price_type'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(0);
            $table->decimal('msetupfee', 10, 2)->default(0);
            $table->decimal('ontrial', 10, 2)->default(0);
            $table->decimal('ontrialfee', 10, 2)->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder')->default(0);
        });
        Schema::create('customfieldsvalues', function (Blueprint $table): void {
            $table->integer('fieldid');
            $table->integer('relid');
            $table->text('value');
            $table->integer('create_time');
        });
        Schema::create('api_user_product', function (Blueprint $table): void {
            foreach (['uid', 'pid', 'ontrial', 'qty'] as $field) {
                $table->integer($field);
            }
        });
        foreach (['certifi_person', 'certifi_company'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->integer('auth_user_id');
                $table->integer('status');
            });
        }
        Schema::create('plugin', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('status');
            $table->integer('order')->default(0);
            foreach (['name', 'title', 'module'] as $field) {
                $table->string($field);
            }
        });
        Schema::create('server_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'serverid', 'regdate', 'nextduedate', 'nextinvoicedate',
                'create_time', 'dcim_os', 'percent_value', 'flag', 'promoid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os',
                'password', 'domain', 'flag_cycle', 'stream_info'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('host_config_options', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('relid');
            $table->integer('configid');
            $table->integer('optionid');
            $table->integer('qty')->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_groups', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('name')->default('');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('option_type')->default(1);
            $table->string('option_name')->default('');
            $table->string('unit')->default('');
            foreach (['hidden', 'order', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate', 'qty_stage', 'linkage_pid', 'linkage_top_pid', 'upgrade'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name')->default('');
            foreach (['hidden', 'sort_order', 'qty_minimum', 'qty_maximum'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'products', 'user'] as $field) {
                $table->integer($field);
            }
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('promo_code', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['code', 'type', 'appliesto', 'cycles', 'requires'] as $field) {
                $table->string($field)->default('');
            }
            foreach (['start_time', 'expiration_time', 'max_times', 'used', 'only_new_client',
                'only_old_client', 'once_per_client', 'requires_exist', 'recurring', 'is_discount', 'one_time'] as $field) {
                $table->integer($field)->default(0);
            }
            $table->decimal('value', 10, 2)->default(0);
        });
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt', 'delete_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->text($field)->default('');
            }
            $table->text('payment_status')->default('');
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoiceid', 'create_time', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ordernum', 'status', 'payment', 'notes', 'promo_code', 'promo_type', 'promo_value'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('invoice_items', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoice_id', 'rel_id', 'due_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['type', 'description', 'description2', 'payment'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['create_time', 'uid', 'type', 'activeid', 'port', 'type_data_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('user', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('is_receive')->default(0);
        });
        Schema::create('menu_active', function (Blueprint $table): void {
            $table->string('type')->default('');
            $table->integer('menuid')->default(0);
        });
        Schema::create('menus', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->text('nav_list')->nullable();
        });
        Schema::create('nav', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('url')->default('');
        });
        Schema::create('nav_group', fn (Blueprint $table) => $table->id());
        Schema::create('product_groups', fn (Blueprint $table) => $table->id());
    }
}
