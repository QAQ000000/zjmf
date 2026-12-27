<?php

namespace Tests\Feature;

use app\admin\model\PluginModel;
use App\Http\Controllers\Admin\PluginController;
use App\Services\Logic\GatewayDirectory;
use App\Services\Security\LoginPlugins;
use App\Services\System\DriverLifecycle;
use App\Services\System\DriverLifecycleData;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;
use think\Request as ThinkRequest;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DriverLifecycleRetirementTest extends TestCase
{
    use ProductEditDatabase;

    private string $pluginRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables(['plugin', 'configuration', 'option', 'user', 'role', 'role_user']);
        $this->pluginRoot = sys_get_temp_dir().'/zjmf-driver-lifecycle-'.bin2hex(random_bytes(6));
        mkdir($this->pluginRoot, 0700, true);
        config(['zjmf.paths.plugins' => $this->pluginRoot]);
    }

    protected function tearDown(): void
    {
        if (isset($this->pluginRoot)) {
            (new Filesystem())->deleteDirectory($this->pluginRoot);
        }
        parent::tearDown();
    }

    public function test_a_missing_registry_uses_legacy_retirement_fallback(): void
    {
        class_alias(LifecycleOauthFixture::class, 'oauth\\qq\\qq');
        $this->assertNull(LoginPlugins::driverClass('qq'));
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'CustomGateway'));
        $this->assertTrue(GatewayDirectory::isRetired('PayPal'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable(DriverLifecycle::TABLE));

        app(DriverLifecycleData::class)->ensure();
        DriverLifecycle::retire('gateways', 'CustomGateway');
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'CustomGateway'));
    }

    public function test_historical_conversion_is_scoped_by_module_and_preserves_configuration(): void
    {
        foreach ([
            ['gateways', 'PayPal'], ['oauth', 'qq'], ['oauth', 'weibo'],
            ['gateways', 'PayPalPlus'], ['oauth', 'qq_custom'], ['mail', 'paypal'], ['sms', 'qq'],
        ] as $offset => [$module, $name]) {
            $this->plugin($offset + 50, $module, $name);
        }
        $configs = DB::table('plugin')->orderBy('id')->pluck('config', 'id')->all();

        app(DriverLifecycleData::class)->ensure();

        foreach ([50, 51, 52] as $id) {
            $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 0]);
        }
        foreach ([53, 54, 55, 56] as $id) {
            $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 1]);
        }
        $this->assertSame($configs, DB::table('plugin')->orderBy('id')->pluck('config', 'id')->all());
        $before = DB::table(DriverLifecycle::TABLE)->orderBy('id')->get()->all();
        app(DriverLifecycleData::class)->ensure();
        $this->assertEquals($before, DB::table(DriverLifecycle::TABLE)->orderBy('id')->get()->all());
        app(DriverLifecycleData::class)->verify();
    }

    public function test_retirement_survives_disabled_state_changes_uninstall_and_reimport(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->plugin(728, 'gateways', 'PayPal');
        $this->plugin(729, 'gateways', 'CustomPay');
        $this->assertTrue(GatewayDirectory::isRetired('PayPal'));
        $this->assertSame(['CustomPay'], array_column(gateway_list1(), 'name'));
        $this->assertNull(get_gateway_status('PayPal'));

        DB::table('plugin')->where('id', 728)->delete();
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'paypal'));
        $this->plugin(10072, 'gateways', 'PAYPAL');
        $this->assertNull(get_gateway_status('PAYPAL'));
        $this->assertSame(['CustomPay'], array_column(gateway_list1(), 'name'));
        $this->assertSame(1, DB::table('plugin')->where('id', 10072)->value('status'));
        $this->assertSame(0, array_column(gateway_list1('gateways', 0), 'status', 'name')['PAYPAL']);
    }

    public function test_registry_can_retire_an_arbitrary_driver_and_invalidate_cached_lists(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->plugin(432, 'gateways', 'CustomPay');
        $this->assertSame(['CustomPay'], array_column(gateway_list1(), 'name'));
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'CustomPay'));

        DriverLifecycle::retire('gateways', 'CustomPay');

        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'CustomPay'));
        $this->assertSame([], gateway_list1());
        app(DriverLifecycleData::class)->ensure();
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'CustomPay'));
        $this->assertDatabaseHas('plugin', ['id' => 432, 'status' => 0]);
        $this->assertFalse(DriverLifecycle::isRetired('oauth', 'CustomPay'));
    }

    public function test_old_driver_files_cannot_restore_installation_discovery_or_callbacks(): void
    {
        app(DriverLifecycleData::class)->ensure();
        mkdir($this->pluginRoot.'/gateways/paypal', 0700, true);
        mkdir($this->pluginRoot.'/gateways/pay_pal_plus', 0700, true);
        class_alias(LifecycleGatewayFixture::class, 'gateways\paypal\PaypalPlugin');
        class_alias(LifecycleGatewayFixture::class, 'gateways\pay_pal_plus\PayPalPlusPlugin');
        class_alias(LifecycleCallbackFixture::class, 'gateways\paypal\controller\IndexController');
        LifecycleGatewayFixture::$installs = 0;

        $rows = (new PluginModel())->getList('gateways');
        $this->assertArrayNotHasKey('Paypal', $rows);
        $this->assertArrayHasKey('PayPalPlus', $rows);
        $this->assertSame(400, $this->pluginAction('plInstall', ['module' => 'gateways', 'name' => 'Paypal'])['status']);
        $this->assertSame(0, LifecycleGatewayFixture::$installs);
        $this->assertDatabaseCount('plugin', 0);
        $this->get('/gateway/paypal/index/notify_handle')->assertNotFound();
    }

    public function test_reenabled_import_cannot_bypass_the_generic_lifecycle_toggle_guard(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->plugin(671, 'gateways', 'CustomRetired');
        DriverLifecycle::retire('gateways', 'CustomRetired');
        DB::table('plugin')->where('id', 671)->update(['status' => 0]);

        $response = $this->pluginAction('plToggle', ['id' => 671, 'enable' => 1]);

        $this->assertSame(400, $response['status']);
        $this->assertDatabaseHas('plugin', ['id' => 671, 'status' => 0]);
    }

    public function test_oauth_retirement_blocks_old_classes_and_preserves_custom_and_admin_boundaries(): void
    {
        app(DriverLifecycleData::class)->ensure();
        class_alias(LifecycleOauthFixture::class, 'oauth\qq\qq');
        class_alias(LifecycleOauthFixture::class, 'oauth\weibo\weibo');
        class_alias(LifecycleOauthFixture::class, 'oauth\qq_plus\QqPlus');
        $this->plugin(845, 'oauth', 'qq');
        $this->plugin(846, 'oauth', 'weibo');
        $this->plugin(847, 'oauth', 'QqPlus');

        $this->assertNull(LoginPlugins::driverClass('qq'));
        $this->assertNull(LoginPlugins::driverClass('weibo'));
        $this->assertSame('oauth\qq_plus\QqPlus', LoginPlugins::driverClass('QqPlus'));
        $plugins = app(LoginPlugins::class);
        $this->assertFalse($plugins->supportsAdmin('QqPlus'));
        $this->assertFalse($plugins->complete('QqPlus', ['app_id' => 'synthetic']));
        $this->assertSame([], $plugins->adminProviders());
        $this->assertNull($plugins->credentials('QqPlus'));
        $this->assertFalse($plugins->complete('weixin', ['appid' => 'synthetic']));
    }

    public function test_missing_historical_seed_is_detected_without_requiring_every_new_driver_to_be_registered(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->plugin(1104, 'gateways', 'BrandNewDriver');
        app(DriverLifecycleData::class)->verify();
        DB::table(DriverLifecycle::TABLE)->where('module', 'oauth')->where('name', 'qq')->delete();

        $this->expectExceptionMessage('Historical driver lifecycle metadata is incomplete.');
        app(DriverLifecycleData::class)->verify();
    }

    public function test_direct_lifecycle_mutations_invalidate_cached_state_and_snake_case_callback_aliases(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'paypal'));
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')->where('name', 'paypal')->update(['state' => 'active']);
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'paypal'));
        class_alias(LifecycleCallbackFixture::class, 'gateways\\custom_pay\\controller\\IndexController');
        DriverLifecycle::retire('gateways', 'CustomPay');

        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'custom_pay'));
        $this->get('/gateway/custom_pay/index/notify_handle')->assertNotFound();
    }

    public function test_snake_case_retirement_also_blocks_camel_case_plugins_and_normalizes_existing_aliases(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->plugin(1091, 'gateways', 'CustomPay');
        DriverLifecycle::retire('gateways', 'custom_pay');
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'CustomPay'));
        $this->assertSame([], gateway_list1());
        DB::table(DriverLifecycle::TABLE)->insert(['module' => 'gateways', 'name' => 'custom_pay', 'state' => 'active']);

        app(DriverLifecycleData::class)->ensure();

        $this->assertDatabaseHas('plugin', ['id' => 1091, 'status' => 0]);
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'CustomPay'));
        $this->assertTrue(DriverLifecycle::isRetired('gateways', 'custom_pay'));
        $this->assertSame(1, DB::table(DriverLifecycle::TABLE)->whereIn('name', ['custompay', 'custom_pay'])->count());
    }

    public function test_unregistered_drivers_remain_available_and_explicit_state_is_not_reset_by_conversion(): void
    {
        app(DriverLifecycleData::class)->ensure();
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'UnknownCustom'));
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')->where('name', 'paypal')->update(['state' => 'active']);
        app(DriverLifecycleData::class)->ensure();

        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'paypal'));
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'UnknownCustom'));
    }

    public function test_retirement_stops_direct_dispatch_even_with_enabled_plugin_rows(): void
    {
        app(DriverLifecycleData::class)->ensure();
        foreach (['mail', 'sms', 'certification'] as $index => $module) {
            $this->plugin(300 + $index, $module, 'Probe');
            class_alias(LifecycleDispatchFixture::class, $module.'\\probe\\ProbePlugin');
            $this->assertSame('called', zjmfhook('Probe', $module, [], 'personal'));
            DriverLifecycle::retire($module, 'Probe');
            $result = zjmfhook('Probe', $module, [], 'personal');
            $this->assertSame($module === 'certification' ? 400 : 'error', $result['status']);
        }
        $this->assertSame([], getCertificationCustomFields('probe'));
        $this->assertSame([], getPluginsList('certification', 'personal'));
        $this->assertSame(400, \App\Services\Logic\CertificationMethod::failure('Probe', 'personal', 'invalid')['status']);
    }

    private function plugin(int $id, string $module, string $name): void
    {

        DB::table('plugin')->insert([
            'id' => $id, 'module' => $module, 'name' => $name, 'title' => $name,
            'status' => 1, 'config' => '{"synthetic":"preserved"}',
        ]);
    }

    public function test_removed_gateway_migration_retires_leftover_rows_and_keeps_installed_ones(): void
    {
        // An upgraded site still holds rows for gateways the package no longer ships.
        $this->plugin(801, 'gateways', 'AliPay');
        $this->plugin(802, 'gateways', 'EpayAlipay');
        $this->plugin(803, 'gateways', 'UserCustom');
        $this->plugin(804, 'gateways', 'HpjAlipayPay');
        app(DriverLifecycleData::class)->ensure();
        // Simulate the pre-existing "active" state this conversion has to correct.
        DB::table(DriverLifecycle::TABLE)->where('module', 'gateways')
            ->whereIn('name', ['alipay', 'usercustom'])->update(['state' => 'active']);

        (require database_path('migrations/2026_12_18_000001_retire_removed_gateways.php'))->up();

        foreach ([801, 803] as $id) {
            $this->assertDatabaseHas('plugin', ['id' => $id, 'status' => 0]);
        }
        $this->assertDatabaseHas('plugin', ['id' => 802, 'status' => 1]);
        $this->assertDatabaseHas('plugin', ['id' => 804, 'status' => 1]);
        foreach (['alipay', 'usercustom'] as $name) {
            $this->assertDatabaseHas(DriverLifecycle::TABLE, ['module' => 'gateways', 'name' => $name, 'state' => 'retired']);
        }
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'EpayAlipay'));
        $this->assertFalse(DriverLifecycle::isRetired('gateways', 'HpjAlipayPay'));
    }

    private function pluginAction(string $action, array $input): array
    {
        $this->app->instance('request', Request::create('/admin/plugin', 'POST', $input));
        $controller = (new \ReflectionClass(PluginController::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(\think\Controller::class, 'request'))->setValue($controller, new ThinkRequest());

        return json_decode($controller->{$action}()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}

final class LifecycleGatewayFixture
{
    public static int $installs = 0;
    public array $info = ['name' => 'PayPalPlus', 'title' => 'Custom driver', 'description' => '', 'author' => 'Fixture', 'version' => '1', 'status' => 1];
    public function install(): bool { self::$installs++; return true; }
    public function uninstall(): bool { return true; }
    public function checkInfo(): bool { return true; }
}

final class LifecycleOauthFixture {}

final class LifecycleCallbackFixture
{
    public function notify_handle(): string { return 'must not execute'; }
}

final class LifecycleDispatchFixture
{
    public function collectionInfo(): array { throw new \LogicException('Unexpected retired driver call'); }
    public function personal(array $data): string { return 'called'; }
}
