<?php

namespace Tests\Feature;

use App\Services\Client\HostPresentation;
use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\HostHeaderUpstream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class ClientHostPresentationTest extends TestCase
{
    use ProductEditDatabase;

    private const ROOT = '/v1/client/hosts/11';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'configuration', 'clients', 'contacts', 'currencies', 'plugin', 'hook_plugin', 'host', 'products', 'product_groups',
            'orders', 'invoices', 'nav_group', 'host_config_options', 'product_config_options', 'product_config_options_sub',
            'product_config_links', 'product_config_groups', 'product_config_options_links', 'pricing', 'customfields',
            'customfieldsvalues', 'downloads', 'product_downloads', 'product_upgrade_products', 'dcim_flow_packet',
            'dcim_servers', 'servers', 'zjmf_finance_api', 'upper_reaches_res',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        config(['zjmf.jwt_key' => 'isolated-client-host-presentation-test-key']);
        DB::table('configuration')->insert(['setting' => 'cookie_clientarea_nmae', 'value' => 'presentation-fixture']);
        DB::table('clients')->insert([['id' => 7, 'status' => 1, 'currency' => 1], ['id' => 8, 'status' => 1, 'currency' => 1]]);
        DB::table('contacts')->insert([
            ['id' => 31, 'uid' => 7, 'status' => 1, 'permissions' => 'products'],
            ['id' => 32, 'uid' => 7, 'status' => 1, 'permissions' => 'products,orders'],
            ['id' => 33, 'uid' => 7, 'status' => 1, 'permissions' => 'products,manageproducts'],
            ['id' => 34, 'uid' => 7, 'status' => 1, 'permissions' => 'orders'],
        ]);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'prefix' => '¥', 'default' => 1]);
        DB::table('products')->insert(['id' => 21, 'name' => 'Owned product', 'type' => 'other', 'api_type' => 'normal',
            'pay_method' => 'prepayment', 'cancel_control' => 1]);
        DB::table('orders')->insert(['id' => 41, 'uid' => 7, 'invoiceid' => 51]);
        DB::table('invoices')->insert(['id' => 51, 'uid' => 7, 'status' => 'Paid']);
        DB::table('host')->insert(['id' => 11, 'uid' => 7, 'productid' => 21, 'orderid' => 41, 'domainstatus' => 'Active',
            'regdate' => 1700000000, 'nextduedate' => 1800000000, 'billingcycle' => 'monthly',
            'dedicatedip' => '192.0.2.7', 'assignedips' => '192.0.2.8,192.0.2.9', 'username' => 'root',
            'password' => cmf_encrypt('owned-password'), 'remark' => 'Example &amp; note']);
        $this->withToken(createJwt(['id' => 7, 'username' => 'Owner']));
    }

    public static function productKinds(): iterable
    {
        yield 'hosting' => ['hostingaccount', '', 'general'];
        yield 'server' => ['server', '', 'dedicated'];
        yield 'cloud' => ['cloud', '', 'cloud'];
        yield 'native cloud' => ['dcimcloud', '', 'dcimcloud'];
        yield 'dedicated' => ['dcim', 'rent', 'dcim'];
        yield 'bare metal' => ['dcim', 'bms', 'bms'];
        yield 'software' => ['software', '', 'software'];
        yield 'cdn' => ['cdn', '', 'general'];
        yield 'other' => ['other', '', 'general'];
        yield 'ssl' => ['ssl', '', 'ssl'];
    }

    #[DataProvider('productKinds')]
    public function test_product_layout_is_selected_without_upstream_calls(string $type, string $configuration, string $kind): void
    {
        DB::table('products')->where('id', 21)->update(['type' => $type, 'config_option1' => $configuration]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $response = $this->getJson(self::ROOT.'/presentation?uid=8&id=99')->assertOk()
            ->assertJsonPath('data.host.id', 11)->assertJsonPath('data.host.product_name', 'Owned product')
            ->assertJsonPath('data.presentation.kind', $kind)->assertJsonPath('data.presentation.module_candidate', false)
            ->assertJsonPath('data.presentation.downloads', false)->assertJsonPath('data.presentation.addons', false)
            ->assertJsonPath('data.presentation.nat', false)->assertJsonPath('data.host.assignedips', $type === 'ssl' ? [] : ['192.0.2.8', '192.0.2.9'])
            ->assertJsonMissingPath('data.host.serverid')->assertJsonMissingPath('data.host.zjmf_api_id');
        if ($type === 'ssl') {
            foreach ($response->json('data.presentation.actions') as $action) {
                $this->assertFalse($action);
            }
        }
    }

    public function test_display_fields_and_downloads_follow_the_original_detail_flags(): void
    {
        DB::table('customfields')->insert([
            ['id' => 1, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Visible', 'showdetail' => 1, 'adminonly' => 0],
            ['id' => 2, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Hidden detail', 'showdetail' => 0, 'adminonly' => 0],
            ['id' => 3, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Admin only', 'showdetail' => 1, 'adminonly' => 1],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 1, 'relid' => 11, 'value' => '<img src=x onerror=alert(1)>'],
            ['fieldid' => 2, 'relid' => 11, 'value' => 'not on details'],
        ]);
        DB::table('downloads')->insert(['id' => 1, 'title' => 'Product manual', 'productdownload' => 1]);
        DB::table('product_downloads')->insert(['product_id' => 21, 'download_id' => 1]);
        $this->getJson(self::ROOT.'/presentation')->assertOk()->assertJsonPath('data.presentation.downloads', true)
            ->assertJsonCount(1, 'data.host.custom_field')->assertJsonPath('data.host.custom_field.0.name', 'Visible')
            ->assertJsonPath('data.host.custom_field.0.value', '<img src=x onerror=alert(1)>');
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Suspended']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.downloads', false);
    }

    public function test_actions_respect_cycles_product_switches_state_and_contact_permissions(): void
    {
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.renew', true)
            ->assertJsonPath('data.presentation.actions.cancel', true)->assertJsonPath('data.presentation.actions.auto_renew', true)
            ->assertJsonPath('data.presentation.actions.upgrade_product', false)->assertJsonPath('data.presentation.actions.upgrade_configuration', false);
        DB::table('product_upgrade_products')->insert(['product_id' => 21, 'upgrade_product_id' => 22]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.upgrade_product', true);
        foreach (['free', 'onetime', 'hour', 'day'] as $cycle) {
            DB::table('host')->where('id', 11)->update(['billingcycle' => $cycle]);
            $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.renew', false)
                ->assertJsonPath('data.presentation.actions.auto_renew', false);
        }
        DB::table('host')->where('id', 11)->update(['billingcycle' => 'ontrial']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.auto_renew', false)
            ->assertJsonPath('data.presentation.auto_renew_visible', true);
        DB::table('host')->where('id', 11)->update(['billingcycle' => 'monthly', 'domainstatus' => 'Pending']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.renew', false)
            ->assertJsonPath('data.presentation.actions.cancel', false)->assertJsonPath('data.presentation.actions.upgrade_product', false);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active']);
        DB::table('products')->where('id', 21)->update(['cancel_control' => 0]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.cancel', false);
        foreach ([31 => [false, false], 32 => [true, false], 33 => [false, true]] as $contact => [$orders, $manage]) {
            $this->withToken(createJwt(['id' => 7, 'contactid' => $contact, 'username' => 'Contact']));
            $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.renew', $orders)
                ->assertJsonPath('data.presentation.actions.auto_renew', $manage)
                ->assertJsonPath('data.presentation.auto_renew_visible', true);
        }
    }

    public function test_automatic_renewal_keeps_first_cycle_payment_semantics_and_trial_visibility(): void
    {
        DB::table('host')->where('id', 11)->update(['nextduedate' => 1700000300]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.auto_renew_visible', false)
            ->assertJsonPath('data.presentation.actions.auto_renew', false);
        DB::table('invoices')->where('id', 51)->update(['status' => 'Cancelled']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.auto_renew_visible', true)
            ->assertJsonPath('data.presentation.actions.auto_renew', true);
        DB::table('host')->where('id', 11)->update(['billingcycle' => 'ontrial']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.auto_renew_visible', true)
            ->assertJsonPath('data.presentation.actions.auto_renew', false);
        DB::table('invoices')->where('id', 51)->update(['status' => 'Unpaid']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.auto_renew_visible', false)
            ->assertJsonPath('data.presentation.actions.auto_renew', false);
    }

    public function test_upgrade_visibility_reuses_actual_priced_candidates_with_a_constant_query_budget(): void
    {
        DB::table('products')->where('id', 21)->update(['config_options_upgrade' => 1]);
        DB::table('product_config_groups')->insert(['id' => 1]);
        DB::table('product_config_links')->insert(['pid' => 21, 'gid' => 1]);
        $add = static function (int $id): void {
            DB::table('product_config_options')->insert(['id' => $id, 'gid' => 1, 'option_type' => 1, 'option_name' => 'choice'.$id.'|Choice '.$id, 'upgrade' => 1]);
            foreach ([1 => 'Small', 2 => 'Large'] as $part => $name) {
                $sub = $id * 10 + $part;
                DB::table('product_config_options_sub')->insert(['id' => $sub, 'config_id' => $id, 'option_name' => strtolower($name).'|'.$name]);
                DB::table('pricing')->insert(['type' => 'configoptions', 'relid' => $sub, 'currency' => 1, 'monthly' => $part * 10]);
            }
            DB::table('host_config_options')->insert(['relid' => 11, 'configid' => $id, 'optionid' => $id * 10 + 1]);
        };
        $add(1);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.upgrade_configuration', true);
        DB::enableQueryLog();
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.upgrade_configuration', true);
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($id = 2; $id <= 20; $id++) {
            $add($id);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.upgrade_configuration', true);
        $large = count(DB::getQueryLog());
        $this->assertLessThanOrEqual($small + 1, $large);
        $this->assertLessThanOrEqual(32, $large);
        DB::table('product_config_options')->update(['upgrade' => 0]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.actions.upgrade_configuration', false);
    }

    public function test_addons_require_matching_saleable_inventory_or_actual_reinstall_configuration(): void
    {
        DB::table('host')->where('id', 11)->update(['bwlimit' => 100]);
        DB::table('dcim_flow_packet')->insert(['id' => 1, 'name' => '10GB', 'allow_products' => '121,22', 'capacity' => 10, 'price' => 5, 'status' => 1]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.addons', false);
        DB::table('dcim_flow_packet')->where('id', 1)->update(['allow_products' => '1,21,22']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.addons', true);
        DB::table('dcim_flow_packet')->where('id', 1)->update(['stock' => 1, 'sale_times' => 1]);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.addons', false);
        DB::table('products')->where('id', 21)->update(['type' => 'dcim', 'config_option1' => 'rent']);
        DB::table('host')->where('id', 11)->update(['serverid' => 9, 'dcimid' => 81]);
        DB::table('dcim_servers')->insert(['serverid' => 9, 'buy_times' => 1, 'reinstall_price' => 10, 'auth' => '{"reinstall":"off"}']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.addons', false);
        DB::table('dcim_servers')->where('serverid', 9)->update(['auth' => '{"reinstall":"on"}']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.addons', true);
    }

    public function test_snapshot_selects_the_original_panel_after_product_edits_and_host_transfer_is_denied(): void
    {
        DB::table('host')->where('id', 11)->update(['binding_api_type' => 'normal', 'binding_product_type' => 'dcim',
            'binding_config_option1' => 'bms', 'binding_server_type' => 'dcim', 'dcimid' => 81, 'serverid' => 9]);
        DB::table('products')->where('id', 21)->update(['type' => 'ssl']);
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('data.presentation.kind', 'bms')
            ->assertJsonPath('data.presentation.module_candidate', true);
        DB::table('host')->where('id', 11)->update(['uid' => 8]);
        $this->getJson(self::ROOT.'/presentation?uid=8')->assertNotFound()->assertJsonMissingPath('data');
        $this->getJson(self::ROOT.'/panel?uid=8')->assertJsonPath('status', 404)->assertJsonMissingPath('data');
    }

    public function test_panel_groups_actual_areas_and_actions_without_leaking_credentials_or_backfilling(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'type' => 'dcimcloud', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81, 'dedicatedip' => '']);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://panel-provider.invalid']);
        \Illuminate\Support\Facades\Cache::put('zjmf_finance_jwt_1', 'isolated-upstream-token', 60);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()->andReturn(['status' => 200, 'data' => [
            'host_data' => ['dedicatedip' => '198.51.100.8', 'password' => 'supplier-secret', 'show_traffic_usage' => true],
            'module_button' => ['control' => [
                ['type' => 'default', 'func' => 'on', 'name' => '开机'],
                ['type' => 'custom', 'func' => 'resetLicense', 'name' => '重置授权'],
            ], 'console' => [['type' => 'default', 'func' => 'vnc', 'name' => 'VNC']]],
            'module_client_area' => [['key' => 'snapshot', 'name' => '快照'], ['key' => 'nat_acl', 'name' => 'NAT'], ['key' => 'vendor', 'name' => '供应商区域']],
            'module_chart' => [['type' => 'cpu', 'title' => 'CPU', 'password' => 'supplier-secret']], 'module_power_status' => true,
            'module_client_main_area' => [['name' => '授权域名', 'value' => '<b>example.test</b>'], ['name' => 'API token', 'value' => 'supplier-secret'], ['name' => 'unsafe', 'value' => ['secret' => 'x']]],
        ]]);
        $response = $this->getJson(self::ROOT.'/panel?nat=1&id=999')->assertOk()->assertJsonPath('status', 200)
            ->assertJsonPath('data.controls.0.function', 'on')->assertJsonPath('data.controls.0.supported', true)
            ->assertJsonPath('data.controls.1.function', 'resetLicense')->assertJsonPath('data.controls.1.supported', false)
            ->assertJsonPath('data.console.0.function', 'vnc')->assertJsonPath('data.areas.0.renderer', 'cloud')
            ->assertJsonPath('data.areas.2.renderer', 'readonly')->assertJsonCount(3, 'data.areas')
            ->assertJsonPath('data.chart_available', true)->assertJsonPath('data.power', true)->assertJsonPath('data.nat', true)
            ->assertJsonPath('data.main', [['name' => '授权域名', 'value' => 'example.test']]);
        $this->assertStringNotContainsString('supplier-secret', $response->getContent());
        $this->assertStringNotContainsString('isolated-upstream-token', $response->getContent());
        $this->assertDatabaseHas('host', ['id' => 11, 'dedicatedip' => '']);
    }

    public function test_panel_does_not_contact_upstream_for_unavailable_or_ssl_services(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Pending', 'dcimid' => 81]);
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->getJson(self::ROOT.'/panel')->assertJsonPath('data.controls', [])->assertJsonPath('data.power', false);
        DB::table('products')->where('id', 21)->update(['type' => 'ssl']);
        DB::table('host')->where('id', 11)->update(['domainstatus' => 'Active']);
        $this->getJson(self::ROOT.'/panel')->assertJsonPath('data.areas', [])->assertJsonPath('data.chart_available', false);
        $this->withToken(createJwt(['id' => 7, 'contactid' => 34, 'username' => 'Orders only']));
        $this->getJson(self::ROOT.'/presentation')->assertJsonPath('status', 403);
        $this->getJson(self::ROOT.'/panel')->assertJsonPath('status', 403);
    }

    public function test_upstream_failure_is_retryable_and_transfer_during_panel_loading_discards_the_response(): void
    {
        DB::table('products')->where('id', 21)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1]);
        DB::table('host')->where('id', 11)->update(['dcimid' => 81]);
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'hostname' => 'https://panel-provider.invalid']);
        \Illuminate\Support\Facades\Cache::put('zjmf_finance_jwt_1', 'isolated-upstream-token', 60);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->andReturn(['status' => 500, 'msg' => 'Provider unavailable']);
        $this->getJson(self::ROOT.'/panel')->assertJsonPath('status', 400)->assertJsonMissingPath('data');
        $http->shouldReceive('request')->once()->andReturnUsing(static function (): array {
            DB::table('host')->where('id', 11)->update(['uid' => 8]);

            return ['status' => 200, 'data' => ['module_power_status' => true]];
        });
        $this->getJson(self::ROOT.'/panel')->assertJsonPath('status', 404)->assertJsonMissingPath('data');
    }

    public function test_dedicated_auth_and_bms_keep_their_distinct_panel_shapes(): void
    {
        $service = app(HostPresentation::class);
        $host = ['type' => 'dcim', 'domainstatus' => 'Active'];
        $sections = HostHeaderUpstream::moduleSections([]);
        $sections['module_power_status'] = true;
        $panel = $service->panel($host, $sections, ['on' => 'on', 'off' => 'off', 'novnc' => 'on', 'traffic' => 'on']);
        $this->assertSame(['on'], array_column($panel['controls'], 'function'));
        $this->assertSame(['vnc'], array_column($panel['console'], 'function'));
        $this->assertTrue($panel['chart_available']);
        $this->assertSame([], $panel['charts']);
        $sections['module_client_area'] = [['key' => 'snapshot', 'name' => '快照']];
        $this->assertSame('readonly', $service->panel($host, $sections, null)['areas'][0]['renderer']);
    }

    public function test_presentation_query_count_does_not_grow_with_visible_fields(): void
    {
        $this->getJson(self::ROOT.'/presentation')->assertOk();
        DB::enableQueryLog();
        $this->getJson(self::ROOT.'/presentation')->assertOk();
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($id = 1; $id <= 20; $id++) {
            DB::table('customfields')->insert(['id' => $id, 'type' => 'product', 'relid' => 21, 'fieldname' => 'Field '.$id, 'showdetail' => 1]);
            DB::table('customfieldsvalues')->insert(['fieldid' => $id, 'relid' => 11, 'value' => 'Value '.$id]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson(self::ROOT.'/presentation')->assertOk()->assertJsonCount(20, 'data.host.custom_field');
        $large = count(DB::getQueryLog());
        $this->assertLessThanOrEqual($small + 1, $large);
        $this->assertLessThanOrEqual(24, $large);
        foreach (DB::getQueryLog() as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete)\b/i', $query['query']);
        }
    }
}
