<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ViewClientsController;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AdminClientPageAggregationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['user', 'configuration']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_list_keeps_controller_pagination_override_and_formats_rows_after_pagination(): void
    {
        $page = $this->page();
        $rows = [['id' => 7, 'username' => 'Page fixture', 'create_time' => 1760000000]];
        $service = Mockery::mock();
        $service->shouldReceive('clientList')->once()->andReturn([
            'list' => $rows, 'total' => 21, 'search' => ['scope' => 'original'],
        ]);
        $this->app->instance('App\\Http\\Controllers\\Admin\\UserManageController', $service);

        $this->getJson('/admin/clients?page=3')->assertOk()
            ->assertJsonPath('pageSize', 'custom-pagination')
            ->assertJsonPath('data.0.create_time', date('Y-m-d H:i:s', 1760000000))
            ->assertJsonPath('search.scope', 'original');

        $this->assertSame([[$rows, 10, '3', 21]], $page->paginationCalls);
        $this->assertSame(1, $page->displayCalls);
        $this->assertSame(0, $page->unwrapCalls);
    }

    public function test_summary_passes_explicit_client_without_overwriting_request_input(): void
    {
        $page = $this->page();
        $service = Mockery::mock();
        $service->shouldReceive('profile')->once()->andReturnUsing(function ($profileRequest) {
            $this->assertSame('7', $profileRequest->input('client_id'));
            $this->assertSame('99', request()->input('client_id'));
            return response()->json(['client' => ['id' => 7], 'status' => 200]);
        });
        $this->app->instance('App\\Http\\Controllers\\Admin\\UserManageController', $service);

        $this->getJson('/admin/clientssummary?uid=7&client_id=99')->assertOk()
            ->assertJsonPath('client.id', 7)->assertJsonPath('unwrappedByController', true);

        $this->assertSame(1, $page->unwrapCalls);
        $this->assertSame(1, $page->displayCalls);
        $this->assertSame([], $page->paginationCalls);
    }

    private function page(): ViewClientsController
    {
        $page = new class extends ViewClientsController
        {
            public array $paginationCalls = [];
            public int $displayCalls = 0;
            public int $unwrapCalls = 0;

            public function __construct() {}

            public function display($data)
            {
                $this->displayCalls++;
                return $data;
            }

            protected function ajaxPages($showdata = [], $listRow = 10, $curpage = 1, $total = 0)
            {
                $this->paginationCalls[] = [$showdata, $listRow, $curpage, $total];
                return 'custom-pagination';
            }

            protected function unwrap($data): array
            {
                $this->unwrapCalls++;
                return parent::unwrap($data) + ['unwrappedByController' => true];
            }
        };
        $this->app->instance(ViewClientsController::class, $page);
        return $page;
    }
}
