<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PluginController;
use gateways\codex_lifecycle\CodexLifecyclePlugin;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AddonRetirementTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['configuration', 'user', 'plugin', 'clients', 'option', 'activity_log', 'admin_log']);
        config(['zjmf.paths.plugins' => base_path('tests/Fixtures/plugins')]);
        require_once base_path('tests/Fixtures/plugins/gateways/codex_lifecycle/CodexLifecyclePlugin.php');
        CodexLifecyclePlugin::$installCalls = CodexLifecyclePlugin::$uninstallCalls = 0;
        CodexLifecyclePlugin::$uninstallBehavior = 'success';
        DB::table('user')->insert(['id' => 1, 'user_login' => 'test-admin', 'user_status' => 1]);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'test-session']);
        DB::table('clients')->insert(['id' => 7, 'defaultgateway' => 'CodexLifecycle']);
        $controller = (new \ReflectionClass(PluginController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new \think\Request());
        $controller->lang = ['Plugin_admin_plToggle_open' => 'Enable %s', 'Plugin_admin_plToggle_close' => 'Disable %s'];
        $this->app->instance(PluginController::class, $controller);
        $this->withSession(['ADMIN_ID' => 1]);
    }

    public static function addonManagementRequests(): array
    {
        return [
            ['GET', '/admin/pl_index/addons', []],
            ['POST', '/admin/pl_install', ['module' => 'addons', 'name' => 'CodexLifecycle']],
            ['POST', '/admin/pl_install', ['name' => 'CodexLifecycle']],
            ['POST', '/admin/pl_update', ['module' => 'addons', 'name' => 'CodexLifecycle']],
            ['POST', '/admin/pl_sort/addons', ['id' => 91, 'pre_id' => 0]],
            ['POST', '/admin/pl_uninstall', ['id' => 91]],
            ['POST', '/admin/pl_toggle', ['id' => 91, 'disable' => 1]],
            ['GET', '/admin/pl_setting/gateways/91', []],
            ['POST', '/admin/pl_setting_post', ['id' => 91, 'module' => 'gateways', 'config' => []]],
        ];
    }

    #[DataProvider('addonManagementRequests')]
    public function test_addon_records_cannot_be_loaded_or_mutated_through_shared_driver_management(string $method, string $url, array $payload): void
    {
        DB::table('plugin')->insert(['id' => 91, 'name' => 'OldAddon', 'module' => 'addons', 'status' => 1]);
        $this->json($method, $url, $payload)->assertNotFound();
        $this->assertDatabaseHas('plugin', ['id' => 91, 'name' => 'OldAddon', 'module' => 'addons', 'status' => 1]);
        $this->assertSame(0, CodexLifecyclePlugin::$installCalls);
        $this->assertSame(0, CodexLifecyclePlugin::$uninstallCalls);
    }

    public function test_gateway_install_configuration_toggle_and_uninstall_work_without_hook_or_addon_menu_tables(): void
    {
        $this->postJson('/admin/pl_install', ['module' => 'gateways', 'name' => 'CodexLifecycle'])
            ->assertOk()->assertJsonPath('status', 200);
        $id = DB::table('plugin')->where('name', 'CodexLifecycle')->value('id');
        $this->assertSame(1, CodexLifecyclePlugin::$installCalls);
        $this->assertDatabaseHas('plugin', ['id' => $id, 'module' => 'gateways', 'status' => 1]);
        $this->getJson('/admin/pl_setting/gateways/'.$id)->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.data.config.sample_setting.value', 'fixture-default');
        $this->postJson('/admin/pl_toggle', ['id' => $id, 'disable' => 1])->assertOk()->assertJsonPath('status', 200);
        $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 0]);
        $this->assertDatabaseHas('clients', ['id' => 7, 'defaultgateway' => '']);
        $this->postJson('/admin/pl_uninstall', ['id' => $id])->assertOk()->assertJsonPath('status', 200);
        $this->assertSame(1, CodexLifecyclePlugin::$uninstallCalls);
        $this->assertDatabaseMissing('plugin', ['id' => $id]);
    }

    public function test_retired_addon_classes_are_not_autoloaded_and_driver_classes_remain_available(): void
    {
        foreach (['hook', 'hook_one', 'hook_add', 'getSystemHook', 'shd_addon_url', 'cmf_plugin_url'] as $helper) {
            $this->assertFalse(function_exists($helper), $helper);
        }
        foreach ([\App\Services\PluginManager::class, \think\facade\Hook::class,
            \App\Http\Controllers\Home\HooksController::class] as $class) {
            $this->assertFalse(class_exists($class), $class);
        }
        $this->assertFalse(class_exists('addons\\demo_style\\DemoStylePlugin'));
        $this->assertFalse(class_exists('behavior\\test\\TestPlugin'));
        $this->assertTrue(class_exists('gateways\\hpj_alipay_pay\\HpjAlipayPayPlugin'));
        $this->assertTrue(class_exists('mail\\smtp\\SmtpPlugin'));
    }

    public function test_driver_sorting_preserves_retired_addon_rows_and_rejects_an_addon_anchor(): void
    {
        DB::table('plugin')->insert([
            ['id' => 81, 'name' => 'FirstGateway', 'module' => 'gateways', 'order' => 10],
            ['id' => 82, 'name' => 'SecondGateway', 'module' => 'gateways', 'order' => 20],
            ['id' => 91, 'name' => 'OldAddon', 'module' => 'addons', 'order' => 5],
        ]);
        $this->postJson('/admin/pl_sort/gateways', ['id' => 81, 'pre_id' => 91])->assertNotFound();
        $this->assertDatabaseHas('plugin', ['id' => 81, 'order' => 10]);
        $this->postJson('/admin/pl_sort/gateways', ['id' => 81, 'pre_id' => 82])->assertOk()->assertJsonPath('status', 200);
        $this->assertGreaterThan(DB::table('plugin')->where('id', 82)->value('order'), DB::table('plugin')->where('id', 81)->value('order'));
        $this->assertDatabaseHas('plugin', ['id' => 91, 'module' => 'addons', 'order' => 5]);
    }

    public static function failedUninstalls(): array
    {
        return [['false'], ['error']];
    }

    #[DataProvider('failedUninstalls')]
    public function test_failed_driver_uninstall_rolls_back_its_record_and_customer_default(string $behavior): void
    {
        DB::table('plugin')->insert(['id' => 81, 'name' => 'CodexLifecycle', 'module' => 'gateways', 'status' => 1]);
        CodexLifecyclePlugin::$uninstallBehavior = $behavior;
        $this->postJson('/admin/pl_uninstall', ['id' => 81])->assertOk()->assertJsonPath('status', 400);
        $this->assertSame(1, CodexLifecyclePlugin::$uninstallCalls);
        $this->assertDatabaseHas('plugin', ['id' => 81, 'status' => 1, 'module' => 'gateways']);
        $this->assertDatabaseHas('clients', ['id' => 7, 'defaultgateway' => 'CodexLifecycle']);
    }
}
