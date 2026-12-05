<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\UserManageController;
use App\Services\Logic\AdminClientService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminClientManagementDelegationTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'clients']);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Synthetic client']);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public static function certificationTypes(): iterable
    {
        yield 'personal' => [1, 'person'];
        yield 'company' => [2, 'company'];
    }

    #[DataProvider('certificationTypes')]
    public function test_certification_submission_preserves_the_protected_extension_order(int $type, string $submission): void
    {
        $controller = new class extends UserManageController
        {
            public array $events = [];

            public function __construct() {}

            protected function checkOtherUsed($idcard, $clientid)
            {
                $this->events[] = ['identity', $idcard, $clientid];
            }

            protected function pluginIdcsmartauthor($pluginName, $type = 'personal')
            {
                $this->events[] = ['plugin', $pluginName, $type];
            }

            protected function authorPersonSubmit($param)
            {
                $this->events[] = ['person', $param['uid']];
            }

            protected function authorCompanySubmit($param)
            {
                $this->events[] = ['company', $param['uid']];
            }
        };
        $this->bindController($controller, app(AdminClientService::class));
        $this->postJson('/admin/authorSubmit', [
            'uid' => 7, 'idcard' => 'synthetic-card', 'certifi_type' => 'fixture', 'type' => $type,
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '修改成功');
        $this->assertSame([
            ['identity', 'synthetic-card', 7], ['plugin', 'fixture', 'personal'], [$submission, 7],
        ], $controller->events);
        $this->assertDatabaseHas('clients', ['id' => 7, 'username' => 'Synthetic client']);
    }

    public function test_certification_history_uses_the_controller_formatter_override(): void
    {
        $controller = new class extends UserManageController
        {
            public array $formatted = [];

            public function __construct() {}

            protected function getCerifyPackData($model)
            {
                $this->formatted = $model;
                return [['id' => $model[0]['id'], 'extension' => 'retained']];
            }
        };
        $clients = $this->mock(AdminClientService::class);
        $clients->shouldReceive('certificationLogPage')->once()->with([], 1, 10)->andReturn([1, [['id' => 19]]]);
        $this->bindController($controller, $clients);

        $this->getJson('/admin/cerify_log_list')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.list', [['id' => 19, 'extension' => 'retained']])
            ->assertJsonPath('data.total', 1)->assertJsonPath('action', 'cerifyLogList');
        $this->assertSame([['id' => 19]], $controller->formatted);
    }

    private function bindController(UserManageController $controller, AdminClientService $clients): void
    {
        (new \ReflectionProperty(UserManageController::class, 'clients'))->setValue($controller, $clients);
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $this->app->instance(UserManageController::class, $controller);
    }
}
