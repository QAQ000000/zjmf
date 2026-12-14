<?php

namespace Tests\Feature;

use App\Services\AgentIntegration\Business\AgentCatalogPrices;
use App\Services\Logic\Cart;
use App\Services\Orders\AdminOrderQuote;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class PurchaseQuoteConsistencyTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables([
            'configuration', 'clients', 'currencies', 'products', 'pricing', 'user_products', 'user_product_bates',
            'product_config_links', 'product_config_options', 'product_config_options_sub', 'orders', 'invoices', 'cart_session', 'user',
        ]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'purchase-quote-fixture']);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1],
            ['id' => 2, 'code' => 'USD', 'prefix' => '$', 'default' => 0],
        ]);
    }

    public static function supplierPriceBoundaries(): iterable
    {
        yield 'split remainder' => ['0.03', '0.03', '0.01', '0.02', '0.03'];
        yield 'negative setup' => ['0.03', '-0.01', '0.01', '0.00', '0.01'];
        yield 'zero price' => ['0.00', '0.00', '0.00', '0.00', '0.00'];
        yield 'disabled cycle' => ['-1.00', '0.00', '-1.00', '0.00', null];
        yield 'missing setup' => ['0.03', null, '0.01', '0.00', null];
    }

    #[DataProvider('supplierPriceBoundaries')]
    public function test_supplier_base_price_agrees_across_purchase_quotes(
        string $monthly, ?string $setup, string $cyclePrice, string $setupPrice, ?string $total
    ): void {
        if ($setup === null) {
            Schema::table('pricing', fn (Blueprint $table) => $table->decimal('msetupfee', 10, 2)->nullable()->change());
        }
        DB::table('clients')->insert(['id' => 7, 'currency' => 2, 'status' => 1, 'username' => 'Pricing Client']);
        DB::table('products')->insert([
            'id' => 11, 'name' => 'Supplier pricing fixture', 'pay_type' => '{"pay_type":"recurring"}',
            'api_type' => 'zjmf_api', 'upstream_version' => 1, 'upstream_price_type' => 'percent', 'upstream_price_value' => 50,
        ]);
        DB::table('pricing')->insert([
            ['type' => 'product', 'relid' => 11, 'currency' => 1, 'monthly' => '15.00', 'msetupfee' => '3.00'],
            ['type' => 'product', 'relid' => 11, 'currency' => 2, 'monthly' => $monthly, 'msetupfee' => $setup],
        ]);
        $this->authenticateCustomer();

        $product = (array) DB::table('products')->find(11);
        $agent = app(AgentCatalogPrices::class)->read($product);
        $agentCycle = array_column(array_column($agent, 'cycles', 'currency_id')[2], null, 'cycle')['monthly'];
        $this->assertSame(['cycle' => 'monthly', 'amount' => $cyclePrice, 'setup_fee' => $setupPrice], $agentCycle);

        $input = ['pid' => 11, 'product_id' => 11, 'billingcycle' => 'monthly', 'qty' => 1];
        $home = $this->postJson('/cart/get_total', $input)->assertOk()->assertJsonPath('status', $total === null ? 400 : 200);
        $api = $this->postJson('/openapi/products/total', $input)->assertOk()->assertJsonPath('status', $total === null ? 400 : 200);
        if ($total !== null) {
            $home->assertJsonPath('products.signal_price', $cyclePrice)->assertJsonPath('products.signal_setupfee', $setupPrice)
                ->assertJsonPath('products.total', $total);
            $this->assertEquals((float) $total, $api->json('data.total'));
        }

        $cart = new Cart();
        $shopCycles = array_column($cart->getProductCycle(11, 2)['cycle'], null, 'billingcycle');
        $adminCycles = array_column($cart->getProductPricing(11, 2)['child'][2] ?? [], null, 'billingcycle');
        $this->assertSame($total !== null, isset($shopCycles['monthly']));
        $this->assertSame($monthly !== '-1.00', isset($adminCycles['monthly']));
        if ($total !== null) {
            $this->assertEquals($monthly, $shopCycles['monthly']['product_price']);
            $this->assertEquals(max(0, (float) $setup), $shopCycles['monthly']['setup_fee']);
        }
        if ($monthly !== '-1.00') {
            $this->assertEquals($monthly, $adminCycles['monthly']['product_price']);
            $this->assertEquals(max(0, (float) $setup), $adminCycles['monthly']['setup_fee']);
        }

        $admin = $this->adminSupplierQuote();
        if ($monthly === '-1.00') {
            $this->assertSame(400, $admin['status']);
        } else {
            $this->assertSame(200, $admin['status']);
            $this->assertSame($cyclePrice, $admin['products'][0]['product_price']);
            $this->assertSame($setupPrice, $admin['products'][0]['product_setup_fee']);
            $this->assertSame($total ?? '0.01', $admin['total']);
        }

        if ($total === '0.03') {
            $override = $this->adminSupplierQuote(['price_override' => ['0.07'], 'price_override_renew' => ['0.09']]);
            $this->assertSame(200, $override['status']);
            $this->assertSame('0.07', $override['total']);
            $this->assertSame('0.00', $override['products'][0]['product_setup_fee']);
            $this->assertSame('0.09', $override['products'][0]['product_price_total_recurring']);
        }
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('invoices', 0);
    }

    private function adminSupplierQuote(array $overrides = []): array
    {
        return app(AdminOrderQuote::class)->getMultiTotal(
            ['uid' => 7, 'pid' => [11], 'billingcycle' => ['monthly']] + $overrides,
            static fn (int $uid): bool => $uid === 7,
            [],
        )->getData(true);
    }

    private function authenticateCustomer(): void
    {
        config(['zjmf.jwt_key' => str_repeat('purchase-quote-fixture', 3)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'Pricing Client', 'contactid' => 0],
            'nbf' => time() - 10,
            'exp' => time() + 600,
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);
        $this->withHeader('Authorization', 'JWT '.$token);
    }
}
