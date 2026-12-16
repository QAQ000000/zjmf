<?php

namespace Tests\Feature;

use App\Services\System\RuntimeProcessStatus;
use app\admin\command\Cron;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\ProductEditDatabase;
use Tests\Support\FakeRuntimeProcessStatus;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CronHttpRetirementTest extends TestCase
{
    use ProductEditDatabase;

    private int $executions = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(RuntimeProcessStatus::class, new FakeRuntimeProcessStatus());
        $this->assertSame('1', getenv('ZJMF_TEST_MYSQL'));
        $this->assertIsolatedTestDatabase();
        $this->createProductEditTables(['configuration', 'option', 'user', 'user_token', 'user_tastes',
            'role', 'role_user', 'auth_rule', 'auth_access', 'admin_log', 'blacklist']);
        DB::table('role')->insert([
            ['id' => 1, 'name' => 'Super administrator', 'auth_role' => '', 'status' => 1],
            ['id' => 2, 'name' => 'No permissions', 'auth_role' => '', 'status' => 1],
        ]);
        foreach ([1 => 'superadmin', 2 => 'lablimited'] as $id => $name) {
            DB::table('user')->insert(['id' => $id, 'user_login' => $name, 'user_status' => 1, 'user_type' => 1,
                'user_pass' => cmf_password('SyntheticLimited123!'), 'user_email' => $name.'@example.test',
                'last_login_time' => time(), 'last_act_time' => time(), 'language' => 'CN']);
            DB::table('role_user')->insert(['user_id' => $id, 'role_id' => $id]);
        }
        DB::table('auth_rule')->insert([
            'name' => 'app\\admin\\controller\\UserManageController::clientList', 'title' => '客户列表',
            'app' => 'admin', 'type' => 'admin_url', 'status' => 1,
        ]);
        foreach (['captcha_trigger_mode' => 'off', 'is_captcha' => '0', 'allow_login_admin_captcha' => '0',
            'second_verify_admin' => '0', 'second_verify_action_admin' => '', 'cancellation_time' => '1',
            'cron_last_run_time' => '12345', 'cron_last_run_time_over' => '12346'] as $setting => $value) {
            updateConfiguration($setting, $value);
        }
        // Only the task execution boundary is replaced. Never run destructive Cron tasks in this test.
        $this->mock(Cron::class)->shouldReceive('execute')->andReturnUsing(function (): int {
            $this->executions++;
            return 0;
        });
    }

    public static function callers(): iterable
    {
        foreach (['guest' => null, 'zero permissions' => 2, 'super administrator' => 1] as $name => $admin) {
            foreach (['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
                yield $name.' '.$method => [$admin, $method];
            }
        }
    }

    #[DataProvider('callers')]
    public function test_no_http_caller_can_trigger_the_retired_task(?int $admin, string $method): void
    {
        if ($admin !== null) $this->withSession(['ADMIN_ID' => $admin]);
        $before = DB::table('configuration')->orderBy('setting')->get()->toArray();
        $response = $this->json($method, '/admin/cron/exec', ['admin_id' => 1, 'uid' => 1]);
        $response->assertNotFound();
        $this->assertSame(0, $this->executions);
        $this->assertEquals($before, DB::table('configuration')->orderBy('setting')->get()->toArray());
    }

    public function test_real_zero_permission_login_still_cannot_run_cron(): void
    {
        require_once __DIR__.'/../Fixtures/admin_login_notification.php';
        $this->postJson('/admin/login', ['username' => 'lablimited', 'password' => 'SyntheticLimited123!'])
            ->assertOk()->assertJsonPath('status', 200)->assertJsonPath('data.rule', [])
            ->assertJsonPath('data.user.id', 2)->assertSessionHas('ADMIN_ID', 2);
        $this->getJson('/admin/client_list')->assertOk()->assertJsonPath('status', 401);
        $before = DB::table('configuration')->orderBy('setting')->get()->toArray();
        $this->postJson('/admin/cron/exec')->assertNotFound();
        $this->assertSame(0, $this->executions);
        $this->assertEquals($before, DB::table('configuration')->orderBy('setting')->get()->toArray());
    }

    public function test_source_and_compiled_route_collections_have_no_cron_execution_route(): void
    {
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Admin/CronUrlController.php'));
        $router = app('router');
        $routes = $router->getRoutes();
        foreach ([$routes, $routes->toCompiledRouteCollection($router, app())] as $collection) {
            foreach (['GET', 'POST', 'DELETE'] as $method) {
                try {
                    $collection->match(Request::create('/admin/cron/exec', $method));
                    $this->fail('The HTTP Cron runner must not be routable.');
                } catch (NotFoundHttpException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        $this->assertSame(0, $this->executions);
    }

    public function test_cron_settings_remain_permission_checked_and_never_execute_tasks(): void
    {
        foreach (['detail', 'saveCron'] as $action) {
            DB::table('auth_rule')->insert([
                'name' => 'app\\admin\\controller\\CronController::'.$action,
                'title' => $action, 'app' => 'admin', 'type' => 'admin_url', 'status' => 1,
            ]);
        }
        $this->withSession(['ADMIN_ID' => 2]);
        $this->getJson('/admin/cron_page')->assertOk()->assertJsonPath('status', 401);
        $this->postJson('/admin/save_cron')->assertOk()->assertJsonPath('status', 401);
        $rule = DB::table('auth_rule')->where('name', 'app\\admin\\controller\\CronController::detail')->value('id');
        DB::table('auth_access')->insert(['role_id' => 2, 'rule_id' => $rule]);
        $this->getJson('/admin/cron_page')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.cron_command', config('cron_command'));
        $this->postJson('/admin/cron/exec')->assertNotFound();
        $this->assertSame(0, $this->executions);
    }

    public function test_artisan_remains_the_task_execution_entry(): void
    {
        $this->assertSame(0, Artisan::call('zjmf:cron'), Artisan::output());
        $this->assertSame(1, $this->executions);
    }
}
