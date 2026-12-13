<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ViewBusinessController;
use App\Http\Controllers\Admin\ViewResourceController;
use App\Http\Controllers\Admin\ViewWorkorderController;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminAuxiliaryViewDefaultsTest extends TestCase
{
    use ProductEditDatabase;

    private array $originalGet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $_GET = [];
        $this->createProductEditTables(['user', 'configuration', 'ticket_department', 'ticket_department_admin']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        parent::tearDown();
    }

    public static function optionalQueries(): array
    {
        return ['no query' => [[]], 'unrelated query' => [['unrelated' => '1']], 'explicit page' => [['page' => '3']]];
    }

    public function test_orders_reuse_isolated_filters_for_listing_and_commission(): void
    {
        $this->business();
        $orders = $this->service('Order');
        $orders->shouldReceive('searchPage')->once()->andReturn(['status' => 400]);
        $filtered = function ($listingRequest): bool {
            $this->assertSame('id', $listingRequest->param('order'));
            $this->assertSame('desc', $listingRequest->param('sort'));
            $this->assertSame('2026-12-01', $listingRequest->param('start_time'));
            $this->assertSame(0, $listingRequest->param('pay_status'));
            $this->assertNull(request()->query('start_time'));
            $this->assertSame('ling', request()->query('pay_status'));
            return true;
        };
        $orders->shouldReceive('index')->once()->withArgs($filtered)->andReturn([
            'count' => 0, 'list' => [], 'price_total' => 0, 'price_total_page' => 0,
        ]);
        $orders->shouldReceive('indexPost')->once()->withArgs($filtered)->andReturn(['status' => 200, 'list' => []]);

        $this->getJson('/admin/orders?startTime=2026-12-01&pay_status=ling')->assertOk()->assertJsonPath('total', 0);
    }

    #[DataProvider('optionalQueries')]
    public function test_traffic_order_view_handles_missing_query_fields_and_keeps_rows(array $query): void
    {
        $this->business();
        $this->service('Dcim')->shouldReceive('listBuyRecord')->once()->withArgs(function ($listingRequest): bool {
            $this->assertSame('id', $listingRequest['orderby']);
            $this->assertNull(request()->query('orderby'));
            return true;
        })->andReturn([
            'data' => ['sum' => 1, 'list' => [['id' => 4, 'create_time' => 1700000000]]],
        ]);
        $_GET = $query;
        $this->getJson($this->uri('trafficorder', $query))->assertOk()->assertJsonPath('page', $query['page'] ?? 1)
            ->assertJsonPath('search', '')->assertJsonPath('total', 1)
            ->assertJsonPath('datalist.0.create_time_format', date('Y-m-d H:i:s', 1700000000));
        $this->assertSame($query, $_GET);
    }

    #[DataProvider('optionalQueries')]
    public function test_product_view_defaults_pagination_type_and_absent_button_caption(array $query): void
    {
        $this->business();
        $host = $this->service('Host');
        $host->shouldReceive('getTimetype')->once()->andReturn(['status' => 400]);
        $host->shouldReceive('getList')->once()->withArgs(function ($request) use ($query): bool {
            $this->assertSame($query['page'] ?? 1, $request->page);
            $this->assertSame(10, $request->pagecount);
            return true;
        })->andReturn(['data' => ['pagination' => ['count' => 0], 'list' => [], 'page_total' => '0.00', 'total' => '0.00']]);
        $_GET = $query;
        $this->getJson($this->uri('productlist', $query))->assertOk()->assertJsonPath('page', $query['page'] ?? 1)
            ->assertJsonPath('modalTitle', '')->assertJsonPath('type', 'All')->assertJsonPath('datalist', [])
            ->assertJsonPath('page_total', '0.00')->assertJsonPath('currenttotal', '0.00');
    }

    #[DataProvider('optionalQueries')]
    public function test_cancellation_view_defaults_without_losing_existing_values(array $query): void
    {
        $this->business();
        $this->service('UserManage')->shouldReceive('requestCancelList')->once()->andReturn([
            'data' => ['total' => 1, 'list' => [['id' => 7, 'create_time' => 0, 'nextduedate' => 0]]],
        ]);
        $_GET = $query;
        $this->getJson($this->uri('cancelrequests', $query))->assertOk()->assertJsonPath('page', $query['page'] ?? 1)
            ->assertJsonPath('datalist.0.id', 7)->assertJsonPath('datalist.0.nextduedate_format', '-');
    }

    public static function orderReferences(): array
    {
        return ['missing' => [[], 0], 'specified' => [['id' => 29], 29]];
    }

    #[DataProvider('orderReferences')]
    public function test_order_detail_still_uses_the_order_controller_for_access_and_not_found_checks(array $query, int $id): void
    {
        $this->business();
        $this->service('Order')->shouldReceive('read')->once()->with($id)->andReturn(['status' => 400, 'msg' => '订单不存在']);
        $_GET = $query;
        $this->getJson($this->uri('orderdetail', $query))->assertOk()->assertJsonPath('detail', null);
    }

    #[DataProvider('optionalQueries')]
    public function test_ticket_list_defaults_page_and_status(array $query): void
    {
        $this->workorder();
        $this->service('Ticket')->shouldReceive('getList')->once()->andReturn([
            'data' => ['ticket_status' => [], 'sum' => 0, 'list' => []],
        ]);
        $_GET = $query;
        $this->getJson($this->uri('supportticket', $query))->assertOk()->assertJsonPath('page', $query['page'] ?? 1)
            ->assertJsonPath('status', 0)->assertJsonPath('data', []);
    }

    #[DataProvider('optionalQueries')]
    public function test_ticket_statistics_defaults_page(array $query): void
    {
        $this->workorder();
        $this->service('Ticket')->shouldReceive('ticketStatistics')->once()->andReturnUsing(function (\think\Request $filters) {
            $this->assertSame(10, $filters->get('limit'));
            $this->assertSame('99', request()->query('limit'));
            return ['data' => ['sum' => 0, 'list' => []]];
        });
        $_GET = $query;
        $this->getJson($this->uri('supportstatistics', $query + ['limit' => 99]))->assertOk()
            ->assertJsonPath('page', $query['page'] ?? 1)->assertJsonPath('data', []);
        $this->assertSame($query, $_GET);
    }

    public function test_department_add_without_id_does_not_load_an_arbitrary_department(): void
    {
        $this->workorder();
        $department = $this->service('TicketDepartment');
        $department->shouldNotReceive('getDetail');
        $department->shouldReceive('addPage')->once()->andReturn(['status' => 200, 'data' => ['zjmf_finance_api' => []]]);
        $this->service('Common')->shouldReceive('getUpstreamTicketDepartmentList')->once()->andReturn(['upstream_ticket_departments' => []]);
        $this->getJson('/admin/configticketdepartmentsadd')->assertOk()->assertJsonPath('tip', '添加新部门')
            ->assertJsonPath('editData', null)->assertJsonPath('financeOptions', []);
    }

    public function test_missing_department_detail_keeps_empty_edit_data(): void
    {
        $this->workorder();
        $department = $this->service('TicketDepartment');
        $department->shouldReceive('getDetail')->once()->with(99)->andReturn(['status' => 400]);
        $department->shouldReceive('addPage')->once()->andReturn(['status' => 200, 'data' => ['zjmf_finance_api' => []]]);
        $this->service('Common')->shouldReceive('getUpstreamTicketDepartmentList')->once()->andReturn(['upstream_ticket_departments' => []]);
        $_GET = ['id' => 99];
        $this->getJson('/admin/configticketdepartmentsadd?id=99')->assertOk()->assertJsonPath('tip', '编辑部门')->assertJsonPath('editData', null);
    }

    #[DataProvider('optionalQueries')]
    public function test_manual_resource_list_uses_default_tab_and_page(array $query): void
    {
        $this->resource();
        $upper = $this->service('UpperReaches');
        $upper->shouldReceive('index')->once()->andReturn(['data' => []]);
        $upper->shouldReceive('upperIndex')->once()->andReturn(['data' => [], 'total' => 0]);
        $_GET = $query;
        $this->getJson($this->uri('munualresource', $query))->assertOk()->assertJsonPath('seleTab', 'zy')
            ->assertJsonPath('page', $query['page'] ?? 1)->assertJsonPath('data', []);
    }

    public function test_explicit_upstream_tab_is_preserved_without_querying_resource_rows(): void
    {
        $this->resource();
        $_GET = ['seleTab' => 'sy'];
        $this->getJson('/admin/munualresource?seleTab=sy')->assertOk()->assertJsonPath('seleTab', 'sy')->assertJsonPath('btnText', '添加上游');
    }

    #[DataProvider('orderReferences')]
    public function test_resource_editor_defaults_only_the_missing_id(array $query, int $id): void
    {
        $this->resource();
        $upper = $this->service('UpperReaches');
        $upper->shouldReceive('index')->once()->andReturn(['data' => []]);
        $upper->shouldReceive('addupperpage')->once()->andReturn([]);
        $_GET = $query;
        $this->getJson($this->uri('addOrEditresource', $query))->assertOk()->assertJsonPath('id', $id ? (string) $id : 0)
            ->assertJsonPath('title', $id ? '编辑资源管理' : '添加资源管理');
    }

    public function test_explicit_ticket_status_keeps_its_existing_view_selection(): void
    {
        $this->workorder();
        $this->service('Ticket')->shouldReceive('getList')->once()->andReturnUsing(function (\think\Request $filters) {
            $this->assertSame('2', $filters->get('status'));
            $this->assertSame(10, $filters->get('limit'));
            $this->assertSame('99', request()->query('limit'));
            return response()->json(['data' => ['ticket_status' => [], 'sum' => 0, 'list' => []]]);
        });
        $_GET = ['unrelated' => 'original'];
        $this->getJson('/admin/supportticket?status=2&limit=99')->assertOk()->assertJsonPath('status', '2');
        $this->assertSame(['unrelated' => 'original'], $_GET);
    }

    public function test_product_filters_and_sorting_are_preserved(): void
    {
        $this->business();
        $host = $this->service('Host');
        $host->shouldReceive('getTimetype')->once()->andReturn(['status' => 400]);
        $host->shouldReceive('getList')->once()->withArgs(function ($request): bool {
            $this->assertSame('regdate', $request->order);
            $this->assertSame('asc', $request->sort);
            $this->assertSame('Active', $request->domainstatus);
            $this->assertSame('4', $request->page);
            $this->assertSame('20', $request->pagecount);
            $this->assertNull(request()->query('domainstatus'));
            return true;
        })->andReturn(['data' => ['pagination' => ['count' => 0], 'list' => [], 'page_total' => '0.00', 'total' => '0.00']]);
        $_GET = ['order' => 'regdate', 'sort' => 'asc', 'type' => 'Active', 'page' => '4', 'pagecount' => '20'];
        $this->getJson($this->uri('productlist', $_GET))->assertOk()->assertJsonPath('type', 'Active')->assertJsonPath('page', '4');
    }

    private function uri(string $action, array $query): string
    {
        return '/admin/'.$action.($query ? '?'.http_build_query($query) : '');
    }

    private function service(string $name): object
    {
        $mock = Mockery::mock();
        $this->app->instance('App\\Http\\Controllers\\Admin\\'.$name.'Controller', $mock);
        return $mock;
    }

    private function business(): void
    {
        $this->app->instance(ViewBusinessController::class, new class extends ViewBusinessController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
    }

    private function workorder(): void
    {
        $this->app->instance(ViewWorkorderController::class, new class extends ViewWorkorderController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
    }

    private function resource(): void
    {
        $this->app->instance(ViewResourceController::class, new class extends ViewResourceController {
            public function __construct() {}
            public function display($data) { return $data; }
        });
    }
}
