<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\PluginManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class OpenApiCartUpstreamConstraintsTest extends TestCase
{
    use ProductEditDatabase;

    private \Mockery\MockInterface $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'product_groups', 'product_first_groups',
            'pricing', 'cart_session', 'host', 'api_user_product', 'customfields', 'customfieldsvalues',
            'product_config_links', 'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'orders', 'invoices', 'user', 'plugin', 'hook', 'hook_plugin',
            'zjmf_finance_api',
            'certifi_person', 'certifi_company',
        ]);
        updateConfiguration('cookie_clientarea_nmae', 'upstream-constraint-fixture');
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Cart fixture', 'status' => 1, 'currency' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Upstream product', 'type' => 'other', 'gid' => 21, 'groupid' => 1,
            'api_type' => 'zjmf_api', 'upstream_pid' => 27, 'zjmf_api_id' => 19, 'clientscount' => 1,
            'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_ontrial_status":0}',
        ]);
        DB::table('zjmf_finance_api')->insert(['id' => 19, 'hostname' => 'https://supplier.example.invalid']);
        Cache::put('zjmf_finance_jwt_19', 'synthetic-supplier-token', 60);
        $pricing = ['relid' => 11, 'type' => 'product', 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $pricing[$amount] = -1;
            $pricing[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($pricing, ['monthly' => '10.37', 'msetupfee' => '2.15']));
        Queue::fake();
        $this->supplier = $this->mock(LegacyHttpClient::class);
        $this->withoutExceptionHandling();
    }

    public static function quotaResponses(): iterable
    {
        $cases = [
            'empty exemption retains local limit' => [['status' => 200, 'data' => ['product' => []]], false],
            'valid explicit limit' => [['status' => 200, 'data' => ['product' => ['qty' => '1']]], false],
            'missing quantity' => [['status' => 200, 'data' => ['product' => ['ontrial' => 0]]], true],
            'missing product' => [['status' => 200, 'data' => []], true],
            'invalid quantity' => [['status' => 200, 'data' => ['product' => ['qty' => 'invalid']]], true],
            'upstream failure' => [['status' => 500, 'msg' => 'Synthetic outage'], true],
        ];
        foreach (['/openapi', '/v1'] as $prefix) {
            foreach ($cases as $name => [$response, $invalid]) {
                yield $prefix.' '.$name => [$prefix, $response, $invalid];
            }
        }
    }

    #[DataProvider('quotaResponses')]
    public function test_checkout_validates_upstream_quota_without_discarding_local_limits(string $prefix, array $response, bool $invalid): void
    {
        $line = ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1];
        $cart = json_encode(['products' => [$line]]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
        DB::table('host')->insert(['id' => 71, 'uid' => 7, 'productid' => 11, 'domainstatus' => 'Active']);
        $this->mockSupplier('cart/ontrialmax', $response, 5);

        $this->postJson($prefix.'/cart/checkout', ['position' => [0]], $this->authorization())
            ->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', $invalid ? '上游购买限制响应异常，请稍后重试' : 'Exceeds the amount customers can buy');

        $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        $this->assertSame(1, DB::table('host')->count());
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
    }

    public static function stockResponses(): iterable
    {
        yield 'missing product' => [['status' => 200, 'data' => []]];
        yield 'missing hidden flag' => [['status' => 200, 'data' => ['product' => ['stock_control' => 0]]]];
        yield 'missing inventory setting' => [['status' => 200, 'data' => ['product' => ['hidden' => 0]]]];
        yield 'controlled inventory without quantity' => [['status' => 200, 'data' => ['product' => ['hidden' => 0, 'stock_control' => 1]]]];
        yield 'failed request' => [['status' => 500, 'msg' => 'Synthetic outage']];
    }

    #[DataProvider('stockResponses')]
    public function test_both_add_routes_refuse_unverifiable_inventory_before_cart_insertion(array $response): void
    {
        $this->supplier->shouldReceive('request')
            ->with('https://supplier.example.invalid/cart/ontrialmax', ['pid' => 27], 5, 'GET', ['Authorization: Bearer synthetic-supplier-token'])
            ->andReturn(['status' => 200, 'data' => ['product' => []]]);
        $this->mockSupplier('cart/stock_control', $response, 30, 2);
        foreach (['products' => 'product_id', 'goods' => 'pid'] as $route => $key) {
            $this->postJson('/openapi/cart/'.$route, [$key => 11, 'billingcycle' => 'monthly'], $this->authorization())
                ->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '上游库存响应异常，请稍后重试');
            $this->assertSame([], json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true)['products']);
        }
        $this->assertDatabaseHas('products', ['id' => 11, 'hidden' => 0]);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
    }

    public function test_uncontrolled_inventory_may_omit_quantity_without_corrupting_cart_values(): void
    {
        $this->supplier->shouldReceive('request')
            ->with('https://supplier.example.invalid/cart/ontrialmax', ['pid' => 27], 5, 'GET', ['Authorization: Bearer synthetic-supplier-token'])
            ->andReturn(['status' => 200, 'data' => ['product' => []]]);
        $this->mockSupplier('cart/stock_control', ['status' => 200, 'data' => ['product' => ['hidden' => 0, 'stock_control' => 0]]], 30, 2);
        foreach (['products' => 'product_id', 'goods' => 'pid'] as $route => $key) {
            $this->postJson('/openapi/cart/'.$route, [$key => 11, 'billingcycle' => 'monthly'], $this->authorization())
                ->assertOk()->assertJsonPath('status', 200);
        }
        $cart = json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true);
        $this->assertCount(2, $cart['products']);
        foreach ($cart['products'] as $line) {
            $this->assertSame(1, $line['qty']);
            $this->assertSame('monthly', $line['billingcycle']);
            $this->assertEquals(11, $line['pid']);
        }
        $this->assertDatabaseHas('pricing', ['relid' => 11, 'monthly' => '10.37', 'msetupfee' => '2.15']);
    }

    public function test_sparse_legacy_cart_edit_page_uses_display_defaults(): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => '']);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly']]])]);
        $this->getJson('/openapi/cart/products/0', $this->authorization())->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.qty', 1)->assertJsonPath('data.hostid', 0)
            ->assertJsonPath('data.config_options', [])->assertJsonPath('data.custom_fields_value', [])
            ->assertJsonPath('data.host', '')->assertJsonPath('data.password', '');
    }

    public function test_sparse_cart_edit_defaults_to_the_customers_currency_and_updates_the_owned_line(): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => '']);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly']]])]);
        $this->putJson('/openapi/cart/products/0', ['billingcycle' => 'monthly'], $this->authorization())
            ->assertOk()->assertJsonPath('status', 200);
        $line = json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data'), true)['products'][0];
        $this->assertSame(1, $line['qty']);
        $this->assertSame('monthly', $line['billingcycle']);
        $this->assertDatabaseHas('pricing', ['relid' => 11, 'monthly' => '10.37', 'msetupfee' => '2.15']);
    }

    public function test_stale_edit_position_or_deleted_product_returns_validation_without_cart_writes(): void
    {
        $cart = json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly']]]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
        $this->putJson('/openapi/cart/products/9', ['billingcycle' => 'monthly'], $this->authorization())
            ->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        DB::table('products')->where('id', 11)->delete();
        $this->getJson('/openapi/cart/products/0', $this->authorization())->assertOk()->assertJsonPath('status', 400);
        $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
    }

    public function test_empty_cart_can_be_cleared_and_missing_promotion_is_validated(): void
    {
        $this->deleteJson('/openapi/cart/clear', [], $this->authorization())->assertOk()->assertJsonPath('status', 200);
        $this->postJson('/openapi/cart/promo', [], $this->authorization())->assertOk()->assertJsonPath('status', 400)
            ->assertJsonPath('msg', 'Promo code is require');
    }

    public function test_cart_clear_hook_uses_the_actual_quantity_field(): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 2]]])]);
        $plugins = $this->mock(PluginManager::class);
        $plugins->shouldReceive('hook')->with('user_action_log', null)->andReturn([]);
        $plugins->shouldReceive('hook')->once()
            ->with('shopping_cart_clear', ['data' => [['pid' => 11, 'billingcycle' => 'monthly', 'num' => 2]]])->andReturn([]);
        $this->deleteJson('/openapi/cart/clear', [], $this->authorization())->assertOk()->assertJsonPath('status', 200);
        $this->assertSame('', DB::table('cart_session')->where('uid', 7)->value('cart_data'));
    }

    public function test_invalid_cart_positions_do_not_fall_back_to_modifying_or_removing_the_first_line(): void
    {
        $cart = json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 1]]]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => $cart]);
        foreach (['invalid', '-1'] as $position) {
            $this->putJson('/openapi/cart/products/'.$position.'/qty', ['qty' => 2], $this->authorization())
                ->assertOk()->assertJsonPath('status', 400);
            $this->deleteJson('/openapi/cart/products/'.$position, [], $this->authorization())
                ->assertOk()->assertJsonPath('status', 400);
            $this->assertSame($cart, DB::table('cart_session')->where('uid', 7)->value('cart_data'));
        }
    }

    private function mockSupplier(string $path, array $response, int $timeout, int $times = 1): void
    {
        $this->supplier->shouldReceive('request')->times($times)
            ->with('https://supplier.example.invalid/'.$path, ['pid' => 27], $timeout, 'GET', ['Authorization: Bearer synthetic-supplier-token'])
            ->andReturn($response);
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Cart fixture'])];
    }
}
