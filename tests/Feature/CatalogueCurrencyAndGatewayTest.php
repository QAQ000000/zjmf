<?php

namespace Tests\Feature;

use App\Http\Controllers\Home\CartController;
use App\Services\Theme\ProductCatalogueViewData;
use Firebase\JWT\JWT;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class CatalogueCurrencyAndGatewayTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
        $tables = ['configuration', 'clients', 'currencies', 'invoices', 'plugin', 'hook', 'hook_plugin'];
        $this->createProductEditTables($tables);
        Schema::table('currencies', fn (Blueprint $table) => $table->string('display_note')->default(''));
        foreach ($tables as $table) {
            Schema::rename($table, 'shd_'.$table);
        }
        DB::connection()->setTablePrefix('shd_');
        DB::table('configuration')->insert([
            ['setting' => 'cookie_clientarea_nmae', 'value' => 'catalogue-currency-fixture'],
            ['setting' => 'credit_limit', 'value' => '1'],
        ]);
        foreach ([1 => 'CNY', 2 => 'USD'] as $id => $code) {
            DB::table('currencies')->insert([
                'id' => $id, 'code' => $code, 'prefix' => '&quot;', 'suffix' => '&lt;amount&gt;',
                'default' => $id === 1 ? 1 : 0, 'display_note' => 'Buyer &amp; seller',
            ]);
        }
        foreach ([7 => 2, 8 => 1, 9 => 0, 10 => 999] as $id => $currency) {
            DB::table('clients')->insert([
                'id' => $id, 'currency' => $currency, 'status' => 1,
                'credit' => $id === 7 ? '12.34' : '999.99',
                'credit_limit' => '100.00', 'is_open_credit_limit' => 1,
            ]);
        }
        $this->withoutExceptionHandling();
    }

    public static function currencySelections(): array
    {
        return [
            'explicit overrides customer' => [1, 7, 1, ''],
            'numeric prefix keeps integer coercion' => ['1legacy', 7, 1, ''],
            'empty uses customer' => ['', 7, 2, ''],
            'false uses customer' => [false, 7, 2, ''],
            'null uses customer' => [null, 7, 2, ''],
            'zero uses customer' => [0, 7, 2, ''],
            'zero string uses customer' => ['0', 7, 2, ''],
            'guest uses default' => ['', 0, 1, ''],
            'unassigned customer uses default' => ['', 9, 1, ''],
            'deleted explicit does not fall back' => [999, 7, null, ''],
            'deleted customer currency does not fall back' => ['', 10, null, ''],
            'missing default stays empty' => ['', 9, null, 'default'],
            'empty currency table stays empty' => ['', 7, null, 'all'],
        ];
    }

    #[DataProvider('currencySelections')]
    public function test_cart_and_theme_keep_currency_priority_decoding_and_extension_fields(
        mixed $currencyId, int $uid, ?int $expectedId, string $remove,
    ): void {
        if ($remove === 'default') {
            DB::table('currencies')->update(['default' => 0]);
        } elseif ($remove === 'all') {
            DB::table('currencies')->delete();
        }

        foreach ([new CartController(), new ProductCatalogueViewData()] as $entry) {
            $currency = $entry->currencyPriority($currencyId, $uid);
            if ($expectedId === null) {
                $this->assertSame([], $currency);
                continue;
            }
            $this->assertSame($expectedId, $currency['id']);
            $this->assertSame($expectedId === 1 ? 'CNY' : 'USD', $currency['code']);
            $this->assertSame('"', $currency['prefix']);
            $this->assertSame('<amount>', $currency['suffix']);
            $this->assertSame('Buyer & seller', $currency['display_note']);
            foreach (['format', 'rate', 'default'] as $hidden) {
                $this->assertArrayNotHasKey($hidden, $currency);
            }
        }
    }

    public function test_currency_reads_share_cache_and_observe_currency_and_customer_updates(): void
    {
        request()->attributes->set('uid', 7);
        $cart = new CartController();
        $theme = new ProductCatalogueViewData();
        $this->assertSame(2, $cart->currencyPriority('', 7)['id']);

        DB::enableQueryLog();
        try {
            $this->assertSame(2, $theme->currencyPriority(2, 7)['id']);
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        DB::table('currencies')->where('id', 2)->update(['prefix' => '&lt;updated&gt;']);
        $this->assertSame('<updated>', $theme->currencyPriority('', 7)['prefix']);
        DB::table('clients')->where('id', 7)->update(['currency' => 1]);
        $this->assertSame(1, $cart->currencyPriority('', 7)['id']);
    }

    public static function creditScenarios(): array
    {
        return [
            'paid and unpaid credit invoices' => ['50.35', '20.40', 1, 70.75, 29.25],
            'empty aggregates' => ['0', '0', 1, 0, 100],
            'credit limit exhausted' => ['120.15', '20.40', 1, 140.55, 0],
            'system disables credit payments' => ['50.35', '20.40', 0, 70.75, 29.25],
        ];
    }

    #[DataProvider('creditScenarios')]
    public function test_gateway_http_response_uses_authenticated_customer_and_preserves_credit_filters(
        string $paid, string $unpaid, int $enabled, float|int $used, float|int $balance,
    ): void {
        DB::table('configuration')->where('setting', 'credit_limit')->update(['value' => (string) $enabled]);
        foreach ([
            ['uid' => 8, 'status' => 'Paid', 'use_credit_limit' => 1],
            ['status' => 'Unpaid', 'type' => 'product'],
            ['status' => 'Paid', 'use_credit_limit' => 1, 'invoice_id' => 99],
            ['status' => 'Paid', 'use_credit_limit' => 1, 'is_delete' => 1],
            ['status' => 'Paid', 'use_credit_limit' => 0],
            ['status' => 'Unpaid', 'type' => 'credit_limit', 'is_delete' => 1],
        ] as $excluded) {
            DB::table('invoices')->insert($excluded + ['uid' => 7, 'total' => '50000.00']);
        }
        if ($paid !== '0') {
            DB::table('invoices')->insert(['uid' => 7, 'status' => 'Paid', 'use_credit_limit' => 1, 'total' => $paid]);
        }
        if ($unpaid !== '0') {
            DB::table('invoices')->insert(['uid' => 7, 'status' => 'Unpaid', 'type' => 'credit_limit', 'total' => $unpaid]);
        }
        DB::table('plugin')->insert(['name' => 'DisabledFixture', 'module' => 'gateways', 'status' => 0]);
        config(['zjmf.jwt_key' => str_repeat('gateway-fixture', 4)]);
        $token = JWT::encode([
            'userinfo' => ['id' => 7, 'username' => 'gateway-fixture'],
            'nbf' => time() - 10, 'exp' => time() + 600, 'ip' => '127.0.0.1',
        ], config('zjmf.jwt_key'), 'HS256');
        Cache::put('client_user_login_token_'.$token, 7);

        DB::enableQueryLog();
        try {
            $response = $this->withHeader('Authorization', 'JWT '.$token)
                ->getJson('/cartgateway?uid=8')->assertOk()->assertJsonPath('status', 200)
                ->assertJsonPath('data.gateways', [])->assertJsonPath('data.client.currency', 2)
                ->assertJsonPath('data.client.is_open_credit_limit', $enabled);
            $this->assertEquals(12.34, $response->json('data.client.credit'));
            $this->assertEquals((float) $paid, $response->json('data.client.amount_to_be_settled'));
            $this->assertEquals($used, $response->json('data.client.credit_limit_used'));
            $this->assertEquals($balance, $response->json('data.client.credit_limit_balance'));
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
            }
        } finally {
            DB::disableQueryLog();
        }
    }
}
