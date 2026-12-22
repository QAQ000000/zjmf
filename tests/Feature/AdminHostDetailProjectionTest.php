<?php

namespace Tests\Feature;

use App\Services\Http\LegacyHttpClient;
use App\Services\Logic\HostUpstreamBinding;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

final class AdminHostDetailProjectionTest extends TestCase
{
    use ProductEditDatabase;

    private const SUPPLIER = 'https://detail-supplier.example.invalid';

    private const ADMIN_DETAIL = '/admin/clients_services?uid=7&hostselect=51';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'user', 'user_token', 'role', 'role_user', 'auth_rule', 'auth_access', 'clients', 'configuration', 'host',
            'products', 'currencies', 'cancel_requests', 'host_config_options', 'product_config_links',
            'product_config_groups', 'product_config_options', 'product_config_options_sub', 'customfields',
            'customfieldsvalues', 'product_upgrade_products', 'servers', 'plugin', 'hook_plugin', 'zjmf_finance_api',
            'pricing', 'user_product_bates', 'user_products', 'upper_reaches_res',
        ]);
        DB::table('user')->insert(['id' => 1, 'user_status' => 1, 'last_login_time' => time()]);
        DB::table('role')->insert(['id' => 1, 'status' => 1]);
        DB::table('role_user')->insert(['user_id' => 1, 'role_id' => 1]);
        DB::table('clients')->insert(['id' => 7, 'currency' => 1, 'credit' => '5.25']);
        DB::table('currencies')->insert(['id' => 1, 'code' => 'CNY', 'default' => 1, 'rate' => 1]);
        DB::table('products')->insert([
            ['id' => 5, 'name' => 'Bound product', 'type' => 'other', 'api_type' => 'normal', 'pay_type' => '{"pay_type":"free"}'],
            ['id' => 6, 'name' => 'Selected product', 'type' => 'ssl', 'api_type' => 'zjmf_api', 'pay_type' => '{"pay_type":"recurring"}'],
        ]);
        DB::table('host')->insert([
            'id' => 51, 'uid' => 7, 'productid' => 5, 'billingcycle' => 'monthly', 'domainstatus' => 'Suspended',
            'amount' => '13.55', 'firstpaymentamount' => '15.75', 'upstream_cost' => '12.34', 'dcimid' => 81,
            'os_url' => 'fixture-os.svg', 'assignedips' => '192.0.2.1,192.0.2.2', 'suspendreason' => 'other-maintenance',
            'regdate' => 1700000000, 'nextduedate' => 1710000000,
        ]);
        $this->withSession(['ADMIN_ID' => 1]);
        $this->withoutExceptionHandling();
    }

    public function test_selected_product_projects_configuration_while_the_bound_product_controls_the_service(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        $this->seedSelectedProductOptions();
        DB::table('host')->where('id', 51)->update([
            'billingcycle' => 'ontrial', 'auto_terminate_end_cycle' => 0, 'auto_terminate_reason' => 'stored reason',
            'stream_info' => '{"downstream_url":"https://downstream.example.invalid"}',
        ]);
        DB::table('cancel_requests')->insert([
            'relid' => 51, 'reason' => 'requested reason', 'type' => 'Endofbilling', 'create_time' => 1700100000,
        ]);

        $response = $this->details('&productid=6')
            ->assertJsonPath('data.product.id', 5)->assertJsonPath('data.product.cycle.0.billingcycle', 'free')
            ->assertJsonPath('data.host_data.product_type', 'ssl')->assertJsonPath('data.host_data.amount', 0)
            ->assertJsonPath('data.host_data.firstpaymentamount', $this->localDecimal('15.75'))
            ->assertJsonPath('data.credit', $this->localDecimal('5.25'))
            ->assertJsonPath('data.host_data.regdate', 1700000000)->assertJsonPath('data.host_data.nextduedate', 1710000000)
            ->assertJsonPath('data.host_data.assignedips', ['192.0.2.1', '192.0.2.2'])
            ->assertJsonPath('data.host_data.suspendreason', 'maintenance')->assertJsonPath('data.host_data.os_url', 'none')
            ->assertJsonPath('data.host_data.auto_terminate_end_cycle', 0)
            ->assertJsonPath('data.host_data.auto_terminate_reason', 'stored reason')
            ->assertJsonMissingPath('data.host_data.stream_info')->assertJsonMissingPath('data.upstream_host')
            ->assertJsonPath('data.module_button.0.func', 'pushHostInfo')->assertJsonPath('data.host_option_config.0.configid', 61)
            ->assertJsonPath('data.custom_field.0.dropdown_option', ['one', 'two'])
            ->assertJsonPath('data.custom_field_value.71', 'two');
        $this->assertSame([61], array_column($response->json('data.config_array'), 'id'));
        $this->assertSame([62], array_column($response->json('data.config_array.0.son'), 'id'));
        $time = date('Y-m-d H:i', 1700100000);
        $response->assertJsonPath('data.info_msg', "客户于 {$time} 提交了删除产品请求，原因：requested reason，时间：等待账单周期结束");
        $this->assertStringEndsWith(PHP_EOL.'原因: requested reason', $response->json('data.info'));

        DB::table('host_config_options')->where('relid', 51)->update(['configid' => 99]);
        DB::table('cancel_requests')->where('relid', 51)->update(['type' => 'Immediate']);
        $response = $this->details('&productid=6')->assertJsonPath('data.host_data.os_url', 'fixture-os.svg')
            ->assertJsonPath('data.info_msg', "客户于 {$time} 提交了删除产品请求，原因：requested reason，时间：立即");
        $this->assertSame([61, 63], array_column($response->json('data.config_array'), 'id'));
    }

    public static function zjmfHeaders(): array
    {
        return [
            'stored cost with remote header' => ['12.34', 81, '12.34'],
            'remote cost fallback with empty instance id' => ['-', 0, '21.75'],
        ];
    }

    #[DataProvider('zjmfHeaders')]
    public function test_zjmf_header_precedes_product_configuration_and_keeps_amount_sources(string $cost, int $dcimId, string $expectedCost): void
    {
        $this->seedZjmfSupplier();
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        $binding = HostUpstreamBinding::snapshot([
            'api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_pid' => 99, 'type' => 'dcimcloud',
        ]);
        $this->assertNotEmpty($binding);
        DB::table('host')->where('id', 51)->update($binding + ['upstream_cost' => $cost, 'dcimid' => $dcimId]);
        $http = $this->mock(LegacyHttpClient::class);
        $http->shouldReceive('request')->once()->ordered()
            ->with(self::SUPPLIER.'/host/header', ['host_id' => $dcimId], 30, 'GET', ['Authorization: Bearer fixture-session'])
            ->andReturn(['status' => 200, 'data' => $this->upstreamHeader()]);
        $http->shouldReceive('request')->once()->ordered()
            ->with(self::SUPPLIER.'//cart/get_product_config', ['pid' => 99], 15, 'GET', ['Authorization: Bearer fixture-session'])
            ->andReturn(['status' => 200, 'data' => ['products' => ['name' => 'Upstream catalogue']]]);

        $response = $this->details()->assertJsonPath('data.zjmf_api', ['id' => 1, 'name' => 'Supplier-Upstream catalogue'])
            ->assertJsonPath('data.host_data.amount', $this->localDecimal('13.55'))
            ->assertJsonPath('data.host_data.firstpaymentamount', $this->localDecimal('15.75'))
            ->assertJsonMissingPath('data.host_data.binding_api_type')->assertJsonPath('data.product.api_type', 'zjmf_api')
            ->assertJsonPath('data.module_power_status', $dcimId > 0)->assertJsonPath('data.reinstall_random_port', $dcimId > 0)
            ->assertJsonPath('data.module_admin_main_area', ['fixture module area']);
        $expected = $this->upstreamHeader()['host_data'];
        unset($expected['extra']);
        $expected['amount'] = $expectedCost;
        $this->assertEquals($expected, $response->json('data.upstream_host'));
        $this->assertSame($dcimId > 0 ? ['create', 'suspend', 'unsuspend', 'terminate', 'reboot', 'vnc', 'sync'] : ['create'],
            array_column($response->json('data.module_button'), 'func'));
        if ($dcimId > 0) {
            $response->assertJsonPath('data.dcim.url', self::SUPPLIER.'/#/cloud-server-info?id='.$dcimId);
        } else {
            $response->assertJsonMissingPath('data.dcim');
        }
    }

    public function test_zjmf_without_an_upstream_product_still_reads_product_configuration(): void
    {
        $this->seedZjmfSupplier();
        DB::table('products')->where('id', 5)->update(['api_type' => 'zjmf_api', 'zjmf_api_id' => 1, 'upstream_pid' => 0]);
        $this->mock(LegacyHttpClient::class)->shouldReceive('request')->once()
            ->with(self::SUPPLIER.'//cart/get_product_config', ['pid' => 0], 15, 'GET', ['Authorization: Bearer fixture-session'])
            ->andReturn(['status' => 400]);

        $this->details()->assertJsonMissingPath('data.upstream_host')
            ->assertJsonPath('data.zjmf_api', ['id' => 1, 'name' => 'Supplier-']);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_resource_header_projection_observes_adapter_availability_and_binding(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('products')->where('id', 5)->update(['api_type' => 'resource', 'upstream_pid' => 99]);
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        $this->details()->assertJsonMissingPath('data.upstream_host');

        require_once __DIR__.'/../Fixtures/host-resource-driver.php';
        $calls = [];
        $this->app->instance('test.resourceCurl', function (...$arguments) use (&$calls): array {
            $calls[] = $arguments;

            return ['status' => 200, 'data' => $this->upstreamHeader()];
        });
        $this->details()->assertJsonPath('data.upstream_host.amount', '21.75')
            ->assertJsonPath('data.upstream_host.firstpaymentamount', '24.50')
            ->assertJsonPath('data.host_data.amount', $this->localDecimal('13.55'))->assertJsonPath('data.module_power_status', true);
        DB::table('products')->where('id', 5)->update(['upstream_pid' => 100]);
        $this->details()->assertJsonPath('data.upstream_host', [])->assertJsonPath('data.module_power_status', false);
        $this->assertSame([[5, '/host/header', ['host_id' => 81], 30, 'GET']], $calls);
    }

    public function test_manual_and_whmcs_show_stored_cost_and_the_correct_supplier_reference(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('zjmf_finance_api')->insert([
            ['id' => 1, 'name' => 'Legacy WHMCS', 'type' => 'whmcs'],
            ['id' => 2, 'name' => 'Local supplier', 'type' => 'manual'],
        ]);
        DB::table('products')->where('id', 5)->update(['api_type' => 'manual', 'upper_reaches_id' => 2, 'zjmf_api_id' => 1]);
        DB::table('upper_reaches_res')->insert(['id' => 91, 'hid' => 51, 'control_mode' => 'ipmi']);
        $this->details()->assertJsonPath('data.manual', ['id' => 2, 'name' => 'Local supplier'])
            ->assertJsonPath('data.host_data.upper_reaches_res', 91)->assertJsonPath('data.host_data.upper_reaches_control_mode', 'ipmi')
            ->assertJsonPath('data.upstream_host', $this->fallbackHost('12.34'))->assertJsonPath('data.module_power_status', true);

        DB::table('products')->where('id', 5)->update(['api_type' => 'whmcs']);
        DB::table('host')->where('id', 51)->update(['upstream_cost' => '0']);
        $this->details()->assertJsonPath('data.manual', ['id' => 1, 'name' => 'Legacy WHMCS'])
            ->assertJsonPath('data.product.api_type', 'manual')->assertJsonMissingPath('data.host_data.upper_reaches_res')
            ->assertJsonPath('data.upstream_host', $this->fallbackHost('-'));
    }

    public function test_dcim_with_no_billing_cycles_or_server_group_returns_empty_fields(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        config(['billing_cycle' => []]);
        DB::table('products')->where('id', 5)->update(['type' => 'dcim']);
        DB::table('host')->where('id', 51)->update(['dcimid' => 0]);
        $this->details()->assertJsonPath('data.billing_cycle', [])->assertJsonPath('data.dcim.server_group', '')
            ->assertJsonPath('data.dcim.auth.create', 'on')->assertJsonPath('data.host_data.disk_num', 1);

        DB::table('product_config_options')->insert(['id' => 61, 'option_name' => 'server_group|Group']);
        DB::table('host_config_options')->insert(['relid' => 51, 'configid' => 61, 'optionid' => 62]);
        $this->details()->assertJsonPath('data.dcim.server_group', '');

        DB::table('product_config_options_sub')->insert(['id' => 62, 'config_id' => 61, 'option_name' => 'pool-A|Pool A']);
        $this->details()->assertJsonPath('data.dcim.server_group', 'pool-A');
    }

    public function test_missing_manual_and_whmcs_suppliers_keep_their_ids_with_an_empty_name(): void
    {
        $this->mock(LegacyHttpClient::class)->shouldNotReceive('request');
        DB::table('products')->where('id', 5)->update(['api_type' => 'manual', 'upper_reaches_id' => 2, 'zjmf_api_id' => 1]);
        DB::table('upper_reaches_res')->insert(['id' => 91, 'hid' => 51, 'control_mode' => 'ipmi']);

        $this->details()->assertJsonPath('data.manual', ['id' => 2, 'name' => '']);
        DB::table('products')->where('id', 5)->update(['api_type' => 'whmcs']);
        $this->details()->assertJsonPath('data.manual', ['id' => 1, 'name' => '']);
    }

    private function seedSelectedProductOptions(): void
    {
        DB::table('product_config_groups')->insert(['id' => 60]);
        DB::table('product_config_links')->insert(['gid' => 60, 'pid' => 6]);
        DB::table('product_config_options')->insert([
            ['id' => 61, 'gid' => 60, 'option_type' => 1, 'option_name' => 'root|Root', 'linkage_pid' => 0, 'hidden' => 1],
            ['id' => 62, 'gid' => 60, 'option_type' => 3, 'option_name' => 'toggle|Toggle', 'linkage_pid' => 61, 'hidden' => 0],
            ['id' => 63, 'gid' => 60, 'option_type' => 5, 'option_name' => 'os|OS', 'linkage_pid' => 0, 'hidden' => 0],
        ]);
        DB::table('host_config_options')->insert(['relid' => 51, 'configid' => 61, 'optionid' => 0]);
        DB::table('customfields')->insert([
            ['id' => 70, 'type' => 'product', 'relid' => 5, 'fieldname' => 'Bound field', 'fieldtype' => 'text', 'fieldoptions' => ''],
            ['id' => 71, 'type' => 'product', 'relid' => 6, 'fieldname' => 'Selected field', 'fieldtype' => 'dropdown', 'fieldoptions' => 'one,two'],
        ]);
        DB::table('customfieldsvalues')->insert([
            ['fieldid' => 70, 'relid' => 51, 'value' => 'bound value'],
            ['fieldid' => 71, 'relid' => 51, 'value' => 'two'],
            ['fieldid' => 71, 'relid' => 52, 'value' => 'other host'],
        ]);
    }

    private function seedZjmfSupplier(): void
    {
        DB::table('zjmf_finance_api')->insert(['id' => 1, 'name' => 'Supplier', 'hostname' => self::SUPPLIER]);
        Cache::put('zjmf_finance_jwt_1', 'fixture-session', 60);
    }

    private function upstreamHeader(): array
    {
        return [
            'host_data' => [
                'domain' => 'upstream.example.invalid', 'regdate' => 'remote start', 'nextduedate' => 'remote expiry',
                'domainstatus' => 'Active', 'domainstatus_desc' => 'Upstream active', 'firstpaymentamount' => '24.50',
                'firstpaymentamount_desc' => 'Remote first payment', 'amount' => '21.75', 'amount_desc' => 'Remote renewal',
                'promo_code' => '', 'payment' => 'balance', 'payment_zh' => 'Balance', 'billingcycle' => 'monthly',
                'billingcycle_desc' => 'Monthly', 'extra' => 'not displayed',
            ],
            'module_button' => ['control' => [['func' => 'reboot']], 'console' => [['func' => 'vnc']]],
            'module_power_status' => 1, 'reinstall_random_port' => 1, 'module_client_main_area' => ['fixture module area'],
        ];
    }

    private function fallbackHost(string $cost): array
    {
        return ['amount' => $cost, 'amount_desc' => '-', 'firstpaymentamount' => '-', 'firstpaymentamount_desc' => '-'];
    }

    private function details(string $query = ''): TestResponse
    {
        return $this->getJson(self::ADMIN_DETAIL.$query)->assertOk()->assertJsonPath('status', 200);
    }

    private function localDecimal(string $value): string|float
    {
        return DB::connection()->getDriverName() === 'mysql' ? $value : (float) $value;
    }
}
