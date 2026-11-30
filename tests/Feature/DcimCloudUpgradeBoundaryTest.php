<?php

namespace Tests\Feature;

use App\Services\Logic\Dcim;
use App\Services\Logic\DcimCloud;
use App\Services\Logic\DcimUpgradeProgress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimCloudUpgradeBoundaryTest extends TestCase
{
    use ProductEditDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createProductEditTables([
            'host', 'products', 'servers', 'clients', 'customfields', 'customfieldsvalues',
            'host_config_options', 'product_config_options', 'product_config_options_sub', 'activity_log', 'configuration',
        ]);
        DB::table('host')->insert([
            'id' => 21, 'uid' => 7, 'productid' => 31, 'serverid' => 41, 'dcimid' => 51,
            'domainstatus' => 'Active', 'dedicatedip' => '192.0.2.10', 'assignedips' => '192.0.2.11',
        ]);
        DB::table('products')->insert(['id' => 31, 'api_type' => 'normal', 'type' => 'dcimcloud', 'server_group' => 4]);
        DB::table('servers')->insert(['id' => 41, 'server_type' => 'dcimcloud', 'hostname' => 'cloud.example.invalid', 'secure' => 1]);
        DB::table('clients')->insert(['id' => 7]);
    }

    public static function rejectedWrites(): iterable
    {
        yield 'main configuration' => ['flow_limit', '/clouds/51'];
        yield 'bandwidth' => ['bw', '/clouds/51/bw'];
        yield 'IPv4' => ['ip_num', '/clouds/51/ip'];
        yield 'IPv6' => ['ipv6_num', '/clouds/51/ipv6'];
        yield 'disk addition' => ['data_disk_size', '/clouds/51/disks'];
        yield 'disk resize' => ['data_disk_size', '/disks/88', true];
        yield 'disk I/O' => ['system_disk_io_limit', '/disks/87'];
    }

    public static function dedicatedDrivers(): iterable
    {
        yield 'physical' => [Dcim::class, 'dcim'];
        yield 'cloud' => [DcimCloud::class, 'dcimcloud'];
    }

    #[DataProvider('dedicatedDrivers')]
    public function test_panel_password_updates_only_the_current_products_field(string $driver, string $type): void
    {
        DB::table('products')->where('id', 31)->update(['type' => $type]);
        DB::table('customfields')->insert([
            ['id' => 61, 'type' => 'product', 'relid' => 32, 'fieldname' => 'panel_passwd'],
            ['id' => 62, 'type' => 'product', 'relid' => 31, 'fieldname' => '面板管理密码'],
        ]);
        DB::table('customfieldsvalues')->insert(['fieldid' => 62, 'relid' => 21, 'value' => 'old-password']);

        $this->assertTrue(app($driver)->savePanelPass(21, 31, 'updated-password'));
        $this->assertDatabaseHas('customfieldsvalues', ['fieldid' => 62, 'relid' => 21, 'value' => 'updated-password']);
        $this->assertDatabaseMissing('customfieldsvalues', ['fieldid' => 61, 'relid' => 21]);
    }

    #[DataProvider('rejectedWrites')]
    public function test_rejected_remote_step_cannot_report_an_upgrade_success(string $option, string $reject, bool $existingDisk = false): void
    {
        $this->option($option, $option === 'system_disk_io_limit' ? '1,2,3,4' : '4');
        $detail = $this->detail();
        if ($existingDisk) {
            $detail['disk'][] = ['id' => 88, 'type' => 'data', 'store_id' => 3];
        }
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail, $reject): array {
            if ($method === 'GET') {
                return ['status' => 'success', 'data' => $detail];
            }

            return $path === $reject ? ['status' => 'error', 'msg' => 'Fixture supplier refused'] : ['status' => 'success'];
        });

        $result = $cloud->upgrade(21, ['configoptions' => [$option => 0]]);

        $this->assertSame('error', $result['status']);
        $this->assertSame('rejected', $result['upgrade_state']);
        $this->assertSame($reject, end($cloud->calls)['path']);
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.10', 'assignedips' => '192.0.2.11']);
    }

    public function test_normal_ipv4_network_confirms_power_off_before_mutation_and_restores_power(): void
    {
        $this->option('ip_num', '2');
        $detail = array_replace($this->detail(), ['status' => 'on', 'network_type' => 'normal']);
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail): array {
            return ['status' => 'success', 'data' => $path === '/clouds/51/status' ? ['status' => 'off'] : $detail];
        });

        $this->assertSame('success', $cloud->upgrade(21, ['configoptions' => ['ip_num' => 1]])['status']);
        $this->assertSame([
            ['GET', '/clouds/51'], ['POST', '/clouds/51/off'], ['GET', '/clouds/51/status'],
            ['PUT', '/clouds/51/ip'], ['POST', '/clouds/51/on'], ['GET', '/clouds/51'],
        ], $cloud->sequence());
    }

    public function test_upgrade_preserves_network_and_configuration_payloads_with_missing_old_options(): void
    {
        $this->option('memory', '6,GB');
        $this->option('bw', '30');
        $this->option('in_bw', '13');
        $this->option('flow_limit', '1024');
        $this->option('ip_num', '2');
        $this->option('ipv6_num', '3');
        $detail = array_replace($this->detail(), ['ip' => [], 'ipv6' => []]);
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method) use ($detail): array {
            return $method === 'GET' ? ['status' => 'success', 'data' => $detail] : ['status' => 'success'];
        });

        $this->assertSame('success', $cloud->upgrade(21, [])['status']);
        $configuration = ['memory' => 6144, 'in_bw' => 13, 'out_bw' => 30, 'traffic_quota' => '1024'];
        $this->assertSame([
            ['GET', '/clouds/51', []],
            ['PUT', '/clouds/51', $configuration],
            ['PUT', '/clouds/51/bw', $configuration],
            ['PUT', '/clouds/51/ip', ['num' => '2', 'ip_group' => null]],
            ['PUT', '/clouds/51/ipv6', ['num' => '3']],
            ['GET', '/clouds/51', []],
        ], array_map(static fn (array $call): array => [$call['method'], $call['path'], $call['data']], $cloud->calls));
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.20', 'assignedips' => '']);
    }

    public static function cloudDiskOptions(): iterable
    {
        yield 'selected size and storage' => [1, '48,9', 0, 48, 9];
        yield 'stepped size and storage' => [13, '52,11', 0, 52, 11];
        yield 'quantity size with selected storage' => [14, '17', 63, 63, 17];
        yield 'existing system disk storage' => [1, '66', 0, 66, 3];
    }

    #[DataProvider('cloudDiskOptions')]
    public function test_add_disk_payload_uses_the_selected_size_and_storage(int $type, string $value, int $quantity, int $size, int $store): void
    {
        $this->option('data_disk_size', $value, $type, $quantity);
        $detail = $this->detail();
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method) use ($detail): array {
            return $method === 'GET' ? ['status' => 'success', 'data' => $detail] : ['status' => 'success', 'data' => ['diskid' => 88]];
        });

        $this->assertSame('success', $cloud->upgrade(21, [])['status']);
        $this->assertSame([['GET', '/clouds/51'], ['POST', '/clouds/51/disks'], ['GET', '/clouds/51']], $cloud->sequence());
        $this->assertSame(['size' => $size, 'store' => $store, 'driver' => 'virtio'], $cloud->calls[1]['data']);
    }

    public function test_unselected_disk_storage_is_read_before_submitting_the_disk_request(): void
    {
        $this->option('data_disk_size', '48');
        $detail = array_replace($this->detail(), ['disk' => []]);
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail): array {
            return match ([$method, $path]) {
                ['GET', '/clouds/51'] => ['status' => 'success', 'data' => $detail],
                ['GET', '/clouds/51/stores'] => ['status' => 'success', 'data' => [['id' => '12']]],
                ['POST', '/clouds/51/disks'] => ['status' => 'success', 'data' => ['diskid' => 88]],
            };
        });

        $this->assertSame('success', $cloud->upgrade(21, [])['status']);
        $this->assertSame([
            ['GET', '/clouds/51'], ['GET', '/clouds/51/stores'], ['POST', '/clouds/51/disks'], ['GET', '/clouds/51'],
        ], $cloud->sequence());
        $this->assertSame(['size' => 48, 'store' => 12, 'driver' => 'virtio'], $cloud->calls[2]['data']);
    }

    public function test_retry_after_rejected_power_restore_does_not_repeat_accepted_configuration(): void
    {
        $this->option('cpu', '4');
        $detail = array_replace($this->detail(), ['status' => 'paused']);
        $canStart = false;
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail, &$canStart): array {
            return match ([$method, $path]) {
                ['GET', '/clouds/51'] => ['status' => 'success', 'data' => $detail],
                ['GET', '/clouds/51/status'] => ['status' => 'success', 'data' => ['status' => 'off']],
                ['POST', '/clouds/51/hardoff'], ['PUT', '/clouds/51'] => ['status' => 'success'],
                ['POST', '/clouds/51/on'] => $canStart ? ['status' => 'success'] : ['status' => 'error', 'msg' => 'Start rejected'],
            };
        });
        $progress = DcimUpgradeProgress::forHost(21);

        $this->assertSame('rejected', $cloud->upgrade(21, [], $progress)['upgrade_state']);
        $this->assertSame([
            ['GET', '/clouds/51'], ['POST', '/clouds/51/hardoff'], ['GET', '/clouds/51/status'],
            ['PUT', '/clouds/51'], ['POST', '/clouds/51/on'],
        ], $cloud->sequence());
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.10']);

        $canStart = true;
        $cloud->calls = [];
        $this->assertSame('success', $cloud->upgrade(21, [], $progress)['status']);
        $this->assertSame([['POST', '/clouds/51/on'], ['GET', '/clouds/51']], $cloud->sequence());
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.20']);
    }

    public function test_stopping_without_an_off_observation_returns_for_reconciliation_within_poll_budget(): void
    {
        Sleep::fake();
        $this->option('cpu', '4');
        $detail = array_replace($this->detail(), ['status' => 'on']);
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail): array {
            return match ([$method, $path]) {
                ['GET', '/clouds/51'] => ['status' => 'success', 'data' => $detail],
                ['POST', '/clouds/51/off'] => ['status' => 'success'],
                ['GET', '/clouds/51/status'] => ['status' => 'success', 'data' => ['status' => 'task', 'task' => 'off']],
                default => throw new \LogicException('No configuration or forced shutdown before power is known to be off'),
            };
        });

        $result = $cloud->upgrade(21, ['configoptions' => ['cpu' => 1]]);

        $this->assertSame('pending_sync', $result['upgrade_state']);
        $this->assertSame(1, count(array_filter($cloud->calls, static fn (array $call) => $call['method'] === 'POST')));
        $this->assertLessThanOrEqual(5, count(array_filter($cloud->calls, static fn (array $call) => $call['path'] === '/clouds/51/status')));
        $this->assertLessThan(60, array_sum(array_column($cloud->calls, 'timeout')));
    }

    public function test_pending_power_off_is_rechecked_before_any_config_write_on_resume(): void
    {
        Sleep::fake();
        $this->option('cpu', '4');
        $detail = array_replace($this->detail(), ['status' => 'on']);
        $off = false;
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail, &$off): array {
            if ($path === '/clouds/51/status') {
                return $off ? ['status' => 'success', 'data' => ['status' => 'off']]
                    : ['status' => 'error', 'http_code' => 504, 'msg' => 'Power status request timed out'];
            }

            return ['status' => 'success', 'data' => $detail];
        });
        $progress = DcimUpgradeProgress::forHost(21);
        $old = ['configoptions' => ['cpu' => 1]];

        $this->assertSame('pending_sync', $cloud->upgrade(21, $old, $progress)['upgrade_state']);
        $this->assertSame([['GET', '/clouds/51'], ['POST', '/clouds/51/off'], ['GET', '/clouds/51/status']], $cloud->sequence());

        $off = true;
        $cloud->calls = [];
        $this->assertSame('success', $cloud->upgrade(21, $old, $progress)['status']);
        $this->assertSame([
            ['GET', '/clouds/51/status'], ['PUT', '/clouds/51'], ['POST', '/clouds/51/on'], ['GET', '/clouds/51'],
        ], $cloud->sequence());
    }

    public static function malformedAddresses(): iterable
    {
        yield 'missing IPv4 list' => ['ip', null];
        yield 'non-array IPv6 list' => ['ipv6', 'bad addresses'];
    }

    #[DataProvider('malformedAddresses')]
    public function test_accepted_disk_creation_resumes_detail_sync_without_repeating_the_write(string $key, mixed $invalid): void
    {
        $this->option('data_disk_size', '40');
        $detail = $this->detail();
        $read = 0;
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail, $key, $invalid, &$read): array {
            return match ([$method, $path]) {
                ['GET', '/clouds/51'] => ['status' => 'success', 'data' => ++$read === 2 ? array_replace($detail, [$key => $invalid]) : $detail],
                ['POST', '/clouds/51/disks'] => ['status' => 'success', 'data' => ['diskid' => 88]],
                default => throw new \LogicException('Unexpected cloud request '.$method.' '.$path),
            };
        });
        $progress = DcimUpgradeProgress::forHost(21);
        $old = ['configoptions' => ['data_disk_size' => 0]];

        $this->assertSame('pending_sync', $cloud->upgrade(21, $old, $progress)['upgrade_state']);
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.10', 'assignedips' => '192.0.2.11']);
        $this->assertSame('success', $cloud->upgrade(21, $old, $progress)['status']);
        $this->assertSame([
            ['GET', '/clouds/51'], ['POST', '/clouds/51/disks'], ['GET', '/clouds/51'], ['GET', '/clouds/51'],
        ], $cloud->sequence());
        $this->assertDatabaseHas('host', ['id' => 21, 'dedicatedip' => '192.0.2.20', 'assignedips' => '192.0.2.21,2001:db8::1']);
    }

    public function test_accepted_new_disk_with_missing_receipt_is_discovered_before_setting_io(): void
    {
        $this->option('data_disk_size', '40');
        $this->option('data_disk_io_limit', '1,2,3,4');
        $detail = $this->detail();
        $ready = false;
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method, string $path) use ($detail, &$ready): array {
            return match ([$method, $path]) {
                ['GET', '/clouds/51'] => ['status' => 'success', 'data' => $ready
                    ? array_replace($detail, ['disk' => [...$detail['disk'], ['id' => 88, 'type' => 'data']]])
                    : $detail],
                ['GET', '/clouds/51/status'] => ['status' => 'success', 'data' => ['status' => 'off']],
                ['POST', '/clouds/51/disks'], ['PUT', '/disks/88'] => ['status' => 'success'],
                default => throw new \LogicException('Unexpected cloud request '.$method.' '.$path),
            };
        });
        $progress = DcimUpgradeProgress::forHost(21);
        $old = ['configoptions' => ['data_disk_size' => 0, 'data_disk_io_limit' => '']];

        $this->assertSame('pending_sync', $cloud->upgrade(21, $old, $progress)['upgrade_state']);
        $ready = true;
        $this->assertSame('success', $cloud->upgrade(21, $old, $progress)['status']);
        $this->assertSame([
            ['GET', '/clouds/51'], ['POST', '/clouds/51/disks'], ['GET', '/clouds/51'],
            ['GET', '/clouds/51/status'], ['GET', '/clouds/51'], ['PUT', '/disks/88'], ['GET', '/clouds/51'],
        ], $cloud->sequence());
    }

    public function test_http_success_with_business_rejection_does_not_complete_the_upgrade(): void
    {
        $this->option('flow_limit', '4');
        $detail = $this->detail();
        $cloud = ScriptedDcimCloudUpgrade::responding(static function (string $method) use ($detail): array {
            return $method === 'GET' ? ['status' => 'success', 'data' => $detail]
                : ['status' => 'success', 'data' => ['status' => 'error', 'msg' => 'Fixture business rejection']];
        });

        $result = $cloud->upgrade(21, ['configoptions' => ['flow_limit' => 0]]);

        $this->assertSame('rejected', $result['upgrade_state']);
        $this->assertSame('Fixture business rejection', $result['msg']);
        $this->assertSame([['GET', '/clouds/51'], ['PUT', '/clouds/51']], $cloud->sequence());
    }

    private function option(string $name, string $value, int $type = 1, int $quantity = 0): void
    {
        $id = DB::table('product_config_options')->insertGetId(['option_name' => $name.'|fixture', 'option_type' => $type, 'upgrade' => 1]);
        $option = DB::table('product_config_options_sub')->insertGetId(['config_id' => $id, 'option_name' => $value.'|fixture']);
        DB::table('host_config_options')->insert(['relid' => 21, 'configid' => $id, 'optionid' => $option, 'qty' => $quantity]);
    }

    private function detail(): array
    {
        return [
            'status' => 'off', 'network_type' => 'normal', 'cpu' => 1, 'memory' => 2, 'ip_num' => 1, 'ipv6_num' => 0,
            'disk' => [['id' => 87, 'type' => 'system', 'store_id' => 3]],
            'mainip' => '192.0.2.20', 'ip' => [['ipaddress' => '192.0.2.20'], ['ipaddress' => '192.0.2.21']],
            'ipv6' => [['ipv6' => '2001:db8::1']], 'traffic_quota' => 20, 'tmp_traffic' => 2,
        ];
    }
}

class ScriptedDcimCloudUpgrade extends DcimCloud
{
    public array $calls = [];

    private \Closure $respond;

    public static function responding(\Closure $respond): self
    {
        $service = new self();
        $service->respond = $respond;

        return $service;
    }

    public function curl($action = '', $data = [], $timeout = 30, $request = 'POST', $relogin = true)
    {
        $this->calls[] = ['path' => $action, 'method' => $request, 'timeout' => $timeout, 'data' => $data];

        return ($this->respond)($request, $action, $data);
    }

    public function sequence(): array
    {
        return array_map(static fn (array $call) => [$call['method'], $call['path']], $this->calls);
    }
}
