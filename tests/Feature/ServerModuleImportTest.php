<?php

namespace Tests\Feature;

use App\Services\Logic\Provision;
use App\Services\Theme\PluginBladeView;
use App\Services\Theme\ThemeOutput;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ServerModuleImportTest extends TestCase
{
    public function test_modules_are_discoverable_with_product_options(): void
    {
        $provision = new Provision;
        foreach (['kanglehost', 'skymnbt', 'kkyunecs', 'sub2api'] as $module) {
            $this->assertContains($module, array_column($provision->getModules(), 'value'));
            $this->assertNotEmpty($provision->getModuleMetaData($module)['APIVersion']);
            $this->assertNotEmpty($provision->getModuleConfigOptions($module, false));
        }
    }

    public function test_tabs_support_deferred_output_and_legacy_html_names(): void
    {
        $provision = new class extends Provision
        {
            public function getParams($hostid = 0)
            {
                return ['module_type' => $hostid, 'server_host' => 'panel.test', 'port' => 443,
                    'secure' => 1, 'name' => 'Example', 'username' => 'demo', 'password' => 'test&only'];
            }
        };
        foreach (['kanglehost' => 'index', 'skymnbt' => 'msgrmation', 'sub2api' => 'redeem'] as $module => $key) {
            $this->assertSame([$key], array_column($provision->clientArea($module), 'key'));
        }
        $html = $provision->clientAreaDetail('skymnbt', 'msgrmation', '/fixture');
        $this->assertStringContainsString('action="https://panel.test/user/idcdl.php?gn=logine"', $html);
        $this->assertStringContainsString('test&amp;only', $html);
    }

    public function test_cloud_server_tabs_render_with_the_module_endpoint(): void
    {
        foreach (['Domainwhite' => 'domainWhiteList', 'UpgradeEntry' => 'upgradeBandwidth', 'product_monitoring' => 'isMonitoringInitialized', 'DiskList' => '磁盘'] as $name => $marker) {
            $html = PluginBladeView::renderModule([public_path('plugins/servers/kkyunecs')], [
                'template' => "templates/{$name}.html", 'vars' => ['product' => ['status' => 'on']],
            ], '/provision/custom/42');
            $this->assertNotNull($html);
            $this->assertStringContainsString($marker, $html);
            $this->assertStringContainsString(ThemeOutput::jsFragment('/provision/custom/42'), $html);
        }
    }

    public function test_delivery_retries_stop_before_contacting_the_provider(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('host', function (Blueprint $table) {
            $table->id();
            $table->text('stream_info');
        });
        $this->assertTrue((new Provision)->checkAndRequire('sub2api'));
        $id = random_int(100000000, 999999999);
        $this->assertFileDoesNotExist(sub2api_storage_path($id));
        $params = ['hostid' => $id, 'type' => 'software', 'billingcycle' => 'onetime', 'domainstatus' => 'Active'];
        foreach (['processing', 'uncertain', 'delivered'] as $state) {
            DB::table('host')->updateOrInsert(['id' => $id], ['stream_info' => json_encode([
                'sub2api_redeem' => ['state' => $state, 'code_encrypted' => 'fixture'],
            ])]);
            $result = sub2api_CreateAccount($params);
            $this->assertSame($state === 'delivered' ? 'success' : 'error', $result['status']);
            $this->assertStringContainsString($state === 'delivered' ? '复用原兑换码' : '已阻止重复发码', $result['msg']);
        }
        $this->assertFileDoesNotExist(sub2api_storage_path($id));
    }
}
