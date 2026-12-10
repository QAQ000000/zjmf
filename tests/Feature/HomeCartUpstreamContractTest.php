<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\ViewCartController;
use App\Http\Controllers\Home\PayController;
use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class HomeCartUpstreamContractTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'user', 'customfields', 'customfieldsvalues',
            'product_groups', 'product_first_groups', 'certifi_person', 'certifi_company',
            'nav_group', 'nav_group_user',
            'plugin', 'hook', 'hook_plugin', 'activity_log', 'activity_log_home', 'admin_log',
            'affiliates', 'api_resource_log', 'api_user_product', 'products', 'pricing',
            'invoices', 'invoice_items', 'orders', 'cart_session', 'host', 'user_product_bates', 'user_products',
            'product_config_links', 'product_config_groups', 'product_config_options', 'product_config_options_sub',
            'product_config_options_links', 'host_config_options', 'server_groups', 'servers', 'zjmf_finance_api',
        ]);
        DB::statement('CREATE TABLE options (option_name TEXT, option_value TEXT)');
        (require database_path('migrations/2026_11_28_000009_create_paid_invoice_dispatches_table.php'))->up();
        foreach ([
            'cookie_clientarea_nmae' => 'upstream-contract-fixture', 'domain' => 'http://localhost',
            'order_page_style' => 'qrccart', 'allow_login_email' => '1', 'allow_login_phone' => '0',
            'sale_setting' => '0', 'shd_allow_email_send_queue' => '1',
        ] as $key => $value) {
            updateConfiguration($key, $value);
        }
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'suffix' => '元', 'default' => 1, 'rate' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Fixture buyer', 'status' => 1, 'currency' => 1]);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Fixture upstream product', 'type' => 'other', 'clientscount' => 1,
            'host' => '{"show":0}', 'password' => '{"show":0}',
            'pay_type' => '{"pay_type":"recurring","pay_monthly_cycle":1,"pay_ontrial_num":1}',
        ]);
        $price = ['type' => 'product', 'relid' => 11, 'currency' => 1];
        foreach (config('price_type') as [$amount, $setup]) {
            $price[$amount] = -1;
            $price[$setup] = 0;
        }
        DB::table('pricing')->insert(array_replace($price, ['monthly' => '12.25', 'msetupfee' => '1.30']));
        Queue::fake();
        $this->withHeader('Authorization', 'JWT '.createJwt(['id' => 7, 'username' => 'Fixture buyer']));
        $this->withoutExceptionHandling();
    }

    public function test_minimal_home_add_keeps_the_default_quantity_and_real_price(): void
    {
        $this->postJson('/cart/add_to_shop', ['pid' => 11])->assertOk()->assertJsonPath('status', 200);
        $line = $this->cart()['products'][0];
        $this->assertSame(1, $line['qty']);
        $this->assertSame('monthly', $line['billingcycle']);
        $this->assertSame(0, $line['hostid']);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
        $this->assertDatabaseHas('pricing', ['relid' => 11, 'monthly' => '12.25', 'msetupfee' => '1.30']);
    }

    public function test_missing_or_stale_positions_cannot_modify_the_first_cart_product(): void
    {
        $this->seedCart();
        $original = DB::table('cart_session')->value('cart_data');
        $this->postJson('/cart/modify_product_qty', ['qty' => 2])->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/cart/edit_to_shop_page')->assertOk()->assertJsonPath('status', 400);
        $this->getJson('/cart/edit_to_shop_page?i=99')->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/cart/edit_to_shop', ['i' => 99, 'billingcycle' => 'monthly'])->assertOk()->assertJsonPath('status', 400);
        $this->postJson('/cart/remove_product', [])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame($original, DB::table('cart_session')->value('cart_data'));
    }

    public function test_checkout_mutations_return_json_and_keep_the_remaining_cart_positions_current(): void
    {
        DB::table('products')->where('id', 11)->update(['allow_qty' => 1]);
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [
            ['pid' => 11, 'qty' => 1, 'billingcycle' => 'monthly'],
            ['pid' => 11, 'qty' => 2, 'billingcycle' => 'monthly'],
        ]])]);

        $this->postJson('/cart/modify_product_qty', ['i' => 0, 'qty' => 3])
            ->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Location')->assertJsonPath('status', 200);
        $this->assertSame(3, $this->cart()['products'][0]['qty']);

        $this->postJson('/cart/remove_product', ['i' => 0])
            ->assertOk()->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('Location')->assertJsonPath('status', 200);
        $this->assertSame([0], array_keys($this->cart()['products']));
        $this->assertSame(2, $this->cart()['products'][0]['qty']);

        $this->postJson('/cart/remove_product', ['i' => [0]])
            ->assertOk()->assertJsonPath('status', 200);
        $this->assertSame([], (new \App\Services\Logic\Shop(7))->getShoppingCart());
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
    }

    public static function quantityLimits(): iterable
    {
        yield 'local stock' => [['stock_control' => 1, 'qty' => 2], 406];
        yield 'synced stock' => [['api_type' => 'zjmf_api', 'upstream_stock_control' => 1, 'upstream_qty' => 2], 400];
    }

    #[DataProvider('quantityLimits')]
    public function test_quantity_cannot_exceed_stock_when_adding_or_updating(array $stock, int $addStatus): void
    {
        DB::table('products')->where('id', 11)->update($stock + ['allow_qty' => 1]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->seedCart();
        $original = $this->cart();
        $this->postJson('/cart/modify_product_qty', ['i' => 0, 'qty' => 3])
            ->assertOk()->assertJsonPath('msg', '产品库存数量不足');
        $this->postJson('/cart/edit_to_shop', ['i' => 0, 'billingcycle' => 'monthly', 'qty' => 3])
            ->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '产品库存数量不足');
        $this->postJson('/cart/add_to_shop', ['pid' => 11, 'billingcycle' => 'monthly', 'qty' => 3])
            ->assertOk()->assertJsonPath('status', $addStatus);
        $this->assertSame($original, $this->cart());

        $this->postJson('/cart/modify_product_qty', ['i' => 0, 'qty' => 2])
            ->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cart_products.0.available_stock', 2);
        $this->assertSame(2, $this->cart()['products'][0]['qty']);
    }

    public function test_legacy_minimal_cart_line_has_safe_edit_page_defaults(): void
    {
        $this->seedCart();
        $this->getJson('/cart/edit_to_shop_page?i=0')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('qty', 1)->assertJsonPath('config_options', [])->assertJsonPath('hostid', 0);
    }

    public function test_configuration_display_handles_missing_config_and_plain_labels(): void
    {
        $controller = new \App\Http\Controllers\Home\CartController();
        $currency = ['id' => 1];
        $this->assertSame([], $controller->getProductDetail([$currency, 11, []]));
        DB::table('product_config_options')->insert(['id' => 21, 'gid' => 1, 'option_type' => 1, 'option_name' => 'Memory']);
        DB::table('product_config_options_sub')->insert(['id' => 31, 'config_id' => 21, 'option_name' => '8 GB']);
        $input = [$currency, 11, ['configoptions' => [21 => 31]]];
        $this->assertSame([['option_type' => 1, 'name' => 'Memory', 'sub_name' => '8 GB']], $controller->getProductDetail($input));
        DB::table('product_config_options_sub')->where('id', 31)->delete();
        $this->assertSame([], $controller->getProductDetail($input));
    }

    public static function inventorySnapshots(): iterable
    {
        yield 'unlimited' => [0, 0, 200];
        yield 'in stock' => [1, 3, 200];
        yield 'sold out' => [1, 0, 400];
    }

    public function test_catalogue_projects_the_synced_stock_and_respects_the_local_limit(): void
    {
        DB::table('product_first_groups')->insert(['id' => 2, 'name' => 'Servers']);
        DB::table('product_groups')->insert(['id' => 3, 'gid' => 2, 'name' => 'Shared']);
        DB::table('products')->where('id', 11)->update([
            'gid' => 3, 'api_type' => 'zjmf_api', 'upstream_stock_control' => 1, 'upstream_qty' => 117,
        ]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson('/cart/index?gid=3')->assertOk()->assertJsonPath('products.0.available_stock', 117);
        DB::table('products')->where('id', 11)->update(['stock_control' => 1, 'qty' => 0]);
        $this->getJson('/cart/index?gid=3')->assertOk()->assertJsonPath('products.0.available_stock', 0);
    }

    #[DataProvider('inventorySnapshots')]
    public function test_home_add_uses_the_synced_inventory(int $controlled, int $qty, int $status): void
    {
        $this->upstream();
        DB::table('products')->where('id', 11)->update([
            'upstream_stock_control' => $controlled, 'upstream_qty' => $qty,
        ]);
        $this->postJson('/cart/add_to_shop', ['pid' => 11, 'billingcycle' => 'monthly', 'is_api' => 1])
            ->assertOk()->assertJsonPath('status', $status);
        $this->assertCount($status === 200 ? 1 : 0, $this->cart()['products'] ?? []);
        $this->assertDatabaseEmpty('orders');
        $this->assertDatabaseEmpty('invoices');
    }

    public static function webQuotaResponses(): iterable
    {
        yield 'legal empty override' => [['status' => 200, 'data' => ['product' => []]], false];
        yield 'ordinary payment without optional field' => [['status' => 200, 'data' => ['product' => []]], false, null];
        yield 'balance payment' => [['status' => 200, 'data' => ['product' => []]], false, 'credit'];
        yield 'credit limit payment' => [['status' => 200, 'data' => ['product' => []]], false, 'credit_limit'];
        yield 'invalid quota' => [['status' => 200, 'data' => ['product' => ['ontrial' => 1]]], true];
        yield 'sold out after adding to cart' => [['status' => 200, 'data' => ['product' => []]], true, '', true];
        yield 'two lines exceed combined stock' => [['status' => 200, 'data' => ['product' => []]], true, '', true, true];
    }

    #[DataProvider('webQuotaResponses')]
    public function test_real_web_checkout_reaches_settlement_and_preserves_failure_atomicity(
        array $response, bool $failed, ?string $payment = '', bool $shortage = false, bool $twoLines = false,
    ): void
    {
        $this->upstream($response);
        $this->seedCart();
        if ($shortage) {
            DB::table('products')->where('id', 11)->update(['upstream_stock_control' => 1, 'upstream_qty' => $twoLines ? 1 : 0]);
        }
        if ($twoLines) {
            DB::table('products')->where('id', 11)->update(['clientscount' => 0]);
            $cart = $this->cart();
            $cart['products'][] = $cart['products'][0];
            DB::table('cart_session')->where('uid', 7)->update(['cart_data' => json_encode($cart, JSON_THROW_ON_ERROR)]);
        }
        $original = DB::table('cart_session')->value('cart_data');
        $page = new class extends ViewCartController {
            public function __construct() { $this->ViewModel = new \app\home\model\ViewModel(); }
            public function view($template, $data = [], $config = []) { return compact('template', 'data'); }
        };
        $this->app->instance(ViewCartController::class, $page);
        $pay = $this->mock(PayController::class);
        foreach (['credit' => 'applyCredit', 'credit_limit' => 'applyCreditLimit'] as $mode => $method) {
            if (!$failed && $payment === $mode) {
                $pay->shouldReceive($method)->once()->withArgs(function ($request) use ($mode): bool {
                    $invoice = DB::table('invoices')->sole();
                    $this->assertSame((int) $invoice->id, (int) $request->invoiceid);
                    $this->assertSame($mode === 'credit' ? 1 : 0, $request->use_credit);
                    $this->assertSame($mode === 'credit_limit' ? 1 : 0, $request->use_credit_limit);
                    return true;
                })->andReturn(['status' => 1001]);
            } else {
                $pay->shouldNotReceive($method);
            }
        }
        $input = ['action' => 'viewcart', 'statuscart' => 'checkout', 'terms' => 1, 'pos' => $twoLines ? [0, 1] : [0]];
        if ($payment !== null) {
            $input['paymt'] = $payment;
        }
        $result = $this->post('/cart', $input);
        if ($failed) {
            $result->assertOk()->assertJsonPath('template', 'viewcart')
                ->assertJsonPath('data.ErrorMsg', $shortage
                    ? lang('CART_SETTLE_PRO_STOCK_CONTROL', ['Fixture upstream product'])
                    : '上游购买限制响应异常，请稍后重试');
            $this->assertSame($original, DB::table('cart_session')->value('cart_data'));
            $this->assertDatabaseEmpty('orders');
            $this->assertDatabaseEmpty('invoices');
            $this->assertDatabaseEmpty('host');
        } else {
            $this->assertSame(302, $result->status(), $result->getContent());
            $invoice = DB::table('invoices')->sole();
            $result->assertRedirect('http://localhost/viewbilling?id='.$invoice->id.'&wakeup=1');
            $this->assertEquals('13.55', $invoice->total);
            $this->assertDatabaseCount('orders', 1);
            $this->assertDatabaseCount('invoices', 1);
            $this->assertDatabaseCount('host', 1);
            $this->assertSame('Unpaid', $invoice->status);
            $this->assertSame(['products' => []], $this->cart());
        }
    }

    private function upstream(?array $quota = null): void
    {
        DB::table('products')->where('id', 11)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_pid' => 51]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://fixture-upstream.example.invalid']);
        Cache::put('zjmf_finance_jwt_1', 'synthetic-web-quota-token', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->andReturnUsing(
            static fn ($url) => match (true) {
                str_ends_with($url, '/cart/ontrialmax') => $quota ?? ['status' => 200, 'data' => ['product' => []]],
                default => throw new \LogicException('Unexpected upstream request'),
            }
        );
    }

    private function seedCart(): void
    {
        DB::table('cart_session')->insert(['uid' => 7, 'cart_data' => json_encode(['products' => [['pid' => 11, 'billingcycle' => 'monthly']]])]);
    }

    private function cart(): array
    {
        return json_decode(DB::table('cart_session')->where('uid', 7)->value('cart_data') ?? '{}', true);
    }
}
