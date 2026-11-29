<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\Upgrade;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class PhysicalDcimUpgradeProgressTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createProductEditTables([
            'activity_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues', 'dcim_servers',
            'host', 'host_config_options', 'orders', 'plugin', 'product_config_options', 'product_config_options_sub',
            'products', 'run_maping', 'servers', 'upgrades', 'user_product_bates', 'user_products',
        ]);
        DB::table('clients')->insert(['id' => 7, 'username' => 'Customer']);
        DB::table('servers')->insert(['id' => 6, 'hostname' => 'physical.example.invalid', 'server_type' => 'dcim']);
        DB::table('dcim_servers')->insert(['serverid' => 6, 'auth' => '{}', 'bill_type' => 'month']);
        DB::table('products')->insert(['id' => 11, 'name' => 'Physical', 'api_type' => 'normal', 'type' => 'dcim', 'server_group' => 4, 'config_option1' => 'rent']);
        DB::table('host')->insert([
            'id' => 51, 'uid' => 7, 'productid' => 11, 'serverid' => 6, 'dcimid' => 71,
            'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.9', 'assignedips' => '192.0.2.8',
        ]);
    }

    public static function rejectedRentCommands(): iterable
    {
        yield 'traffic' => ['bwt', 'modifyServerTraffic'];
        yield 'incoming bandwidth' => ['bw', 'inBwSetting'];
        yield 'outgoing bandwidth' => ['bw', 'outBwSetting'];
        yield 'IP' => ['ip_num', 'setServerIp'];
    }

    #[DataProvider('rejectedRentCommands')]
    public function test_rent_rejects_an_explicitly_failed_remote_step(string $option, string $action): void
    {
        $this->config($option, $option === 'bw' ? '11,22' : '5');
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->andReturnUsing(fn ($command) => match ($command) {
            $action => ['status' => 'error', 'msg' => 'fixture refusal'],
            'serverDetailflowData' => $this->trafficDetail(),
            'getServerIp&id=71' => ['status' => 'success', 'data' => [['ipaddress' => '192.0.2.50']]],
            default => ['status' => 'success'],
        });

        $result = $driver->upgrade(51);

        $this->assertSame('error', $result['status']);
        $this->assertSame('rejected', $result['upgrade_state']);
        $this->assertStringContainsString('fixture refusal', $result['msg']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.9', 'bwlimit' => 0]);
    }

    public static function rejectedBmsCommands(): iterable
    {
        yield 'limits' => ['snap_num', '/bms/source/71', 'PUT'];
        yield 'IP' => ['ip_num', '/bms/source/71/ip', 'PUT'];
        yield 'disk resize' => ['data_disk_size', '/bms/disk/17', 'PUT'];
        yield 'disk allocation' => ['data_disk_size', '/bms/source/71/disk', 'POST'];
        yield 'restart' => ['backup_num', '/bms/source/71/restart', 'POST'];
    }

    #[DataProvider('rejectedBmsCommands')]
    public function test_bms_rejects_an_explicitly_failed_remote_step(string $option, string $path, string $method): void
    {
        DB::table('products')->where('id', 11)->update(['config_option1' => 'bms']);
        $this->config($option, '8');

        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('bmsCurl')->andReturnUsing(function ($endpoint, $payload = [], $verb = 'POST') use ($path, $method) {
            if ($endpoint === $path && $verb === $method) {
                return ['code' => 400, 'msg' => 'fixture refusal'];
            }
            if ($verb !== 'GET') {
                return ['code' => 200];
            }

            $details = $this->bmsDetail();
            if ($path === '/bms/source/71/disk') {
                $details['data']['disk'] = [['type' => 0, 'ceph_id' => 9]];
            }
            if (str_ends_with($path, '/restart')) {
                $details['data']['status'] = 'wait_reboot';
            }

            return $details;
        });

        $result = $driver->upgrade(51);

        $this->assertSame('error', $result['status']);
        $this->assertSame('rejected', $result['upgrade_state']);
        $this->assertStringContainsString('fixture refusal', $result['msg']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.9']);
    }

    public function test_paid_bms_detail_retry_never_replays_the_accepted_disk_allocation(): void
    {
        DB::table('products')->where('id', 11)->update(['config_option1' => 'bms']);
        $this->config('data_disk_size', '20');
        $this->recordPaidUpgrade();

        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71', [], 'GET', Mockery::type('int'))
            ->once()->ordered()->andReturn(['code' => 200, 'data' => ['disk' => [['type' => 0, 'ceph_id' => 9]]]]);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71/disk', ['size' => '20', 'ceph_id' => 9], 'POST', Mockery::type('int'))
            ->once()->ordered()->andReturn(['code' => 200, 'data' => ['disk_id' => 17]]);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71', [], 'GET', Mockery::type('int'))
            ->once()->ordered()->andReturn($this->bmsDetail('invalid float_ip'));
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71', [], 'GET', Mockery::type('int'))
            ->once()->ordered()->andReturn($this->bmsDetail([]));

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.9', 'assignedips' => '192.0.2.8']);

        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.51', 'assignedips' => '']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 6, 'status' => 1]);
    }

    public function test_paid_rent_retry_starts_with_the_rejected_bandwidth_step(): void
    {
        $this->config('bw', '11,22');
        $this->recordPaidUpgrade();
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->with('inBwSetting', ['num' => '22', 'server_id' => 71], Mockery::type('int'))
            ->once()->ordered()->andReturn(['status' => 'success']);
        $driver->shouldReceive('post')->with('outBwSetting', ['num' => '11', 'server_id' => 71], Mockery::type('int'))
            ->twice()->ordered()->andReturn(['status' => 'error', 'msg' => 'fixture refusal'], ['status' => 'success']);

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
    }

    public function test_rent_upgrade_with_no_change_only_sends_the_ip_sentinel_and_syncs_an_empty_list(): void
    {
        $this->config('bw', 'NO_CHANGE');
        $this->config('ip_num', 'NO_CHANGE');
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->with('setServerIp', ['ip_num' => 'NO_CHANGE', 'id' => 71], Mockery::type('int'))
            ->once()->ordered()->andReturn(['status' => 'success']);
        $driver->shouldReceive('post')->with('getServerIp&id=71', [], Mockery::type('int'))
            ->once()->ordered()->andReturn(['status' => 'success', 'data' => []]);

        $this->assertSame('success', $driver->upgrade(51)['status']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '', 'assignedips' => '']);
    }

    public function test_bms_upgrade_only_sends_enabled_options_and_keeps_missing_legacy_ips(): void
    {
        DB::table('products')->where('id', 11)->update(['config_option1' => 'bms']);
        $this->config('backup_num', '9');
        $this->config('snap_num', '4', false);
        $this->config('ip_num', '3');

        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71', ['backup_num' => '9'], 'PUT', Mockery::type('int'))
            ->once()->ordered()->andReturn(['code' => 200]);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71/ip', ['num' => '3'], 'PUT', Mockery::type('int'))
            ->once()->ordered()->andReturn(['code' => 200]);
        $driver->shouldReceive('bmsCurl')->with('/bms/source/71', [], 'GET', Mockery::type('int'))
            ->once()->ordered()->andReturn(['code' => 200, 'data' => ['name' => 'updated', 'username' => 'root', 'password' => 'fixture']]);

        $this->assertSame('success', $driver->upgrade(51)['status']);
        $this->assertDatabaseHas('host', ['id' => 51, 'domain' => 'updated', 'dedicatedip' => '192.0.2.9', 'assignedips' => '192.0.2.8']);
    }

    public function test_paid_rent_ip_details_can_resume_without_repeating_the_accepted_change(): void
    {
        $this->config('ip_num', '3');
        $this->recordPaidUpgrade();
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->with('setServerIp', ['ip_num' => '3', 'id' => 71], Mockery::type('int'))
            ->once()->ordered()->andReturn(['status' => 'success']);
        $driver->shouldReceive('post')->with('getServerIp&id=71', [], Mockery::type('int'))
            ->twice()->ordered()->andReturn(
                ['status' => 'success', 'data' => 'invalid IP list'],
                ['status' => 'success', 'data' => [['ipaddress' => '192.0.2.51'], ['ipaddress' => '192.0.2.52']]],
            );

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.9', 'assignedips' => '192.0.2.8']);

        $this->assertSame(200, $upgrade->completePaidUpgrade(81, 51, true)['status']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Completed']);
        $this->assertDatabaseHas('host', ['id' => 51, 'dedicatedip' => '192.0.2.51', 'assignedips' => '192.0.2.52']);
    }

    public function test_paid_rent_uncertain_result_is_held_for_verification(): void
    {
        $this->config('bwt', '200');
        $this->recordPaidUpgrade();
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->with('modifyServerTraffic', ['id' => 71, 'traffic' => '200'], Mockery::type('int'))
            ->once()->andReturn(['status' => 'error', 'msg' => 'CURL ERROR:Operation timed out', 'uncertain' => true]);

        $upgrade = new Upgrade();
        $this->assertFalse($upgrade->doUpgrade(81));
        $this->assertSame('review', $upgrade->completePaidUpgrade(81, 51, true)['upgrade_state']);
        $this->assertDatabaseHas('upgrades', ['id' => 81, 'status' => 'Pending']);
        $this->assertDatabaseHas('run_maping', ['host_id' => 51, 'active_type' => 6, 'status' => 0]);
    }

    public function test_rent_uses_current_suspension_reason_when_syncing_accepted_traffic_change(): void
    {
        DB::table('host')->where('id', 51)->update(['domainstatus' => 'Suspended', 'suspendreason' => 'flow-limit']);
        $this->config('bwt', '200');
        $driver = $this->partialMock(Dcim::class);
        $driver->shouldReceive('post')->with('modifyServerTraffic', ['id' => 71, 'traffic' => '200'], Mockery::type('int'))
            ->once()->ordered()->andReturn(['status' => 'success']);
        $driver->shouldReceive('post')->with('serverDetailflowData', ['id' => 71, 'hostid' => 51, 'unit' => 'GB'], Mockery::type('int'))
            ->once()->ordered()->andReturnUsing(function (): array {
                DB::table('host')->where('id', 51)->update(['suspendreason' => 'manual-maintenance']);

                return $this->trafficDetail();
            });

        $this->assertSame('success', $driver->upgrade(51)['status']);
        $this->assertDatabaseHas('host', [
            'id' => 51, 'domainstatus' => 'Suspended', 'suspendreason' => 'manual-maintenance', 'bwlimit' => 210, 'bwusage' => 12,
        ]);
    }

    private function recordPaidUpgrade(): void
    {
        DB::table('orders')->insert(['id' => 61]);
        DB::table('product_config_options_sub')->insert(['id' => 12, 'config_id' => 10, 'option_name' => '1']);
        DB::table('host_config_options')->where('relid', 51)->update(['optionid' => 12]);
        DB::table('upgrades')->insert([
            'id' => 81, 'uid' => 7, 'relid' => 51, 'order_id' => 61, 'type' => 'configoptions', 'paid' => 'N',
            'status' => 'Pending', 'original_value' => '10=>12', 'new_value' => '11', 'recurring_change' => 3,
        ]);
    }

    private function config(string $option, string $value, bool $upgrade = true): void
    {
        $configId = (int) DB::table('product_config_options')->max('id') + 10;
        $subId = (int) DB::table('product_config_options_sub')->max('id') + 11;
        DB::table('product_config_options')->insert(['id' => $configId, 'option_type' => 1, 'option_name' => $option, 'upgrade' => $upgrade]);
        DB::table('product_config_options_sub')->insert(['id' => $subId, 'config_id' => $configId, 'option_name' => $value]);
        DB::table('host_config_options')->insert(['relid' => 51, 'configid' => $configId, 'optionid' => $subId]);
    }

    private function trafficDetail(): array
    {
        return ['status' => 'success', 'limit' => 200, 'temp_traffic' => 10, 'type' => 'all',
            'data' => ['month' => ['all' => '12GB', 'used_percent' => '10%']]];
    }

    private function bmsDetail(mixed $floatingIps = [['ipaddress' => '192.0.2.52']]): array
    {
        return ['code' => 200, 'data' => [
            'ip' => '192.0.2.51', 'float_ip' => $floatingIps, 'name' => 'physical.example.invalid',
            'username' => 'root', 'password' => 'synthetic', 'status' => 'on', 'disk' => [['type' => 1, 'id' => 17]],
        ]];
    }
}
