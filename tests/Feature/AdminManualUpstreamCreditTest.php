<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ZjmfFinanceApiController;
use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminManualUpstreamCreditTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'Run scripts/test-mysql57.sh.');
        $this->assertIsolatedTestDatabase();
        DB::connection()->setTablePrefix('shd_');
        $this->createProductEditTables(['configuration', 'user', 'zjmf_finance_api']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $controller = (new \ReflectionClass(ZjmfFinanceApiController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $this->app->instance(ZjmfFinanceApiController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_manual_supplier_without_remote_credentials_has_no_remote_balance_or_transport(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 11, 'name' => 'Manual supplier', 'type' => 'manual']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->getJson('/admin/zjmf_finance_api/upstreamcredit?id=11')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.credit', '')
            ->assertJsonPath('data.currency.prefix', '');
    }

    public function test_remote_supplier_still_reads_its_credit_with_the_existing_get_contract(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 12, 'name' => 'Remote supplier', 'type' => 'zjmf_api',
            'hostname' => 'https://upstream.example.test', 'username' => 'fixture', 'password' => '']);
        Cache::put('zjmf_finance_jwt_12', 'fixture-token', 60);
        $data = ['credit' => '13.55', 'currency' => ['prefix' => '¥', 'suffix' => '元']];
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://upstream.example.test/cart/credit', [], 30, 'GET', ['Authorization: Bearer fixture-token'])
            ->andReturn(['status' => 200, 'data' => $data]);

        $this->getJson('/admin/zjmf_finance_api/upstreamcredit?id=12')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data', $data);
    }

    public function test_remote_failure_and_unknown_account_keep_the_existing_business_failure(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 12, 'name' => 'Remote supplier', 'type' => 'zjmf_api',
            'hostname' => 'https://upstream.example.test', 'username' => 'fixture', 'password' => '']);
        Cache::put('zjmf_finance_jwt_12', 'fixture-token', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturn(['status' => 400, 'msg' => 'Supplier unavailable']);

        foreach (['12', '999', ''] as $id) {
            $this->getJson('/admin/zjmf_finance_api/upstreamcredit?id='.$id)->assertOk()
                ->assertJsonPath('status', 400)->assertJsonPath('msg', '接口请求失败');
        }
    }
}
