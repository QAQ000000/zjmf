<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SystemController;
use App\Services\Logic\UpgradeSystem;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UpgradeVersionReadCompatibilityTest extends TestCase
{
    private const RELEASE_SERVER = 'https://license.soft13.idcsmart.com/upgrade';
    private const CHANGELOG_SERVER = 'https://updates.example.test/upgrade';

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

    public function test_stable_feed_skips_malformed_and_unavailable_beta_entries(): void
    {
        $lines = [
            'date,3.5.6,stable,unused.zip',
            'date,3.5.7,stable,unused.zip',
            'not a version entry',
            'date,3.5.8,beta_test,unused.zip',
        ];
        Http::fake([self::RELEASE_SERVER . '/stable/upgrade.php' => Http::response(implode("\n", $lines) . "\n")]);

        $upgrade = new UpgradeSystem();
        $this->assertSame(['last' => '3.5.7', 'all_version' => $lines], $upgrade->getHistoryVersion());
        $this->getJson('/admin/system/lastversion')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.last_version', '3.5.7')
            ->assertJsonPath('data.last_version_check', '')
            ->assertJsonPath('data.license_type', 'error');
        Http::assertSentCount(2);
    }

    public function test_beta_feed_requires_the_existing_test_license_for_beta_test_entries(): void
    {
        DB::table('configuration')->insert(['setting' => 'system_version_type', 'value' => 'beta']);
        Http::fake([
            self::RELEASE_SERVER . '/beta/upgrade.php' => Http::response("date,3.5.7,beta\r\ndate,3.5.8,beta_test\r\n"),
        ]);

        $upgrade = new UpgradeSystem();
        $this->assertSame('3.5.7', $upgrade->getLastVersion());

        DB::table('configuration')->insert(['setting' => 'custom_system_license', 'value' => 'beta_test']);
        $this->assertSame('3.5.8', $upgrade->getLastVersion());
        DB::table('configuration')->where('setting', 'custom_system_license')->delete();
        DB::table('configuration')->insert(['setting' => 'system_license', 'value' => '7563DA6198C41976A46F4F57D836C0BE']);
        $this->assertSame('3.5.8', $upgrade->getLastVersion());
        Http::assertSentCount(3);
    }

    public function test_feed_failures_keep_the_admin_response_shape_and_skip_changelog_fetches(): void
    {
        $feed = self::RELEASE_SERVER . '/stable/upgrade.php';
        Http::fake([
            $feed => Http::sequence()->pushFailedConnection()->pushStatus(503)->push('')->push(
                "malformed\ndate,3.5.8,beta_test,unused.zip\n"
            ),
        ]);

        $this->getJson('/admin/system/lastversion')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.last_version', '未检测到最新版本')
            ->assertJsonPath('data.last_version_check', 'no_response');
        $this->getJson('/admin/system/updatecontent')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', '');

        $upgrade = new UpgradeSystem();
        $this->assertSame(['status' => 400, 'msg' => '版本升级记录错误'], $upgrade->getLastVersion());
        $this->assertSame(['status' => 400, 'msg' => '版本升级记录错误'], $upgrade->getHistoryVersion());
    }

    public function test_changelog_keeps_latest_first_and_skips_unavailable_older_fragments(): void
    {
        Http::fake([
            self::RELEASE_SERVER . '/stable/upgrade.php' => Http::response('date,3.5.8,stable,unused.zip'),
            self::CHANGELOG_SERVER . '/3.5.8.php' => Http::response('<p>最新更新</p>'),
            self::CHANGELOG_SERVER . '/3.5.7.php' => Http::response(status: 404),
            self::CHANGELOG_SERVER . '/3.5.6.php' => Http::response('<p>旧版本更新</p>'),
        ]);

        $this->getJson('/admin/system/updatecontent')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', '<p>最新更新</p><h1>历史更新</h1><p>旧版本更新</p>');
        $this->assertSame([
            self::RELEASE_SERVER . '/stable/upgrade.php',
            self::CHANGELOG_SERVER . '/3.5.8.php',
            self::CHANGELOG_SERVER . '/3.5.7.php',
            self::CHANGELOG_SERVER . '/3.5.6.php',
        ], Http::recorded()->map(fn (array $pair) => $pair[0]->url())->all());
    }

    public function test_missing_current_version_returns_an_empty_changelog(): void
    {
        DB::table('configuration')->where('setting', 'update_last_version')->delete();
        Http::fake([self::RELEASE_SERVER . '/stable/upgrade.php' => Http::response('date,3.5.8,stable,unused.zip')]);

        $this->getJson('/admin/system/updatecontent')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data', '');
        Http::assertSentCount(1);
    }
}
