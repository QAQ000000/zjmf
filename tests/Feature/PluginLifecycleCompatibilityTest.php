<?php

namespace Tests\Feature;

use addons\codex_lifecycle\CodexLifecyclePlugin;
use App\Http\Controllers\Admin\PluginController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use think\Request as ThinkRequest;

class PluginLifecycleCompatibilityTest extends TestCase
{
    private const PLUGIN = 'CodexLifecycle';
    private const HOOKS = ['after_module_create', 'synthetic_plugin_event'];
    private const CACHE_KEY = 'synthetic-unrelated-plugin-cache';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('sync', config('queue.default'));
        $this->assertSame('array', config('mail.default'));
        $fixtureRoot = base_path('tests/Fixtures/plugins');
        config(['zjmf.paths.plugins' => $fixtureRoot]);
        require_once $fixtureRoot.'/addons/codex_lifecycle/CodexLifecyclePlugin.php';
        CodexLifecyclePlugin::$installCalls = 0;
        CodexLifecyclePlugin::$uninstallCalls = 0;
        CodexLifecyclePlugin::$hookCalls = [];
        CodexLifecyclePlugin::$uninstallBehavior = 'success';
        $this->createTables();
        DB::table('user')->insert(['id' => 1, 'user_login' => 'synthetic-admin']);
        DB::table('hook')->insert(array_map(fn ($hook) => ['hook' => $hook], self::HOOKS));
        DB::table('configuration')->insert([
            'setting' => 'cookie_clientarea_nmae', 'value' => 'synthetic-clientarea',
        ]);
        DB::table('clients')->insert(['id' => 1, 'defaultgateway' => 'unrelated-gateway']);
        DB::table('nav')->insert(['plugin' => 'UnrelatedPlugin', 'name' => 'Unrelated menu']);
        Cache::forever(self::CACHE_KEY, 'keep-me');

        // Keep real HTTP middleware/actions and the real plugin base constructor.
        // Omit only the unrelated legacy admin authentication/activity hooks.
        $controller = (new \ReflectionClass(PluginController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))
            ->setValue($controller, new ThinkRequest());
        $controller->lang = [
            'Plugin_admin_plToggle_open' => 'Enable plugin: %s',
            'Plugin_admin_plToggle_close' => 'Disable plugin: %s',
        ];
        $this->app->instance(PluginController::class, $controller);
        $this->withoutExceptionHandling();
    }

    public function test_hook_catalog_includes_legacy_business_and_database_hooks_without_duplicates(): void
    {
        $this->assertContains('after_module_create', config('shd_hooks'));
        $hooks = (new \app\admin\model\PluginModel())->getHooks(true);
        foreach (['app_init', 'after_module_create', 'synthetic_plugin_event'] as $hook) {
            $this->assertContains($hook, $hooks);
            $this->assertSame(1, count(array_keys($hooks, $hook, true)));
        }
    }

    public function test_reusing_a_model_with_data_and_is_update_false_creates_independent_rows(): void
    {
        $model = new \app\admin\model\HookPluginModel();
        $this->assertTrue($model->data([
            'hook' => 'synthetic_first_hook', 'plugin' => 'FirstSyntheticPlugin',
            'module' => 'addons', 'status' => 0, 'list_order' => 7,
        ])->isUpdate(false)->save());
        $firstId = $model->id;

        $this->assertTrue($model->data([
            'hook' => 'synthetic_second_hook', 'plugin' => 'SecondSyntheticPlugin',
            'module' => 'addons', 'status' => 1,
        ])->isUpdate(false)->save());
        $secondId = $model->id;

        $this->assertIsInt($firstId);
        $this->assertIsInt($secondId);
        $this->assertNotSame($firstId, $secondId);
        $this->assertSame([
            [
                'id' => $firstId, 'hook' => 'synthetic_first_hook', 'plugin' => 'FirstSyntheticPlugin',
                'module' => 'addons', 'status' => 0, 'list_order' => 7,
            ],
            [
                'id' => $secondId, 'hook' => 'synthetic_second_hook', 'plugin' => 'SecondSyntheticPlugin',
                'module' => 'addons', 'status' => 1, 'list_order' => 0,
            ],
        ], DB::table('hook_plugin')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
    }

    public function test_clearing_a_plugin_cache_tag_removes_only_entries_with_that_tag(): void
    {
        Cache::tags('init_hook_plugins')->forever('synthetic-hook-cache', 'remove-me');
        Cache::tags('synthetic-unrelated-tag')->forever('synthetic-other-cache', 'keep-tagged');
        $this->assertSame('remove-me', Cache::tags('init_hook_plugins')->get('synthetic-hook-cache'));

        $this->assertTrue(\think\facade\Cache::clear('init_hook_plugins'));

        $this->assertNull(Cache::tags('init_hook_plugins')->get('synthetic-hook-cache'));
        $this->assertSame('keep-tagged', Cache::tags('synthetic-unrelated-tag')->get('synthetic-other-cache'));
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
    }

    public function test_install_disable_enable_and_uninstall_keep_plugin_rows_and_runtime_hooks_in_sync(): void
    {
        $id = $this->installFixture();
        $plugin = (array) DB::table('plugin')->where('id', $id)->first();
        $this->assertSame(self::PLUGIN, $plugin['name']);
        $this->assertSame('Synthetic lifecycle plugin', $plugin['title']);
        $this->assertSame('addons', $plugin['module']);
        $this->assertSame(1, $plugin['status']);
        $this->assertSame(1, $plugin['has_admin']);
        $this->assertArrayNotHasKey('extra_metadata', $plugin);
        $this->assertSame([
            'sample_setting' => 'fixture-default', 'disabled_setting' => false, 'zero_setting' => 0,
        ], json_decode($plugin['config'], true, flags: JSON_THROW_ON_ERROR));
        $this->assertEqualsCanonicalizing(self::HOOKS, explode(',', $plugin['hooks']));
        $this->assertHookStatuses(1);
        $this->assertRuntimeHooks('installed');

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_install', [
            'name' => self::PLUGIN, 'module' => 'addons',
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '插件已安装');
        $this->assertSame(1, CodexLifecyclePlugin::$installCalls);
        $this->assertSame(1, DB::table('plugin')->count());

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_toggle', [
            'id' => $id, 'disable' => 1, 'default' => 0,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(0, DB::table('plugin')->where('id', $id)->value('status'));
        $this->assertHookStatuses(0);
        $this->assertRuntimeHooks('disabled', enabled: false);

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_toggle', [
            'id' => $id, 'enable' => 1, 'default' => 0,
        ])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(1, DB::table('plugin')->where('id', $id)->value('status'));
        $this->assertHookStatuses(1);
        $this->assertRuntimeHooks('enabled');
        $descriptions = DB::table('activity_log')->orderBy('id')->pluck('description')->all();
        $this->assertCount(2, $descriptions);
        $this->assertStringContainsString('Disable plugin: Synthetic lifecycle plugin', $descriptions[0]);
        $this->assertStringContainsString('Enable plugin: Synthetic lifecycle plugin', $descriptions[1]);

        DB::table('nav')->insert(['plugin' => self::PLUGIN, 'name' => 'Synthetic menu']);
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_uninstall', [
            'id' => $id, 'default' => 0,
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '卸载成功');
        $this->assertSame(1, CodexLifecyclePlugin::$uninstallCalls);
        $this->assertSame(0, DB::table('plugin')->count());
        $this->assertSame(0, DB::table('hook_plugin')->count());
        $this->assertSame(0, DB::table('nav')->where('plugin', self::PLUGIN)->count());
        $this->assertSame(1, DB::table('nav')->where('plugin', 'UnrelatedPlugin')->count());
        $this->assertSame('unrelated-gateway', DB::table('clients')->where('id', 1)->value('defaultgateway'));
        $this->assertRuntimeHooks('uninstalled', enabled: false);
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
        $this->assertSame(0, DB::transactionLevel());
    }

    public static function uninstallFailures(): array
    {
        return [
            'uninstall returns false' => ['false'],
            'uninstall throws a PHP Error' => ['error'],
        ];
    }

    #[DataProvider('uninstallFailures')]
    public function test_failed_uninstall_rolls_back_plugin_hooks_and_menus(string $behavior): void
    {
        $id = $this->installFixture();
        DB::table('nav')->insert(['plugin' => self::PLUGIN, 'name' => 'Synthetic menu']);
        $before = $this->lifecycleRows();
        CodexLifecyclePlugin::$uninstallBehavior = $behavior;

        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_uninstall', [
            'id' => $id, 'default' => 0,
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '卸载失败');

        $this->assertSame(1, CodexLifecyclePlugin::$uninstallCalls);
        $this->assertSame($before, $this->lifecycleRows());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertRuntimeHooks('after-failed-uninstall');
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
    }

    public static function missingPluginActions(): array
    {
        return [
            'toggle missing plugin' => ['/admin/pl_toggle'],
            'uninstall missing plugin' => ['/admin/pl_uninstall'],
        ];
    }

    #[DataProvider('missingPluginActions')]
    public function test_missing_plugin_ids_return_a_friendly_error(string $endpoint): void
    {
        $before = $this->lifecycleRows();
        $this->withSession(['ADMIN_ID' => 1])->postJson($endpoint, [
            'id' => 999, 'disable' => 1, 'default' => 0,
        ])->assertOk()->assertJsonPath('status', 400)->assertJsonPath('msg', '插件不存在');
        $this->assertSame($before, $this->lifecycleRows());
        $this->assertSame(0, CodexLifecyclePlugin::$installCalls);
        $this->assertSame(0, CodexLifecyclePlugin::$uninstallCalls);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
    }

    private function installFixture(): int
    {
        $this->withSession(['ADMIN_ID' => 1])->postJson('/admin/pl_install', [
            'name' => self::PLUGIN, 'module' => 'addons',
        ])->assertOk()->assertJsonPath('status', 200)->assertJsonPath('msg', '安装成功');
        $this->assertSame(1, CodexLifecyclePlugin::$installCalls);
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
        return DB::table('plugin')->where('name', self::PLUGIN)->value('id');
    }

    private function assertHookStatuses(int $status): void
    {
        $rows = DB::table('hook_plugin')->where('plugin', self::PLUGIN)->get();
        $this->assertCount(count(self::HOOKS), $rows);
        $this->assertEqualsCanonicalizing(self::HOOKS, $rows->pluck('hook')->all());
        foreach ($rows as $row) {
            $this->assertSame($status, $row->status);
            $this->assertSame('addons', $row->module);
        }
    }

    private function assertRuntimeHooks(string $phase, bool $enabled = true): void
    {
        $callsBefore = count(CodexLifecyclePlugin::$hookCalls);
        foreach (self::HOOKS as $hook) {
            $params = ['phase' => $phase];
            $this->assertSame($enabled ? [[
                'plugin' => self::PLUGIN, 'hook' => $hook, 'payload' => $params,
            ]] : [], hook($hook, $params));
        }
        $this->assertSame($callsBefore + ($enabled ? count(self::HOOKS) : 0),
            count(CodexLifecyclePlugin::$hookCalls));
        $this->assertSame('keep-me', Cache::get(self::CACHE_KEY));
    }

    private function lifecycleRows(): array
    {
        $snapshot = [];
        foreach (['plugin', 'hook_plugin', 'nav'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function createTables(): void
    {
        Schema::create('plugin', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            foreach (['title', 'description', 'author', 'version', 'module', 'hooks', 'url', 'author_url'] as $column) {
                $table->string($column)->default('');
            }
            $table->text('config')->nullable();
            foreach (['status', 'has_admin', 'order', 'create_time', 'update_time'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('hook', function (Blueprint $table) {
            $table->increments('id');
            $table->string('hook')->unique();
        });
        Schema::create('hook_plugin', function (Blueprint $table) {
            $table->increments('id');
            $table->string('hook');
            $table->string('plugin');
            $table->string('module');
            $table->integer('status')->default(1);
            $table->integer('list_order')->default(0);
        });
        Schema::create('nav', function (Blueprint $table) {
            $table->increments('id');
            $table->string('plugin');
            $table->string('name');
        });
        Schema::create('user', function (Blueprint $table) {
            $table->unsignedTinyInteger('user_status')->default(1);
            $table->integer('id')->primary();
            $table->string('user_login');
            foreach (['is_sale', 'sale_is_use', 'only_mine', 'all_sale'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('configuration', function (Blueprint $table) {
            $table->string('setting')->unique();
            $table->text('value');
        });
        Schema::create('options', function (Blueprint $table) {
            $table->string('option_name');
            $table->text('option_value');
        });
        Schema::create('activity_log', function (Blueprint $table) {
            $table->increments('id');
            foreach (['user', 'usertype', 'description', 'ipaddr'] as $column) {
                $table->string($column);
            }
            foreach (['uid', 'create_time', 'type', 'activeid', 'port', 'type_data_id'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        Schema::create('admin_log', function (Blueprint $table) {
            $table->increments('id');
            $table->string('sessionid');
            $table->integer('logouttime')->default(0);
            $table->integer('lastvisit')->default(0);
        });
        Schema::create('clients', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('defaultgateway')->nullable();
        });
    }
}
