<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewCartController;
use App\Services\Theme\BladeRenderer;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class OpenApiCartOptionalFieldsTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_groups', 'product_first_groups',
            'pricing', 'cart_session', 'host', 'api_user_product', 'customfields', 'customfieldsvalues',
            'product_config_links', 'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'orders', 'invoices', 'user', 'plugin', 'hook', 'hook_plugin',
        ]);
        foreach (['cookie_clientarea_nmae' => 'optional-cart-fixture', 'domain' => 'http://localhost', 'order_page_style' => 'qrccart', 'clientarea_default_themes' => 'QRuser'] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Cart fixture', 'status' => 1, 'currency' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Optional fields product', 'type' => 'other', 'gid' => 21, 'groupid' => 1,
            'host' => '{"show":0}', 'password' => '{"show":0}', 'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0}',
        ]);
        $pricing = ['relid' => 11, 'type' => 'product', 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $pricing[$amount] = -1;
            $pricing[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($pricing, ['monthly' => '10.37', 'msetupfee' => '2.15']));
        $this->withoutExceptionHandling();
    }

    public static function cartRoutes(): array
    {
        return [
            ['/openapi/cart/products', 'product_id'], ['/v1/cart/products', 'product_id'],
            ['/openapi/cart/goods', 'pid'], ['/v1/cart/goods', 'pid'],
        ];
    }

    #[DataProvider('cartRoutes')]
    public function test_cart_add_uses_the_existing_default_cycle_and_omitted_optional_values(string $route, string $idKey): void
    {
        $this->postJson($route, [$idKey => 11], $this->authorization())->assertOk()->assertJsonPath('status', 200);
        $cart = json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
        $this->assertCount(1, $cart['products']);
        $this->assertEquals(11, $cart['products'][0]['pid']);
        $this->assertSame('monthly', $cart['products'][0]['billingcycle']);
        $this->assertSame('', $cart['products'][0]['host']);
        $this->assertSame('', $cart['products'][0]['password']);
        $this->assertSame(0, $cart['products'][0]['hostid']);
        $this->assertSame([], $cart['products'][0]['configoptions']);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseHas('pricing', ['relid' => 11, 'monthly' => '10.37', 'msetupfee' => '2.15']);
    }

    #[DataProvider('cartRoutes')]
    public function test_cart_add_missing_or_unknown_product_returns_business_validation(string $route, string $idKey): void
    {
        $this->postJson($route, [], $this->authorization())->assertOk()->assertJsonPath('status', 400);
        $this->postJson($route, [$idKey => 999], $this->authorization())->assertOk()->assertJsonPath('status', 400);
        $this->assertDatabaseEmpty('cart_session');
    }

    #[DataProvider('cartRoutes')]
    public function test_required_product_inputs_still_reject_missing_values(string $route, string $idKey): void
    {
        foreach (['host', 'password'] as $field) {
            DB::table('products')->where('id', 11)->update(['host' => '{"show":0}', 'password' => '{"show":0}', $field => '{"show":1}']);
            $this->postJson($route, [$idKey => 11, 'billingcycle' => 'monthly'], $this->authorization())
                ->assertOk()->assertJsonPath('status', 400);
            $cart = json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
            $this->assertSame([], $cart['products']);
        }
    }

    public static function emptyCatalogs(): array
    {
        return ['no categories' => [false], 'first category without second category' => [true]];
    }

    #[DataProvider('emptyCatalogs')]
    public function test_empty_catalog_reaches_and_renders_the_existing_blade_empty_state(bool $firstCategory): void
    {
        DB::table('products')->delete();
        if ($firstCategory) {
            DB::table('product_first_groups')->insert(['id' => 1, 'name' => 'Empty first category']);
        }
        $this->bindCartPage();
        $this->get('/cart')->assertOk()->assertSee('未查询到该区域下的相关产品')
            ->assertDontSee('Undefined array key')->assertDontSee('Undefined variable');
        $this->assertSame([], (new \app\home\model\ViewModel())->secondGroups('', ''));
    }

    public function test_invalid_catalog_group_redirects_without_missing_local_variables(): void
    {
        DB::table('products')->delete();
        $this->bindCartPage();
        $this->get('/cart?gid=999&site=clientarea&aff=7')->assertRedirect('http://localhost/cart?site=clientarea&aff=7');
    }

    private function bindCartPage(): void
    {
        $page = new class extends ViewCartController {
            public function __construct() { $this->ViewModel = new \app\home\model\ViewModel(); }
            public function view($template, $data = [], $config = []) {
                return app(BladeRenderer::class)->renderBlade('themes.cart.qrccart.'.$template, $data, 'qrccart', ['autoinclude' => false]);
            }
        };
        $this->app->instance(ViewCartController::class, $page);
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Cart fixture'])];
    }
}
