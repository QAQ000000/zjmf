<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SystemController;
use App\Services\Logic\UpgradeSystem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 远程更新检查已取消：版本信息改由本地 configuration.update_last_version 提供，
 * 不再访问官方发布服务器，也不再读取远程更新说明。
 */
class UpgradeVersionReadCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('session.driver'));
        Http::preventStrayRequests();
        $this->withoutExceptionHandling();

        $controller = (new \ReflectionClass(SystemController::class))->newInstanceWithoutConstructor();
        $this->app->instance(SystemController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
        config(['auth_url' => 'https://updates.example.test']);

        Schema::create('options', fn (Blueprint $table) => $table->increments('id'));
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->primary();
            $table->string('value');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->increments('id');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });

        DB::table('user')->insert(['id' => 1]);
        DB::table('configuration')->insert(['setting' => 'update_last_version', 'value' => '3.5.6']);
    }

    public function test_history_version_reports_the_local_version_without_remote_requests(): void
    {
        $upgrade = new UpgradeSystem();

        $this->assertSame(['last' => '3.5.6', 'all_version' => ['3.5.6']], $upgrade->getHistoryVersion());
        $this->assertSame('3.5.6', $upgrade->getLastVersion());
        Http::assertNothingSent();
    }

    public function test_admin_lastversion_endpoint_reports_no_available_update(): void
    {
        $this->getJson('/admin/system/lastversion')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data.last_version', '3.5.6')
            ->assertJsonPath('data.last_version_check', '')
            ->assertJsonMissingPath('data.license_type');

        Http::assertNothingSent();
    }

    public function test_update_content_is_empty_because_remote_changelog_is_gone(): void
    {
        $this->getJson('/admin/system/updatecontent')->assertOk()
            ->assertJsonPath('status', 200)
            ->assertJsonPath('data', '');

        $this->assertNull((new UpgradeSystem())->getVersionContent('3.5.6'));
        Http::assertNothingSent();
    }

    public function test_missing_local_version_reports_a_records_error(): void
    {
        DB::table('configuration')->where('setting', 'update_last_version')->delete();

        $upgrade = new UpgradeSystem();
        $this->assertSame(['status' => 400, 'msg' => '版本升级记录错误'], $upgrade->getHistoryVersion());
        $this->assertSame(['status' => 400, 'msg' => '版本升级记录错误'], $upgrade->getLastVersion());
        Http::assertNothingSent();
    }
}
