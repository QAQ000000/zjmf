<?php

namespace Tests\Feature;

use App\Services\Client\CommerceCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientCommerceWorkflowTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        Queue::fake();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'cart_session', 'plugin', 'hook_plugin',
            'product_first_groups', 'product_groups', 'products', 'pricing', 'product_config_links', 'product_config_groups',
            'product_config_options', 'product_config_options_sub', 'product_config_options_links', 'customfields', 'customfieldsvalues',
            'user_products', 'user_product_bates', 'nav_group', 'nav_group_user', 'promo_code', 'host', 'host_config_options',
            'product_upgrade_products', 'certifi_person', 'certifi_company', 'api_user_product', 'orders', 'invoices', 'invoice_items', 'activity_log', 'nav', 'menu_active', 'menus', 'servers',
        ]);
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'commerce_workflow'],
            ['setting' => 'shd_allow_email_send_queue', 'value' => '1'],
            ['setting' => 'shd_allow_auto_create_queue', 'value' => '1'],
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'username' => 'Commerce client', 'currency' => 1]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '￥', 'suffix' => '', 'rate' => 1, 'default' => 1]);
        DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Cloud']);
        DB::table('product_groups')->insert(['id' => 2, 'gid' => 1, 'name' => 'Compute']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 2, 'name' => 'Starter', 'type' => 'other', 'allow_qty' => 1, 'stock_control' => 1, 'qty' => 20,
            'pay_type' => json_encode(['pay_type' => 'recurring', 'pay_monthly_cycle' => 1, 'pay_ontrial_cycle_type' => 'day']),
            'host' => '{"show":0,"prefix":"fixture","rule":[]}', 'password' => '{"show":0}',
        ]);
        $price = array_fill_keys(array_keys(config('price_type')), -1);
        unset($price['free']);
        DB::table('pricing')->insert(array_replace($price, ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 10, 'msetupfee' => 2]));
    }

    protected function tearDown(): void
    {
        $_COOKIE = $this->originalCookies;
        parent::tearDown();
    }

    public function test_real_configuration_quote_cart_and_order_share_the_same_price(): void
    {
        $this->withToken(createJwt(['id' => 7, 'username' => 'Commerce client', 'contactid' => 0]));
        $this->getJson('/v1/client/commerce/products/11/configuration')->assertOk()
            ->assertJsonPath('data.product.id', 11)->assertJsonPath('data.billingcycle', 'monthly')->assertJsonPath('data.options', []);
        $this->postJson('/v1/client/commerce/products/11/quote', ['billingcycle' => 'monthly', 'qty' => 2])->assertOk()
            ->assertJsonPath('data.total', '24.00')->assertJsonPath('data.sale_total', '24.00');
        $this->postJson('/v1/client/commerce/cart/items', ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2])->assertOk()->assertJsonPath('status', 200);
        $cart = $this->getJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.total', '24.00')->json('data');
        $this->assertCount(1, $cart['items']);
        $this->assertArrayNotHasKey('password', $cart['items'][0]);
        $this->postJson('/v1/client/commerce/cart/checkout', [
            'positions' => [0], 'revision' => $cart['revision'], 'terms' => true, 'payment' => '',
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('host', 2);
        $this->assertDatabaseHas('invoices', ['uid' => 7, 'total' => 24, 'status' => 'Unpaid']);
        $this->assertDatabaseHas('products', ['id' => 11, 'qty' => 18]);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_catalogue_projects_only_the_current_price_and_public_trial_details(): void
    {
        $this->mock(\App\Services\Logic\Product::class)->shouldReceive('getListCache')->once()->andReturn([[
            'id' => 11, 'gid' => 2, 'name' => 'Starter', 'product_price' => '20.00',
            'cgs' => [0 => ['sale_price' => '15.00'], 999 => ['sale_price' => 'private-other-group']],
            'ontrial' => 1, 'ontrial_price' => '1.50', 'ontrial_setup_fee' => '0.50',
            'ontrial_cycle' => 3, 'ontrial_cycle_type' => 'day',
        ]]);
        DB::enableQueryLog();
        $response = $this->getJson('/v1/client/commerce/catalog')->assertOk()
            ->assertJsonPath('data.categories.0.groups.0.products.0.price', '15.00')
            ->assertJsonPath('data.categories.0.groups.0.products.0.original_price', '20.00')
            ->assertJsonPath('data.categories.0.groups.0.products.0.trial', ['price' => '2.00', 'duration' => 3, 'unit' => 'day']);
        $this->assertStringNotContainsString('private-other-group', $response->getContent());
        $this->assertSame([], array_values(array_filter(DB::getQueryLog(), fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']))));
    }

    public function test_configuration_exposes_a_whitelisted_password_policy_without_internal_metadata(): void
    {
        DB::table('products')->where('id', 11)->update(['password' => json_encode([
            'show' => 1, 'internal' => 'private-generator-metadata',
            'rule' => ['len_num' => 10, 'upper' => 1, 'lower' => 0, 'num' => 1, 'special' => 1],
        ])]);
        $response = $this->getJson('/v1/client/commerce/products/11/configuration')->assertOk()
            ->assertJsonPath('data.product.password.rules', ['length' => 10, 'upper' => true, 'lower' => false, 'number' => true, 'special' => true]);
        $this->assertSame(10, strlen($response->json('data.product.password.value')));
        $this->assertStringNotContainsString('private-generator-metadata', $response->getContent());
    }

    public function test_cart_account_and_finance_are_owned_readonly_and_independent_of_gateways(): void
    {
        DB::table('configuration')->insert([['setting' => 'credit_limit', 'value' => '1'], ['setting' => 'shd_credit_limit', 'value' => '1']]);
        DB::table('clients')->where('id', 7)->update([
            'credit' => 25, 'is_open_credit_limit' => 1, 'credit_limit' => 100,
            'email' => 'owner@example.invalid', 'phonenumber' => '13800138000', 'address1' => 'Owned address', 'api_password' => 'private-api-secret',
        ]);
        DB::table('invoices')->insert([
            ['uid' => 7, 'status' => 'Paid', 'type' => 'product', 'total' => 20, 'use_credit_limit' => 1],
            ['uid' => 7, 'status' => 'Unpaid', 'type' => 'credit_limit', 'total' => 15, 'use_credit_limit' => 0],
            ['uid' => 8, 'status' => 'Paid', 'type' => 'product', 'total' => 900, 'use_credit_limit' => 1],
        ]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->withToken(createJwt(['id' => 7, 'contactid' => 0]))->getJson('/v1/client/commerce/cart?uid=8')->assertOk()
            ->assertJsonPath('data.account', ['username' => 'Commerce client', 'email' => 'owner@example.invalid', 'phonenumber' => '13800138000', 'address' => 'Owned address'])
            ->assertJsonPath('data.finance', ['balance' => '25.00', 'credit_enabled' => true, 'credit_balance' => '65.00'])
            ->assertJsonPath('data.gateways', []);
        $this->assertStringNotContainsString('private-api-secret', $response->getContent());
        $queries = DB::getQueryLog();
        // The mature cart reader persists its cart_session; financial/account projections must not write business records.
        $this->assertSame([], array_values(array_filter($queries, fn ($query) => preg_match('/^\s*(insert|update|delete)\b/i', $query['query']) && ! str_contains($query['query'], 'cart_session'))));
        $this->assertCount(2, array_filter($queries, fn ($query) => str_contains($query['query'], 'sum(') && str_contains($query['query'], 'invoices')));
    }

    public function test_cart_guest_and_contact_cannot_read_owner_profile_or_finance_without_permissions(): void
    {
        DB::table('clients')->where('id', 7)->update(['credit' => 75, 'email' => 'private@example.invalid', 'phonenumber' => '13800138000', 'address1' => 'Private address']);
        $this->getJson('/v1/client/commerce/cart?uid=7')->assertOk()->assertJsonPath('data.account', null)->assertJsonPath('data.finance', null);
        DB::table('contacts')->insert(['id' => 41, 'uid' => 7, 'status' => 1, 'permissions' => 'orders']);
        $this->withToken(createJwt(['id' => 7, 'contactid' => 41]))->getJson('/v1/client/commerce/cart?uid=8')->assertOk()
            ->assertJsonPath('data.account', ['username' => 'Commerce client', 'email' => '', 'phonenumber' => '', 'address' => ''])
            ->assertJsonPath('data.finance', null);
        DB::table('contacts')->where('id', 41)->update(['permissions' => 'orders,invoices']);
        $this->getJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.finance.balance', '75.00')->assertJsonPath('data.account.email', '');
        DB::table('contacts')->where('id', 41)->update(['permissions' => 'orders,profile']);
        $this->getJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.finance', null)->assertJsonPath('data.account.email', 'private@example.invalid');
    }

    public function test_product_upgrade_page_uses_the_current_host_flag_without_undefined_array_warnings(): void
    {
        $product = (array) DB::table('products')->where('id', 11)->first();
        $product['id'] = 12;
        $product['name'] = 'Upgraded';
        DB::table('products')->insert($product);
        $price = (array) DB::table('pricing')->first();
        unset($price['id']);
        $price['relid'] = 12;
        $price['monthly'] = 20;
        DB::table('pricing')->insert($price);
        DB::table('product_upgrade_products')->insert(['product_id' => 11, 'upgrade_product_id' => 12]);
        DB::table('host')->insert(['id' => 41, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active', 'billingcycle' => 'monthly', 'flag' => 1]);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Commerce client', 'contactid' => 0]));
        set_error_handler(static function ($level, $message, $file, $line) {
            if (str_contains($message, 'Undefined array key "flag"')) {
                throw new \ErrorException($message, 0, $level, $file, $line);
            }

            return false;
        });
        try {
            $response = $this->getJson('/v1/client/hosts/41/actions/upgrade?currencyid=1')->assertOk();
            $this->assertSame(200, $response->json('status'), $response->getContent());
            $response->assertJsonPath('data.old_host.pid', 11)->assertJsonPath('data.host.0.pid', 12);
        } finally {
            restore_error_handler();
        }
    }

    public function test_cart_configuration_labels_are_batched_instead_of_queried_per_line(): void
    {
        DB::table('product_config_options')->insert(['id' => 31, 'option_name' => 'ram|内存', 'option_type' => 1]);
        DB::table('product_config_options_sub')->insert(['id' => 131, 'config_id' => 31, 'option_name' => '8|8 GB']);
        $cart = ['products' => array_fill(0, 20, ['configoptions' => [31 => 131]])];
        DB::enableQueryLog();
        DB::flushQueryLog();
        $labels = app(CommerceCatalog::class)->cartConfigurations($cart);
        $this->assertCount(2, DB::getQueryLog());
        $this->assertCount(20, $labels);
        $this->assertSame([['label' => '内存', 'value' => '8 GB']], $labels[0]);
        $this->assertSame($labels[0], $labels[19]);
    }

    public function test_guest_cart_survives_editing_and_merges_into_the_bearer_account(): void
    {
        $this->postJson('/v1/client/commerce/cart/items', ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.total', '12.00');
        $this->putJson('/v1/client/commerce/cart/items/0/quantity', ['qty' => 3])->assertOk()->assertJsonPath('data.total', '36.00');
        $this->withToken(createJwt(['id' => 7, 'username' => 'Commerce client', 'contactid' => 0]));
        $this->getJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.items.0.qty', 3);
        $this->assertArrayNotHasKey('shop_cookie', $_COOKIE);
        $this->assertSame(3, json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true)['products'][0]['qty']);
        $this->deleteJson('/v1/client/commerce/cart')->assertOk()->assertJsonPath('data.items', []);
    }
}
