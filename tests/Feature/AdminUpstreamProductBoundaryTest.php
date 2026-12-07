<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminUpstreamProductBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'user_token', 'zjmf_finance_api', 'currencies']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time(), 'last_act_time' => time()]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1]);
        config(['zjmf.resource_pool_url' => 'https://resource.example.test', 'app.getRateUrl.json' => '', 'getRateUrl.json' => '']);
        $this->withoutExceptionHandling();
    }

    public function test_optional_resource_lookup_with_no_supplier_returns_an_empty_catalog_without_http(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->asAdmin()->getJson('/admin/get_upstream_products')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', [])->assertJsonPath('currency', 'CNY')->assertJsonPath('upstream_currency', '')
            ->assertJsonPath('rate', 1)->assertJsonPath('product_type', config('product_type'));
        $this->assertDatabaseCount('zjmf_finance_api', 0);
    }

    public static function invalidIds(): iterable
    {
        foreach (['', '0', '-1', 'abc', '7.5', '7e0', '7tail', '999'] as $id) {
            yield 'id='.$id => [['id' => $id]];
        }
        yield 'array id' => [['id' => ['7']]];
    }

    #[DataProvider('invalidIds')]
    public function test_explicit_invalid_supplier_ids_are_business_refusals_without_http(array $query): void
    {
        $this->seedSupplier(7);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->asAdmin()->getJson('/admin/get_upstream_products?'.http_build_query($query))
            ->assertOk()->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $this->assertDatabaseCount('zjmf_finance_api', 1);
    }

    public function test_explicit_supplier_preserves_catalog_prices_currency_and_remote_request(): void
    {
        $this->seedSupplier(7);
        $this->fakeSupplier('https://supplier.example.test/zjmf_api_login', 'https://supplier.example.test/cart/all');
        $this->asAdmin()->getJson('/admin/get_upstream_products?id=7')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.id', 41)->assertJsonPath('data.0.price', '20.66')
            ->assertJsonPath('currency', 'CNY')->assertJsonPath('upstream_currency', 'CNY')->assertJsonPath('rate', 1);
    }

    public function test_missing_id_keeps_selecting_the_latest_resource_supplier(): void
    {
        $this->seedSupplier(7, true);
        $this->seedSupplier(9, true);
        $this->fakeSupplier('https://resource.example.test/resource_login', 'https://resource.example.test/resource/products');
        $this->asAdmin()->getJson('/admin/get_upstream_products')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.0.price', '20.66');
        $this->assertNotEmpty(\Illuminate\Support\Facades\Cache::get('zjmf_finance_jwt_9'));
        $this->assertNull(\Illuminate\Support\Facades\Cache::get('zjmf_finance_jwt_7'));
    }

    public function test_supplier_catalog_still_requires_an_admin_session(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson('/admin/get_upstream_products?id=7&admin_id=1')->assertOk()->assertJsonPath('status', 405);
    }

    private function seedSupplier(int $id, bool $resource = false): void
    {
        DB::table('zjmf_finance_api')->insert([
            'id' => $id, 'name' => 'Fixture', 'type' => 'zjmf_api', 'is_resource' => (int) $resource,
            'hostname' => $resource ? 'https://resource.example.test' : 'https://supplier.example.test', 'username' => 'fixture',
        ]);
    }

    private function fakeSupplier(string $login, string $catalog): void
    {
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->with($login, \Mockery::type('array'), 30, 'POST', [])->andReturn(['status' => 200, 'jwt' => 'fixture-token']);
        $http->shouldReceive('request')->once()->with($catalog, [], 30, 'GET', ['Authorization: Bearer fixture-token'])->andReturn([
            'status' => 200, 'data' => ['currency' => 'CNY', 'products' => [['id' => 41, 'price' => '20.66']]],
        ]);
    }

    private function asAdmin(): static
    {
        return $this->withSession(['ADMIN_ID' => 1, 'AUTH_ROLE_IDS_1' => [1]]);
    }
}
