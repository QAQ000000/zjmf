<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloud;
use App\Services\Logic\DcimCloudCreationPayload;
use App\Support\Credentials\CredentialCipher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProductEditDatabase;
use Tests\TestCase;

class DcimCloudCreationPayloadTest extends TestCase
{
    use ProductEditDatabase;

    public static function configurationSamples(): iterable
    {
        yield 'fixed disk with storage, memory in GB and asymmetric bandwidth' => [
            [
                'system_disk_size|System disk' => ['65,9|Selected', 1],
                'data_disk_size|Data disk' => ['100,8|Selected', 1],
                'memory|RAM' => ['2,GB|Selected', 1],
                'in_bw' => ['19'],
                'flow_way' => ['in'],
                'system_disk_io_limit' => ['50,30,20,10'],
                'data_disk_io_limit' => ['0,-1,40,70'],
                'ipv6_num' => ['2'],
            ],
            [
                'memory' => 2048, 'system_disk_size' => 65, 'store' => 9,
                'other_data_disk' => [['size' => 100, 'store' => 8]],
                'in_bw' => 19, 'traffic_type' => 1, 'ipv6_num' => 2,
                'system_read_bytes_sec' => 50, 'system_write_bytes_sec' => 30,
                'system_read_iops_sec' => 20, 'system_write_iops_sec' => 10,
                'data_read_bytes_sec' => 0, 'data_write_bytes_sec' => 0,
                'data_read_iops_sec' => 40, 'data_write_iops_sec' => 70,
            ],
        ];
        yield 'OS-dependent system disk and fixed data disk without storage' => [
            [
                'system_disk_size|System disk' => ['lin:70,win:100,7|Selected', 13],
                'data_disk_size|Data disk' => ['55|Selected', 13],
                'memory|RAM' => ['768,MB|Selected', 8],
            ],
            ['memory' => 768, 'system_disk_size' => 100, 'store' => 7, 'other_data_disk' => [['size' => 55]]],
        ];
        yield 'quantity disks and memory with virtual network placement' => [
            [
                'system_disk_size|System disk' => ['11|Storage', 14, 80],
                'data_disk_size|Data disk' => ['12|Storage', 14, 90],
                'memory|RAM' => ['0,GB|Selected', 17, 4],
                'network_type' => ['vpc'],
            ],
            ['memory' => 4096, 'system_disk_size' => 80, 'store' => 11,
                'other_data_disk' => [['size' => 90, 'store' => 12]], 'network_type' => 'vpc', 'vpc' => 12],
        ];
        yield 'unlabelled quantity data disk and optional settings omitted' => [
            ['data_disk_size|Data disk' => ['12', 14, 90]],
            ['other_data_disk' => [['size' => 90]]],
        ];
        yield 'no selected data disk' => [[], []];
    }

    #[DataProvider('configurationSamples')]
    public function test_cloud_creation_sends_the_selected_configuration(array $options, array $expected): void
    {
        $this->seedCloud($options);
        $expected += [
            'area' => '1', 'node' => '7', 'os' => '19', 'cpu' => '2', 'memory' => 1024,
            'node_group' => '3', 'ip_group' => '2', 'node_priority' => '0',
            'nat_acl_limit' => -1, 'nat_web_limit' => -1, 'system_disk_size' => '50',
            'network_type' => 'normal', 'traffic_type' => 3, 'in_bw' => 44, 'out_bw' => 44,
            'ip_num' => '2', 'traffic_quota' => '300', 'backup_num' => -1, 'snap_num' => -1,
            'client' => 91, 'hostname' => 'cloud-fixture', 'rootpass' => 'synthetic-instance-credential',
            'ipv6_num' => 0, 'type' => 'kvm',
        ];

        $cloud = $this->partialMock(DcimCloud::class);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/user', \Mockery::type('array'))
            ->andReturn(['status' => 'success']);
        $cloud->shouldReceive('curl')->once()->ordered()->with('/user/check', ['username' => 'owner@example.invalid'])
            ->andReturn(['status' => 'success', 'data' => ['id' => 91]]);
        if ($expected['network_type'] === 'vpc') {
            $cloud->shouldReceive('curl')->once()->ordered()->with('/vpc_networks', [
                'user' => 91, 'sort' => 'desc', 'per_page' => 40, 'page' => 1, 'node' => '7',
            ], 30, 'GET')->andReturn(['data' => ['data' => [
                ['id' => 11, 'host' => [1]], ['id' => 12, 'host' => []],
            ]]]);
        }
        $cloud->shouldReceive('curl')->once()->ordered()->with('/clouds', \Mockery::type('array'))
            ->andReturnUsing(function (string $url, array $payload) use ($expected): array {
                ksort($expected);
                ksort($payload);
                $this->assertSame($expected, $payload);

                return ['status' => 'success', 'data' => ['id' => 501]];
            });
        $cloud->shouldReceive('curl')->once()->ordered()->with('/clouds/501', [], 20, 'GET')
            ->andReturn(['status' => 'success', 'data' => [
                'hostname' => 'ready-cloud', 'osuser' => 'fixture-user', 'rootpassword' => 'fixture-password',
                'mainip' => '192.0.2.90', 'ip' => [], 'ipv6' => [],
            ]]);

        $this->assertSame(['status' => 200, 'msg' => '开通成功'], $cloud->createAccount(41));
        $this->assertDatabaseHas('host', [
            'id' => 41, 'domainstatus' => 'Active', 'dcimid' => 501,
            'dedicatedip' => '192.0.2.90', 'assignedips' => '',
        ]);
        $ciphertext = DB::table('host')->where('id', 41)->value('password');
        $this->assertTrue(CredentialCipher::isEncrypted($ciphertext));
        $this->assertSame('fixture-password', CredentialCipher::decrypt($ciphertext, 'host'));
    }

    public function test_creation_only_fields_use_explicit_day_and_preserve_port_precedence(): void
    {
        $params = [
            'domain' => 'cloud-fixture', 'password' => 'fixture-password', 'os' => '',
            'customfields' => ['port' => '2822', '端口' => '3822'],
            'configoptions' => [
                'port' => 'auto', 'resource_package' => '31', 'traffic_bill_type' => 'last_30days',
                'link_clone' => '0', 'cpu_limit' => '0', 'IP_MACBond' => '1', 'niccard' => '2',
            ],
        ];
        $expected = ['port' => 'auto', 'rid' => 31, 'reset_flow_day' => '16', 'link_clone' => 0,
            'cpu_limit' => 0, 'bind_mac' => 1, 'niccard' => '2'];
        $payload = DcimCloudCreationPayload::build($params, [], 42, true, '16');
        foreach ($expected as $name => $value) {
            $this->assertSame($value, $payload[$name]);
        }

        $params['configoptions']['port'] = '';
        $payload = DcimCloudCreationPayload::build($params, [], 42, false, '16');
        $this->assertSame('2822', $payload['port']);
        $this->assertArrayNotHasKey('rid', $payload);
    }

    private function seedCloud(array $options): void
    {
        $this->createProductEditTables([
            'activity_log', 'admin_log', 'clients', 'configuration', 'customfields', 'customfieldsvalues',
            'host', 'host_config_options', 'plugin', 'products', 'product_config_options',
            'product_config_options_sub', 'servers',
        ]);
        Schema::create('options', static fn ($table) => $table->id());
        (require database_path('migrations/2026_11_28_000005_add_upstream_binding_to_host.php'))->up();
        (require database_path('migrations/2026_11_28_000007_track_dcim_creation_allocations.php'))->up();
        DB::table('clients')->insert(['id' => 7, 'status' => 1, 'email' => 'owner@example.invalid']);
        DB::table('products')->insert(['id' => 20, 'type' => 'dcimcloud', 'api_type' => 'normal', 'name' => 'Fixture product']);
        DB::table('servers')->insert([
            'id' => 81, 'server_type' => 'dcimcloud', 'hostname' => 'cloud.example.invalid',
            'password' => aesPasswordEncode('synthetic-endpoint-credential'),
        ]);
        DB::table('host')->insert([
            'id' => 41, 'uid' => 7, 'productid' => 20, 'serverid' => 81, 'domainstatus' => 'Pending',
            'domain' => 'cloud-fixture', 'password' => cmf_encrypt('synthetic-instance-credential'), 'os' => 'Windows Server',
        ]);
        $options += [
            'area' => ['1'], 'node' => ['7'], 'os' => ['19'], 'cpu' => ['2'], 'memory' => ['1024'],
            'node_group' => ['3'], 'ip_group' => ['2'], 'node_priority' => ['0'],
            'system_disk_size' => ['50'], 'data_disk_size' => ['0'], 'network_type' => ['normal'],
            'bw' => ['44'], 'ip_num' => ['2'], 'flow_limit' => ['300'],
            'traffic_bill_type' => ['month'], 'type' => ['kvm'],
        ];
        foreach (array_keys($options) as $name) {
            if (str_contains($name, '|')) {
                unset($options[explode('|', $name, 2)[0]]);
            }
        }
        foreach ($options as $name => $option) {
            $optionId = DB::table('product_config_options')->insertGetId([
                'option_name' => $name, 'option_type' => $option[1] ?? 1,
            ]);
            $selectionId = DB::table('product_config_options_sub')->insertGetId(['config_id' => $optionId, 'option_name' => $option[0]]);
            DB::table('host_config_options')->insert([
                'relid' => 41, 'configid' => $optionId, 'optionid' => $selectionId, 'qty' => $option[2] ?? 0,
            ]);
        }
    }
}
