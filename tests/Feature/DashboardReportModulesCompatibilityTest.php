<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ReportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class DashboardReportModulesCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        // Register before the provider creates the legacy alias. Never contact
        // the upstream upgrade server when exercising dashboard responses.
        Mockery::mock('overload:app\\common\\logic\\UpgradeSystem')
            ->shouldReceive('getLastVersion')->once()->andReturn('synthetic-latest');
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        DB::connection()->setTablePrefix('shd_');
        $this->createTables();
        DB::table('user')->insert([['id' => 1], ['id' => 21]]);
        DB::table('role_user')->insert(['user_id' => 21, 'role_id' => 3]);
        DB::table('configuration')->insert([
            ['setting' => 'update_last_version', 'value' => 'synthetic-installed'],
            ['setting' => 'cron_last_run_time_over', 'value' => '100'],
            ['setting' => 'cron_last_run_time', 'value' => '100'],
            ['setting' => 'cron_last_run_time_over_in', 'value' => '100'],
        ]);

        // Keep the real route, admin.check and module permission filtering;
        // omit unrelated legacy admin constructor hooks.
        $controller = (new \ReflectionClass(ReportController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $this->app->instance(ReportController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_no_configured_modules_returns_an_empty_modules_array(): void
    {
        $this->getReadOnlyDashboard(1)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.install_version', 'synthetic-installed')
            ->assertJsonPath('data.last_version', 'synthetic-latest')
            ->assertJsonPath('data.diff_run_time', 1)
            ->assertJsonPath('data.modules', []);
    }

    public function test_an_ordinary_admin_without_matching_module_permissions_gets_no_module_data(): void
    {
        $this->seedModules();
        DB::table('auth_access')->insert([
            'role_id' => 3, 'rule_name' => 'app\\admin\\controller\\ReportController::get_order',
        ]);

        $this->getReadOnlyDashboard(21)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.modules', []);
    }

    public function test_only_the_authorized_module_is_queried_and_returned(): void
    {
        $this->seedModules();
        DB::table('auth_access')->insert([
            'role_id' => 3, 'rule_name' => 'app\\admin\\controller\\ReportController::get_online_admin',
        ]);
        DB::table('user')->insert([
            'id' => 91, 'user_login' => 'synthetic-online-admin', 'user_status' => 1,
            'avatar' => '', 'last_act_time' => time(),
        ]);

        $response = $this->getReadOnlyDashboard(21)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonCount(1, 'data.modules.online_admin')
            ->assertJsonPath('data.modules.online_admin.0.admin_name', 'synthetic-online-admin')
            ->assertJsonPath('data.modules.online_admin.0.avatar', '');
        $this->assertSame(['online_admin'], array_keys($response->json('data.modules')));
    }

    private function getReadOnlyDashboard(int $adminId): TestResponse
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return $this->withSession(['ADMIN_ID' => $adminId])->getJson('/admin/report/base_info');
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertNotEmpty($queries);
            foreach ($queries as $query) {
                $this->assertMatchesRegularExpression('/^select\b/i', ltrim($query['query']));
                $this->assertDoesNotMatchRegularExpression('/shd_(accounts|orders|clients|host|products)\b/i', $query['query']);
            }
        }
    }

    private function seedModules(): void
    {
        DB::table('base_info')->insert([
            ['id' => 1, 'name' => 'online_admin', 'desc' => 'Online administrators'],
            ['id' => 2, 'name' => 'trade', 'desc' => 'Hidden trade statistics'],
            ['id' => 3, 'name' => 'income', 'desc' => 'Hidden income statistics'],
            ['id' => 4, 'name' => 'client', 'desc' => 'Hidden client statistics'],
        ]);
        // Hidden modules' business tables intentionally do not exist.
    }

    private function createTables(): void
    {
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting');
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('user_login')->default('');
            $table->string('avatar')->default('');
            $table->unsignedTinyInteger('user_status')->default(1);
            foreach (['last_act_time', 'is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('base_info', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('name');
            $table->string('desc');
            $table->integer('enable')->default(1);
            $table->integer('sort')->default(0);
            $table->integer('delete_time')->default(0);
        });
        Schema::create('role_user', function (Blueprint $table) {
            $table->integer('user_id');
            $table->integer('role_id');
        });
        Schema::create('auth_access', function (Blueprint $table) {
            $table->integer('role_id');
            $table->string('rule_name');
        });
    }
}
