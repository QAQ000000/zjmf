<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Logic\Upgrade;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class ProductUpgradeCheckoutCompatibilityTest extends TestCase
{
    private const QUOTE = '/openapi/hosts/41/actions/upgrade';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));
        $this->createTables();

        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'product-upgrade-fixture']);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'default' => 0],
        ]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'groupid' => 1, 'status' => 1]);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture plans']);
        DB::table('products')->insert([
            ['id' => 10, 'name' => 'Old plan', 'pay_type' => '{"pay_type":"onetime"}'],
            ['id' => 20, 'name' => 'New plan', 'pay_type' => '{"pay_type":"onetime"}'],
        ]);
        DB::table('product_upgrade_products')->insert(['product_id' => 10, 'upgrade_product_id' => 20]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 10, 'billingcycle' => 'onetime',
            'regdate' => time(), 'firstpaymentamount' => 100, 'domainstatus' => 'Active',
        ]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 20, 'currency' => 1, 'onetime' => '200.00'],
            ['type' => 'product', 'relid' => 20, 'currency' => 2, 'onetime' => '110.01'],
        ]);
        DB::table('plugin')->insert(['status' => 1, 'module' => 'gateways', 'name' => 'balance']);
    }

    public function test_a_target_product_without_options_can_be_quoted(): void
    {
        $this->assertSame([], (new Upgrade())->getProductUpgradeConfig(41, 20, 'onetime', 1));
        $quote = $this->quote('onetime');
        $this->assertSame(200, $quote['status']);
        $this->assertSame('100.00', $quote['data']['amount_total']);
    }

    public function test_short_recurring_upgrade_uses_actual_seconds_to_due_date(): void
    {
        $this->addTargetOption();
        DB::table('products')->update(['pay_type' => '{"pay_type":"recurring","pay_hour_cycle":2}']);
        DB::table('pricing')->where('relid', 20)->update(['hour' => 40]);
        $time = time();
        DB::table('host')->where('id', 41)->update([
            'billingcycle' => 'hour', 'amount' => 20, 'regdate' => $time - 3600, 'nextduedate' => $time + 3600,
        ]);

        $quote = $this->quote('hour');

        $this->assertSame(200, $quote['status']);
        $this->assertEqualsWithDelta(10.00, (float) $quote['data']['amount_total'], 0.011);
    }

    public function test_recurring_to_one_time_upgrade_keeps_the_old_unexpired_value(): void
    {
        $this->addTargetOption();
        DB::table('products')->where('id', 10)->update(['pay_type' => '{"pay_type":"recurring","pay_day_cycle":30}']);
        $time = time();
        DB::table('host')->where('id', 41)->update([
            'billingcycle' => 'day', 'amount' => 100, 'regdate' => $time - 1296000, 'nextduedate' => $time + 1296000,
        ]);

        $quote = $this->quote('onetime');

        $this->assertSame(200, $quote['status']);
        $this->assertEqualsWithDelta(150.00, (float) $quote['data']['amount_total'], 0.011);
    }

    public function test_openapi_quote_preserves_a_business_error(): void
    {
        $this->authenticateClient();

        $this->postJson(self::QUOTE, ['product_id' => 20, 'billingcycle' => 'day', 'currencyid' => 1])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', lang('INVALID_NEW_BILLING_CYCLE'));
    }

    public function test_openapi_checkout_keeps_the_quoted_currency_and_promo_to_the_cent(): void
    {
        $this->addTargetOption();
        $this->authenticateClient();
        DB::table('promo_code')->insert([
            'code' => 'UPGRADE15', 'type' => 'percent', 'value' => 85, 'appliesto' => '20',
            'upgrade_config' => serialize(['upgrade_value_type' => 'percent', 'upgrade_value' => 85]),
        ]);

        $quote = $this->postJson(self::QUOTE, [
            'product_id' => 20, 'billingcycle' => 'onetime', 'currencyid' => 2, 'promo_code' => 'UPGRADE15',
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.currency.code', 'USD');

        $checkout = $this->postJson(self::QUOTE.'/checkout', ['payment' => 'balance'])->assertOk();
        $this->assertSame(200, $checkout->json('status'), $checkout->json('msg') ?? '');
        $invoiceId = $checkout->json('data.invoiceid');
        $this->assertSame('8.51', $quote->json('data.amount_total'));
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'subtotal' => '8.51', 'total' => '8.51']);
        $this->assertDatabaseHas('orders', ['id' => $checkout->json('data.orderid'), 'promo_code' => 'UPGRADE15']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'type' => 'upgrade', 'amount' => '10.01']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'type' => 'promo', 'amount' => '-1.50']);
    }

    public function test_cover_price_above_upgrade_due_does_not_make_it_free(): void
    {
        $this->authenticateClient();
        DB::table('promo_code')->insert(['code' => 'OVERRIDE', 'type' => 'override', 'value' => 20, 'appliesto' => '20']);
        $input = ['product_id' => 20, 'billingcycle' => 'onetime', 'currencyid' => 2, 'promo_code' => 'OVERRIDE'];

        $this->postJson(self::QUOTE, $input)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.amount_total', '10.01');
        $saved = $this->postJson(self::QUOTE.'/checkout', ['payment' => 'balance'])->assertOk()->assertJsonPath('status', 200);
        $invoice = $saved->json('data.invoiceid');
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'total' => '10.01']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice, 'type' => 'upgrade', 'amount' => '10.01']);
        $this->assertDatabaseMissing('invoice_items', ['invoice_id' => $invoice, 'type' => 'promo']);
        $this->assertDatabaseHas('promo_code', ['code' => 'OVERRIDE', 'used' => 0]);
        $this->assertDatabaseHas('host', ['id' => 41, 'productid' => 10]);
    }

    public function test_openapi_checkout_rechecks_the_instance_binding_before_creating_an_invoice(): void
    {
        $this->authenticateClient();
        DB::table('host')->where('id', 41)->update([
            'dcimid' => 81, 'binding_api_type' => 'zjmf_api',
            'binding_zjmf_api_id' => 11, 'binding_upstream_pid' => 901,
        ]);
        DB::table('products')->where('id', 20)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 11, 'upstream_pid' => 902]);
        $this->postJson(self::QUOTE, ['product_id' => 20, 'billingcycle' => 'onetime', 'currencyid' => 1])
            ->assertOk()->assertJsonPath('status', 200);

        DB::table('products')->where('id', 20)->update(['zjmf_api_id' => 12]);
        $this->postJson(self::QUOTE.'/checkout', ['payment' => 'balance'])
            ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', Upgrade::INCOMPATIBLE_PRODUCT_BINDING);

        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseEmpty('upgrades');
        $this->assertDatabaseHas('host', ['id' => 41, 'productid' => 10, 'dcimid' => 81, 'binding_zjmf_api_id' => 11]);
    }

    public function test_home_checkout_uses_the_currency_selected_before_preview(): void
    {
        $this->authenticateClient();

        $this->postJson('/upgrade/upgrade_product_post', ['hid' => 41, 'pid' => 20, 'billingcycle' => 'onetime', 'currencyid' => 2])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/upgrade/upgrade_product_page?hid=41')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.currency.code', 'USD')->assertJsonPath('data.amount_total', '10.01');

        $checkout = $this->postJson('/upgrade/checkout_upgrade_product', ['hid' => 41, 'payment' => 'balance'])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('invoices', ['id' => $checkout->json('data.invoiceid'), 'total' => '10.01']);
    }

    public function test_product_group_discount_is_deducted_once_from_the_invoice_lines(): void
    {
        $this->addTargetOption();
        DB::table('user_products')->insert(['gid' => 1, 'pid' => 20]);
        DB::table('user_product_bates')->insert(['user' => 1, 'products' => 1, 'type' => 1, 'bates' => 90]);

        $quote = $this->quote('onetime');
        $checkout = $this->quote('onetime', checkout: true);

        $this->assertSame(200, $checkout['status'], $checkout['msg'] ?? '');
        $invoiceId = $checkout['data']['invoiceid'];
        $this->assertSame('80.00', $quote['data']['amount_total']);
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'subtotal' => '80.00', 'total' => '80.00']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'type' => 'upgrade', 'amount' => '100.00']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'type' => 'discount', 'amount' => '-20.00']);
        $this->assertSame(80.0, (float) DB::table('invoice_items')->where('invoice_id', $invoiceId)->sum('amount'));
    }

    public function test_no_charge_product_checkout_records_the_order_before_attempting_fulfillment(): void
    {
        DB::table('pricing')->where('relid', 20)->where('currency', 1)->update(['onetime' => '100.00']);
        $upgrade = Mockery::mock(Upgrade::class)->makePartial();
        $upgrade->shouldReceive('doUpgrade')->once()->andReturnUsing(function ($upgradeId) {
            $this->assertSame(0, DB::connection()->transactionLevel());
            $this->assertDatabaseHas('upgrades', ['id' => $upgradeId, 'paid' => 'Y', 'status' => 'Pending']);
            $invoice = DB::table('invoices')->sole();
            $this->assertSame('Refunded', $invoice->status);
            $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoice->id, 'amount' => 0]);

            return false;
        });

        $checkout = $this->quote('onetime', checkout: true, upgrade: $upgrade);

        $this->assertSame(1001, $checkout['status']);
        $this->assertSame('结算完成，模块升降级待确认', $checkout['msg']);
        $this->assertDatabaseHas('orders', ['id' => $checkout['data']['orderid'], 'invoiceid' => 0, 'amount' => 0]);
    }

    private function quote(string $cycle, bool $checkout = false, ?Upgrade $upgrade = null): array
    {
        $request = LegacyRequest::create('/upgrade/upgrade_product_page', 'GET');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        return ($upgrade ?? new Upgrade())->upgradeProductCommon(41, 20, $cycle, 1, '', 'balance', $checkout);
    }

    private function authenticateClient(): void
    {
        $key = str_repeat('product-upgrade-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Fixture client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    private function addTargetOption(): void
    {
        DB::table('product_config_links')->insert(['pid' => 20, 'gid' => 1]);
        DB::table('product_config_options')->insert(['id' => 51, 'gid' => 1, 'option_type' => 1, 'option_name' => 'region']);
        DB::table('product_config_options_sub')->insert(['id' => 61, 'config_id' => 51, 'option_name' => 'default']);
        DB::table('pricing')->insert([
            ['relid' => 61, 'type' => 'configoptions', 'currency' => 1],
            ['relid' => 61, 'type' => 'configoptions', 'currency' => 2],
        ]);
    }

    private function createTables(): void
    {
        Schema::create('options', fn (Blueprint $table) => $table->id());
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('prefix')->default('');
            $table->string('suffix')->default('');
            $table->boolean('default');
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('username')->default('Fixture client');
            foreach (['currency', 'groupid', 'status'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('product_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->integer('gid')->default(1);
            $table->string('name');
            $table->string('description')->default('');
            $table->string('pay_type');
            $table->string('api_type')->default('normal');
            foreach (['stock_control', 'qty', 'zjmf_api_id', 'upstream_pid'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_upgrade_products', function (Blueprint $table) {
            $table->integer('product_id');
            $table->integer('upgrade_product_id');
        });
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'productid', 'regdate', 'nextduedate', 'promoid', 'flag', 'dcimid',
                'binding_zjmf_api_id', 'binding_upstream_pid'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->string('domain')->default('product-fixture.invalid');
            $table->string('billingcycle');
            $table->string('domainstatus');
            $table->string('binding_api_type')->default('');
            $table->decimal('firstpaymentamount', 10, 2)->default(0);
            $table->decimal('amount', 10, 2)->default(0);
        });
        Schema::create('pricing', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->integer('currency');
            $table->integer('relid');
            foreach (['onetime', 'osetupfee', 'hour', 'hsetupfee'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
        });
        Schema::create('plugin', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'title', 'module', 'url', 'author_url'] as $column) {
                $table->string($column)->default('');
            }
            $table->integer('status')->default(1);
            $table->integer('order')->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table) {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table) {
            $table->id();
            $table->string('option_name');
            foreach (['gid', 'option_type', 'qty_minimum', 'qty_maximum', 'is_discount', 'is_rebate', 'hidden'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('product_config_options_sub', function (Blueprint $table) {
            $table->id();
            $table->string('option_name');
            foreach (['config_id', 'sort_order', 'qty_minimum', 'qty_maximum', 'hidden'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('host_config_options', function (Blueprint $table) {
            foreach (['relid', 'configid', 'optionid', 'qty'] as $column) {
                $table->integer($column);
            }
        });
        Schema::create('user_products', function (Blueprint $table) {
            $table->integer('gid');
            $table->integer('pid');
        });
        Schema::create('user_product_bates', function (Blueprint $table) {
            foreach (['user', 'products', 'type'] as $column) {
                $table->integer($column);
            }
            $table->decimal('bates', 10, 2);
        });
        Schema::create('promo_code', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            foreach (['type', 'appliesto', 'requires', 'cycles', 'upgrade_config'] as $column) {
                $table->text($column)->default('');
            }
            foreach (['start_time', 'expiration_time', 'max_times', 'used', 'once_per_client', 'value'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'create_time', 'due_time', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['subtotal', 'credit', 'total'] as $column) {
                $table->decimal($column, 10, 2)->default(0);
            }
            foreach (['type', 'status', 'payment', 'payment_status', 'url'] as $column) {
                $table->string($column)->default('');
            }
        });
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            foreach (['invoice_id', 'uid', 'rel_id', 'due_time', 'delete_time'] as $column) {
                $table->integer($column)->default(0);
            }
            foreach (['type', 'description', 'payment'] as $column) {
                $table->string($column);
            }
            $table->decimal('amount', 10, 2);
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'create_time', 'invoiceid'] as $column) {
                $table->integer($column);
            }
            foreach (['ordernum', 'status', 'promo_code', 'promo_type', 'promo_value', 'payment'] as $column) {
                $table->string($column);
            }
            $table->decimal('amount', 10, 2);
        });
        Schema::create('upgrades', function (Blueprint $table) {
            $table->id();
            foreach (['uid', 'date', 'relid', 'order_id'] as $column) {
                $table->integer($column);
            }
            foreach (['type', 'original_value', 'new_value', 'new_cycle', 'credit_amount', 'days_remaining', 'total_days_in_cycle', 'status', 'paid', 'description'] as $column) {
                $table->string($column);
            }
            foreach (['amount', 'recurring_change', 'new_recurring_amount'] as $column) {
                $table->decimal($column, 10, 2);
            }
        });
        Schema::create('user', function (Blueprint $table) {
            $table->id();
            $table->string('user_login');
        });
        Schema::create('admin_log', fn (Blueprint $table) => $table->string('sessionid'));
        Schema::create('activity_log', function (Blueprint $table) {
            foreach (['create_time', 'uid', 'type', 'activeid', 'type_data_id'] as $column) {
                $table->integer($column);
            }
            foreach (['description', 'user', 'usertype', 'ipaddr', 'port'] as $column) {
                $table->string($column)->default('');
            }
        });
    }
}
