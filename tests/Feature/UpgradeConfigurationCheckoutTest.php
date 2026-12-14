<?php

namespace Tests\Feature;

use App\Http\LegacyRequest;
use App\Services\Logic\Host;
use App\Services\Logic\Invoices;
use App\Services\Logic\Upgrade;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UpgradeConfigurationCheckoutTest extends TestCase
{
    private int $originalBcScale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalBcScale = bcscale();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('concat', fn (...$parts) => implode('', $parts));
        $request = LegacyRequest::create('/upgrade/checkout_config_upgrade', 'POST');
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);

        $this->createTables();
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'fixture-upgrade-cookie']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY']);
        DB::table('clients')->insert(['id' => 7, 'groupid' => 1, 'username' => 'Fixture client']);
        DB::table('product_groups')->insert(['id' => 1, 'name' => 'Fixture products']);
        DB::table('products')->insert(['id' => 10, 'gid' => 1, 'name' => 'Configuration plan', 'pay_type' => '{"pay_type":"onetime"}']);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 10, 'billingcycle' => 'onetime', 'amount' => '30.00']);
        DB::table('pricing')->insert(['type' => 'product', 'relid' => 10, 'onetime' => '10.00']);
        DB::table('plugin')->insert(['id' => 1, 'name' => 'FixtureGateway', 'module' => 'gateways']);
        DB::table('product_config_links')->insert(['pid' => 10, 'gid' => 1]);
    }

    protected function tearDown(): void
    {
        bcscale($this->originalBcScale);
        parent::tearDown();
    }

    public function test_home_configuration_checkout_uses_the_currency_chosen_during_preview(): void
    {
        $this->prepareRoutedConfigurationUpgrade();

        $this->postJson('/upgrade/upgrade_config_post', ['hid' => 41, 'configoption' => [11 => 2]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/upgrade/upgrade_config_page?hid=41&currencyid=2')
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.currency.code', 'USD')
            ->assertJsonPath('data.total', '24.00');
        $checkout = $this->postJson('/upgrade/checkout_config_upgrade', ['hid' => 41])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertInvoiceTotal($checkout->json(), '24.00');
    }

    public static function openApiConfigurationRoutes(): array
    {
        return ['host route' => ['hosts'], 'product route' => ['products']];
    }

    #[DataProvider('openApiConfigurationRoutes')]
    public function test_openapi_configuration_checkout_uses_the_quoted_selection_and_currency(string $resource): void
    {
        $this->prepareRoutedConfigurationUpgrade();
        $path = "/openapi/{$resource}/41/actions/upgradeconfig";

        $this->postJson($path, ['configoption' => [11 => 2], 'currencyid' => 2])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.currency.code', 'USD')
            ->assertJsonPath('data.total', '24.00');
        $checkout = $this->postJson($path.'/checkout')
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertInvoiceTotal($checkout->json(), '24.00');
    }

    private function prepareRoutedConfigurationUpgrade(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00');
        DB::table('currencies')->insert(['id' => 2, 'code' => 'USD']);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 10, 'currency' => 2, 'onetime' => 10],
            ['type' => 'configoptions', 'relid' => 101, 'currency' => 2, 'onetime' => 24],
        ]);
        $key = str_repeat('config-upgrade-fixture', 2);
        config(['zjmf.jwt_key' => $key]);
        $token = JWT::encode(['userinfo' => ['id' => 7, 'username' => 'Fixture client']], $key, 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }

    public function test_promo_discount_is_applied_once_to_the_invoice_lines(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00', discountable: true);
        $this->addPromo('percent', '75.00');
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('changePackage');
        $this->app->instance(Host::class, $module);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2], 1, promo_code: 'FIXTURE', checkout: true);

        $this->assertSame(200, $response['status'], $response['msg'] ?? '');
        $this->assertInvoiceTotal($response, '5.00');
        $this->assertDatabaseHas('invoice_items', ['type' => 'upgrade', 'amount' => 10]);
        $this->assertDatabaseHas('invoice_items', ['type' => 'promo', 'amount' => -5]);
        $this->assertDatabaseHas('promo_code', ['code' => 'FIXTURE', 'used' => 1]);
        $this->assertDatabaseHas('host_config_options', ['configid' => 11, 'qty' => 1]);
    }

    public function test_only_explicitly_eligible_options_receive_an_upgrade_promo(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00', discountable: true);
        $now = time();
        DB::table('products')->where('id', 10)->update(['pay_type' => '{"pay_type":"recurring","pay_day_cycle":30}']);
        DB::table('host')->where('id', 41)->update([
            'billingcycle' => 'day', 'regdate' => $now - 1296000 + 60, 'nextduedate' => $now + 1296000 + 60,
        ]);
        DB::statement('ALTER TABLE pricing ADD COLUMN day NUMERIC');
        DB::statement('ALTER TABLE pricing ADD COLUMN dsetupfee NUMERIC DEFAULT 0');
        DB::table('pricing')->update(['day' => '10.00']);
        DB::table('product_config_options')->where('id', 11)->update(['is_discount' => 2]);
        $this->addPromo('percent', '75.00');
        DB::table('promo_code')->where('code', 'FIXTURE')->update(['recurring' => 1]);
        $upgrade = new Upgrade();

        $quote = $upgrade->upgradeConfigCommon(41, [11 => 2], 1, promo_code: 'FIXTURE');
        $this->assertSame('5.00', $quote['data']['total']);
        $this->assertSame('0.00', $quote['data']['discount']);
        $saved = $upgrade->upgradeConfigCommon(41, [11 => 2], 1, promo_code: 'FIXTURE', checkout: true);
        $this->assertSame(200, $saved['status'], $saved['msg'] ?? '');
        $this->assertInvoiceTotal($saved, '5.00');
        $this->assertDatabaseMissing('invoice_items', ['type' => 'promo']);
        $this->assertDatabaseHas('upgrades', ['recurring_change' => '10.00']);
        $this->assertDatabaseHas('promo_code', ['code' => 'FIXTURE', 'used' => 0]);

        $module = Mockery::mock(Host::class);
        $module->shouldReceive('changePackage')->once()->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge): array {
            $this->assertTrue($acknowledge());

            return ['status' => 200];
        });
        $this->app->instance(Host::class, $module);
        DB::table('invoices')->where('id', $saved['data']['invoiceid'])->update(['status' => 'Paid']);
        $this->assertTrue((new Invoices())->processPaidInvoiceFinal($saved['data']['invoiceid'], false));
        $this->assertDatabaseHas('host', ['id' => 41, 'amount' => '40.00', 'promoid' => 0]);
    }

    public function test_a_non_fixed_promo_does_not_fall_through_to_a_fixed_configuration_discount(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00', discountable: true);
        $this->addPromo('override', '3.00');

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2], 1, promo_code: 'FIXTURE', checkout: true);

        $this->assertSame(200, $response['status'], $response['msg'] ?? '');
        $this->assertInvoiceTotal($response, '10.00');
        $this->assertDatabaseMissing('invoice_items', ['type' => 'promo']);
        $this->assertDatabaseHas('promo_code', ['code' => 'FIXTURE', 'used' => 0]);
    }

    public function test_configuration_preview_keeps_the_full_projected_quote(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00', discountable: true);
        $this->addQuantityOption(12, 102, 1, '0.00');
        $this->addQuantityOption(13, 105, 1, '1.00');
        DB::table('product_config_options')->whereIn('id', [12, 13])->update(['option_type' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 104, 'config_id' => 12, 'option_name' => 'other|Selection 104']);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => 104, 'onetime' => '0.00']);
        $this->addPromo('percent', '75.00');
        DB::table('invoices')->insert(['id' => 50, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'renew']);
        DB::table('invoice_items')->insert(['invoice_id' => 50, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41]);

        $response = (new Upgrade())->upgradeConfigCommon(41, [13 => 105, 11 => 2, 12 => 104], 1, promo_code: 'FIXTURE');

        $this->assertSame([
            'status' => 200,
            'msg' => lang('SUCCESS MESSAGE'),
            'data' => [
                'currency' => ['id' => 1, 'code' => 'CNY', 'prefix' => '', 'suffix' => ''],
                'name' => 'Fixture products-Configuration plan(fixture.invalid)',
                'payment' => 'FixtureGateway',
                'flag' => 0,
                'gateway' => [[
                    'id' => 1, 'name' => 'FixtureGateway', 'title' => '', 'status' => 1,
                    'module' => 'gateways', 'url' => 'upload/pay/FixtureGateway.png', 'author_url' => '',
                ]],
                'saleproducts' => 0,
                'discount' => '5.00',
                'subtotal' => '10.00',
                'total' => '5.00',
                'promo_code' => 'FIXTURE',
                'configoptions' => [11 => 2, 12 => 104, 13 => 105],
                'alloption' => [
                    [
                        'old_sub_pricing' => '10.00',
                        'old_sub_pricing_base' => '10.00',
                        'new_sub_pricing' => '15.00',
                        'new_sub_pricing_base' => '20.00',
                        'diff_sub' => '10.00000000000000000000',
                        'id' => 11,
                        'option_name' => 'Option 11',
                        'suboption_name' => 'Selection 101',
                        'old_qty' => '1GB',
                        'qty' => '2GB',
                        'option_type' => 4,
                        'is_discount' => 1,
                        'suboption_price' => 10,
                        'suboption_id' => 101,
                        'diff_sub_pricing' => '10.00',
                        'old_suboption_id' => 101,
                        'is_rebate' => 1,
                        'qty_stage' => 0,
                        'unit' => 'GB',
                        'oid' => 11,
                        'upgrade_item' => [
                            'original_value' => '11=>101:1',
                            'new_value' => '101:2',
                            'recurring_change' => '10.00000000000000000000',
                            'paid' => 'N',
                            'amountdue' => 5.0,
                            'invoices_item_description' => lang('OPTIONS_UPGRADE').":Configuration plan(fixture.invalid)\nOption 11数量:1 => 2",
                            'upgrade_description' => 'option11|Option 11:sub101|Selection 101(1)=>sub101|Selection 101(2)',
                            'amount' => 5.0,
                            'item_discount' => 5.0,
                            'discount_description' => 'Option 11'.lang('OPTIONS_UPGRADE_USE_PROMO').':FIXTURE',
                        ],
                        'new_promo_price' => 5.0,
                    ],
                    [
                        'oid' => 12,
                        'suboption_name' => 'Selection 104',
                        'option_type' => 1,
                        'option_name' => 'Option 12',
                        'suboption_id' => 104,
                        'is_discount' => 0,
                        'id' => 5,
                        'type' => 'configoptions',
                        'relid' => 104,
                        'currency' => 1,
                        'osetupfee' => 0,
                        'is_rebate' => 1,
                        'qty_stage' => 0,
                        'unit' => 'GB',
                        'old_sub_pricing' => '0.00',
                        'old_sub_pricing_base' => '0.00',
                        'new_sub_pricing' => '0.00',
                        'new_sub_pricing_base' => '0.00',
                        'diff_sub' => '0.00',
                        'diff_sub_pricing' => '0.00',
                        'old_suboption_id' => 102,
                        'suboption_price' => 0,
                        'upgrade_item' => [
                            'original_value' => '12=>102',
                            'new_value' => 104,
                            'recurring_change' => '0.00',
                            'paid' => 'Y',
                            'amountdue' => '0.00',
                            'invoices_item_description' => lang('OPTIONS_UPGRADE').":Configuration plan\nOption 12:sub102|Selection 102(102) => Selection 104(104)",
                            'upgrade_description' => 'Option 12:sub102|Selection 102=>Selection 104',
                        ],
                        'old_suboption_name' => 'Selection 102',
                        'qty' => 'GB',
                    ],
                ],
                'billingcycle' => 'onetime',
                'billingcycle_zh' => config('billing_cycle.onetime'),
                'has_renew' => true,
            ],
        ], $response);
        $this->assertDatabaseHas('invoices', ['id' => 50, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('promo_code', ['code' => 'FIXTURE', 'used' => 0]);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('upgrades');
    }

    public function test_credit_for_a_configuration_decrease_remains_on_the_invoice_and_is_fulfilled(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00');
        $this->addQuantityOption(12, 102, 2, '3.25');
        $module = Mockery::mock(Host::class);
        $moduleCalls = 0;
        $module->shouldReceive('changePackage')->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge) use (&$moduleCalls): array {
            $moduleCalls++;
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseHas('invoices', ['status' => 'Paid']);
            $this->assertTrue($acknowledge());

            return ['status' => 200];
        });
        $this->app->instance(Host::class, $module);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2, 12 => 1], 1, checkout: true);

        $this->assertSame(200, $response['status'], $response['msg'] ?? '');
        $this->assertInvoiceTotal($response, '6.75');
        $invoiceId = $response['data']['invoiceid'];
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => $invoiceId, 'type' => 'upgrade', 'amount' => -3.25]);
        $this->assertSame(2, DB::table('upgrades')->where('paid', 'N')->count());
        $this->assertDatabaseHas('host_config_options', ['configid' => 11, 'qty' => 1]);
        $this->assertDatabaseHas('host_config_options', ['configid' => 12, 'qty' => 2]);
        $this->assertSame(0, $moduleCalls);

        DB::table('invoices')->where('id', $invoiceId)->update(['status' => 'Paid']);
        $this->assertTrue((new Invoices())->processPaidInvoiceFinal($invoiceId, false));
        $this->assertDatabaseHas('host_config_options', ['configid' => 11, 'qty' => 2]);
        $this->assertDatabaseHas('host_config_options', ['configid' => 12, 'qty' => 1]);
        $this->assertSame(2, DB::table('upgrades')->where('status', 'Completed')->count());
        $this->assertDatabaseHas('host', ['id' => 41, 'amount' => 36.75]);
        $this->assertSame(2, $moduleCalls);
    }

    public function test_mixed_configuration_lines_reconcile_when_customer_and_promo_discounts_stack(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00', discountable: true);
        $this->addQuantityOption(12, 102, 2, '3.25');
        $this->addPromo('percent', '75.00');
        DB::table('user_products')->insert(['gid' => 1, 'pid' => 10]);
        DB::table('user_product_bates')->insert(['user' => 1, 'products' => 1, 'type' => 1, 'bates' => 60]);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2, 12 => 1], 1, promo_code: 'FIXTURE', checkout: true);

        $this->assertSame(200, $response['status'], $response['msg'] ?? '');
        $this->assertInvoiceTotal($response, '1.05');
        $this->assertDatabaseHas('invoice_items', ['type' => 'discount', 'amount' => -2.70]);
        $this->assertDatabaseHas('invoice_items', ['type' => 'promo', 'amount' => -3.00]);
    }

    #[\PHPUnit\Framework\Attributes\TestWith([[200, 200]])]
    #[\PHPUnit\Framework\Attributes\TestWith([[200, 406]])]
    #[\PHPUnit\Framework\Attributes\TestWith([[406, 200]])]
    public function test_zero_total_runs_all_changes_after_the_order_and_paid_invoice_are_written(array $moduleStatuses): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00');
        $this->addQuantityOption(12, 102, 2, '10.00');
        $module = Mockery::mock(Host::class);
        $upgradeIds = [];
        $module->shouldReceive('changePackage')->andReturnUsing(function ($id, $params, $isConfig, $isProduct, $upgradeId, $acknowledge) use (&$upgradeIds, $moduleStatuses): array {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertDatabaseCount('orders', 1);
            $this->assertDatabaseHas('invoices', ['total' => 0, 'status' => 'Paid']);
            $this->assertDatabaseCount('upgrades', 2);
            $status = $moduleStatuses[count($upgradeIds)];
            $upgradeIds[] = $upgradeId;
            if ($status === 200) {
                $this->assertTrue($acknowledge());
            }

            return ['status' => $status];
        });
        $this->app->instance(Host::class, $module);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2, 12 => 1], 1, checkout: true);

        $message = $moduleStatuses === [200, 200] ? lang('BUY SUCCESS') : '结算完成，模块升降级待确认';
        $this->assertSame(['status' => 1001, 'msg' => $message, 'data' => ['orderid' => 1]], $response);
        $this->assertDatabaseHas('host_config_options', ['configid' => 11, 'qty' => 2]);
        $this->assertDatabaseHas('host_config_options', ['configid' => 12, 'qty' => 1]);
        $this->assertDatabaseHas('invoice_items', [
            'description' => "配置项降级:option11|Option 11:sub101|Selection 101(1)=>sub101|Selection 101(2)\noption12|Option 12:sub102|Selection 102(2)=>sub102|Selection 102(1)\n",
            'amount' => 0,
        ]);
        $this->assertSame([1, 2], $upgradeIds);
        $this->assertSame(array_map(static fn (int $status) => $status === 200 ? 'Completed' : 'Pending', $moduleStatuses),
            DB::table('upgrades')->orderBy('id')->pluck('status')->all());
    }

    public function test_normalized_no_change_does_not_remove_an_existing_renewal_invoice(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00');
        DB::table('product_config_options')->where('id', 11)->update(['option_type' => 1]);
        DB::table('invoices')->insert(['id' => 50, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'renew']);
        DB::table('invoice_items')->insert(['invoice_id' => 50, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41]);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 999], 1, checkout: true);

        $this->assertSame(['status' => 400, 'msg' => lang('请选择配置项')], $response);
        $this->assertDatabaseHas('invoices', ['id' => 50, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 50, 'rel_id' => 41]);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('upgrades', 0);
        $this->assertDatabaseCount('activity_log', 0);
    }

    public function test_configuration_checkout_keeps_the_business_error_when_the_writer_rolls_back(): void
    {
        $this->addQuantityOption(11, 101, 1, '10.00');
        DB::table('invoices')->insert(['id' => 50, 'uid' => 7, 'status' => 'Unpaid', 'type' => 'renew']);
        DB::table('invoice_items')->insert(['invoice_id' => 50, 'uid' => 7, 'type' => 'renew', 'rel_id' => 41]);
        DB::unprepared("CREATE TRIGGER reject_fixture_upgrade BEFORE INSERT ON invoice_items
            BEGIN SELECT RAISE(ABORT, 'fixture invoice item rejected'); END");
        $module = Mockery::mock(Host::class);
        $module->shouldNotReceive('changePackage');
        $this->app->instance(Host::class, $module);

        $response = (new Upgrade())->upgradeConfigCommon(41, [11 => 2], 1, checkout: true);

        $this->assertSame(['status', 'msg'], array_keys($response));
        $this->assertSame(400, $response['status']);
        $this->assertStringStartsWith(lang('CHECKOUT FAIL'), $response['msg']);
        $this->assertStringContainsString('fixture invoice item rejected', $response['msg']);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertDatabaseHas('invoices', ['id' => 50, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('invoice_items', ['invoice_id' => 50, 'rel_id' => 41]);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('upgrades');
    }

    private function assertInvoiceTotal(array $response, string $expected): void
    {
        $invoiceId = $response['data']['invoiceid'];
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'total' => $expected]);
        $this->assertDatabaseHas('orders', ['id' => $response['data']['orderid'], 'amount' => $expected]);
        $amounts = DB::table('invoice_items')->where('invoice_id', $invoiceId)->pluck('amount')->all();
        $total = array_reduce($amounts, static fn (string $sum, $amount): string => bcadd($sum, (string) $amount, 2), '0.00');
        $this->assertSame($expected, $total);
    }

    private function addQuantityOption(int $id, int $subId, int $quantity, string $price, bool $discountable = false): void
    {
        DB::table('product_config_options')->insert(['id' => $id, 'option_type' => 4, 'option_name' => "option$id|Option $id", 'is_discount' => (int) $discountable]);
        DB::table('product_config_options_sub')->insert(['id' => $subId, 'config_id' => $id, 'option_name' => "sub$subId|Selection $subId"]);
        DB::table('host_config_options')->insert(['relid' => 41, 'configid' => $id, 'optionid' => $subId, 'qty' => $quantity]);
        DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $subId, 'onetime' => $price]);
    }

    private function addPromo(string $type, string $value): void
    {
        DB::table('promo_code')->insert(['code' => 'FIXTURE', 'type' => $type, 'value' => $value]);
    }

    private function createTables(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE options (id INTEGER PRIMARY KEY);
            CREATE TABLE currencies (id INTEGER PRIMARY KEY, code TEXT, prefix TEXT DEFAULT '', suffix TEXT DEFAULT '', "default" INTEGER DEFAULT 0);
            CREATE TABLE clients (id INTEGER PRIMARY KEY, groupid INTEGER, username TEXT, status INTEGER DEFAULT 1, currency INTEGER DEFAULT 1);
            CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT);
            CREATE TABLE products (id INTEGER PRIMARY KEY, gid INTEGER, name TEXT, pay_type TEXT, api_type TEXT DEFAULT 'normal',
                upstream_price_type TEXT DEFAULT '', upstream_price_value NUMERIC DEFAULT 0, upstream_pid INTEGER DEFAULT 0,
                down_configoption_refund INTEGER DEFAULT 0, upgrade_email TEXT DEFAULT '', config_options_upgrade INTEGER DEFAULT 1);
            CREATE TABLE host (id INTEGER PRIMARY KEY, uid INTEGER, productid INTEGER, billingcycle TEXT, amount NUMERIC,
                regdate INTEGER DEFAULT 0, nextduedate INTEGER DEFAULT 0, promoid INTEGER DEFAULT 0, flag INTEGER DEFAULT 0,
                firstpaymentamount NUMERIC DEFAULT 0, payment TEXT DEFAULT 'FixtureGateway', domain TEXT DEFAULT 'fixture.invalid', domainstatus TEXT DEFAULT 'Active');
            CREATE TABLE pricing (id INTEGER PRIMARY KEY, type TEXT, relid INTEGER, currency INTEGER DEFAULT 1,
                onetime NUMERIC, osetupfee NUMERIC DEFAULT 0);
            CREATE TABLE plugin (id INTEGER PRIMARY KEY, name TEXT, module TEXT, title TEXT DEFAULT '', url TEXT DEFAULT '',
                author_url TEXT DEFAULT '', status INTEGER DEFAULT 1, "order" INTEGER DEFAULT 0);
            CREATE TABLE product_config_links (pid INTEGER, gid INTEGER);
            CREATE TABLE product_upgrade_products (product_id INTEGER, upgrade_product_id INTEGER);
            CREATE TABLE product_config_options_links (id INTEGER PRIMARY KEY, config_id INTEGER, relation TEXT, sub_id TEXT, type TEXT, relation_id INTEGER);
            CREATE TABLE product_config_options (id INTEGER PRIMARY KEY, option_type INTEGER, option_name TEXT, gid INTEGER DEFAULT 1,
                hidden INTEGER DEFAULT 0, upgrade INTEGER DEFAULT 1, "order" INTEGER DEFAULT 0, linkage_top_pid INTEGER DEFAULT 0,
                qty_minimum INTEGER DEFAULT 0, qty_maximum INTEGER DEFAULT 10, is_discount INTEGER DEFAULT 0, is_rebate INTEGER DEFAULT 1,
                qty_stage INTEGER DEFAULT 0, unit TEXT DEFAULT 'GB');
            CREATE TABLE product_config_options_sub (id INTEGER PRIMARY KEY, config_id INTEGER, option_name TEXT,
                qty_minimum INTEGER DEFAULT 0, qty_maximum INTEGER DEFAULT 10, hidden INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0);
            CREATE TABLE host_config_options (relid INTEGER, configid INTEGER, optionid INTEGER, qty INTEGER);
            CREATE TABLE user_products (gid INTEGER, pid INTEGER);
            CREATE TABLE user_product_bates (user INTEGER, products INTEGER, type INTEGER, bates NUMERIC);
            CREATE TABLE promo_code (id INTEGER PRIMARY KEY, code TEXT, type TEXT, value NUMERIC, used INTEGER DEFAULT 0,
                start_time INTEGER DEFAULT 0, expiration_time INTEGER DEFAULT 0, max_times INTEGER DEFAULT 0,
                once_per_client INTEGER DEFAULT 0, appliesto TEXT DEFAULT '', cycles TEXT DEFAULT '', lifelong INTEGER DEFAULT 1,
                recurring INTEGER DEFAULT 0, upgrade_config TEXT DEFAULT '');
            CREATE TABLE invoices (id INTEGER PRIMARY KEY, uid INTEGER, status TEXT, type TEXT, create_time INTEGER, due_time INTEGER,
                subtotal NUMERIC, credit NUMERIC, total NUMERIC, payment TEXT, url TEXT, delete_time INTEGER DEFAULT 0,
                invoice_num TEXT DEFAULT '', is_delete INTEGER DEFAULT 0, paid_time INTEGER DEFAULT 0, payment_status TEXT DEFAULT '');
            CREATE TABLE accounts (id INTEGER PRIMARY KEY, invoice_id INTEGER, amount_in NUMERIC, amount_out NUMERIC, delete_time INTEGER DEFAULT 0);
            CREATE TABLE invoice_items (id INTEGER PRIMARY KEY, invoice_id INTEGER, uid INTEGER, type TEXT, rel_id INTEGER, description TEXT,
                amount NUMERIC, due_time INTEGER, payment TEXT, delete_time INTEGER DEFAULT 0);
            CREATE TABLE orders (id INTEGER PRIMARY KEY, uid INTEGER, ordernum TEXT, status TEXT, create_time INTEGER, amount NUMERIC,
                promo_code TEXT, promo_type TEXT, promo_value TEXT, payment TEXT, invoiceid INTEGER);
            CREATE TABLE upgrades (id INTEGER PRIMARY KEY, uid INTEGER, order_id INTEGER, type TEXT, date INTEGER, relid INTEGER,
                original_value TEXT, new_value TEXT, new_cycle TEXT, amount NUMERIC, credit_amount NUMERIC, days_remaining INTEGER,
                total_days_in_cycle INTEGER, new_recurring_amount NUMERIC, recurring_change NUMERIC, status TEXT, paid TEXT, description TEXT);
            CREATE TABLE configuration (setting TEXT, value TEXT);
            CREATE TABLE activity_log (create_time INTEGER, description TEXT, user TEXT, usertype TEXT, uid INTEGER, ipaddr TEXT, type INTEGER,
                activeid INTEGER, port INTEGER, type_data_id INTEGER);
            CREATE TABLE user (id INTEGER PRIMARY KEY, user_login TEXT);
            CREATE TABLE admin_log (sessionid TEXT);
            CREATE TABLE dcim_buy_record (invoiceid INTEGER, status INTEGER);
            CREATE TABLE run_maping (id INTEGER PRIMARY KEY, user_id INTEGER, user TEXT, host_id INTEGER, description TEXT, from_type INTEGER,
                active_user TEXT, active_type INTEGER, active_type_param TEXT, status INTEGER, create_time INTEGER, last_execute_time INTEGER);
            SQL);
    }
}
