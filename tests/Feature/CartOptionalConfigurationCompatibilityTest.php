<?php

namespace Tests\Feature;

use App\Services\Logic\Shop;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class CartOptionalConfigurationCompatibilityTest extends TestCase
{
    private array $originalCookies;

    protected function setUp(): void
    {
        parent::setUp();
        // Legacy auth middleware mirrors trusted attributes as dynamic properties.
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        define('VIEW_TEMPLATE_WEBSITE', false);
        $this->originalCookies = $_COOKIE;
        unset($_COOKIE['shop_cookie']);
        $this->app->instance('request', Request::create('/cart'));
        $this->createTables();
        $this->seedCatalog();

        config(['zjmf.jwt_key' => str_repeat('cart-option-test', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'synthetic-cart-client'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        if (isset($this->originalCookies)) {
            $_COOKIE = $this->originalCookies;
        }
        parent::tearDown();
    }

    public static function checkoutModes(): array
    {
        return ['add to cart' => [0], 'direct checkout selection' => [1]];
    }

    #[DataProvider('checkoutModes')]
    public function test_http_add_accepts_omitted_optional_configuration_without_settling_an_order(int $checkout): void
    {
        $response = $this->postJson('/cart/add_to_shop', $this->form() + ['checkout' => $checkout])
            ->assertOk()->assertJsonPath('status', 200);
        if ($checkout === 1) {
            $response->assertJsonPath('data.i', 0);
        }
        $product = $this->clientCart()['products'][0];
        $this->assertSame(11, $product['pid']);
        $this->assertSame([], $product['configoptions']);
        $this->assertSame([], $product['customfield']);
        $this->assertSame(100, DB::table('products')->where('id', 11)->value('qty'));
        $this->assertFalse(Schema::hasTable('orders'));
        $this->assertFalse(Schema::hasTable('invoices'));
    }

    public function test_http_edit_accepts_omitted_optional_configuration(): void
    {
        $this->postJson('/cart/add_to_shop', $this->form() + ['configoption' => [], 'customfield' => []])
            ->assertOk()->assertJsonPath('status', 200);

        $this->postJson('/cart/edit_to_shop', [
            'i' => 0, 'billingcycle' => 'monthly', 'currencyid' => 1, 'qty' => 3,
        ])->assertOk()->assertJsonPath('status', 200);

        $cart = $this->clientCart();
        $this->assertCount(1, $cart['products']);
        $this->assertSame(3, $cart['products'][0]['qty']);
        $this->assertSame([], $cart['products'][0]['configoptions']);
        $this->assertSame([], $cart['products'][0]['customfield']);
    }

    public function test_shop_defaults_null_mappings_selects_the_default_option_and_preserves_the_guest_cookie(): void
    {
        $this->seedOption();
        $shop = new Shop(0);

        $this->assertSame('success', $this->addProduct($shop)['status']);
        $second = $this->addProduct($shop, checkout: 1);
        $this->assertSame(['status' => 'success', 'i' => 1], $second);

        $cart = $shop->getShoppingCart();
        $this->assertCount(2, $cart['products']);
        $this->assertSame([31 => 131], $cart['products'][0]['configoptions']);
        $this->assertSame([], $cart['products'][0]['customfield']);
        $this->assertSame($cart, json_decode($_COOKIE['shop_cookie'], true));
        $this->assertSame($cart, (new Shop(0))->getShoppingCart());
    }

    public function test_supplied_options_do_not_make_omitted_custom_fields_required(): void
    {
        $this->seedOption();

        $this->postJson('/cart/add_to_shop', $this->form() + ['configoption' => [31 => 131]])
            ->assertOk()->assertJsonPath('status', 200);

        $this->assertSame([31 => 131], $this->clientCart()['products'][0]['configoptions']);
        $this->assertSame([], $this->clientCart()['products'][0]['customfield']);
    }

    public function test_shop_edit_and_quote_revalidate_a_product_with_no_custom_fields(): void
    {
        $this->seedOption();
        $shop = new Shop(0);
        $this->assertSame('success', $this->addProduct($shop, [31 => 131], [])['status']);

        $result = $shop->editProduct(0, 'monthly', 0, null, null, 1, 2, [], '', '', 0);

        $this->assertSame('success', $result['status']);
        $this->assertSame([31 => 131], $shop->getProductSession(0)['configoptions']);
        $this->assertSame([], $shop->getProductSession(0)['customfield']);
        $page = $shop->getShopPageData(1);
        $this->assertCount(1, $page['cart_products']);
        $this->assertSame(11, $page['cart_products'][0]['productid']);
        $this->assertSame(2, $page['cart_products'][0]['qty']);
        $this->assertSame('36.00', $page['total_price']);
        $this->assertSame([], $shop->getProductSession(0)['customfield']);
    }

    public function test_an_unchecked_optional_type_twenty_option_still_produces_an_empty_mapping(): void
    {
        $this->seedOption(20);
        $shop = new Shop(0);

        $this->assertSame('success', $this->addProduct($shop, [], [])['status']);
        $this->assertSame([], $shop->getProductSession(0)['configoptions']);
        $this->assertSame([], $shop->getProductSession(0)['customfield']);
    }

    public function test_quote_accepts_a_normal_product_without_optional_os_or_custom_fields(): void
    {
        $shop = new Shop(0);
        $this->assertSame('success', $this->addProduct($shop, [], [])['status']);

        $page = $shop->getShopPageData(1);

        $this->assertCount(1, $page['cart_products']);
        $this->assertSame('12.00', $page['total_price']);
        $this->assertSame('', $page['cart_products'][0]['os_name']);
    }

    public static function cartPageReaders(): array
    {
        return ['frontend cart' => ['getShopPageData'], 'OpenAPI cart' => ['getShopPageDataOpenAPI']];
    }

    #[DataProvider('cartPageReaders')]
    public function test_existing_cart_items_without_optional_maps_can_be_requoted(string $method): void
    {
        $_COOKIE['shop_cookie'] = json_encode(['products' => [[
            'pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1,
        ]]], JSON_THROW_ON_ERROR);
        $shop = new Shop(0);

        $page = $shop->{$method}(1);

        $this->assertCount(1, $page['cart_products']);
        $this->assertSame('12.00', $page['total_price']);
        if ($method === 'getShopPageData') {
            $this->assertSame('', $page['cart_products'][0]['os_name']);
        } else {
            // The OpenAPI response deliberately omits frontend display metadata.
            $this->assertArrayNotHasKey('os_name', $page['cart_products'][0]);
        }
        $this->assertSame([], $shop->getProductSession(0)['configoptions']);
        $this->assertSame([], $shop->getProductSession(0)['customfield']);
    }

    public function test_required_custom_fields_still_reject_omission_without_adding_a_product(): void
    {
        $this->seedField(51, 'Required purpose', true);

        $this->postJson('/cart/add_to_shop', $this->form())->assertOk()
            ->assertJsonPath('status', 406)->assertJsonPath('msg', 'Required purpose不能为空');

        $this->assertSame([], $this->clientCart()['products']);
    }

    public function test_edit_cannot_clear_a_required_custom_field_by_omitting_its_mapping(): void
    {
        $this->seedField(51, 'Required purpose', true);
        $this->postJson('/cart/add_to_shop', $this->form() + ['customfield' => [51 => 'Keep me']])
            ->assertOk()->assertJsonPath('status', 200);
        $before = $this->clientCart();

        $this->postJson('/cart/edit_to_shop', [
            'i' => 0, 'billingcycle' => 'monthly', 'currencyid' => 1, 'qty' => 2,
        ])->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', 'Required purpose不能为空');

        $this->assertSame($before, $this->clientCart());
    }

    public function test_valid_optional_custom_fields_are_saved_without_changing_their_values(): void
    {
        $this->seedField(51, 'Purpose');
        $this->seedField(52, 'Environment', false, 'dropdown', '开发,测试');
        $fields = [51 => 'Synthetic &amp; purpose + quoted', 52 => '测试'];
        $shop = new Shop(0);

        $this->assertSame('success', $this->addProduct($shop, [], $fields)['status']);
        $this->assertSame($fields, $shop->getProductSession(0)['customfield']);
        $this->assertSame($fields, (new Shop(0))->getProductSession(0)['customfield']);
    }

    public static function malformedMappings(): array
    {
        return [
            'string options' => ['bad-options', [], 'CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY'],
            'boolean options' => [false, [], 'CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY'],
            'string fields' => [[], 'bad-fields', 'CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY'],
            'integer fields' => [[], 1, 'CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY'],
            'nested option value' => [[31 => ['invalid']], [], 'CART_ADDTOSHOP_VERIFY_CONFIG_ARRAY'],
            'nested field value' => [[], [51 => ['invalid']], 'CART_ADDTOSHOP_VERIFY_CUSTOM_ARRAY'],
        ];
    }

    #[DataProvider('malformedMappings')]
    public function test_shop_rejects_non_array_configuration_with_a_business_error(mixed $options, mixed $fields, string $message): void
    {
        $this->seedOption();
        $this->seedField(51, 'Purpose');
        $shop = new Shop(0);
        $result = $this->addProduct($shop, $options, $fields);

        $this->assertSame('error', $result['status']);
        $this->assertSame(lang($message), $result['msg']);
        $this->assertSame([], $shop->getShoppingCart());
    }

    #[DataProvider('malformedMappings')]
    public function test_http_rejects_non_array_configuration_without_a_server_error(mixed $options, mixed $fields, string $message): void
    {
        $this->seedOption();
        $this->seedField(51, 'Purpose');
        new Shop(7);
        $before = $this->clientCart();

        $this->postJson('/cart/add_to_shop', $this->form() + [
            'configoption' => $options, 'customfield' => $fields,
        ])->assertOk()->assertJsonPath('status', 406);
        $this->assertSame($before, $this->clientCart());
    }

    public function test_http_edit_rejects_malformed_mappings_without_replacing_the_original_product(): void
    {
        $this->seedOption();
        $this->seedField(51, 'Purpose');
        $this->postJson('/cart/add_to_shop', $this->form() + [
            'configoption' => [31 => 131], 'customfield' => [51 => 'Keep me'],
        ])->assertOk()->assertJsonPath('status', 200);
        $before = $this->clientCart();

        foreach (self::malformedMappings() as [$options, $fields]) {
            $this->postJson('/cart/edit_to_shop', [
                'i' => 0, 'billingcycle' => 'monthly', 'currencyid' => 1,
                'configoption' => $options, 'customfield' => $fields,
            ])->assertOk()->assertJsonPath('status', 406);
            $this->assertSame($before, $this->clientCart());
        }
    }

    private function form(): array
    {
        return ['pid' => 11, 'billingcycle' => 'monthly', 'currencyid' => 1, 'qty' => 1];
    }

    private function addProduct(Shop $shop, mixed $options = null, mixed $fields = null, int $checkout = 0): array
    {
        return $shop->addProduct(11, 'monthly', 0, $options, $fields, 1, 1, [], '', '', 0, $checkout);
    }

    private function clientCart(): array
    {
        return json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function seedCatalog(): void
    {
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-optional-cart',
        ]);
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'currency' => 1]);
        DB::table('currencies')->insert([
            'id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1,
        ]);
        DB::table('product_groups')->insert(['id' => 21]);
        DB::table('nav_group')->insert(['id' => 1, 'groupname' => 'Synthetic services']);
        DB::table('products')->insert([
            'id' => 11, 'gid' => 21, 'groupid' => 1, 'name' => 'Synthetic local product',
            'type' => 'other', 'qty' => 100, 'allow_qty' => 1,
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0,"pay_ontrial_num":1,"pay_ontrial_cycle":0}',
            'host' => '{"show":0}', 'password' => '{"show":0}',
        ]);
        DB::table('pricing')->insert([
            'type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => 10, 'msetupfee' => 2,
        ]);
    }

    private function seedOption(int $type = 1): void
    {
        DB::table('product_config_links')->insert(['pid' => 11, 'gid' => 41]);
        DB::table('product_config_options')->insert([
            'id' => 31, 'gid' => 41, 'option_type' => $type, 'option_name' => 'memory|Memory',
        ]);
        DB::table('product_config_options_sub')->insert([
            'id' => 131, 'config_id' => 31, 'option_name' => 'large|Large',
        ]);
        DB::table('pricing')->insert([
            'type' => 'configoptions', 'relid' => 131, 'currency' => 1, 'monthly' => 5, 'msetupfee' => 1,
        ]);
    }

    private function seedField(int $id, string $name, bool $required = false, string $type = 'text', string $options = ''): void
    {
        DB::table('customfields')->insert([
            'id' => $id, 'relid' => 11, 'type' => 'product', 'fieldname' => $name,
            'required' => (int) $required, 'fieldtype' => $type, 'fieldoptions' => $options,
        ]);
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table): void {
            $table->string('setting');
            $table->text('value');
        });
        Schema::create('options', fn (Blueprint $table) => $table->string('option_name'));
        Schema::create('clients', function (Blueprint $table): void {
            foreach (['id', 'status', 'currency', 'groupid'] as $name) {
                $table->integer($name)->default(0);
            }
            $table->string('phonenumber')->default('');
        });
        Schema::create('currencies', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['code', 'prefix', 'suffix'] as $name) {
                $table->string($name);
            }
            $table->integer('default')->default(0);
            $table->decimal('rate', 12, 4)->default(1);
        });
        Schema::create('product_groups', fn (Blueprint $table) => $table->integer('id')->primary());
        Schema::create('products', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['gid', 'groupid', 'server_group', 'allow_qty', 'stock_control', 'qty', 'is_truename',
                'upstream_pid', 'zjmf_api_id', 'hidden', 'p_uid', 'upstream_version', 'upstream_stock_control', 'upstream_qty'] as $name) {
                $table->integer($name)->default(0);
            }
            foreach (['name', 'type', 'api_type', 'upstream_price_type', 'host', 'password', 'pay_type'] as $name) {
                $table->text($name)->default('');
            }
        });
        Schema::create('pricing', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type');
            $table->integer('relid');
            $table->integer('currency');
            $table->decimal('monthly', 10, 2)->default(-1);
            $table->decimal('msetupfee', 10, 2)->default(0);
        });
        Schema::create('product_config_links', function (Blueprint $table): void {
            $table->integer('pid');
            $table->integer('gid');
        });
        Schema::create('product_config_options', function (Blueprint $table): void {
            $table->integer('id')->primary();
            foreach (['gid', 'option_type', 'hidden', 'is_discount', 'is_rebate', 'qty_minimum', 'qty_maximum', 'order'] as $name) {
                $table->integer($name)->default(0);
            }
            $table->string('option_name');
        });
        Schema::create('product_config_options_sub', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('config_id');
            $table->string('option_name');
            $table->integer('hidden')->default(0);
            $table->integer('sort_order')->default(0);
            $table->integer('qty_minimum')->default(0);
            $table->integer('qty_maximum')->default(0);
        });
        Schema::create('customfields', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('relid');
            $table->integer('required')->default(0);
            foreach (['type', 'fieldname', 'fieldtype', 'fieldoptions', 'regexpr'] as $name) {
                $table->text($name)->default('');
            }
        });
        Schema::create('cart_session', function (Blueprint $table): void {
            $table->increments('id');
            $table->integer('uid');
            $table->text('cart_data');
            foreach (['status', 'create_time', 'update_time', 'expire_time'] as $name) {
                $table->integer($name)->default(0);
            }
        });
        Schema::create('host', function (Blueprint $table): void {
            foreach (['id', 'uid', 'productid'] as $name) {
                $table->integer($name);
            }
            $table->string('billingcycle');
        });
        Schema::create('api_user_product', function (Blueprint $table): void {
            foreach (['uid', 'pid', 'ontrial', 'qty'] as $name) {
                $table->integer($name);
            }
        });
        Schema::create('nav_group', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->string('groupname');
        });
        Schema::create('user_product_bates', function (Blueprint $table): void {
            foreach (['type', 'bates', 'products', 'user'] as $name) {
                $table->integer($name);
            }
        });
        Schema::create('user_products', function (Blueprint $table): void {
            $table->integer('gid');
            $table->integer('pid');
        });
    }
}
