<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ViewClientsController;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminClientViewDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalGet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $_GET = [];
        $this->createProductEditTables(['user', 'configuration']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
        $this->app->instance(ViewClientsController::class, new class extends ViewClientsController {
            public function __construct() {}

            public function display($data)
            {
                return $data;
            }
        });
    }

    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        parent::tearDown();
    }

    public static function clientPages(): iterable
    {
        foreach ([
            'clientssummary', 'clientsprofile', 'clientsservices', 'clientsinvoices',
            'clientstransactions', 'clientscredit', 'clientssupporttickets', 'clientslog',
            'clientsnoticelog', 'clientsattach', 'clientsaffiliate', 'clientscrm',
            'clientsviewservices', 'clientssupportticketdetail', 'viewinvoices', 'ordersadd',
            'createsupporttickets', 'clientsviewemail',
        ] as $action) {
            yield $action => [$action];
        }
    }

    #[DataProvider('clientPages')]
    public function test_client_views_without_a_target_stop_before_loading_customer_data(string $action): void
    {
        // No action service is bound: a missing customer must take the existing
        // parameter-error branch rather than load a default or unrelated client.
        foreach (['', '?uid=', '?uid=0'] as $query) {
            $this->getJson('/admin/'.$action.$query)->assertOk()
                ->assertExactJson(['errorMsg' => '缺少必须参数']);
        }
    }

    public static function paginatedPages(): iterable
    {
        yield 'client authentication' => [
            'clientsauthentication', 'UserManage', 'cerifyLogList', ['data' => ['list' => [], 'total' => 0]],
        ];
        yield 'resource approval' => [
            'resourcepool', 'UserManage', 'clientList', ['search' => [], 'list' => [], 'total' => 0],
        ];
        yield 'affiliates' => ['affiliates', 'Affiliate', 'index', ['data' => [], 'total' => 0]];
        yield 'customer levels' => [
            'configclientslevel', 'UserLevel', 'getList', ['data' => ['list' => [], 'total' => 0]],
        ];
        yield 'client logs' => [
            'clientslog?uid=7', 'UserManage', 'logRecord', ['log_list' => [], 'data' => ['count' => 0]],
        ];
        yield 'client attachments' => [
            'clientsattach?uid=7', 'Downloads', 'getUserDownList', ['data' => [], 'total' => 0],
        ];
        yield 'client tickets' => [
            'clientssupporttickets?uid=7', 'Ticket', 'getClientTicketPage', [
                'data' => [
                    'ticket_data' => [], 'meta' => ['total' => 0], 'opened_last_month' => 0,
                    'opened_last_year' => 0, 'opened_this_month' => 0, 'opened_this_year' => 0,
                ],
            ],
        ];
    }

    public function test_resource_pool_consumes_the_top_level_client_list(): void
    {
        $this->service('UserManage')->shouldReceive('clientList')->once()->andReturn([
            'status' => 200, 'list' => [['id' => 7, 'username' => 'Pool Client', 'create_time' => 1760000000]],
            'search' => ['status' => 'Active'], 'total' => 21,
        ]);
        $this->getJson('/admin/resourcepool?page=2')->assertOk()
            ->assertJsonPath('data.0.id', 7)
            ->assertJsonPath('data.0.username', 'Pool Client')
            ->assertJsonPath('data.0.create_time', date('Y-m-d H:i:s', 1760000000))
            ->assertJsonPath('search.status', 'Active')
            ->assertJsonPath('page', '2');
    }

    #[DataProvider('paginatedPages')]
    public function test_paginated_views_default_to_page_one_and_keep_explicit_pages(
        string $path, string $service, string $method, array $payload,
    ): void {
        $this->service($service)->shouldReceive($method)->twice()->andReturn($payload);
        $this->getJson('/admin/'.$path)->assertOk()->assertJsonPath('page', 1);
        $separator = str_contains($path, '?') ? '&' : '?';
        $this->getJson('/admin/'.$path.$separator.'page=3')->assertOk()->assertJsonPath('page', '3');
    }

    public function test_resources_and_bulk_messages_keep_optional_page_defaults(): void
    {
        $common = $this->service('Common');
        $common->shouldReceive('saleList')->once()->andReturn(['data' => []]);
        $common->shouldReceive('common')->once()->andReturn(['data' => []]);
        $this->service('UserManage')->shouldReceive('clientListRe')->once()
            ->andReturn(['list' => [], 'total' => 0]);
        $this->service('SendMessageBatch')->shouldReceive('getSearchParams')->once()->andReturn([
            'data' => array_fill_keys([
                'api_type', 'client_status', 'clients', 'country', 'domainstatus', 'language', 'products', 'send_method',
            ], []),
        ]);

        $this->getJson('/admin/clientsresources')->assertOk()->assertJsonPath('page', 1)->assertJsonPath('data', []);
        $this->getJson('/admin/massmailsms')->assertOk()->assertJsonPath('page', 1)->assertJsonPath('data', []);
    }

    public function test_group_and_authentication_configuration_keep_default_tabs(): void
    {
        $this->service('ClientGroup')->shouldReceive('index')->once()->andReturn(['data' => []]);
        $this->service('Product')->shouldReceive('groupList')->once()->andReturn(['list' => [], 'total' => 0]);
        $certification = $this->service('ConfigCertifi');
        $certification->shouldReceive('detail')->once()->andReturn(['data' => ['certifi_select' => '']]);
        foreach (['alipay_three_type', 'types', 'type', 'alipay_biz_code'] as $method) {
            $certification->shouldReceive($method)->once()->andReturn(['data' => []]);
        }

        $this->getJson('/admin/configclientgroups')->assertOk()->assertJsonPath('seleTab', 'client');
        $this->getJson('/admin/configclientgroups?seleTab=goods')->assertOk()
            ->assertJsonPath('seleTab', 'goods')->assertJsonPath('page', 1);
        $this->getJson('/admin/configauthentication')->assertOk()
            ->assertJsonPath('seleTab', 'first')->assertJsonPath('page', 1);
    }

    public function test_client_product_currency_and_limit_defaults_do_not_change_explicit_values(): void
    {
        $users = $this->service('UserManage');
        $users->shouldReceive('hostByUid')->once()->withArgs(
            fn ($hosts) => $hosts->input('currency') === 1 && $hosts->input('limit') === 10,
        )->andReturn(['hosts' => []]);
        $users->shouldReceive('hostByUid')->once()->withArgs(
            fn ($hosts) => $hosts->input('currency') === '2' && $hosts->input('limit') === '25',
        )->andReturn(['hosts' => []]);

        $this->getJson('/admin/clientsservices?uid=7')->assertOk()->assertJsonPath('page', 1);
        $this->assertNull(request()->input('currency'));
        $this->assertNull(request()->input('limit'));

        $this->getJson('/admin/clientsservices?uid=7&currency=2&limit=25&page=3')->assertOk()->assertJsonPath('page', '3');
        $this->assertSame('2', request()->currency);
        $this->assertSame('25', request()->limit);
    }

    public function test_notice_log_defaults_to_sms_and_keeps_the_email_tab(): void
    {
        $logs = $this->service('LogRecord');
        $logs->shouldReceive('getSmsLog')->once()->andReturn(['data' => [], 'count' => 0]);
        $logs->shouldReceive('getEmailLog')->once()->andReturn(['data' => [], 'count' => 0]);
        $this->getJson('/admin/clientsnoticelog?uid=7')->assertOk()
            ->assertJsonPath('type', 'SMS')->assertJsonPath('page', 1);
        $this->getJson('/admin/clientsnoticelog?uid=7&type=email&page=2')->assertOk()
            ->assertJsonPath('type', 'email')->assertJsonPath('page', '2');
    }

    public static function timeTypePayloads(): iterable
    {
        yield 'documented response' => [['data' => ['time_type' => ['month' => 'Month']]], ['month' => 'Month']];
        yield 'missing data' => [[], []];
        yield 'missing time type' => [['data' => []], []];
    }

    #[DataProvider('timeTypePayloads')]
    public function test_sales_time_types_use_the_time_type_response_without_altering_totals(array $payload, array $expected): void
    {
        $sale = $this->service('Sale');
        $sale->shouldReceive('saleUsers')->once()->andReturn(['list' => []]);
        $sale->shouldReceive('getTimetype')->once()->andReturn($payload);
        $sale->shouldReceive('statisticsFor')->once()->with(['type' => '1'])->andReturn([
            'last_month' => ['total' => '13.55'], 'month' => [], 'today' => [], 'week' => [],
        ]);
        $sale->shouldReceive('statisticsFor')->once()->with(['type' => 2])->andReturnUsing(function () {
            $this->assertSame('1', request()->input('type'));
            return ['array' => []];
        });
        $sale->shouldReceive('saleRecordsNew')->once()->andReturn([
            'last' => [], 'now_ladder' => [], 'record' => [], 'type' => '',
            'this_month_sale_total' => '13.55', 'this_month_commission_total' => '1.35', 'total' => 0,
        ]);

        $this->getJson('/admin/salesstatistics?type=1')->assertOk()->assertJsonPath('page', 1)
            ->assertJsonPath('timetype', $expected)->assertJsonPath('month_sale_total', '13.55')
            ->assertJsonPath('month_commission_total', '1.35')->assertJsonPath('last_month.total', '13.55');
    }

    public function test_add_order_without_optional_promotion_data_still_delegates_customer_access_to_profile(): void
    {
        $common = $this->service('Common');
        $common->shouldReceive('getGetways')->once()->andReturn(['gateway' => []]);
        $common->shouldReceive('getPromoCode')->once()->andReturn([]);
        $common->shouldReceive('getProductList')->once()->andReturn(['client_groups' => []]);
        $this->service('Order')->shouldReceive('getClients')->once()->andReturn(['data' => []]);
        $this->service('UserManage')->shouldReceive('profile')->once()->andReturn(['status' => 403, 'msg' => '无权访问该客户']);

        $this->getJson('/admin/ordersadd?uid=7')->assertOk()
            ->assertExactJson(['status' => 403, 'msg' => '无权访问该客户']);
    }

    public function test_missing_customer_view_still_requires_an_admin_session(): void
    {
        session()->forget('ADMIN_ID');
        $this->getJson('/admin/clientssummary')->assertOk()->assertJsonPath('status', 405);
    }

    private function service(string $name): object
    {
        $mock = Mockery::mock();
        $this->app->instance('App\\Http\\Controllers\\Admin\\'.$name.'Controller', $mock);

        return $mock;
    }
}
