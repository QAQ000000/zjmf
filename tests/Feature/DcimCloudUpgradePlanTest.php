<?php

namespace Tests\Feature;

use App\Services\Logic\DcimCloudUpgradePlan;
use PHPUnit\Framework\TestCase;

class DcimCloudUpgradePlanTest extends TestCase
{
    public function test_upgrade_plan_keeps_disk_creation_before_ipv6_and_defers_new_disk_io_to_the_receipt(): void
    {
        $config = ['data_disk_size' => 45, 'ipv6_num' => '2', 'data_disk_io_limit' => '32,-1,12'];
        $detail = ['status' => 'on', 'ipv6_num' => 0, 'disk' => [['id' => '30', 'type' => 'system', 'store_id' => 8]]];

        $this->assertSame([
            'steps' => [
                'create_disk' => ['/clouds/51/disks', ['size' => 45, 'store' => 12, 'driver' => 'virtio'], 'POST'],
                'ipv6' => ['/clouds/51/ipv6', ['num' => '2'], 'PUT'],
                'new_disk_io' => [null, ['read_bytes_sec' => 32, 'write_bytes_sec' => 0, 'read_iops_sec' => 12, 'write_iops_sec' => 0], 'PUT'],
            ],
            'power' => 'on',
        ], DcimCloudUpgradePlan::build('/clouds/51', $config, $config, [], $detail, [
            'data_disk_size' => ['option_type' => 14, 'sub_option' => '12|Fast storage', 'qty' => 45],
        ]));
    }

    public function test_bandwidth_without_an_enabled_outbound_option_keeps_the_sibling_configuration_payload(): void
    {
        $config = ['in_bw' => '8', 'bw' => '15', 'flow_limit' => '0', 'memory' => 4];
        $enabled = ['in_bw' => '8', 'flow_limit' => '0', 'memory' => 4];
        $payload = ['in_bw' => 8, 'traffic_quota' => '0'];

        $this->assertSame([
            'steps' => [
                'configuration' => ['/clouds/51', $payload, 'PUT'],
                'bandwidth' => ['/clouds/51/bw', $payload, 'PUT'],
            ],
            'power' => null,
        ], DcimCloudUpgradePlan::build('/clouds/51', $config, $enabled, ['memory' => 4], ['memory' => 4], [
            'memory' => ['option_type' => 17, 'sub_option' => '1,g|GiB', 'qty' => 4],
        ]));
    }
}
