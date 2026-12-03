<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use App\Services\Http\LegacyHttpClient;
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
class CartCheckoutOsCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        Queue::fake();
        $this->createTables();
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-checkout-client'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '1'],
        ]);
        DB::table('clients')->insert([
            'id' => 7, 'username' => 'Synthetic checkout client', 'currency' => 1,
            'defaultgateway' => '', 'phonenumber' => '',
        ]);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1]);
    }

    protected function tearDown(): void
    {
        if (isset($this->originalCookies)) {
            $_COOKIE = $this->originalCookies;
        }
        parent::tearDown();
    }

    public static function checkoutCases(): array
    {
        $cases = [];
        foreach (['home', 'openapi'] as $controller) {
            foreach (['free', 'monthly'] as $cycle) {
                foreach (['missing', 'null', 'empty', 'selected'] as $os) {
                    $cases[$controller.' '.$cycle.' '.$os] = [$controller, $cycle, $os];
                }
            }
        }
        return $cases;
    }

    #[DataProvider('checkoutCases')]
    public function test_checkout_creates_real_order_host_and_invoice_with_optional_os(string $channel, string $cycle, string $os): void
    {
        $this->seedCart($cycle, $os);
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $request = Request::create('/cart/settle', 'POST', [$positionKey => [0], 'checkout' => 1]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
        $this->app->instance('request', $request);
        $controller = $channel === 'home' ? new CartController() : new OpenApiCartController();

        $response = $channel === 'home' ? $controller->settle(new ThinkRequest()) : $controller->cartCheckout();
        $data = $response->getData(true);

        $this->assertSame($cycle === 'free' ? 1001 : 200, $data['status'], $data['msg'] ?? '');
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertSame(1, DB::table('host')->count());
        $host = (array) DB::table('host')->first();
        $order = (array) DB::table('orders')->first();
        $this->assertSame(7, $host['uid']);
        $this->assertSame(11, $host['productid']);
        $this->assertSame($order['id'], $host['orderid']);
        $this->assertSame($os === 'selected' ? 73 : 0, $host['dcim_os']);
        $this->assertSame($os === 'selected' ? 'Synthetic Linux' : '', $host['os']);
        $this->assertSame($cycle, $host['billingcycle']);
        if ($cycle === 'free') {
            $this->assertSame(0, DB::table('invoices')->count());
            $this->assertSame([$host['id']], $data['data']['hostid']);
        } else {
            $invoice = (array) DB::table('invoices')->first();
            $this->assertSame(1, DB::table('invoices')->count());
            $this->assertSame($invoice['id'], $data['data']['invoiceid']);
            $this->assertSame($invoice['id'], $order['invoiceid']);
            $this->assertSame('12.00', number_format((float) $invoice['total'], 2, '.', ''));
            $this->assertSame('Unpaid', $invoice['status']);
            $this->assertSame(2, DB::table('invoice_items')->count());
            $this->assertEquals(12, DB::table('invoice_items')->sum('amount'));
        }
        $this->assertSame(['products' => []], json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true));
        $this->assertSame(100, DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function checkoutBindingCases(): array
    {
        return [
            'Home ZJMF' => ['home', 'zjmf_api', 0],
            'OpenAPI WHMCS' => ['openapi', 'whmcs', 0],
            'Home manual supplier' => ['home', 'manual', 0],
            'OpenAPI local module' => ['openapi', 'normal', 101],
        ];
    }

    #[DataProvider('checkoutBindingCases')]
    public function test_checkout_saves_the_instance_binding_without_selecting_another_drivers_server(
        string $channel,
        string $driver,
        int $serverId,
    ): void {
        $this->seedCart('monthly', 'missing');
        DB::table('server_groups')->insert(['id' => 19, 'mode' => 1]);
        DB::table('servers')->insert(['id' => 101, 'gid' => 19]);
        DB::table('products')->where('id', 11)->update([
            'api_type' => $driver, 'type' => 'dcimcloud', 'server_group' => 19,
            'zjmf_api_id' => in_array($driver, ['zjmf_api', 'whmcs'], true) ? 19 : 0,
            'upstream_pid' => $driver === 'zjmf_api' ? 27 : 0,
            'upper_reaches_id' => $driver === 'manual' ? 19 : 0,
        ]);
        if ($driver === 'zjmf_api') {
            DB::table('zjmf_finance_api')->insert(['id' => 19, 'hostname' => 'https://fixture.example.invalid']);
            Cache::put('zjmf_finance_jwt_19', 'synthetic-supplier-token', 60);
            $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
                ->with('https://fixture.example.invalid/cart/ontrialmax', ['pid' => 27], 5, 'GET', ['Authorization: Bearer synthetic-supplier-token'])
                ->andReturn(['status' => 200, 'data' => ['product' => []]]);
        }
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $request = Request::create('/cart/settle', 'POST', [$positionKey => [0], 'checkout' => 1]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
        $this->app->instance('request', $request);
        $controller = $channel === 'home' ? new CartController() : new OpenApiCartController();

        $response = $channel === 'home' ? $controller->settle(new ThinkRequest()) : $controller->cartCheckout();

        $data = $response->getData(true);
        $this->assertSame(200, $data['status'], $data['msg'] ?? '');
        $this->assertDatabaseHas('host', [
            'productid' => 11, 'serverid' => $serverId, 'binding_api_type' => $driver,
            'binding_zjmf_api_id' => in_array($driver, ['zjmf_api', 'whmcs'], true) ? 19 : 0,
            'binding_upstream_pid' => $driver === 'zjmf_api' ? 27 : 0,
            'binding_upper_reaches_id' => $driver === 'manual' ? 19 : 0,
        ]);
    }

    private function seedCart(string $cycle, string $os): void
    {
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Synthetic local checkout product', 'qty' => 100,
            'pay_type' => json_encode([
                'pay_type' => $cycle === 'free' ? 'free' : 'recurring',
                'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day',
            ]),
            'host' => '{"show":0,"prefix":"test","rule":[]}', 'password' => '{"show":0}',
            'auto_setup' => '',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 10, 'msetupfee' => 2,
        ]);
        $product = ['pid' => 11, 'qty' => 1, 'billingcycle' => $cycle, 'configoptions' => [], 'customfield' => []];
        if ($os !== 'missing') {
            $product['os'] = match ($os) {
                'null' => null, 'empty' => [], 'selected' => [73 => 'Synthetic Linux'],
            };
        }
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [$product]])]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('clients', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('currency')->default(1);
            $table->integer('groupid')->default(0);
            foreach (['username', 'defaultgateway', 'phonenumber'] as $field) {
                $table->string($field)->default('');
            }
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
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
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'groupid', 'upstream_price_value',
                'upper_reaches_id'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['name', 'pay_type', 'api_type', 'host', 'password', 'auto_setup', 'type'] as $field) {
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
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->string('type');
            $table->integer('sortorder')->default(0);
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
        Schema::create('server_groups', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('mode')->default(1);
        });
        Schema::create('servers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('disabled')->default(0);
            $table->integer('max_accounts')->default(0);
        });
        Schema::create('zjmf_finance_api', function (Blueprint $table): void {
            $table->id();
            $table->string('hostname');
            $table->integer('is_resource')->default(0);
        });
        Schema::create('host', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'productid', 'orderid', 'serverid', 'regdate', 'nextduedate', 'nextinvoicedate',
                'create_time', 'dcim_os', 'percent_value', 'flag', 'promoid'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['payment', 'billingcycle', 'domainstatus', 'auto_terminate_reason', 'os',
                'password', 'domain', 'flag_cycle'] as $field) {
                $table->text($field)->default('');
            }
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('binding_api_type')->default('');
            foreach (['binding_zjmf_api_id', 'binding_upstream_pid', 'binding_upper_reaches_id'] as $field) {
                $table->integer($field)->default(0);
            }
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('gid');
            $table->integer('order')->default(0);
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
        Schema::create('invoices', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'create_time', 'due_time', 'paid_time', 'last_capture_attempt'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['subtotal', 'credit', 'tax', 'tax2', 'total', 'taxrate', 'taxrate2'] as $field) {
                $table->decimal($field, 10, 2)->default(0);
            }
            foreach (['status', 'payment', 'notes', 'type', 'url'] as $field) {
                $table->text($field)->default('');
            }
        });
        Schema::create('orders', function (Blueprint $table): void {
            $table->increments('id');
            foreach (['uid', 'invoiceid', 'create_time', 'update_time'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['ordernum', 'status', 'payment', 'notes'] as $field) {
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
    }
}
