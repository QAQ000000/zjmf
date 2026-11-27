<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Http\Controllers\OpenApi\CartController as OpenApiCartController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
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
    public function test_partial_cart_selection_retains_unselected_products_and_decrements_only_purchased_stock(string $channel): void
    {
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
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
            ['pid' => 12, 'qty' => 1, 'billingcycle' => 'monthly', 'configoptions' => [], 'customfield' => []],
        ], 'ONETIME10');

        $resp = $this->invokeSettle($channel, [0]);
        $this->assertSame(200, $resp['status']);
        $invoice = (array) DB::table('invoices')->first();
        // 2 * 120 - 10 (one_time applied once!) = 230.00
        $this->assertSame('230.00', number_format((float) $invoice['total'], 2, '.', ''));
        $this->assertSame(18, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(10, (int) DB::table('products')->where('id', 12)->value('qty'));

        $remaining = json_decode((string) DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
        $this->assertCount(1, $remaining['products']);
        $this->assertSame(12, $remaining['products'][0]['pid']);
    }

    #[DataProvider('channels')]
    public function test_stock_failure_inside_transaction_rolls_back_all_writes(string $channel): void
    {
        // Product 12 has qty=1 while cart requests qty=2: passes precheck (>0) and fails INSIDE startTrans() after product 11 inserts.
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
        $this->assertSame(0, DB::table('invoices')->count());
        $this->assertSame(0, DB::table('orders')->count());
        $this->assertSame(0, DB::table('host')->count());
        $this->assertSame(0, DB::table('invoice_items')->count());
        $this->assertSame(20, (int) DB::table('products')->where('id', 11)->value('qty'));
        $this->assertSame(1, (int) DB::table('products')->where('id', 12)->value('qty'));
        $this->assertSame(0, (int) DB::table('promo_code')->where('id', 6)->value('used'));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function invokeSettle(string $channel, array $positions): array
    {
        $positionKey = $channel === 'home' ? 'pos' : 'position';
        $request = Request::create('/cart/settle', 'POST', [$positionKey => $positions, 'checkout' => 0]);
        $request->attributes->set('uid', 7);
        $request->attributes->set('is_api', 0);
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
                'retired', 'stock_control', 'qty', 'server_group', 'hidden', 'p_uid', 'groupid', 'upstream_price_value'] as $field) {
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
        Schema::create('server_groups', fn (Blueprint $table) => $table->integer('id')->primary());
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
    }
}
