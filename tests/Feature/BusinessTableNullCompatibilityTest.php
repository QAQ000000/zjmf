<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AnnounceController;
use App\Http\Controllers\Admin\LinkCauseController;
use App\Http\Controllers\Admin\LinkKnowledgeController;
use App\Http\Controllers\Admin\UserRemarkController;
use App\Http\Controllers\Home\InterflowController;
use App\Http\Controllers\Home\ProductDivertController;
use App\Http\Controllers\Home\ViewProductDivertController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BusinessTableNullCompatibilityTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'clients', 'plugin', 'host', 'products', 'invoices', 'invoice_items']);
        (require database_path('migrations/2026_12_03_000002_create_missing_business_tables.php'))->up();
        Schema::create('link_cause', static function (Blueprint $table): void {
            $table->id();
            foreach (['name', 'level_view'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['parent_id', 'link_type', 'level', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('link_knowledge', static function (Blueprint $table): void {
            $table->id();
            foreach (['title', 'module', 'reply'] as $column) {
                $table->string($column)->default('');
            }
            foreach (['link_cause', 'type', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
            $table->integer('status')->default(1);
        });
        Schema::create('link_keywords', static function (Blueprint $table): void {
            $table->id();
            $table->string('keyword')->default('');
            $table->string('belong')->default('');
            $table->integer('relid')->default(0);
            $table->integer('status')->default(1);
            $table->integer('create_time')->default(0);
        });
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'business-null-fixture']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Client seven', 'status' => 1]);
        foreach ([AnnounceController::class, LinkCauseController::class, LinkKnowledgeController::class,
            UserRemarkController::class, InterflowController::class, ProductDivertController::class] as $class) {
            $controller = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
            (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
            $this->app->instance($class, $controller);
        }
        $this->withoutExceptionHandling();
    }

    public static function emptyAdminRoutes(): array
    {
        return [
            ['/admin/announce/list', 'data.list'],
            ['/admin/user_remark', 'data'],
            ['/admin/link_cause/create', 'data.link_type'],
            ['/admin/link_cause/list', 'data'],
            ['/admin/link_knowledge/list', 'data'],
        ];
    }

    #[DataProvider('emptyAdminRoutes')]
    public function test_business_list_routes_return_empty_lists_with_no_optional_parameters(string $url, string $list): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson($url)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath($list, []);
    }

    public function test_announcement_create_and_missing_fields_keep_existing_validation_messages(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/announce/manage')
            ->assertOk()->assertJsonPath('status', 406)->assertJsonStructure(['data' => ['announce_data' => ['date']]]);
        $this->postJson('/admin/announce/save')->assertOk()->assertJsonPath('status', 406)->assertJsonPath('msg', '标题不能为空');
        $this->postJson('/admin/announce/save', ['title' => 'Minimal notice'])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('announce_ments', ['title' => 'Minimal notice', 'announcement' => '', 'hidden' => 0]);
        $this->getJson('/admin/announce/manage?id=999')->assertOk()->assertJsonPath('msg', '该公告数据未找到');
        $this->deleteJson('/admin/announce/list')->assertOk()->assertJsonPath('msg', '未找到公告');
    }

    public function test_multilingual_announcement_tolerates_missing_translation_content(): void
    {
        config(['language.list' => ['en-us' => 'English']]);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/announce/save', [
            'title' => 'Notice', 'multilang_title' => ['en-us' => 'Translated notice'],
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('announce_ments', ['title' => 'Translated notice', 'announcement' => '', 'language' => 'en-us']);
    }

    public function test_user_remark_defaults_numeric_fields_and_handles_missing_records(): void
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/user_remark', ['remark' => 'Minimal remark'])
            ->assertStatus(201)->assertJsonPath('status', 201);
        $this->assertDatabaseHas('remark', ['remark' => 'Minimal remark', 'stick' => 0, 'uid' => 0, 'admin_id' => 1]);
        $this->getJson('/admin/user_remark/999')->assertOk()->assertJsonPath('data', []);
    }

    public function test_cause_and_knowledge_entries_without_keyword_rows_remain_readable(): void
    {
        DB::table('link_types')->insert(['id' => 1, 'name' => 'Questions']);
        DB::table('link_cause')->insert([
            ['id' => 1, 'name' => 'First', 'level_view' => '(1)', 'link_type' => 1],
            ['id' => 2, 'name' => 'Second', 'level_view' => '(99)', 'link_type' => 1],
        ]);
        DB::table('link_knowledge')->insert([
            ['id' => 1, 'title' => 'First reply', 'link_cause' => 1, 'type' => 1],
            ['id' => 2, 'title' => 'Second reply', 'link_cause' => 2, 'type' => 1],
        ]);
        $this->withSession(['ADMIN_ID' => 1])->getJson('/admin/link_cause/list')->assertOk()
            ->assertJsonPath('status', 200)->assertJsonPath('data.0.keywords', '');
        $this->getJson('/admin/link_cause/edit?id=1')->assertOk()->assertJsonPath('data.data.keywords', '');
        $this->getJson('/admin/link_knowledge/edit?id=1')->assertOk()->assertJsonPath('data.data.keywords', '');
        $response = $this->getJson('/admin/link_knowledge/list')->assertOk()->assertJsonPath('status', 200);
        $rows = array_column($response->json('data'), null, 'id');
        $this->assertSame('First', $rows[1]['level_view_name']);
        $this->assertSame('99', $rows[2]['level_view_name']);
        $this->assertSame('', $rows[2]['keywords']);
    }

    public function test_missing_form_values_return_business_messages_and_missing_parents_do_not_write(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        foreach (['link_cause', 'link_knowledge'] as $feature) {
            $this->getJson('/admin/'.$feature.'/edit')->assertOk()->assertJsonPath('msg', '参数错误');
            $this->getJson('/admin/'.$feature.'/edit?id=999')->assertOk()->assertJsonPath('msg', '数据信息不存在');
        }
        $this->postJson('/admin/link_cause/add')->assertOk()->assertJsonPath('msg', '分类名称必填');
        $this->postJson('/admin/link_knowledge/add')->assertOk()->assertJsonPath('msg', '标题必填');
        $this->postJson('/admin/link_cause/add', ['name' => 'Child', 'link_type' => 1, 'parent_id' => 999])
            ->assertOk()->assertJsonPath('msg', '数据信息不存在');
        $this->assertSame(0, DB::table('link_cause')->count());
    }

    public function test_interflow_uses_the_authenticated_customer_and_accepts_no_existing_binding(): void
    {
        $headers = $this->authorization();
        $this->getJson('/interflow/accountbind', $headers)->assertOk()->assertJsonPath('data', []);
        DB::table('robot_clients')->insert(['uid' => 8, 'qq' => '888,']);
        $this->postJson('/interflow/accountbind', ['uid' => 8], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('robot_clients', ['uid' => 7, 'qq' => ',']);
        $this->assertDatabaseHas('robot_clients', ['uid' => 8, 'qq' => '888,']);
        $this->assertGreaterThan(0, DB::table('robot_clients')->where('uid', 7)->value('create_time'));
        $this->postJson('/interflow/accountbind', ['uid' => 8, 'qq' => '111，222'], $headers)->assertOk()->assertJsonPath('status', 200);
        $this->getJson('/interflow/accountbind?uid=8', $headers)->assertOk()->assertJsonPath('data.qq', '111,222,');
        $this->assertGreaterThan(0, DB::table('robot_clients')->where('uid', 7)->value('update_time'));
        $this->getJson('/interflow/accountbind')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_transfer_pages_tolerate_no_plugin_or_missing_records(): void
    {
        $this->bindTransferPage();
        $headers = $this->authorization();
        $this->getJson('/product_divert/pushpulllist', $headers)->assertOk()->assertJsonPath('data.product_divert', []);
        $this->getJson('/product_divert/pushserver', $headers)->assertStatus(400)->assertJsonPath('msg', '该服务不支持转移');
        $this->getJson('/product_divert/pullserver', $headers)->assertStatus(400)->assertJsonPath('msg', '未检测到该条记录');
        $this->postJson('/product_divert/pullrefuse', [], $headers)->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_blank_transfer_fees_and_validity_are_zero_before_the_pending_transfer_is_written(): void
    {
        DB::table('products')->insert(['id' => 1, 'name' => 'Transfer fixture']);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 1]);
        DB::table('clients')->insert(['id' => 8, 'username' => 'Recipient']);
        DB::table('plugin')->insert(['name' => 'ProductDivert', 'config' => json_encode([
            'product_range' => [1], 'validity_period' => '', 'push_cost' => '', 'pull_cost' => '',
        ])]);
        $this->bindTransferPage();
        $headers = $this->authorization();
        $this->getJson('/product_divert/pushserver?id=11', $headers)->assertOk()
            ->assertJsonPath('data.system.validity_period', 0)->assertJsonPath('data.system.push_cost', 0)
            ->assertJsonPath('data.system.pull_cost', 0);
        $this->mock(ProductDivertController::class)->shouldReceive('divertInvoice')->once()
            ->andReturnUsing(function (array $parameters, array $transfer): never {
                $this->assertSame(0, $transfer['push_cost']);
                $this->assertSame(0, $transfer['pull_cost']);
                $this->assertSame(7, $parameters['uid']);
                $this->assertSame(1, DB::table('product_divert')->count());
                $this->assertLessThanOrEqual(time(), DB::table('product_divert')->value('due_time'));
                throw new \RuntimeException('Stop fixture before redirect');
            });

        $this->postJson('/product_divert/pushserver', [
            'id' => 11, 'userid' => 8, 'token' => substr(md5(config('auth_token') . 11), 16),
        ], $headers)->assertStatus(400)->assertJsonPath('msg', 'Stop fixture before redirect');
        $this->assertSame(0, DB::table('product_divert')->count());
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function incompleteTransfers(): array
    {
        return [['Unpaid', 7], ['Cancelled', 7], ['', 7], ['Paid', 8]];
    }

    #[DataProvider('incompleteTransfers')]
    public function test_unpaid_or_foreign_transfer_does_not_change_the_host(string $status, int $recipient): void
    {
        DB::table('host')->insert(['id' => 11, 'uid' => 6]);
        DB::table('invoices')->insert(['id' => 21, 'status' => $status]);
        DB::table('product_divert')->insert(['id' => 1, 'hostid' => 11, 'pull_userid' => $recipient, 'pull_invoice_id' => 21]);
        $result = $this->transferStatus(['id' => 1, 'uid' => 8]);
        $this->assertSame(0, $result['data']);
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 6]);
        $this->assertDatabaseHas('product_divert', ['id' => 1, 'status' => 1]);
    }

    public function test_transfer_without_a_record_is_incomplete_and_paid_transfer_keeps_success_shape(): void
    {
        $this->assertSame(['status' => 200, 'data' => 0], $this->transferStatus([]));
        DB::table('host')->insert(['id' => 11, 'uid' => 6]);
        DB::table('invoices')->insert(['id' => 21, 'status' => 'Paid']);
        DB::table('product_divert')->insert(['id' => 1, 'hostid' => 11, 'pull_userid' => 7, 'pull_invoice_id' => 21]);
        $this->assertSame(['status' => 200, 'data' => 1], $this->transferStatus(['id' => 1, 'uid' => 8]));
        $this->assertDatabaseHas('host', ['id' => 11, 'uid' => 7]);
    }

    private function transferStatus(array $parameters): array
    {
        $request = \Illuminate\Http\Request::create('/product-divert-fixture', 'GET', $parameters);
        $request->attributes->set('uid', 7);
        $this->app->instance('request', $request);
        $response = $this->app->make(ProductDivertController::class)->checkPayStatus(new Request($request));

        return is_array($response) ? $response : $response->getData(true);
    }

    private function bindTransferPage(): void
    {
        $controller = new class extends ViewProductDivertController {
            public function __construct() {}

            public function view($template, $data = [], $config = [])
            {
                return ['template' => $template, 'data' => $data];
            }
        };
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new Request());
        $this->app->instance(ViewProductDivertController::class, $controller);
    }

    private function authorization(): array
    {
        return ['Authorization' => 'JWT '.createJwt(['id' => 7, 'username' => 'Client seven'])];
    }
}
