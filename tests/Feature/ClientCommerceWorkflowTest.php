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
