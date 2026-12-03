<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AgentController;
use App\Services\Http\LegacyHttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

final class AdminResourcePoolEmptyAccountTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'zjmf_finance_api']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $controller = (new \ReflectionClass(AgentController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $this->app->instance(AgentController::class, $controller);
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();
    }

    public static function resourceActions(): array
    {
        $routes = [];
        foreach (['products', 'ordersearchpage', 'order', 'renew', 'afterSaleDetail', 'refundDetail', 'host',
            'inspectionlists', 'inspectionip', 'inspectiondetail', 'baseinfo', 'agentLogs', 'consumption',
            'income', 'hostlists', 'tickets', 'runmaplists'] as $path) {
            $routes['GET '.$path] = ['GET', '/admin/agent/'.$path];
        }
        foreach (['resourceinspection', 'refund', 'aftersale', 'unaftersale', 'evaluation', 'linktoresource'] as $path) {
            $routes['POST '.$path] = ['POST', '/admin/agent/'.$path];
        }

        return $routes;
    }

    #[DataProvider('resourceActions')]
    public function test_resource_actions_reject_missing_inactive_or_mismatched_accounts_before_queries_or_transmission(string $method, string $uri): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->withSession(['ADMIN_ID' => 1]);
        foreach (['', 'https://pool.example.test'] as $url) {
            config(['zjmf.resource_pool_url' => $url]);
            $this->json($method, $uri)->assertOk()->assertJsonPath('status', 400)
                ->assertJsonPath('msg', '请配置有效的 HTTPS 资源池地址并重新保存账号');
        }
        foreach ([['is_resource' => 1, 'is_using' => 0, 'hostname' => 'https://pool.example.test'],
            ['is_resource' => 1, 'is_using' => 1, 'hostname' => 'https://other.example.test']] as $account) {
            DB::table('zjmf_finance_api')->delete();
            DB::table('zjmf_finance_api')->insert($account);
            $this->json($method, $uri)->assertOk()->assertJsonPath('status', 400);
        }
        Http::assertNothingSent();
    }

    public function test_resource_actions_still_require_an_authenticated_admin(): void
    {
        config(['zjmf.resource_pool_url' => '']);
        foreach (['/admin/agent/products', '/admin/agent/baseinfo', '/admin/agent/host'] as $uri) {
            $this->getJson($uri.'?admin_id=1')->assertOk()->assertJsonPath('status', 405);
        }
    }

    public function test_resource_settings_can_still_open_before_an_account_has_been_saved(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/resourceinfo')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.info', []);
    }

    public function test_valid_account_reaches_upstream_and_preserves_its_business_response(): void
    {
        $this->validAccount();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with('https://pool.example.test/resource/afterSaleDetail', [], 30, 'GET', ['Authorization: Bearer fixture-token'])
            ->andReturn(['status' => 400, 'msg' => 'No matching after-sale record']);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/afterSaleDetail')->assertOk()
            ->assertJsonPath('status', 400)->assertJsonPath('msg', 'No matching after-sale record');
    }

    public function test_resource_task_list_accepts_empty_filters_after_a_valid_account_is_configured(): void
    {
        $this->validAccount();
        $this->createProductEditTables(['run_maping', 'host', 'products']);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/runmaplists')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.list', [])->assertJsonPath('data.count', 0);
    }

    #[DataProvider('optionalAttachmentActions')]
    public function test_successful_requests_without_optional_attachments_have_no_cleanup_warnings(string $action): void
    {
        $this->validAccount();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn(['status' => 200]);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/agent/'.$action)->assertOk()
            ->assertJsonPath('status', 200);
    }

    public static function optionalAttachmentActions(): array
    {
        return [['aftersale'], ['evaluation']];
    }

    public function test_upload_without_any_file_returns_a_business_error(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/agent/upload')->assertOk()->assertJsonPath('status', 400);
    }

    public function test_host_and_renewal_rows_keep_their_local_backfill_in_the_actual_response(): void
    {
        $this->listingFixtures();
        DB::table('host')->insert([
            'id' => 11, 'uid' => 7, 'dcimid' => 41, 'productid' => 21, 'amount' => '12.34', 'firstpaymentamount' => '13.56',
        ]);
        DB::table('invoices')->insert(['id' => 71, 'uid' => 7, 'status' => 'Unpaid']);
        DB::table('invoice_items')->insert(['id' => 81, 'invoice_id' => 71, 'rel_id' => 11]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->twice()->andReturn([
            'status' => 200, 'data' => ['rows' => [[
                'id' => 41, 'hostid' => 41, 'amount' => '9.12', 'current_rate' => '1.00', 'prefix' => '$', 'suffix' => 'USD',
            ]], 'count' => 1],
        ]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/host')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.rows.0.local_hostid', 11)->assertJsonPath('data.rows.0.local_uid', 7)
            ->assertJsonPath('data.rows.0.amount', '￥12.34元')->assertJsonPath('data.rows.0.firstpaymentamount', '￥13.56元');
        $this->getJson('/admin/agent/renew')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.rows.0.local_id', 71)->assertJsonPath('data.rows.0.local_uid', 7)
            ->assertJsonPath('data.rows.0.amount', '￥9.12元')->assertJsonPath('data.rows.0.local_profit', '￥3.22元');
    }

    public function test_remote_hosts_without_a_local_mapping_return_empty_local_keys_without_warnings(): void
    {
        $this->listingFixtures();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn([
            'status' => 200, 'data' => ['rows' => [['id' => 999]], 'count' => 1],
        ]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/host')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.rows.0.local_hostid', 0)->assertJsonPath('data.rows.0.local_uid', 0)
            ->assertJsonPath('data.rows.0.amount', '￥0.00元');
    }

    public function test_nullable_upstream_host_rows_are_an_empty_list(): void
    {
        $this->listingFixtures();
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->andReturn(['status' => 200, 'data' => ['rows' => null, 'count' => 0]]);

        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/agent/host')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.rows', [])->assertJsonPath('data.count', 0);
    }

    private function listingFixtures(): void
    {
        $this->validAccount();
        $this->createProductEditTables(['currencies', 'host', 'products', 'plugin', 'clients', 'invoices', 'invoice_items']);
        DB::table('currencies')->insert(['id' => 1, 'default' => 1, 'prefix' => '￥', 'suffix' => '元']);
        DB::table('products')->insert(['id' => 21, 'name' => 'Mapped product', 'zjmf_api_id' => 6]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Mapped client']);
    }

    private function validAccount(): void
    {
        config(['zjmf.resource_pool_url' => 'https://pool.example.test']);
        DB::table('zjmf_finance_api')->insert([
            'id' => 6, 'is_resource' => 1, 'is_using' => 1, 'hostname' => 'https://pool.example.test',
            'username' => 'fixture-agent', 'password' => aesPasswordEncode('fixture-secret'),
        ]);
        Cache::put('zjmf_finance_jwt_6', 'fixture-token');
    }
}
