<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CommonController;
use App\Http\Controllers\Admin\ConfigMessageController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\TicketDepartmentController;
use App\Http\Controllers\Admin\ViewFinanceController;
use App\Http\Controllers\Admin\ViewResourceController;
use App\Http\Controllers\Admin\ViewSystemController;
use App\Http\Controllers\Admin\ViewWorkorderController;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyAdminQuerySourceTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['user']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_legacy_view_queries_keep_the_admin_session_requirement(): void
    {
        $this->getJson('/admin/configfund?seleTab=cw')->assertOk()->assertJsonPath('status', 405);
    }

    public function test_finance_pages_read_query_values_and_keep_falsey_defaults(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewFinanceController::class);

        $this->getJson('/admin/configfund?seleTab=cw')->assertOk()->assertJsonPath('seleTab', 'cw');
        $this->json('GET', '/admin/configfund?seleTab=0', ['seleTab' => 'cw'])
            ->assertOk()->assertJsonPath('seleTab', 'cz');
        $this->getJson('/admin/configpromotionsadd?page=03')->assertOk()->assertJsonPath('page', '03');
        $this->getJson('/admin/configpromotionsadd?page=')->assertOk()->assertJsonPath('page', 1);
    }

    public function test_invoice_view_keeps_original_query_separate_from_normalized_filters(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewFinanceController::class);
        $invoice = $this->controller(InvoiceController::class);
        $invoice->shouldReceive('searchPage')->once()->andReturn([]);
        $invoice->shouldReceive('index')->once()->andReturn(['page' => ['total' => 30]]);
        $this->controller(OrderController::class)->shouldReceive('getClients')->once()->andReturn([]);

        $response = $this->getJson('/admin/invoices?type%5B%5D=%20renew%20&type%5B%5D=&page=2')
            ->assertOk()->assertJsonPath('type', [' renew ', ''])->assertJsonPath('page', '2');
        $this->assertStringContainsString('href="#">2</a>', $response->json('pageSize'));
    }

    public function test_manual_resource_tab_uses_the_url_even_when_the_body_disagrees(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewResourceController::class);

        $this->json('GET', '/admin/munualresource?seleTab=sy', ['seleTab' => 'zy'])
            ->assertOk()->assertJsonPath('seleTab', 'sy')->assertJsonPath('btnText', '添加上游');
    }

    public function test_help_form_uses_untrimmed_query_and_ignores_body_only_values(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewSystemController::class);

        $this->getJson('/admin/addhelp?sort=1')->assertOk()->assertJsonPath('errorMsg', '请填写帮助标题');
        $this->getJson('/admin/addhelp?title='.rawurlencode('飞飞'))->assertOk()
            ->assertJsonPath('formList.1.content', '')->assertJsonPath('errorMsg', '保存成功');
        $title = ' 飞飞 ';
        $this->json('GET', '/admin/addhelp?title='.rawurlencode($title), ['title' => '飞飞'])
            ->assertOk()->assertJsonPath('formList.0.content', $title)->assertJsonPath('errorMsg', '帮助标题填写错误');
        $this->json('GET', '/admin/addhelp', ['title' => 'body only'])
            ->assertOk()->assertJsonPath('formList.0.content', '')->assertJsonMissingPath('errorMsg');
    }

    public function test_sms_operator_selection_keeps_its_configured_fallback(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewSystemController::class);
        $messages = $this->controller(ConfigMessageController::class);
        $messages->shouldReceive('configMobile')->twice()->andReturn(['status' => 200, 'msg_config' => ['sms_operator' => 'configured']]);
        $messages->shouldReceive('templateList')->twice()->with(Mockery::on(fn ($filters) => $filters['sms_operator'] === 'configured'))
            ->andReturn(['status' => 200]);
        $messages->shouldReceive('updateTemStatus')->twice()->with(['sms_operator' => 'configured']);

        $this->getJson('/admin/smstemplateindex?sms_operator=selected')->assertOk()->assertJsonPath('sms_operator', 'selected');
        $this->json('GET', '/admin/smstemplateindex?sms_operator=', ['sms_operator' => 'body'])
            ->assertOk()->assertJsonPath('sms_operator', 'configured');
    }

    public function test_ticket_department_uses_query_id_and_keeps_zero_as_create(): void
    {
        $this->withSession(['ADMIN_ID' => 1]);
        $this->returnViewData(ViewWorkorderController::class);
        $department = $this->controller(TicketDepartmentController::class);
        $department->shouldReceive('getDetail')->once()->with('007')->andReturn(['status' => 200, 'data' => ['id' => 7]]);
        $department->shouldReceive('addPage')->twice()->andReturn(['status' => 200, 'data' => ['zjmf_finance_api' => []]]);
        $this->controller(CommonController::class)->shouldReceive('getUpstreamTicketDepartmentList')->twice()->with([])
            ->andReturn(['upstream_ticket_departments' => []]);

        $this->json('GET', '/admin/configticketdepartmentsadd?id=007', ['id' => 9])
            ->assertOk()->assertJsonPath('editData.id', 7);
        $this->json('GET', '/admin/configticketdepartmentsadd?id=0', ['id' => 9])
            ->assertOk()->assertJsonPath('editData', null)->assertJsonPath('tip', '添加新部门');
    }

    private function returnViewData(string $class): void
    {
        $this->controller($class)->shouldReceive('display')->andReturnUsing(static fn ($data) => $data);
    }

    private function controller(string $class): Mockery\MockInterface
    {
        $controller = Mockery::mock($class)->makePartial();
        $this->app->instance($class, $controller);

        return $controller;
    }
}
